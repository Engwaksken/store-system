<?php

namespace App\Models;

use App\Models\Concerns\Immutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Record of a payment made outside the system (no bank integration). Immutable.
 *
 * @property int $id
 * @property string $payment_no
 * @property int $purchase_invoice_id
 * @property string $amount
 * @property Carbon $paid_on
 * @property string $method
 * @property string|null $reference
 * @property-read PurchaseInvoice $invoice
 */
class SupplierPayment extends Model
{
    use Immutable;

    public const METHODS = ['bank_transfer' => 'Bank transfer', 'cheque' => 'Cheque', 'mobile_money' => 'Mobile money', 'cash' => 'Cash'];

    protected $fillable = ['payment_no', 'purchase_invoice_id', 'amount', 'paid_on', 'method', 'reference', 'recorded_by', 'idempotency_key'];

    protected function casts(): array
    {
        return ['paid_on' => 'date', 'amount' => 'decimal:2'];
    }

    /** @return BelongsTo<PurchaseInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(PurchaseInvoice::class, 'purchase_invoice_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
