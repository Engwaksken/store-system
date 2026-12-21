<?php

namespace App\Http\Controllers;

use App\Enums\RequestStatus;
use App\Enums\Role;
use App\Models\Expense;
use App\Models\ExpenseClaim;
use App\Models\InventoryItem;
use App\Models\MaterialIssueLine;
use App\Models\MaterialRequest;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use App\Models\StockReturnLine;
use App\Models\Store;
use App\Reports\ProjectCostReport;
use App\Reports\RankedChart;
use App\Reports\ReportExport;
use App\Reports\ReportResult;
use App\Services\InsightsService;
use App\Services\ProjectCostService;
use App\Support\ListPage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Every report renders as a printable HTML table, or as CSV with ?format=csv.
 * Rows are scoped to what the user may see (PMs: their managed projects only).
 */
class ReportController extends Controller
{
    /** Report groups, in display order, for the landing page. */
    public const GROUPS = [
        'stock' => ['Stock', 'fa-boxes-stacked', 'What is in the stores and how it moved.'],
        'procurement' => ['Procurement & approvals', 'fa-clipboard-check', 'Requests in the pipeline and money already promised.'],
        'finance' => ['Project finance', 'fa-chart-pie', 'Spend against budget, by project, cost code and BOQ line.'],
        'insights' => ['Insights', 'fa-lightbulb', 'Where material is lost, which suppliers deliver, and what to order next.'],
    ];

    /**
     * Presentation only: name, one-line description, icon, landing-page group and gate of each report.
     * The gate mirrors the Gate::authorize() call in the report's action, so the landing page lists exactly
     * the reports the user may open.
     */
    public const CATALOG = [
        'reports.stock' => ['Stock summary', 'Balances, minimum levels and stock value per item.', 'fa-boxes-stacked', 'stock', 'view-reports'],
        'reports.movements' => ['Stock movement ledger', 'Every receipt, issue, transfer and adjustment, with the running store balance.', 'fa-right-left', 'stock', 'view-stock-ledger'],
        'reports.pending' => ['Pending approvals & issues', 'Who each open request is waiting on, and for how long.', 'fa-hourglass-half', 'procurement', 'view-reports'],
        'reports.commitments' => ['Open commitments', 'Approved POs not yet received and approved claims not yet paid.', 'fa-file-signature', 'procurement', 'view-finance-reports'],
        'reports.project-cost' => ['Project budget vs cost', 'Budget, actual and committed cost per project, with over-budget flags.', 'fa-scale-balanced', 'finance', 'view-finance-reports'],
        'reports.cost-codes' => ['Budget by cost code', 'Budget vs committed vs actual, and the variance, per cost code.', 'fa-sitemap', 'finance', 'view-finance-reports'],
        'reports.boq' => ['Consumption per BOQ line', 'Materials used against each bill-of-quantities line.', 'fa-list-check', 'finance', 'view-finance-reports'],
        'reports.issued' => ['Materials issued by project', 'Quantities and value issued, less returns, per project and item.', 'fa-truck-ramp-box', 'finance', 'view-finance-reports'],
        'reports.expenses' => ['Cash expenses by project', 'Cash spend per project and expense category.', 'fa-money-bill-wave', 'finance', 'view-finance-reports'],
        'reports.wastage' => ['Wastage: issued vs BOQ', 'Materials used on each project against the BOQ quantity, with over-use and unplanned items flagged.', 'fa-triangle-exclamation', 'insights', 'view-finance-reports'],
        'reports.shrinkage' => ['Stock losses', 'Stock lost or found in counts and adjustments, per store and item, with value.', 'fa-magnifying-glass-minus', 'insights', 'view-stock-ledger'],
        'reports.suppliers' => ['Supplier scorecard', 'On-time delivery, fill rate, short deliveries and invoice price differences per supplier.', 'fa-star-half-stroke', 'insights', 'view-finance-reports'],
        'reports.reorder' => ['Reorder suggestions', 'Daily use, days of stock left, lead time and how much to order now.', 'fa-cart-arrow-down', 'insights', 'view-reports'],
    ];

    public function index()
    {
        Gate::authorize('view-reports');

        $reports = collect(self::CATALOG)
            ->filter(fn ($r) => Gate::allows($r[4]))
            ->map(fn ($r, $route) => ['route' => $route, 'name' => $r[0], 'description' => $r[1], 'icon' => $r[2], 'group' => $r[3]])
            ->groupBy('group');

        return view('reports.index', [
            'groups' => collect(self::GROUPS)->filter(fn ($g, $key) => $reports->has($key))
                ->map(fn ($g, $key) => ['name' => $g[0], 'icon' => $g[1], 'description' => $g[2], 'reports' => $reports[$key]]),
        ]);
    }

