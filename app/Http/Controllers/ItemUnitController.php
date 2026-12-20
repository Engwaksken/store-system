<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\InventoryItem;
use App\Models\ItemUnitConversion;
use App\Support\Decimal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Other units an item is bought or requested in. Removing or changing one never changes history: document lines keep
 * the base quantity and what was typed (entered_unit_id / entered_qty).
 */
class ItemUnitController extends Controller
{
    public function store(Request $request, InventoryItem $item)
    {
        Gate::authorize('manage-items');
        $data = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:inventory_units,id', Rule::notIn([$item->unit_id]),
                Rule::unique('item_unit_conversions')->where('item_id', $item->id)],
            'factor' => 'required|numeric|gt:0|max:9999999999',
        ], [
            'unit_id.not_in' => 'That is already the item\'s base unit.',
            'unit_id.unique' => 'That unit is already set up for this item.',
        ]);
        $conv = $item->conversions()->create(['unit_id' => $data['unit_id'], 'factor' => Decimal::of($data['factor'], 4)]);
        $conv->load('unit');
        $item->load('unit');
        ActivityLog::record('item.unit_added', "{$item->sku}: 1 {$conv->unit->abbreviation} = ".Decimal::trim((string) $conv->factor)." {$item->unit->abbreviation}", $item);

        return redirect()->to(route('items.show', $item).'#units')->with('status', "Unit {$conv->unit->abbreviation} added.");
    }

    public function destroy(InventoryItem $item, ItemUnitConversion $conversion)
    {
        Gate::authorize('manage-items');
        abort_unless($conversion->item_id === $item->id, 404);
        $abbr = $conversion->unit?->abbreviation;
        $conversion->delete();
        ActivityLog::record('item.unit_removed', "{$item->sku}: unit {$abbr} removed", $item);

        return redirect()->to(route('items.show', $item).'#units')->with('status', "Unit {$abbr} removed. Past documents are unchanged.");
    }
}
