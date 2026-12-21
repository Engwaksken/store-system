<?php

namespace App\Reports;

use App\Services\InsightsService;
use App\Support\ListPage;
use Illuminate\Http\Request;

class SupplierScorecardReport extends Report
{
    public const KEY = 'suppliers';

    public const TITLE = 'Supplier scorecard';

    public const DESCRIPTION = 'On-time delivery, fill rate, short deliveries and invoice price differences per supplier.';

    public const ICON = 'fa-star-half-stroke';

    public const GROUP = 'insights';

    public const GATE = 'view-finance-reports';

    public const ROUTE = 'reports.suppliers';

    public function __construct(private InsightsService $insights) {}

    public function run(Request $request): ReportResult
    {
        [$from, $to] = ListPage::rangeFor($request);
        $link = $this->can($request, 'view-suppliers');
        $rows = $this->insights->supplierScorecard($from, $to)->map(fn ($r) => [
            $r->supplier->code, $r->supplier->name, $r->orders, $r->value, $r->on_time_pct === null ? '' : $r->on_time_pct.'%',
            $r->avg_days_late ?? '', $r->fill_pct === null ? '' : $r->fill_pct.'%', $r->short_closed, $r->price_variance, $r->rating,
            '_link' => $link ? route('suppliers.show', $r->supplier) : null,
        ])->values();
        // Lowest first: the suppliers that let sites down matter most. Suppliers with nothing due yet have no figure.
        $items = [];
        foreach ($rows as $r) {
            if ($r[4] !== '') {
                $items[] = ['label' => $r[0], 'sub' => $r[1], 'value' => rtrim($r[4], '%'), 'flag' => ['POOR' => 'bad', 'FAIR' => 'warn'][$r[9]] ?? '',
                    'tip' => [['Fill rate', $r[6] === '' ? '-' : $r[6]], ['Orders', (string) $r[2]]]];
            }
        }
        $chart = RankedChart::make('on_time', 'On-time delivery', 'Share of due orders delivered in full on time, lowest first',
            $items, 'percent', ascending: true, flagText: ['bad' => 'Poor', 'warn' => 'Fair']);
        $poor = self::countWhere($rows, 9, 'POOR');

        return new ReportResult(self::TITLE, ['Code', 'Supplier', 'Orders', 'Ordered ('.currency().')', 'On time', 'Avg days late', 'Fill rate', 'Closed short', 'Invoiced above PO price ('.currency().')', 'Rating'],
            $rows, numeric: [2, 3, 5, 7, 8], totals: [3, 8], filters: ['dates'], money: [3, 8], titleCol: 1,
            note: 'Orders placed in the period. On time: delivered in full by the expected date (orders with an expected date that are due). Fill rate: quantity received against quantity ordered on due orders. '
                .'Rating averages on-time and fill rate: GOOD 90%+, FAIR 75%+, POOR below. NEW: nothing due yet.',
            chart: $chart['app'] ?? null, webChart: $chart['web'] ?? null,
            kpis: [
                self::kpi('suppliers', 'Suppliers', $rows->count(), 'count', 'fa-truck', 'navy'),
                self::kpi('ordered', 'Ordered', self::total($rows, 3), 'money', 'fa-cart-shopping'),
                self::kpi('poor', 'Rated poor', $poor, 'count', 'fa-triangle-exclamation', $poor ? 'bad' : ''),
                self::kpi('above_po', 'Invoiced above PO price', self::total($rows, 8), 'money', 'fa-file-invoice-dollar', 'gold'),
            ],
            card: ['title' => 1, 'subtitle' => 0, 'badge' => 9, 'figures' => [4, 6, 2, 3]]);
    }
}