    public function stock(Request $request)
    {
        Gate::authorize('view-reports');
        $showValue = Gate::allows('view-stock-value');
        $storeId = $request->filled('store_id') ? $request->integer('store_id') : null;
        $linkItems = Gate::allows('view-stock');
        $rows = InventoryItem::with('category', 'unit', 'balances')->orderBy('name')->get()->map(function ($i) use ($showValue, $storeId, $linkItems) {
            $row = [$i->sku, $i->name, $i->category->name, $i->unit->abbreviation, $i->onHand($storeId), (string) $i->min_level, $i->isLowStock() ? 'LOW' : ''];
            $row['_link'] = $linkItems ? route('items.show', $i) : null;
            if ($showValue) {
                $row[] = (string) $i->avg_cost;
                $row[] = bcmul($i->onHand($storeId), (string) $i->avg_cost, 2);
            }

            return $row;
        });
        $headers = ['SKU', 'Item', 'Category', 'Unit', 'On hand', 'Min level', 'Status'];
        if ($showValue) {
            array_push($headers, 'Avg cost ('.currency().')', 'Stock value ('.currency().')');
        }

        return $this->respond($request, 'Stock summary', $headers, $rows, numeric: [4, 5, 7, 8], totals: $showValue ? [8] : [], money: [7, 8], filters: ['store'], titleCol: 1,
            note: 'Without a store filter, quantities are company-wide. Minimum level and LOW status always use company-wide stock.');
    }

    public function movements(Request $request)
    {
        Gate::authorize('view-stock-ledger');
        $showCost = Gate::allows('view-stock-value');
        $format = $request->query('format');
        // The screen shows the latest movements (the page renders every row); exports go further, PDF least (dompdf is memory-hungry).
        $limit = match ($format) {
            'csv', 'xlsx' => 5000, 'pdf' => 500, default => 1000
        };
        $q = StockMovement::with('item:id,sku,name', 'project:id,code', 'actor:id,name', 'store:id,code')
            ->when($request->filled('store_id'), fn ($q) => $q->where('store_id', $request->integer('store_id')))
            ->when($request->filled('item_id'), fn ($q) => $q->where('item_id', $request->integer('item_id')))
            ->when($request->filled('project_id'), fn ($q) => $q->where('project_id', $request->integer('project_id')))
            ->when($request->filled('type'), fn ($q) => $q->where('movement_type', $request->type))
            ->tap(fn ($q) => $this->dateRange($q, $request, 'created_at'));
        $total = (clone $q)->count();
        // Latest $limit movements, listed oldest first so the running balance reads downwards.
        $linkItems = Gate::allows('view-stock');
        $rows = $q->orderByDesc('id')->limit($limit)->get()->reverse()->map(function ($m) use ($showCost, $linkItems) {
            $row = [
                $m->created_at?->format('Y-m-d H:i') ?? '', $m->store?->code ?? '#'.$m->store_id, $m->item?->sku ?? '#'.$m->item_id, $m->item?->name ?? '(deleted item)',
                $m->movement_type, (string) $m->qty_delta, (string) $m->balance_after,
            ];
            if ($showCost) {
                $row[] = (string) $m->unit_cost;
            }

            return [...$row, $m->project?->code ?? '', strtoupper(str_replace('_', ' ', (string) $m->source_type)).' #'.$m->source_id, $m->actor?->name ?? '',
                '_link' => $linkItems && $m->item ? route('items.show', $m->item_id) : null];
        });
        $headers = ['Date', 'Store', 'SKU', 'Item', 'Type', 'Qty change', 'Store balance after'];
        if ($showCost) {
            $headers[] = 'Unit cost';
        }
        array_push($headers, 'Project', 'Source', 'By');
        $note = $total > $limit
            ? 'Showing the latest '.number_format($limit).' of '.number_format($total).' movements. Narrow the period, store or item'
                .($format === 'pdf' ? ', or download Excel / CSV for up to 5,000 rows.' : ' to see older ones.')
            : null;

        return $this->respond($request, 'Stock movement ledger', $headers,
            $rows, numeric: $showCost ? [5, 6, 7] : [5, 6], filters: ['store', 'item', 'project', 'type', 'dates'], money: $showCost ? [7] : [], note: $note, titleCol: 3);
    }

