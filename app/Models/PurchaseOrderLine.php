<?php

namespace App\Models;

use App\Models\Concerns\HasEnteredUnit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $purchase_order_id
 * @property int $item_id
 * @property string $qty
 * @property string $unit_price
 * @property string $received_qty
 * @property string $invoiced_qty
 */
class PurchaseOrderLine extends Model
{
    use HasEnteredUnit;

    protected $fillable = ['purchase_order_id', 'item_id', 'qty', 'unit_price', 'line_total', 'entered_unit_id', 'entered_qty'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:3', 'unit_price' => 'decimal:4', 'line_total' => 'decimal:2', 'received_qty' => 'decimal:3', 'invoiced_qty' => 'decimal:3'];
    }

    /** @return BelongsTo<PurchaseOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    /** @return BelongsTo<InventoryItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class);
    }

    public function outstanding(): string
    {
        return bcsub((string) $this->qty, (string) $this->received_qty, 3);
    }
}
