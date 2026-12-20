<?php

namespace App\Models;

use App\Models\Concerns\Immutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $item_id
 * @property int $store_id
 * @property int|null $stock_count_id
 * @property string $qty_delta
 * @property string $reason
 */
class StockAdjustment extends Model
{
    use Immutable;

    protected $fillable = ['adjustment_no', 'item_id', 'store_id', 'stock_count_id', 'qty_delta', 'reason', 'actor_id'];

    protected function casts(): array
    {
        return ['qty_delta' => 'decimal:3'];
    }

    /** @return BelongsTo<InventoryItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** @return BelongsTo<Store, $this> */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
