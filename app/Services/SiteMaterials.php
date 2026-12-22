<?php

namespace App\Services;

use App\Models\InventoryItem;
use App\Models\MaterialIssueLine;
use App\Models\Project;
use App\Models\SiteReportLine;
use App\Models\StockReturnLine;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Collection;

/**
 * Materials in the hands of the site team, per item, for any period:
 *
 *   opening + received (issue vouchers) - returned to store - used (daily site reports) = balance
 *
 * A physical count on a daily report replaces the calculated balance from that day on, and the difference is shown.
 * Nothing here posts to the stock ledger: materials leave the store's books when they are issued. Always calculated
 * from the documents, so a daily report recorded late corrects every later balance by itself.
 *
 * Days are days in the display timezone (Kampala). Draft reports do not count, except the one passed in.
 */
class SiteMaterials
{
    /** @return Collection<int, SiteMaterialRow> keyed by item id, by item name */
    public function statement(Project $project, DateTimeInterface $from, DateTimeInterface $to, ?int $withDraft = null): Collection
    {
        $from = $from->format('Y-m-d');
        $to = $to->format('Y-m-d');
        $days = $this->events($project, $to, $withDraft);
        $items = InventoryItem::with('unit')->whereIn('id', array_keys($days))->orderBy('name')->get();

        return $items->mapWithKeys(function (InventoryItem $item) use ($days, $from) {
            $events = $days[$item->id];
            ksort($events);
            $balance = $received = $returned = $used = $difference = '0.000';
            $opening = $counted = null;
            foreach ($events as $day => $e) {
                $before = $balance;
                $balance = bcsub(bcsub(bcadd($balance, $e['received'], 3), $e['returned'], 3), $e['used'], 3);
                $gap = '0.000';
                if ($e['counted'] !== null) {
                    $gap = bcsub($e['counted'], $balance, 3);
                    $balance = $e['counted'];
                }
                if ((string) $day < $from) {
                    continue;
                }
                $opening ??= $before;
                $received = bcadd($received, $e['received'], 3);
                $returned = bcadd($returned, $e['returned'], 3);
                $used = bcadd($used, $e['used'], 3);
                $difference = bcadd($difference, $gap, 3);
                $counted = $e['counted'] ?? $counted;
            }

            return [$item->id => new SiteMaterialRow($item, $opening ?? $balance, $received, $returned, $used,
                bcsub($balance, $difference, 3), $counted, $difference, $balance)];
        });
    }

    /**
     * Rows worth printing: something moved, or something is left on site.
     *
     * @param  Collection<int, SiteMaterialRow>  $statement
     * @return Collection<int, SiteMaterialRow>
     */
    public function relevant(Collection $statement): Collection
    {
        return $statement->filter(fn (SiteMaterialRow $r) => $r->isRelevant());
    }

    /** @return array<int, array<string, array{received: string, returned: string, used: string, counted: string|null}>> item id => day => figures */
    private function events(Project $project, string $to, ?int $withDraft): array
    {
        $tz = config('app.display_timezone');
        $endUtc = CarbonImmutable::parse($to, $tz)->endOfDay()->utc();
        $out = [];
        $add = function (int $item, string $day, string $field, string $qty) use (&$out) {
            $out[$item][$day] ??= ['received' => '0.000', 'returned' => '0.000', 'used' => '0.000', 'counted' => null];
            $out[$item][$day][$field] = bcadd($out[$item][$day][$field] ?? '0', $qty, 3);
        };

        MaterialIssueLine::query()->join('material_issues as i', 'i.id', '=', 'material_issue_lines.material_issue_id')
            ->where('i.project_id', $project->id)->where('i.issued_at', '<=', $endUtc)
            ->toBase()->get(['material_issue_lines.item_id', 'material_issue_lines.qty', 'i.issued_at as at'])
            ->each(fn ($r) => $add((int) $r->item_id, CarbonImmutable::parse($r->at, 'UTC')->setTimezone($tz)->toDateString(), 'received', (string) $r->qty));

        StockReturnLine::query()->join('stock_returns as r', 'r.id', '=', 'stock_return_lines.stock_return_id')
            ->where('r.project_id', $project->id)->where('r.returned_at', '<=', $endUtc)
            ->toBase()->get(['stock_return_lines.item_id', 'stock_return_lines.qty', 'r.returned_at as at'])
            ->each(fn ($r) => $add((int) $r->item_id, CarbonImmutable::parse($r->at, 'UTC')->setTimezone($tz)->toDateString(), 'returned', (string) $r->qty));

        SiteReportLine::query()->join('site_reports as s', 's.id', '=', 'site_report_lines.site_report_id')
            ->where('s.project_id', $project->id)->where('s.type', 'daily')->whereDate('s.period_start', '<=', $to)
            ->where(fn ($w) => $w->where('s.status', '!=', 'draft')->when($withDraft, fn ($q) => $q->orWhere('s.id', $withDraft)))
            ->toBase()->get(['site_report_lines.item_id', 'site_report_lines.used_qty', 'site_report_lines.counted_qty', 's.period_start as day'])
            ->each(function ($r) use ($add) {
                $day = substr((string) $r->day, 0, 10);
                $add((int) $r->item_id, $day, 'used', (string) $r->used_qty);
                if ($r->counted_qty !== null) {
                    $add((int) $r->item_id, $day, 'counted', (string) $r->counted_qty);
                }
            });

        return $out;
    }
}
