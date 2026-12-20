<?php

namespace App\Services\Accounting;

use App\Models\AccountingSync;
use App\Models\ActivityLog;
use App\Models\Expense;
use App\Models\PurchaseInvoice;
use App\Models\SupplierPayment;
use App\Services\Accounting\Drivers\AccountingDriver;
use App\Services\Accounting\Drivers\QuickBooksDriver;
use App\Services\Accounting\Drivers\SageDriver;
use App\Services\Accounting\Drivers\TallyDriver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Pushes approved money documents to the connected accounting package, one way:
 *  - supplier invoices that passed the three-way match (or whose exception was approved),
 *  - supplier payments (after their invoice),
 *  - cash expenses (including paid claims).
 * Each document is recorded in accounting_syncs, so it is sent once; failures are retried a few times, then wait
 * for the admin to retry after fixing the cause.
 */
class AccountingSyncService
{
    public function driver(?string $provider = null): AccountingDriver
    {
        return match ($provider ?? AccountingSettings::provider()) {
            'quickbooks' => new QuickBooksDriver,
            'sage' => new SageDriver,
            'tally' => new TallyDriver,
            default => throw new AccountingException('Choose an accounting package first.'),
        };
    }

    /** @return array<string, Builder> type => query of documents not yet synced (or failed and still retryable) */
    private function unsynced(bool $includeExhausted = false): array
    {
        $provider = (string) AccountingSettings::provider();
        $from = AccountingSettings::syncFrom();
        $notDone = function (Builder $q, string $type) use ($provider, $includeExhausted) {
            $q->whereNotExists(function ($s) use ($provider, $type, $q, $includeExhausted) {
                $s->selectRaw('1')->from('accounting_syncs')->where('provider', $provider)->where('syncable_type', $type)
                    ->whereColumn('syncable_id', $q->getModel()->getTable().'.id')
                    ->where(fn ($w) => $includeExhausted
                        ? $w->where('status', 'synced')
                        : $w->where('status', 'synced')->orWhere('attempts', '>=', AccountingSync::MAX_AUTO_ATTEMPTS));
            });
        };

        return [
            PurchaseInvoice::class => PurchaseInvoice::query()->whereIn('match_status', ['matched', 'exception_approved'])
                ->when($from, fn ($q) => $q->whereDate('invoice_date', '>=', $from))->tap(fn ($q) => $notDone($q, PurchaseInvoice::class))->orderBy('id'),
            SupplierPayment::class => SupplierPayment::query()->when($from, fn ($q) => $q->whereDate('paid_on', '>=', $from))
                ->tap(fn ($q) => $notDone($q, SupplierPayment::class))->orderBy('id'),
            Expense::class => Expense::query()->when($from, fn ($q) => $q->whereDate('incurred_on', '>=', $from))
                ->tap(fn ($q) => $notDone($q, Expense::class))->orderBy('id'),
        ];
    }

    public function pendingCount(): int
    {
        return array_sum(array_map(fn (Builder $q) => $q->count(), $this->unsynced()));
    }

    /**
     * Pushes up to $limit pending documents (invoices first, so payments can link to them).
     *
     * @return array{synced:int, failed:int}
     */
    public function syncPending(int $limit = 50): array
    {
        $stats = ['synced' => 0, 'failed' => 0];
        if (! AccountingSettings::ready()) {
            return $stats;
        }
        // One run at a time, so two runs never push the same document.
        $lock = Cache::lock('accounting-sync', 600);
        if (! $lock->get()) {
            return $stats;
        }
        try {
            foreach ($this->unsynced() as $query) {
                foreach ($query->limit(max(0, $limit - $stats['synced'] - $stats['failed']))->get() as $doc) {
                    if (! $doc instanceof PurchaseInvoice && ! $doc instanceof SupplierPayment && ! $doc instanceof Expense) {
                        continue;
                    }
                    $row = $this->sync($doc);
                    $stats[$row->status === 'synced' ? 'synced' : 'failed']++;
                }
            }
        } finally {
            $lock->release();
        }

        return $stats;
    }

    /** Pushes one document now (also used by "Retry"). Never throws for package errors: they are recorded. */
    public function sync(PurchaseInvoice|SupplierPayment|Expense $doc): AccountingSync
    {
        $provider = (string) AccountingSettings::provider();
        $row = AccountingSync::firstOrNew(['provider' => $provider, 'syncable_type' => $doc::class, 'syncable_id' => $doc->id]);
        if ($row->exists && $row->status === 'synced') {
            return $row;
        }
        try {
            if (! AccountingSettings::ready()) {
                throw new AccountingException('The accounting connection is not complete: connect it and map the accounts.');
            }
            $driver = $this->driver($provider);
            $external = match (true) {
                $doc instanceof PurchaseInvoice => $driver->pushBill($doc),
                $doc instanceof SupplierPayment => $driver->pushPayment($doc, $this->billIdFor($doc)),
                default => $driver->pushExpense($doc),
            };
            $row->fill(['status' => 'synced', 'external_id' => $external, 'last_error' => null, 'synced_at' => now(), 'attempts' => $row->attempts + 1])->save();
        } catch (AccountingException $e) {
            $row->fill(['status' => 'failed', 'last_error' => $e->getMessage(), 'attempts' => $row->attempts + 1])->save();
        } catch (Throwable $e) {
            report($e);
            $row->fill(['status' => 'failed', 'last_error' => 'Unexpected error: '.$e->getMessage(), 'attempts' => $row->attempts + 1])->save();
        }

        return $row;
    }

    /** The package's id for the invoice a payment settles, pushing the invoice first when needed. */
    private function billIdFor(SupplierPayment $payment): string
    {
        $invoice = $payment->invoice;
        $row = $this->sync($invoice);
        if ($row->status !== 'synced' || ! $row->external_id) {
            throw new AccountingException('Its invoice '.$invoice->pi_no.' could not be sent first: '.$row->last_error);
        }

        return $row->external_id;
    }

    /** Lets failed documents be tried again automatically (after the admin fixed the cause). */
    public function resetFailures(): int
    {
        $n = AccountingSync::where('provider', (string) AccountingSettings::provider())->where('status', 'failed')->update(['attempts' => 0]);
        ActivityLog::record('accounting.retry', "Accounting sync: {$n} failed document(s) queued to try again");

        return $n;
    }
}
