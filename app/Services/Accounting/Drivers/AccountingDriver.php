<?php

namespace App\Services\Accounting\Drivers;

use App\Models\Expense;
use App\Models\PurchaseInvoice;
use App\Models\SupplierPayment;

/** One accounting package. Each push returns the id the package gave the document, or throws AccountingException. */
interface AccountingDriver
{
    /** Checks the connection; returns the company name in the package. */
    public function test(): string;

    /** Accounts / ledgers to map, as [id => label]. */
    public function accounts(): array;

    public function pushBill(PurchaseInvoice $invoice): string;

    /** $billExternalId: the package's id for the invoice being paid. */
    public function pushPayment(SupplierPayment $payment, string $billExternalId): string;

    public function pushExpense(Expense $expense): string;
}