    public function pending(Request $request)
    {
        Gate::authorize('view-reports');
        $rows = MaterialRequest::visibleTo($request->user())->with('project', 'requester', 'projectManager')
            ->whereIn('status', [RequestStatus::Submitted->value, RequestStatus::PmApproved->value, RequestStatus::OverallApproved->value, RequestStatus::PartiallyIssued->value])
            ->oldest('submitted_at')->get()
            ->map(fn ($r) => [
                $r->request_no, 'v'.$r->version, $r->project->code, $r->requester->name, $r->status->label(),
                $r->status === RequestStatus::Submitted ? ($r->projectManager?->name ?? '-') : ($r->status === RequestStatus::PmApproved ? 'Overall Manager' : 'Storekeeper'),
                $r->submitted_at?->format('Y-m-d H:i') ?? '', $r->submitted_at ? (string) $r->submitted_at->diffInDays(now(), true) : '',
                '_link' => route('requests.show', $r),
            ]);

        return $this->respond($request, 'Pending approvals & issues', ['Request', 'Ver.', 'Project', 'Requester', 'Status', 'Waiting on', 'Submitted', 'Days waiting'], $rows, numeric: [7]);
    }

    public function issued(Request $request)
    {
        Gate::authorize('view-finance-reports');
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
            ->get()->keyBy(fn ($r) => $r->code.'|'.$r->sku);
        $rows = $q->get()->map(function ($r) use ($returned) {
            $ret = $returned->get($r->code.'|'.$r->sku);
            $rq = bcadd((string) ($ret->qty ?? 0), '0', 3);
            $rv = bcadd((string) ($ret->value ?? 0), '0', 2);
            $v = bcadd((string) $r->value, '0', 2);

            return [$r->code, $r->project_name, $r->sku, $r->item_name, bcadd((string) $r->qty, '0', 3), $v, $rq, $rv, bcsub($v, $rv, 2)];
        });

        $chart = RankedChart::make('issued_by_project', 'Net material cost by project', 'Issued less returned, highest first', $this->sumBy($rows, 0, 8, sub: 1), 'money');

        return $this->respond($request, 'Materials issued by project', ['Project', 'Project name', 'SKU', 'Item', 'Qty issued', 'Issued value', 'Qty returned', 'Returned value', 'Net cost ('.currency().')'],
            $rows, numeric: [4, 5, 6, 7, 8], totals: [5, 7, 8], filters: ['project', 'dates'], money: [5, 7, 8], titleCol: 3, chart: $chart,
            note: 'Returns are credited at the cost on the original voucher. Returns dated outside the filter period are not shown.');
    }

    public function expenses(Request $request)
    {
        Gate::authorize('view-finance-reports');
        $q = Expense::query()
            ->join('projects', 'projects.id', '=', 'expenses.project_id')
            ->join('expense_categories', 'expense_categories.id', '=', 'expenses.category_id')
            ->tap(fn ($q) => $this->scopeProjects($q, $request, 'expenses.project_id'))
            ->tap(fn ($q) => $this->dateRange($q, $request, 'expenses.incurred_on'))
            ->groupBy('projects.code', 'projects.name', 'expense_categories.name')
            ->orderBy('projects.code')->orderBy('expense_categories.name')
            ->selectRaw('projects.code, projects.name as project_name, expense_categories.name as category, COUNT(*) as n, SUM(expenses.amount) as total');
        $rows = $q->get()->map(fn ($r) => [$r->code, $r->project_name, $r->category, (string) $r->n, bcadd((string) $r->total, '0', 2)]);

        $chart = RankedChart::make('expenses_by_category', 'Cash expenses by category', 'All projects in this report, highest first', $this->sumBy($rows, 2, 4), 'money');

        return $this->respond($request, 'Cash expenses by project', ['Project', 'Project name', 'Category', 'Entries', 'Amount ('.currency().')'],
            $rows, numeric: [3, 4], totals: [4], filters: ['project', 'dates'], money: [4], titleCol: 2, chart: $chart);
    }

    public function projectCost(Request $request, ProjectCostReport $report)
    {
        Gate::authorize($report::GATE);

        return $this->render($request, $report->run($request));
    }

