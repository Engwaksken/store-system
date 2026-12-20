<?php

namespace App\Models\Concerns;

use App\Models\InventoryUnit;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A document line that may have been entered in another unit than the item's base unit (see App\Support\Uom). */
trait HasEnteredUnit
{
    /** @return BelongsTo<InventoryUnit, $this> */
    public function enteredUnit(): BelongsTo
    {
        return $this->belongsTo(InventoryUnit::class, 'entered_unit_id');
    }

    /** "2 t", or null when the line was entered in the base unit. */
    public function enteredLabel(): ?string
    {
        $qty = $this->getAttribute('entered_qty');
        if (! $this->getAttribute('entered_unit_id') || $qty === null) {
            return null;
        }
        /** @var InventoryUnit|null $unit */
        $unit = $this->enteredUnit;

        return Decimal::trim((string) $qty).' '.($unit->abbreviation ?? '');
    }
}
