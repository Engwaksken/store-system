<?php

namespace App\Reports;

use App\Services\ProjectCostService;
use Illuminate\Http\Request;

/** Budget vs committed vs actual by cost code, one block of rows per project. */
class CostCodeReport extends Report
{
    public const KEY = 'cost-codes';

    public const TITLE = 'Budget vs committed vs actual by cost code';

    public const DESCRIPTION = 'Budget vs committed vs actual, and the variance, per cost code.';

    public const ICON = 'fa-sitemap';

    public const GROUP = 'finance';

    public const GATE = 'view-finance-reports';

    public const ROUTE = 'reports.cost-codes';

    public function __construct(private ProjectCostService $costs) {}

    public function run(Request $request): ReportResult
    {
        $rows = [];
        foreach ($this->projects($request)->orderBy('code')->get() as $p) {
            foreach ($this->costs->byCostCode($p) as $r) {
                $rows[] = [
                    $p->code, $r->label, $r->budget, $r->materials, $r->expenses, $r->actual, $r->committed, $r->variance,
                    $r->pct === null ? '' : $r->pct.'%', strtoupper($r->flag === 'ok' ? '' : $r->flag),
                ];
            }
        }
        $items = [];
        foreach ($rows as $r) {
            if ($r[8] !== '') {
                $items[] = ['label' => $r[0], 'sub' => $r[1], 'value' => rtrim($r[8], '%'), 'flag' => ['OVER' => 'bad', 'WARN' => 'warn'][$r[9]] ?? '',
                    'tip' => [['Budget', ugx($r[2])], ['Actual', ugx($r[5])], ['Committed', ugx($r[6])]]];
            }
        }
        $chart = RankedChart::make('cost_code_used', 'Budget used per cost code', 'Actual + committed as a share of the cost code\'s budget, highest first',
            $items, 'percent', ref: 100, refLabel: 'Budget (100%)', flagText: ['bad' => 'Over budget', 'warn' => 'Near budget']);
        $variance = self::total($rows, 7);

        return new ReportResult(self::TITLE, ['Project', 'Cost code', 'Budget', 'Materials', 'Expenses', 'Actual', 'Committed', 'Variance', 'Used', 'Flag'],
            $rows, numeric: [2, 3, 4, 5, 6, 7], totals: [2, 3, 4, 5, 6, 7], filters: ['project'], money: [2, 3, 4, 5, 6, 7], titleCol: 1,
            note: 'Variance = budget - (actual + committed). Materials are allocated through the BOQ line chosen on the material request; issues without a BOQ line appear as Unallocated.',
            chart: $chart['app'] ?? null, webChart: $chart['web'] ?? null,
            kpis: [
                self::kpi('budget', 'Budget', self::total($rows, 2), 'money', 'fa-wallet', 'navy'),
                self::kpi('actual', 'Actual', self::total($rows, 5), 'money', 'fa-coins'),
                self::kpi('committed', 'Committed', self::total($rows, 6), 'money', 'fa-file-signature', 'gold'),
                self::kpi('variance', 'Variance', $variance, 'money', 'fa-scale-balanced', bccomp($variance, '0', 2) < 0 ? 'bad' : 'navy'),
            ],
            card: ['title' => 1, 'subtitle' => 0, 'badge' => 9, 'figures' => [2, 5, 6, 8]]);
    }
}
