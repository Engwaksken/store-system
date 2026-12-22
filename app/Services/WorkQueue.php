<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\ExpenseClaim;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequisition;
use App\Models\StockCount;
use App\Models\StockTransfer;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * "Waiting for you": work outside material requests that this person can act on, each kind gated exactly like the
 * action itself. Shared by the web dashboard and the mobile API so both show the same counts.
 */
class WorkQueue
{
    /** @return Collection<int, array{key: string, label: string, url: string, count: int}> kinds with something waiting */
    public function for(User $user): Collection
    {
        $gate = Gate::forUser($user);
        $decides = $user->hasRole(Role::Admin, Role::OverallManager);
        $stores = $user->hasRole(Role::Admin, Role::Storekeeper);

        return collect([
            ['prs_to_approve', 'Purchase requisitions to approve', route('prs.index', ['status' => 'submitted']),
                $gate->allows('approve-any') ? PurchaseRequisition::where('status', 'submitted')->where('requested_by', '!=', $user->id)->get()->filter(fn ($p) => $gate->allows('decide-pr', $p))->count() : 0],
            ['pos_to_approve', 'Purchase orders to approve', route('pos.index', ['status' => 'pending_approval']),
                $decides ? PurchaseOrder::where('status', 'pending_approval')->get()->filter(fn ($p) => $gate->allows('decide-po', $p))->count() : 0],
            ['claims_to_approve', 'Expense claims to approve', route('claims.index', ['status' => 'submitted']),
                $user->hasRole(Role::Admin, Role::OverallManager, Role::ProjectManager) ? ExpenseClaim::with('project')->where('status', 'submitted')->get()->filter(fn ($c) => $gate->allows('decide-claim', $c))->count() : 0],
            ['site_reports_to_review', 'Site reports to review', route('site-reports.index', ['status' => 'submitted']),
                app(SiteReportService::class)->awaitingReviewBy($user)->count()],
            ['claims_to_pay', 'Claims to pay', route('claims.index', ['status' => 'approved']), $gate->allows('record-expense') ? ExpenseClaim::where('status', 'approved')->count() : 0],
            ['counts_to_approve', 'Stock counts to approve', route('counts.index', ['status' => 'submitted']),
                $decides ? StockCount::where('status', 'submitted')->where('counted_by', '!=', $user->id)->count() : 0],
            ['invoice_exceptions', 'Invoice match exceptions', route('invoices.index', ['match_status' => 'exception']),
                $decides ? PurchaseInvoice::where('match_status', 'exception')->where('recorded_by', '!=', $user->id)->count() : 0],
            ['transfers_to_receive', 'Transfers to receive', route('transfers.index', ['status' => 'in_transit']),
                $stores ? StockTransfer::where('status', 'in_transit')->where('dispatched_by', '!=', $user->id)->whereIn('to_store_id', Store::operableBy($user)->select('id'))->count() : 0],
            ['pos_to_receive', 'Purchase orders to receive', route('pos.index', ['status' => 'approved']),
                $stores ? PurchaseOrder::whereIn('status', PurchaseOrder::RECEIVABLE)->whereIn('store_id', Store::operableBy($user)->select('id'))->count() : 0],
        ])->filter(fn ($q) => $q[3] > 0)
            ->map(fn ($q) => ['key' => $q[0], 'label' => $q[1], 'url' => $q[2], 'count' => $q[3]])->values();
    }
}