    /** Budget vs committed vs actual by cost code, one block of rows per project. */
    public function costCodes(Request $request, ProjectCostService $costs)
    {
        Gate::authorize('view-finance-reports');
        $projects = Project::query()->tap(fn ($q) => $this->scopeProjects($q, $request, 'projects.id'))->orderBy('code')->get();
        $rows = $projects->flatMap(fn ($p) => $costs->byCostCode($p)->map(fn ($r) => [
            $p->code, $r->label, $r->budget, $r->materials, $r->expenses, $r->actual, $r->committed, $r->variance,
            $r->pct === null ? '' : $r->pct.'%', strtoupper($r->flag === 'ok' ? '' : $r->flag),
        ]))->values();
        $items = [];
        foreach ($rows as $r) {
            if ($r[8] !== '') {
                $items[] = ['label' => $r[0], 'sub' => $r[1], 'value' => rtrim($r[8], '%'), 'flag' => ['OVER' => 'bad', 'WARN' => 'warn'][$r[9]] ?? '',
                    'tip' => [['Budget', ugx($r[2])], ['Actual', ugx($r[5])], ['Committed', ugx($r[6])]]];
            }
        }
        $chart = RankedChart::make('cost_code_used', 'Budget used per cost code', 'Actual + committed as a share of the cost code\'s budget, highest first',
            $items, 'percent', ref: 100, refLabel: 'Budget (100%)', flagText: ['bad' => 'Over budget', 'warn' => 'Near budget']);

        return $this->respond($request, 'Budget vs committed vs actual by cost code', ['Project', 'Cost code', 'Budget', 'Materials', 'Expenses', 'Actual', 'Committed', 'Variance', 'Used', 'Flag'],
            $rows, numeric: [2, 3, 4, 5, 6, 7], totals: [2, 3, 4, 5, 6, 7], filters: ['project'], money: [2, 3, 4, 5, 6, 7], titleCol: 1, chart: $chart,
            note: 'Variance = budget - (actual + committed). Materials are allocated through the BOQ line chosen on the material request; issues without a BOQ line appear as Unallocated.');
    }

    public function boqConsumption(Request $request, ProjectCostService $costs)
    {
        Gate::authorize('view-finance-reports');
        $projects = Project::query()->tap(fn ($q) => $this->scopeProjects($q, $request, 'projects.id'))->orderBy('code')->get();
        $rows = $projects->flatMap(fn ($p) => $costs->boqConsumption($p)->map(fn ($r) => [
            $p->code, $r->boq->ref, $r->boq->description, $r->boq->costCode->code, (string) $r->boq->qty, $r->boq->unit,
            (string) $r->boq->amount, $r->consumed_value, $r->pct === null ? '' : $r->pct.'%',
        ]))->values();
        $chart = RankedChart::make('boq_used', 'Most used BOQ lines', 'Materials used as a share of each line\'s BOQ amount, highest first',
            $rows->filter(fn ($r) => $r[8] !== '')->map(fn ($r) => [
                'label' => $r[0].' '.$r[1], 'sub' => $r[2], 'value' => rtrim($r[8], '%'),
                'flag' => (float) rtrim($r[8], '%') > 100 ? 'bad' : ((float) rtrim($r[8], '%') >= ProjectCostService::WARN_PCT ? 'warn' : ''),
                'tip' => [['BOQ amount', ugx($r[6])], ['Materials used', ugx($r[7])]],
            ])->values()->all(), 'percent', ref: 100, refLabel: 'BOQ amount (100%)', flagText: ['bad' => 'Over BOQ', 'warn' => 'Near BOQ']);

        return $this->respond($request, 'Material consumption per BOQ line', ['Project', 'Ref', 'Description', 'Cost code', 'BOQ qty', 'Unit', 'BOQ amount', 'Materials used (net)', 'Used'],
            $rows, numeric: [4, 6, 7], totals: [6, 7], filters: ['project'], money: [6, 7], titleCol: 2, chart: $chart);
    }

