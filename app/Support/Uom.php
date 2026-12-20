<?php

namespace App\Support;

use App\Exceptions\WorkflowException;
use App\Models\InventoryItem;
use App\Models\ItemUnitConversion;

/**
 * Units of measure on document lines. A line may carry unit_id: one of the item's conversion units. The quantity is
 * turned into base units (qty × factor) and a price per that unit into a price per base unit (price ÷ factor), so
 * stock, average cost and the ledger never change shape. What was typed is kept as entered_unit_id / entered_qty.
 */
final class Uom
{
    /**
     * @param  array<int, array<string, mixed>>  $lines  form lines with item_id, $qtyKey, optional $priceKey and unit_id
     * @return array<int, array<string, mixed>> the same lines in base units, unit_id removed
     */
    public static function toBase(array $lines, string $qtyKey, ?string $priceKey = null): array
    {
        $wanted = collect($lines)->filter(fn ($l) => ! empty($l['unit_id']) && ! empty($l['item_id']));
        $baseUnits = $wanted->isEmpty() ? collect() : InventoryItem::whereIn('id', $wanted->pluck('item_id'))->pluck('unit_id', 'id');
        $factors = $wanted->isEmpty() ? collect() : ItemUnitConversion::whereIn('item_id', $wanted->pluck('item_id'))->get()
            ->keyBy(fn ($c) => $c->item_id.':'.$c->unit_id);

        foreach ($lines as $i => $l) {
            $unitId = empty($l['unit_id']) ? null : (int) $l['unit_id'];
            unset($lines[$i]['unit_id']);
            if ($unitId === null || empty($l['item_id']) || (int) ($baseUnits[(int) $l['item_id']] ?? 0) === $unitId) {
                continue; // base unit: nothing to convert
            }
            $conv = $factors->get((int) $l['item_id'].':'.$unitId)
                ?? throw new WorkflowException('That unit is not set up for one of the items. Add it on the item first (Catalog > item > Units).');
            $factor = (string) $conv->factor;
            if (! isset($l[$qtyKey]) || $l[$qtyKey] === '') {
                continue;
            }
            $entered = Decimal::of($l[$qtyKey], 3);
            $lines[$i][$qtyKey] = bcmul($entered, $factor, 3);
            $lines[$i]['entered_unit_id'] = $unitId;
            $lines[$i]['entered_qty'] = $entered;
            if ($priceKey && isset($l[$priceKey]) && $l[$priceKey] !== '') {
                $lines[$i][$priceKey] = bcdiv(Decimal::of($l[$priceKey], 4), $factor, 4);
            }
        }

        return $lines;
    }

    /** Only the entered-unit keys of a converted line, for passing through a service to the line row. */
    public static function entered(array $line): array
    {
        return array_intersect_key($line, ['entered_unit_id' => true, 'entered_qty' => true]);
    }
}
