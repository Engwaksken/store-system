<?php

namespace App\Models;

use App\Support\Decimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $sku
 * @property string|null $barcode
 * @property string $name
 * @property int $category_id
 * @property int $unit_id
 * @property string $min_level
 * @property string $avg_cost
 * @property bool $is_active
 */
class InventoryItem extends Model
{
    protected $fillable = ['sku', 'barcode', 'name', 'category_id', 'unit_id', 'min_level', 'is_active'];

    protected function casts(): array
    {
        return ['min_level' => 'decimal:3', 'avg_cost' => 'decimal:4', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<InventoryCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(InventoryCategory::class, 'category_id');
    }

    /** @return BelongsTo<InventoryUnit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(InventoryUnit::class, 'unit_id');
    }

    /** What our labels encode: the product barcode, else the SKU. */
    public function labelCode(): string
    {
        return $this->barcode ?: $this->sku;
    }

    /**
     * Items matching a scanned code: the product barcode or the SKU (any letter case).
     *
     * @param  Builder<InventoryItem>  $query
     */
    public function scopeByCode($query, string $code): void
    {
        $code = trim($code);
        $query->where(fn ($q) => $q->where('barcode', $code)->orWhereRaw('lower(sku) = ?', [mb_strtolower($code)]));
    }

    /** Other units the item is bought or requested in, with how many base units each holds. */
    /** @return HasMany<ItemUnitConversion, $this> */
    public function conversions(): HasMany
    {
        return $this->hasMany(ItemUnitConversion::class, 'item_id');
    }

    /**
     * Units for a line-item form, base unit first: [{id, abbr, factor}]. JSON for the item option's data-units.
     * Load 'unit' and 'conversions.unit' first to avoid a query per item.
     */
    public function unitsJson(): string
    {
        $units = [['id' => $this->unit_id, 'abbr' => $this->unit?->abbreviation, 'factor' => '1']];
        foreach ($this->conversions as $c) {
            $units[] = ['id' => $c->unit_id, 'abbr' => $c->unit?->abbreviation, 'factor' => Decimal::trim((string) $c->factor)];
        }

        return json_encode($units, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** One row per store that has ever held the item (rows are created on first movement). */
    public function balances(): HasMany
    {
        return $this->hasMany(InventoryBalance::class, 'item_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'item_id');
    }

    /** On-hand quantity in one store, or company-wide when $storeId is null. */
    public function onHand(?int $storeId = null): string
    {
        $rows = $this->relationLoaded('balances') ? $this->balances : $this->balances()->get();
        if ($storeId !== null) {
            $rows = $rows->where('store_id', $storeId);
        }

        return $rows->reduce(fn ($c, $b) => bcadd($c, (string) $b->on_hand, 3), '0.000');
    }

    /** Minimum level applies to company-wide stock. */
    public function isLowStock(): bool
    {
        return bccomp((string) $this->min_level, '0', 3) > 0
            && bccomp($this->onHand(), (string) $this->min_level, 3) <= 0;
    }
}