    /** Open commitments: approved POs not fully received, and approved claims not yet paid. */
    public function commitments(Request $request)
    {
        Gate::authorize('view-finance-reports');
        $pos = PurchaseOrder::with('project', 'supplier', 'costCode', 'lines')->whereIn('status', PurchaseOrder::RECEIVABLE)->whereNotNull('project_id')
            ->tap(fn ($q) => $this->scopeProjects($q, $request, 'project_id'))->orderBy('id')->get()
            ->map(fn ($po) => [$po->project->code, 'Purchase order', $po->po_no, $po->supplier->name, $po->costCode?->code ?? '', $po->order_date->format('Y-m-d'), $po->openValue(),
                '_link' => Gate::allows('view-po', $po) ? route('pos.show', $po) : null]);
        $claims = ExpenseClaim::with('project', 'claimant', 'costCode')->where('status', 'approved')
            ->tap(fn ($q) => $this->scopeProjects($q, $request, 'project_id'))->orderBy('id')->get()
            ->map(fn ($c) => [$c->project->code, 'Approved claim', $c->claim_no, $c->claimant->name, $c->costCode?->code ?? '', $c->incurred_on->format('Y-m-d'), (string) $c->amount,
                '_link' => Gate::allows('view-claim', $c) ? route('claims.show', $c) : null]);
        $rows = $pos->concat($claims)->sortBy(fn ($r) => $r[0])->values();
        $chart = RankedChart::make('commitments_by_project', 'Open commitments by project', 'Open purchase orders and approved claims not yet paid, highest first', $this->sumBy($rows, 0, 6), 'money');

        return $this->respond($request, 'Open commitments', ['Project', 'Type', 'Document', 'Supplier / claimant', 'Cost code', 'Date', 'Open value ('.currency().')'],
            $rows, numeric: [6], totals: [6], filters: ['project'], money: [6], titleCol: 2, chart: $chart);
    }

    // ---------------------------------------------------------------- insights

    public function wastage(Request $request, InsightsService $insights)
    {
        Gate::authorize('view-finance-reports');
        $ids = Project::query()->tap(fn ($q) => $this->scopeProjects($q, $request, 'projects.id'))->pluck('id')->all();
        $linkItems = Gate::allows('view-stock');
        $rows = $insights->wastage($ids)->map(fn ($r) => [
            $r->project->code, $r->item->sku, $r->item->name, $r->item->unit->abbreviation, $r->boq_qty ?? '', $r->issued, $r->returned, $r->net,
            $r->variance ?? '', $r->pct === null ? '' : $r->pct.'%', $r->net_value, $r->flag,
            '_link' => $linkItems ? route('items.show', $r->item) : null,
        ])->values();
        $chart = RankedChart::make('wastage_used', 'Most used against the BOQ', 'Net use as a share of the BOQ quantity, highest first (items in the BOQ only)',
            $rows->filter(fn ($r) => $r[9] !== '')->map(fn ($r) => [
                'label' => $r[0], 'sub' => $r[2], 'value' => rtrim($r[9], '%'), 'flag' => ['OVER' => 'bad', 'NEAR' => 'warn'][$r[11]] ?? '',
                'tip' => [['BOQ qty', qty($r[4]).' '.$r[3]], ['Net used', qty($r[7]).' '.$r[3]]],
            ])->values()->all(), 'percent', ref: 100, refLabel: 'BOQ quantity (100%)', flagText: ['bad' => 'Over', 'warn' => 'Near']);

        return $this->respond($request, 'Wastage: issued vs BOQ', ['Project', 'SKU', 'Item', 'Unit', 'BOQ qty', 'Issued', 'Returned', 'Net used', 'Over / (under) BOQ', 'Used', 'Net value ('.currency().')', 'Flag'],
            $rows, numeric: [4, 5, 6, 7, 8, 10], totals: [10], filters: ['project'], money: [10], titleCol: 2, chart: $chart,
            note: 'OVER: net use more than '.InsightsService::WASTAGE_TOLERANCE_PCT.'% above the BOQ. NEAR: 90% of the BOQ used. NOT IN BOQ: issued to the project but no BOQ line names the item. '
                .'Compare against progress on site: 80% used on a job 40% done is a warning even without a flag. BOQ lines count when they are linked to a stock item; a BOQ unit that matches one of the item\'s units (e.g. t for steel) is converted.');
    }

