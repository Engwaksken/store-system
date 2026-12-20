<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Barcode / QR scanning: look an item up by what was scanned (product barcode or SKU), open it, and print labels.
 * USB and Bluetooth scanners type the code and press Enter; phone browsers can also use the camera.
 */
class ScanController extends Controller
{
    /** JSON for scan boxes on forms: the item and its units, or 404. */
    public function lookup(Request $request)
    {
        Gate::authorize('view-stock');
        $code = (string) $request->validate(['code' => 'required|string|max:64'])['code'];
        $item = InventoryItem::with('unit', 'conversions.unit')->byCode($code)->first();
        if (! $item) {
            return response()->json(['message' => "No item has the code {$code}."], 404);
        }

        return response()->json([
            'id' => $item->id, 'sku' => $item->sku, 'barcode' => $item->barcode, 'name' => $item->name,
            'unit' => $item->unit?->abbreviation, 'units' => json_decode($item->unitsJson(), true), 'is_active' => $item->is_active,
        ]);
    }

    /** Scan box on Stock & items: go straight to the item. */
    public function open(Request $request)
    {
        Gate::authorize('view-stock');
        $code = (string) $request->validate(['code' => 'required|string|max:64'])['code'];
        $item = InventoryItem::byCode($code)->first();

        return $item
            ? redirect()->route('items.show', $item)
            : redirect()->route('items.index', ['q' => $code])->withErrors(['code' => "No item has the code {$code}. Showing a search instead."]);
    }

    /** Printable label sheet: QR code + Code 128 barcode, name and SKU. One item, a category, or every active item. */
    public function labels(Request $request)
    {
        abort_unless(Gate::any(['manage-items', 'manage-stock']), 403);
        $data = $request->validate([
            'ids' => 'nullable|array|max:500', 'ids.*' => 'integer',
            'category_id' => 'nullable|integer|exists:inventory_categories,id',
            'copies' => 'nullable|integer|min:1|max:50',
        ]);
        $items = InventoryItem::with('unit')->where('is_active', true)
            ->when($data['ids'] ?? null, fn ($q, $ids) => $q->whereIn('id', $ids))
            ->when($data['category_id'] ?? null, fn ($q, $c) => $q->where('category_id', $c))
            ->orderBy('name')->limit(500)->get();
        if ($items->isNotEmpty()) {
            ActivityLog::record('items.labels', 'Printed labels for '.$items->count().' item(s)');
        }

        return view('items.labels', [
            'items' => $items, 'copies' => (int) ($data['copies'] ?? 1),
            'categories' => InventoryCategory::orderBy('name')->get(),
        ]);
    }
}
