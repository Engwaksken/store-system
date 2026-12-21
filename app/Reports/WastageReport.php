<?php

namespace App\Reports;

use App\Services\InsightsService;
use Illuminate\Http\Request;

class WastageReport extends Report
{
    public const KEY = 'wastage';

    public const TITLE = 'Wastage: issued vs BOQ';

    public const DESCRIPTION = 'Materials used on each project against the BOQ quantity, with over-use and unplanned items flagged.';

    public const ICON = 'fa-triangle-exclamation';

    public const GROUP = 'insights';

    public const GATE = 'view-finance-reports';

    public const ROUTE = 'reports.wastage';

    public function __construct(private InsightsService $insights) {}

    public function run(Request $request): ReportResult
    {
        $link = $this->can($request, 'view-stock');
        $rows = $this->insights->wastage($this->projects($request)->pluck('id')->all())->map(fn ($r) => [
            $r->project->code, $r->item->sku, $r->item->name, $r->item->unit->abbreviation, $r->boq_qty ?? '', $r->issued, $r->returned, $r->net,
            $r->variance ?? '', $r->pct === null ? '' : $r->pct.'%', $r->net_value, $r->flag,
            '_link' => $link ? route('items.show', $r->item) : null, '_app' => $link ? '/item/'.$r->item->id : null,
        ])->values();
        $items = [];
        foreach ($rows as $r) {
            if ($r[9] !== '') {
                $items[] = ['label' => $r[0], 'sub' => $r[2], 'value' => rtrim($r[9], '%'), 'flag' => ['OVER' => 'bad', 'NEAR' => 'warn'][$r[11]] ?? '',
                    'tip' => [['BOQ qty', qty($r[4]).' '.$r[3]], ['Net used', qty($r[7]).' '.$r[3]]]];
            }
        }
        $chart = RankedChart::make('wastage_used', 'Most used against the BOQ', 'Net use as a share of the BOQ quantity, highest first (items in the BOQ only)',
            $items, 'percent', ref: 100, refLabel: 'BOQ quantity (100%)', flagText: ['bad' => 'Over', 'warn' => 'Near']);
        $over = self::countWhere($rows, 11, 'OVER');

        return new ReportResult(self::TITLE, ['Project', 'SKU', 'Item', 'Unit', 'BOQ qty', 'Issued', 'Returned', 'Net used', 'Over / (under) BOQ', 'Used', 'Net value ('.currency().')', 'Flag'],
            $rows, numeric: [4, 5, 6, 7, 8, 10], totals: [10], filters: ['project'], money: [10], titleCol: 2,
            note: 'OVER: net use more than '.InsightsService::WASTAGE_TOLERANCE_PCT.'% above the BOQ. NEAR: 90% of the BOQ used. NOT IN BOQ: issued to the project but no BOQ line names the item. '
                .'Compare against progress on site: 80% used on a job 40% done is a warning even without a flag. BOQ lines count when they are linked to a stock item; a BOQ unit that matches one of the item\'s units (e.g. t for steel) is converted.',
            chart: $chart['app'] ?? null, webChart: $chart['web'] ?? null,
            kpis: [
                self::kpi('rows', 'Items checked', $rows->count(), 'count', 'fa-list-check', 'navy'),
                self::kpi('over', 'Over the BOQ', $over, 'count', 'fa-triangle-exclamation', $over ? 'bad' : ''),
                self::kpi('not_in_boq', 'Not in the BOQ', self::countWhere($rows, 11, 'NOT IN BOQ'), 'count', 'fa-circle-question', 'gold'),
                self::kpi('value', 'Net value used', self::total($rows, 10), 'money', 'fa-coins'),
            ],
            card: ['title' => 2, 'subtitle' => 0, 'badge' => 11, 'figures' => [4, 7, 9, 10]]);
    }
}
