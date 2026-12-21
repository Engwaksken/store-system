<?php

namespace App\Reports;

use App\Models\MaterialIssueLine;
use App\Models\StockReturnLine;
use Illuminate\Http\Request;

class IssuedByProjectReport extends Report
{
    public const KEY = 'issued';

    public const TITLE = 'Materials issued by project';

    public const DESCRIPTION = 'Quantities and value issued, less returns, per project and item.';

    public const ICON = 'fa-truck-ramp-box';

    public const GROUP = 'finance';

    public const GATE = 'view-finance-reports';

    public const ROUTE = 'reports.issued';

    public function run(Request $request): ReportResult
    {
        $q = MaterialIssueLine::query()
            ->join('material_issues', 'material_issues.id', '=', 'material_issue_lines.material_issue_id')
            ->join('projects', 'projects.id', '=', 'material_issues.project_id')
            ->join('inventory_items', 'inventory_items.id', '=', 'material_issue_lines.item_id')
            ->tap(fn ($q) => $this->scopeProjects($q, $request, 'material_issues.project_id'))
            ->tap(fn ($q) => $this->dateRange($q, $request, 'material_issues.issued_at'))
            ->groupBy('projects.code', 'projects.name', 'inventory_items.sku', 'inventory_items.name')
            ->orderBy('projects.code')->orderBy('inventory_items.name')
            ->selectRaw('projects.code, projects.name as project_name, inventory_items.sku, inventory_items.name as item_name, SUM(material_issue_lines.qty) as qty, SUM(material_issue_lines.line_value) as value');
        $returned = StockReturnLine::query()
            ->join('stock_returns', 'stock_returns.id', '=', 'stock_return_lines.stock_return_id')
            ->join('projects', 'projects.id', '=', 'stock_returns.project_id')
            ->join('inventory_items', 'inventory_items.id', '=', 'stock_return_lines.item_id')
            ->tap(fn ($q) => $this->scopeProjects($q, $request, 'stock_returns.project_id'))
            ->tap(fn ($q) => $this->dateRange($q, $request, 'stock_returns.returned_at'))
            ->groupBy('projects.code', 'inventory_items.sku')
            ->selectRaw('projects.code, inventory_items.sku, SUM(stock_return_lines.qty) as qty, SUM(stock_return_lines.line_value) as value')
            ->toBase()->get()->keyBy(fn ($r) => $r->code.'|'.$r->sku);
        $rows = $q->toBase()->get()->map(function ($r) use ($returned) {
            $ret = $returned->get($r->code.'|'.$r->sku);
            $rq = bcadd((string) ($ret->qty ?? 0), '0', 3);
            $rv = bcadd((string) ($ret->value ?? 0), '0', 2);
            $v = bcadd((string) $r->value, '0', 2);

            return [$r->code, $r->project_name, $r->sku, $r->item_name, bcadd((string) $r->qty, '0', 3), $v, $rq, $rv, bcsub($v, $rv, 2)];
        });
        $chart = RankedChart::make('issued_by_project', 'Net material cost by project', 'Issued less returned, highest first', self::sumBy($rows, 0, 8, sub: 1), 'money');

        return new ReportResult(self::TITLE, ['Project', 'Project name', 'SKU', 'Item', 'Qty issued', 'Issued value', 'Qty returned', 'Returned value', 'Net cost ('.currency().')'],
            $rows, numeric: [4, 5, 6, 7, 8], totals: [5, 7, 8], filters: ['project', 'dates'], money: [5, 7, 8], titleCol: 3,
            note: 'Returns are credited at the cost on the original voucher. Returns dated outside the filter period are not shown.',
            chart: $chart['app'] ?? null, webChart: $chart['web'] ?? null,
            kpis: [
                self::kpi('projects', 'Projects', $rows->pluck(0)->unique()->count(), 'count', 'fa-helmet-safety', 'navy'),
                self::kpi('issued', 'Issued value', self::total($rows, 5), 'money', 'fa-truck-ramp-box'),
                self::kpi('returned', 'Returned value', self::total($rows, 7), 'money', 'fa-rotate-left', 'gold'),
                self::kpi('net', 'Net cost', self::total($rows, 8), 'money', 'fa-coins', 'navy'),
            ],
            card: ['title' => 3, 'subtitle' => 0, 'figures' => [4, 5, 7, 8]]);
    }
}