    public function shrinkage(Request $request, InsightsService $insights)
    {
        Gate::authorize('view-stock-ledger');
        [$from, $to] = ListPage::rangeFor($request);
        $showValue = Gate::allows('view-stock-value');
        $linkItems = Gate::allows('view-stock');
        $rows = $insights->shrinkage($request->filled('store_id') ? $request->integer('store_id') : null, $from, $to)->map(fn ($r) => array_merge([
            $r->store->code, $r->item->sku, $r->item->name, $r->item->unit->abbreviation, $r->count_loss, $r->count_gain, $r->write_off, $r->added, $r->net, $r->events,
        ], $showValue ? [$r->net_value] : [], [$r->flag], ['_link' => $linkItems ? route('items.show', $r->item) : null]))->values();
        // Value is the only measure that adds up across items; without it there is no chart.
        $chart = $showValue ? RankedChart::make('losses', 'Biggest losses', 'Net value lost per store and item, largest first',
            $rows->filter(fn ($r) => (float) $r[10] < 0)->map(fn ($r) => [
                'label' => $r[0], 'sub' => $r[2], 'value' => ltrim((string) $r[10], '-'), 'tip' => [['Net quantity', qty($r[8]).' '.$r[3]], ['Events', (string) $r[9]]],
            ])->values()->all(), 'money') : null;
        $headers = ['Store', 'SKU', 'Item', 'Unit', 'Count losses', 'Count gains', 'Written off', 'Added by hand', 'Net', 'Events'];
        if ($showValue) {
            $headers[] = 'Net value ('.currency().')';
        }
        $headers[] = 'Flag';

        return $this->respond($request, 'Stock losses', $headers, $rows, numeric: $showValue ? [4, 5, 6, 7, 8, 9, 10] : [4, 5, 6, 7, 8, 9], totals: $showValue ? [10] : [],
            filters: ['store', 'dates'], money: $showValue ? [10] : [], titleCol: 2, chart: $chart,
            note: 'Count losses and gains come from approved stock counts; written off and added by hand are manual adjustments. Value at today\'s average cost. Repeated losses on the same item or store deserve a closer look.');
    }

    public function suppliers(Request $request, InsightsService $insights)
    {
        Gate::authorize('view-finance-reports');
        [$from, $to] = ListPage::rangeFor($request);
        $linkSuppliers = Gate::allows('view-suppliers');
        $rows = $insights->supplierScorecard($from, $to)->map(fn ($r) => [
            $r->supplier->code, $r->supplier->name, $r->orders, $r->value, $r->on_time_pct === null ? '' : $r->on_time_pct.'%',
            $r->avg_days_late ?? '', $r->fill_pct === null ? '' : $r->fill_pct.'%', $r->short_closed, $r->price_variance, $r->rating,
            '_link' => $linkSuppliers ? route('suppliers.show', $r->supplier) : null,
        ])->values();
        // Lowest first: the suppliers that let sites down matter most. Suppliers with nothing due yet have no figure.
        $chart = RankedChart::make('on_time', 'On-time delivery', 'Share of due orders delivered in full on time, lowest first',
            $rows->filter(fn ($r) => $r[4] !== '')->map(fn ($r) => [
                'label' => $r[0], 'sub' => $r[1], 'value' => rtrim($r[4], '%'), 'flag' => ['POOR' => 'bad', 'FAIR' => 'warn'][$r[9]] ?? '',
                'tip' => [['Fill rate', $r[6] === '' ? '-' : $r[6]], ['Orders', (string) $r[2]]],
            ])->values()->all(), 'percent', ascending: true, flagText: ['bad' => 'Poor', 'warn' => 'Fair']);

        return $this->respond($request, 'Supplier scorecard', ['Code', 'Supplier', 'Orders', 'Ordered ('.currency().')', 'On time', 'Avg days late', 'Fill rate', 'Closed short', 'Invoiced above PO price ('.currency().')', 'Rating'],
            $rows, numeric: [2, 3, 5, 7, 8], totals: [3, 8], filters: ['dates'], money: [3, 8], titleCol: 1, chart: $chart,
            note: 'Orders placed in the period. On time: delivered in full by the expected date (orders with an expected date that are due). Fill rate: quantity received against quantity ordered on due orders. '
                .'Rating averages on-time and fill rate: GOOD 90%+, FAIR 75%+, POOR below. NEW: nothing due yet.');
    }

    public function reorder(Request $request, InsightsService $insights)
    {
        Gate::authorize('view-reports');
        $linkItems = Gate::allows('view-stock');
        $rows = $insights->reorder($request->filled('store_id') ? $request->integer('store_id') : null)->map(fn ($r) => [
            $r->item->sku, $r->item->name, $r->item->unit->abbreviation, $r->on_hand, $r->used, $r->daily, $r->cover_days ?? '', $r->on_order, $r->lead_days, $r->min, $r->suggest, $r->flag,
            '_link' => $linkItems ? route('items.show', $r->item) : null,
        ]);

        return $this->respond($request, 'Reorder suggestions', ['SKU', 'Item', 'Unit', 'On hand', 'Used ('.InsightsService::USAGE_DAYS.' days)', 'Per day', 'Days left', 'On order', 'Lead time (days)', 'Min level', 'Suggested order', 'Flag'],
            $rows, numeric: [3, 4, 5, 6, 7, 8, 9, 10], filters: ['store'], titleCol: 1,
            note: 'Use is issues less returns over the last '.InsightsService::USAGE_DAYS.' days. Lead time is the average from order to delivery on past purchase orders ('.InsightsService::DEFAULT_LEAD_DAYS.' days when unknown). '
                .'The suggestion covers the lead time plus '.InsightsService::COVER_DAYS.' days above the minimum level, less stock on hand and on order. ORDER NOW: stock and open orders run out before a new delivery could arrive.');
    }

