<?php

namespace App\Reports;

use App\Services\DashboardCharts;
use App\Services\ProjectCostService;
use Illuminate\Http\Request;

/** Budget, actual and committed cost per project, with WARN / OVER flags. */
class ProjectCostReport extends Report
{
    public const KEY = 'project-cost';

    public const TITLE = 'Project budget vs cost';

    public const DESCRIPTION = 'Budget, actual and committed cost per project, with over-budget flags.';

    public const ICON = 'fa-scale-balanced';

    public const GROUP = 'finance';

    public const GATE = 'view-finance-reports';

    public const ROUTE = 'reports.project-cost';

    /** Projects charted on the phone; the web chart shows them all. */
    private const APP_CHART_MAX = 8;

    public function __construct(private ProjectCostService $costs, private DashboardCharts $charts) {}

    public function run(Request $request): ReportResult
    {
        $costRows = $this->costs->summary($this->projects($request)->orderBy('code')->get());
        $rows = $costRows->map(fn ($c) => [
            $c->project->code, $c->project->name, $c->project->status, $c->budget, $c->materials, $c->expenses, $c->total, $c->committed, $c->uncommitted,
            $c->exposure_pct === null ? '' : $c->exposure_pct.'%', strtoupper($c->flag === 'ok' ? '' : $c->flag),
        ]);
        $sumOf = fn (string $field) => $costRows->reduce(fn ($s, $c) => bcadd($s, (string) $c->{$field}, 2), '0');
        $over = $costRows->where('flag', 'over')->count();
        $warn = $costRows->where('flag', 'warn')->count();
        $budget = $this->charts->budget($costRows);

        return new ReportResult(
            title: self::TITLE,
            headers: ['Code', 'Project', 'Status', 'Budget', 'Materials (net)', 'Cash expenses', 'Actual cost', 'Committed', 'Uncommitted budget', 'Actual+committed', 'Flag'],
            rows: $rows,
            numeric: [3, 4, 5, 6, 7, 8], totals: [3, 4, 5, 6, 7, 8], money: [3, 4, 5, 6, 7, 8],
            filters: ['project'],
            note: 'Actual = materials issued (net of returns, at issue cost) + cash expenses. Committed = approved POs not yet received + approved claims not yet paid. Store purchases are not project cost until issued, so they are never counted twice. WARN from '.ProjectCostService::WARN_PCT.'%, OVER above 100%.',
            kpis: [
                ['key' => 'budget', 'label' => 'Budget', 'value' => $sumOf('budget'), 'format' => 'money', 'tone' => 'navy', 'icon' => 'fa-wallet'],
                ['key' => 'actual', 'label' => 'Actual cost', 'value' => $sumOf('total'), 'format' => 'money', 'tone' => '', 'icon' => 'fa-coins'],
                ['key' => 'committed', 'label' => 'Committed', 'value' => $sumOf('committed'), 'format' => 'money', 'tone' => 'gold', 'icon' => 'fa-file-signature'],
                ['key' => 'over_warn', 'label' => 'Over / near budget', 'value' => number_format($over).' / '.number_format($warn), 'format' => 'text', 'tone' => $over ? 'bad' : '', 'icon' => 'fa-triangle-exclamation'],
            ],
            chart: $budget['rows'] ? [
                'key' => 'budget_used', 'title' => 'Budget used', 'type' => 'bar', 'format' => 'percent',
                'subtitle' => 'Actual + committed as a share of each budget, highest first'
                    .(count($budget['rows']) > self::APP_CHART_MAX ? ' (top '.self::APP_CHART_MAX.')' : ''),
                'series' => collect($budget['rows'])->take(self::APP_CHART_MAX)->map(fn ($r) => [
                    'label' => $r['project']->code, 'value' => round($r['exposure_pct'], 1),
                    'tone' => match ($r['flag']) {
                        'over' => 'bad', 'warn' => 'gold', default => 'navy'
                    },
                ])->values()->all(),
            ] : null,
            webChart: $budget['rows'] ? ['view' => 'partials.charts.budget', 'data' => ['chart' => $budget]] : null,
            card: ['title' => 1, 'subtitle' => 0, 'badge' => 10, 'status' => 2, 'figures' => [3, 6, 7, 9]],
        );
    }
}
