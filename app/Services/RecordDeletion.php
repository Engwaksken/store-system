<?php

namespace App\Services;

use App\Exceptions\WorkflowException;
use App\Models\AccountingSync;
use App\Models\ActivityLog;
use App\Models\DocumentPhoto;
use App\Models\Equipment;
use App\Models\Expense;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Owner/Admin deletion of records that nothing depends on (the select-and-delete bars on the lists).
 *
 * Never deleted, by design: posted stock documents (vouchers, receipts, returns, transfers, adjustments), approvals,
 * supplier payments and the activity log, which are append-only (corrections are new documents). Each method below
 * refuses, with the reason, a record that is still needed; the database's restrict keys refuse anything missed.
 * Links the database cannot guard are checked here: photos, accounting sync and the audit trail.
 */
class RecordDeletion
{
    public function expense(User $user, Expense $expense): void
    {
        $this->authorize($user);
        if ($expense->expense_claim_id) {
            throw new WorkflowException('created by paying an expense claim; it stays with the claim');
        }
        $this->guardShared($expense);
        $this->delete($expense, 'Expense #'.$expense->id.' ('.$expense->description.')');
    }

    public function invoice(User $user, PurchaseInvoice $invoice): void
    {
        $this->authorize($user);
        if (bccomp((string) $invoice->amount_paid, '0', 2) !== 0 || $invoice->payments()->exists()) {
            throw new WorkflowException('has payments recorded');
        }
        $this->guardShared($invoice);
        DB::transaction(function () use ($invoice) {
            // Put back the invoiced quantities this invoice added to its purchase order lines.
            foreach ($invoice->lines()->get() as $line) {
                $poLine = PurchaseOrderLine::whereKey($line->purchase_order_line_id)->lockForUpdate()->first();
                if ($poLine) {
                    $poLine->forceFill(['invoiced_qty' => bcsub((string) $poLine->invoiced_qty, (string) $line->qty, 3)])->save();
                }
            }
            // Its lines are append-only models: they go with the invoice through the cascading key.
            $this->delete($invoice, 'Supplier invoice '.$invoice->pi_no.' ('.$invoice->supplier_invoice_no.')');
        });
    }

    public function purchaseOrder(User $user, PurchaseOrder $po): void
    {
        $this->authorize($user);
        if (! in_array($po->status, ['rejected', 'cancelled'], true)) {
            throw new WorkflowException('only rejected or cancelled orders can be deleted; cancel it first');
        }
        if ($po->receipts()->exists() || $po->invoices()->exists()) {
            throw new WorkflowException('has goods received or invoices');
        }
        $this->guardShared($po);
        $this->delete($po, 'Purchase order '.$po->po_no);
    }

    public function equipment(User $user, Equipment $e): void
    {
        $this->authorize($user);
        if ($e->movements()->exists()) {
            throw new WorkflowException('has check-out / repair history; retire it instead');
        }
        $this->guardShared($e);
        $this->delete($e, 'Equipment '.$e->asset_no);
    }

    public function user(User $user, User $target): void
    {
        $this->authorize($user);
        if ($target->id === $user->id) {
            throw new WorkflowException('you cannot delete your own account');
        }
        if ($target->isAdmin() && $target->is_active && User::where('is_active', true)->get()->filter->isAdmin()->count() <= 1) {
            throw new WorkflowException('the last active Owner/Admin cannot be deleted');
        }
        // Their name is part of the tamper-evident activity log; removing it would break the chain.
        if (ActivityLog::where('user_id', $target->id)->exists()) {
            throw new WorkflowException('has activity in the audit log; deactivate the account instead');
        }
        $this->delete($target, 'User '.$target->name.' ('.$target->email.')', function () use ($target) {
            $target->tokens()->delete();
            $target->notifications()->delete();
        });
    }

    private function authorize(User $user): void
    {
        if (! Gate::forUser($user)->allows('delete-records')) {
            throw new AuthorizationException('only the Owner/Admin can delete records');
        }
    }

    /** Links the database does not guard: photos and accounting. */
    private function guardShared(Model $record): void
    {
        if (DocumentPhoto::where('attachable_type', $record->getMorphClass())->where('attachable_id', $record->getKey())->exists()) {
            throw new WorkflowException('has photos attached');
        }
        if (AccountingSync::where('syncable_type', $record->getMorphClass())->where('syncable_id', $record->getKey())->where('status', 'synced')->exists()) {
            throw new WorkflowException('already sent to the accounting package');
        }
    }

    private function delete(Model $record, string $label, ?\Closure $before = null): void
    {
        try {
            DB::transaction(function () use ($record, $before) {
                $before && $before();
                // A failed (never sent) accounting attempt goes with it.
                AccountingSync::where('syncable_type', $record->getMorphClass())->where('syncable_id', $record->getKey())->delete();
                $record->delete();
            });
        } catch (QueryException) {
            throw new WorkflowException('in use on other documents');
        }
        ActivityLog::record('record.deleted', $label.' deleted');
    }
}
