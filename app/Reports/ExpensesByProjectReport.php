<?php

namespace App\Reports;

use App\Models\Expense;
use Illuminate\Http\Request;

class ExpensesByProjectReport extends Report
{
    public const KEY = 'expenses';

    public const TITLE = 'Cash expenses by project';

    public const DESCRIPTION = 'Cash spend per project and expense category.';

    public const ICON = 'fa-money-bill-wave';

    public const GROUP = 'finance';

    public const GATE = 'view-finance-reports';

    public const ROUTE = 'reports.expenses';

    public function run(Request $request): ReportResult
    {
        $rows = Expense::query()
            ->join('projects', 'projects.id', '=', 'expenses.project_id')
            ->join('expense_categories', 'expense_categories.id', '=', 'expenses.category_id')
            ->tap(fn ($q) => $this->scopeProjects($q, $request, 'expenses.project_id'))
            ->tap(fn ($q) => $this->dateRange($q, $request, 'expenses.incurred_on'))
            ->groupBy('projects.code', 'projects.name', 'expense_categories.name')
            ->orderBy('projects.code')->orderBy('expense_categories.name')
            ->selectRaw('projects.code, projects.name as project_name, expense_categories.name as category, COUNT(*) as n, SUM(expenses.amount) as total')
            ->toBase()->get()->map(fn ($r) => [$r->code, $r->project_name, $r->category, (string) $r->n, bcadd((string) $r->total, '0', 2)]);
        $chart = RankedChart::make('expenses_by_category', 'Cash expenses by category', 'All projects in this report, highest first', self::sumBy($rows, 2, 4), 'money');

        return new ReportResult(self::TITLE, ['Project', 'Project name', 'Category', 'Entries', 'Amount ('.currency().')'],
            $rows, numeric: [3, 4], totals: [4], filters: ['project', 'dates'], money: [4], titleCol: 2,
            chart: $chart['app'] ?? null, webChart: $chart['web'] ?? null,
            kpis: [
                self::kpi('projects', 'Projects', $rows->pluck(0)->unique()->count(), 'count', 'fa-helmet-safety', 'navy'),
                self::kpi('entries', 'Expense entries', $rows->sum(fn ($r) => (int) $r[3]), 'count', 'fa-receipt'),
                self::kpi('amount', 'Total amount', self::total($rows, 4), 'money', 'fa-money-bill-wave', 'gold'),
            ],
            card: ['title' => 2, 'subtitle' => 0, 'figures' => [4, 3]]);
    }
}
