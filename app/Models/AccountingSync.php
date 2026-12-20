<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * Where a document stands in the accounting package.
 *
 * @property int $id
 * @property string $provider
 * @property string $syncable_type
 * @property int $syncable_id
 * @property string $status
 * @property string|null $external_id
 * @property int $attempts
 * @property string|null $last_error
 * @property Carbon|null $synced_at
 * @property Carbon $updated_at
 * @property-read PurchaseInvoice|SupplierPayment|Expense|null $syncable
 */
class AccountingSync extends Model
{
    public const MAX_AUTO_ATTEMPTS = 5;

    protected $fillable = ['provider', 'syncable_type', 'syncable_id', 'status', 'external_id', 'attempts', 'last_error', 'synced_at'];

    protected function casts(): array
    {
        return ['synced_at' => 'datetime', 'attempts' => 'integer'];
    }

    /** @return MorphTo<Model, $this> */
    public function syncable(): MorphTo
    {
        return $this->morphTo();
    }

    public function documentLabel(): string
    {
        $d = $this->syncable;

        return match (true) {
            $d instanceof PurchaseInvoice => 'Supplier invoice '.$d->pi_no,
            $d instanceof SupplierPayment => 'Supplier payment '.$d->payment_no,
            $d instanceof Expense => 'Expense #'.$d->id,
            default => class_basename($this->syncable_type).' #'.$this->syncable_id,
        };
    }
}