    // ---------------------------------------------------------------- helpers

    /**
     * Ranked-chart items: column $value summed per distinct column $key (e.g. net cost per project).
     *
     * @return list<array{label: string, sub: string, value: string}>
     */
    private function sumBy($rows, int $key, int $value, ?int $sub = null): array
    {
        return collect($rows)->groupBy(fn ($r) => $r[$key])->map(fn ($g, $label) => [
            'label' => (string) $label, 'sub' => $sub === null ? '' : (string) $g->first()[$sub],
            'value' => $g->reduce(fn ($s, $r) => bcadd($s, (string) ($r[$value] ?: '0'), 2), '0'),
        ])->values()->all();
    }

    private function scopeProjects(Builder $q, Request $request, string $column): void
    {
        $user = $request->user();
        if ($user->role === Role::ProjectManager) {
            $q->whereIn($column, Project::where('manager_id', $user->id)->select('id'));
        }
        if ($request->filled('project_id')) {
            $q->where($column, $request->integer('project_id'));
        }
    }

    /** Period preset (this month, last quarter ...) or custom from/to, shared with the list pages. */
    private function dateRange(Builder $q, Request $request, string $column): void
    {
        [$from, $to] = ListPage::rangeFor($request);
        if ($from) {
            $q->whereDate($column, '>=', $from->toDateString());
        }
        if ($to) {
            $q->whereDate($column, '<=', $to->toDateString());
        }
    }

    /** @param  array{web: array{view: string, data: array<string, mixed>}, app: array<string, mixed>}|null  $chart  from RankedChart::make() */
    private function respond(Request $request, string $title, array $headers, $rows, array $numeric = [], array $totals = [], array $filters = [], ?string $note = null, array $money = [],
        int $titleCol = 0, ?array $chart = null)
    {
        return $this->render($request, new ReportResult($title, $headers, $rows, numeric: $numeric, totals: $totals, filters: $filters, note: $note, money: $money,
            titleCol: $titleCol, chart: $chart['app'] ?? null, webChart: $chart['web'] ?? null));
    }

    /** The page or an export (?format=csv|xlsx|pdf) of a report run. */
    private function render(Request $request, ReportResult $r)
    {
        $format = $request->query('format');
        if (in_array($format, ReportExport::FORMATS, true)) {
            return ReportExport::make($request, $r, $format);
        }

        $user = $request->user();
        $route = $request->route()?->getName();
        $meta = self::CATALOG[$route] ?? null;

        return view('reports.table', [
            'title' => $r->title, 'headers' => $r->headers, 'rows' => $r->rows, 'numeric' => $r->numeric, 'money' => $r->money, 'sum' => $r->sum,
            'filters' => $r->filters, 'note' => $r->note,
            // Presentation only, derived from the rows above.
            'description' => $meta[1] ?? null, 'icon' => $meta[2] ?? 'fa-table',
            'badgeCols' => $r->badge, 'percentCols' => $r->percent,
            'kpis' => $r->kpis !== null ? $r->webKpis() : $this->kpis($route, $r->headers, $r->rows, $r->sum),
            'webChart' => $r->webChart, 'links' => $r->links, 'titleCol' => $r->titleCol,
            'projects' => in_array('project', $r->filters) ? Project::visibleTo($user)
                ->when($user->role === Role::ProjectManager, fn ($q) => $q->where('manager_id', $user->id))->orderBy('code')->get() : collect(),
            'items' => in_array('item', $r->filters) ? InventoryItem::orderBy('name')->get(['id', 'name']) : collect(),
            'stores' => in_array('store', $r->filters) ? Store::orderBy('id')->get() : collect(),
        ]);
    }

