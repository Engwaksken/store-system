<?php

namespace App\Reports;

use App\Services\InsightsService;
use App\Support\ListPage;
use Illuminate\Http\Request;

class StockLossesReport extends Report
{
    public const KEY = 'shrinkage';

    public const TITLE = 'Stock losses';

    public const DESCRIPTION = 'Stock lost or found in counts and adjustments, per store and item, with value.';

    public const ICON = 'fa-magnifying-glass-minus';

    public const GROUP = 'insights';

    public const GATE = 'view-stock-ledger';

    public const ROUTE = 'reports.shrinkage';

    public function __construct(private InsightsService $insights) {}

    public function run(Request $request): ReportResult
    {
        [$from, $to] = ListPage::rangeFor($request);
        $showValue = $this->can($request, 'view-stock-value');
        $link = $this->can($request, 'view-stock');
        $rows = $this->insights->shrinkage($request->filled('store_id') ? $request->integer('store_id') : null, $from, $to)->map(fn ($r) => array_merge([
            $r->store->code, $r->item->sku, $r->item->name, $r->item->unit->abbreviation, $r->count_loss, $r->count_gain, $r->write_off, $r->added, $r->net, $r->events,
        ], $showValue ? [$r->net_value] : [], [$r->flag], [
            '_link' => $link ? route('items.show', $r->item) : null, '_app' => $link ? '/item/'.$r->item->id : null,
        ]))->values();
        $headers = ['Store', 'SKU', 'Item', 'Unit', 'Count losses', 'Count gains', 'Written off', 'Added by hand', 'Net', 'Events'];
        if ($showValue) {
            $headers[] = 'Net value ('.currency().')';
        }
        $headers[] = 'Flag';
        // Value is the only measure that adds up across items; without it there is no chart.
        $chart = null;
        if ($showValue) {
            $items = [];
            foreach ($rows as $r) {
                if ((float) $r[10] < 0) {
                    $items[] = ['label' => $r[0], 'sub' => $r[2], 'value' => ltrim((string) $r[10], '-'), 'tip' => [['Net quantity', qty($r[8]).' '.$r[3]], ['Events', (string) $r[9]]]];
                }
            }
            $chart = RankedChart::make('losses', 'Biggest losses', 'Net value lost per store and item, largest first', $items, 'money');
        }
        $flag = $showValue ? 11 : 10;

        return new ReportResult(self::TITLE, $headers, $rows, numeric: $showValue ? [4, 5, 6, 7, 8, 9, 10] : [4, 5, 6, 7, 8, 9], totals: $showValue ? [10] : [],
            filters: ['store', 'dates'], money: $showValue ? [10] : [], titleCol: 2,
            note: 'Count losses and gains come from approved stock counts; written off and added by hand are manual adjustments. Value at today\'s average cost. Repeated losses on the same item or store deserve a closer look.',
            chart: $chart['app'] ?? null, webChart: $chart['web'] ?? null,
            kpis: [
                self::kpi('rows', 'Items with changes', $rows->count(), 'count', 'fa-cubes', 'navy'),
                self::kpi('events', 'Events', $rows->sum(fn ($r) => (int) $r[9]), 'count', 'fa-list'),
                ...($showValue ? [self::kpi('value', 'Net value', self::total($rows, 10), 'money', 'fa-coins', bccomp(self::total($rows, 10), '0', 2) < 0 ? 'bad' : '')] : []),
            ],
            card: ['title' => 2, 'subtitle' => 0, 'badge' => $flag, 'figures' => $showValue ? [8, 10, 4, 6] : [8, 4, 6, 9]]);
    }
}
