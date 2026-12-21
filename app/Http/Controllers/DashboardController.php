<?php

namespace App\Http\Controllers;

use App\Enums\RequestStatus;
use App\Enums\Role;
use App\Models\InventoryItem;
use App\Models\MaterialIssue;
use App\Models\MaterialRequest;
use App\Models\Project;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseOrder;
use App\Services\DashboardCharts;
use App\Services\ProjectCostService;
use App\Services\RequestWorkflow;
use App\Services\WorkQueue;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DashboardController extends Controller
{
    public function __invoke(Request $request, ProjectCostService $costs, RequestWorkflow $wf, WorkQueue $work, DashboardCharts $charts)
    {
        $user = $request->user();

        $projects = Project::visibleTo($user)->whereIn('status', ['planned', 'active'])->orderBy('code')->get();
        $stockItems = InventoryItem::with('balances', 'unit')->where('is_active', true)->get();
        $outOfStock = $stockItems->filter(fn ($item) => bccomp($item->onHand(), '0', 3) <= 0)->values();
        $lowStock = $stockItems->filter->isLowStock()->values();

        // "My queue": work waiting for this user specifically.
        $awaitingMe = MaterialRequest::with('project', 'requester', 'approvals')
            ->whereIn('status', [RequestStatus::Submitted->value, RequestStatus::PmApproved->value])
            ->latest('submitted_at')->limit(200)->get()
            ->filter(fn ($r) => Gate::allows('pm-decide', $r) || Gate::allows('overall-decide', $r))->values();

        $readyToIssue = $user->role === Role::Storekeeper
            ? MaterialRequest::with('project')->readyToIssueBy($user)->oldest('submitted_at')->get()
            : collect();

        $myRequests = MaterialRequest::with('project')->where('requester_id', $user->id)->latest()->limit(8)->get();

        $statusCounts = MaterialRequest::visibleTo($user)->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');

        // Cross-module "waiting on me" counts, the same as in the mobile app.
        $queues = $work->for($user)->map(fn ($q) => [$q['label'], $q['url'], $q['count']]);

        $finance = null;
        if (Gate::allows('view-invoices')) {
            $openPo = DB::table('purchase_order_lines')->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_lines.purchase_order_id')
                ->whereIn('purchase_orders.status', PurchaseOrder::RECEIVABLE)
                ->selectRaw('SUM((purchase_order_lines.qty - purchase_order_lines.received_qty) * purchase_order_lines.unit_price) as v')->value('v');
            $unpaid = PurchaseInvoice::where('payment_status', '!=', 'paid')->selectRaw('SUM(total - amount_paid) as v, COUNT(*) as n')->first();
            $overdue = PurchaseInvoice::where('payment_status', '!=', 'paid')->whereDate('due_date', '<', now())->selectRaw('SUM(total - amount_paid) as v, COUNT(*) as n')->first();
            $finance = (object) ['openPo' => (string) ($openPo ?? 0), 'unpaid' => (string) ($unpaid->v ?? 0), 'unpaidCount' => (int) $unpaid->n,
                'overdue' => (string) ($overdue->v ?? 0), 'overdueCount' => (int) $overdue->n];
        }
        $storeValues = Gate::allows('view-stock-value')
            ? DB::table('inventory_balances')->join('inventory_items', 'inventory_items.id', '=', 'inventory_balances.item_id')
                ->join('stores', 'stores.id', '=', 'inventory_balances.store_id')->where('inventory_balances.on_hand', '>', 0)
                ->groupBy('stores.id', 'stores.code', 'stores.name')->orderBy('stores.id')
                ->selectRaw('stores.id, stores.code, stores.name, SUM(inventory_balances.on_hand * inventory_items.avg_cost) as value')->get()
            : collect();

        // Budget and monthly charts: the same projects and the same people as the Budget vs cost table.
        $financeProjects = Gate::allows('view-finance-reports') ? $projects->filter(fn ($p) => Gate::allows('view-project-finance', $p)) : collect();
        $costRows = $financeProjects->isNotEmpty() ? $costs->summary($financeProjects) : collect();

        return view('dashboard', [
            'budgetChart' => $costRows->isNotEmpty() ? $charts->budget($costRows) : null,
            // All projects, finished ones too: spending last spring stays in last spring's column.
            'monthlyChart' => Gate::allows('view-finance-reports')
                ? $charts->monthly(Project::visibleTo($user)->get()->filter(fn ($p) => Gate::allows('view-project-finance', $p))->pluck('id'))
                : null,
            'queues' => $queues,
            'issued' => MaterialIssue::statsFor($user),
            'finance' => $finance,
            'storeValues' => $storeValues,
            'projects' => $projects,
            'costRows' => $costRows,
            'lowStock' => $lowStock,
            'outOfStock' => $outOfStock,
            'awaitingMe' => $awaitingMe,
            'readyToIssue' => $readyToIssue,
            'myRequests' => $myRequests,
            'statusCounts' => $statusCounts,
            'recentIssues' => Gate::allows('view-stock-ledger') ? MaterialIssue::with('project', 'request')->latest('issued_at')->limit(6)->get() : collect(),
        ]);
    }
}