    /**
     * Headline figures for the strip above a report table, computed only from the rows already fetched
     * (so they always agree with the table and the exports). Each card: [label, value, icon, tone].
     */
    private function kpis(?string $route, array $headers, $rows, array $sum): array
    {
        $n = $rows->count();
        $col = fn (int $i) => $rows->pluck($i);
        $total = fn (int $i) => $sum[$i] ?? $col($i)->reduce(fn ($c, $v) => bcadd($c, is_numeric($v) ? (string) $v : '0', 2), '0');
        $count = fn (int $i, string ...$values) => $col($i)->filter(fn ($v) => in_array($v, $values, true))->count();
        $cur = currency();

        switch ($route) {
            case 'reports.stock':
                $low = $count(6, 'LOW');

                return array_values(array_filter([
                    ['Items', number_format($n), 'fa-boxes-stacked', 'navy'],
                    ['Below minimum level', number_format($low), 'fa-triangle-exclamation', $low ? 'bad' : ''],
                    count($headers) > 8 ? ['Stock value ('.$cur.')', ugx($total(8)), 'fa-coins', 'gold'] : null,
                ]));
            case 'reports.movements':
                return [
                    ['Movements', number_format($n), 'fa-right-left', 'navy'],
                    ['Items moved', number_format($col(2)->unique()->count()), 'fa-cubes', ''],
                    ['Stores', number_format($col(1)->unique()->count()), 'fa-warehouse', 'gold'],
                ];
            case 'reports.pending':
                $days = $col(7)->filter(fn ($v) => $v !== '')->map(fn ($v) => (float) $v);
                $late = $days->filter(fn ($d) => $d > 7)->count();

                return [
                    ['Open requests', number_format($n), 'fa-inbox', 'navy'],
                    ['Average wait (days)', $days->count() ? number_format($days->avg(), 1) : '-', 'fa-hourglass-half', 'gold'],
                    ['Longest wait (days)', $days->count() ? number_format($days->max()) : '-', 'fa-clock', ''],
                    ['Waiting over 7 days', number_format($late), 'fa-triangle-exclamation', $late ? 'bad' : ''],
                ];
            case 'reports.issued':
                return [
                    ['Projects', number_format($col(0)->unique()->count()), 'fa-helmet-safety', 'navy'],
                    ['Issued value ('.$cur.')', ugx($total(5)), 'fa-truck-ramp-box', ''],
                    ['Returned value ('.$cur.')', ugx($total(7)), 'fa-rotate-left', 'gold'],
                    ['Net cost ('.$cur.')', ugx($total(8)), 'fa-coins', 'navy'],
                ];
            case 'reports.expenses':
                return [
                    ['Projects', number_format($col(0)->unique()->count()), 'fa-helmet-safety', 'navy'],
                    ['Expense entries', number_format($col(3)->sum(fn ($v) => (int) $v)), 'fa-receipt', ''],
                    ['Total amount ('.$cur.')', ugx($total(4)), 'fa-money-bill-wave', 'gold'],
                ];
            case 'reports.cost-codes':
                return [
                    ['Budget ('.$cur.')', ugx($total(2)), 'fa-wallet', 'navy'],
                    ['Actual ('.$cur.')', ugx($total(5)), 'fa-coins', ''],
                    ['Committed ('.$cur.')', ugx($total(6)), 'fa-file-signature', 'gold'],
                    ['Variance ('.$cur.')', ugx($total(7)), 'fa-scale-balanced', bccomp($total(7), '0', 2) < 0 ? 'bad' : 'navy'],
                ];
            case 'reports.boq':
                $amount = $total(6);

                return [
                    ['BOQ lines', number_format($n), 'fa-list-check', 'navy'],
                    ['BOQ amount ('.$cur.')', ugx($amount), 'fa-wallet', ''],
                    ['Materials used ('.$cur.')', ugx($total(7)), 'fa-cubes', 'gold'],
                    ['Overall used', bccomp($amount, '0', 2) > 0 ? number_format((float) bcdiv(bcmul($total(7), '100', 2), $amount, 2), 1).'%' : '-', 'fa-percent', ''],
                ];
            case 'reports.commitments':
                $sumOf = fn ($c) => $c->reduce(fn ($t, $r) => bcadd($t, (string) ($r[6] ?: '0'), 2), '0');

                return [
                    ['Open documents', number_format($n), 'fa-file-lines', 'navy'],
                    ['Open POs ('.$cur.')', ugx($sumOf($rows->where(1, 'Purchase order'))), 'fa-cart-shopping', ''],
                    ['Approved claims ('.$cur.')', ugx($sumOf($rows->where(1, 'Approved claim'))), 'fa-receipt', 'gold'],
                    ['Total committed ('.$cur.')', ugx($total(6)), 'fa-file-signature', 'navy'],
                ];
        }

        return [['Rows', number_format($n), 'fa-table', 'navy']];
    }
}
