<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Other units an item is bought or requested in (e.g. cement kept in bags, bought by the 600-bag truck; steel kept in
 * pieces, bought by the tonne). Stock, costs and the ledger stay in the item's base unit; each line keeps what was
 * entered (entered_unit_id, entered_qty) so documents show both.
 */
return new class extends Migration
{
    private const LINE_TABLES = ['stock_receipt_lines', 'purchase_order_lines', 'purchase_requisition_lines', 'material_request_lines'];

    public function up(): void
    {
        Schema::create('item_unit_conversions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained('inventory_items')->cascadeOnDelete();
            $t->foreignId('unit_id')->constrained('inventory_units')->restrictOnDelete();
            $t->decimal('factor', 14, 4); // base units in one of this unit
            $t->timestamps();
            $t->unique(['item_id', 'unit_id']);
        });

        foreach (self::LINE_TABLES as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->foreignId('entered_unit_id')->nullable()->constrained('inventory_units')->restrictOnDelete();
                $t->decimal('entered_qty', 14, 3)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (self::LINE_TABLES as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropConstrainedForeignId('entered_unit_id');
                $t->dropColumn('entered_qty');
            });
        }
        Schema::dropIfExists('item_unit_conversions');
    }
};
