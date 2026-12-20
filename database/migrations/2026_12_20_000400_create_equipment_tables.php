<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tools and equipment: items that go out and come back (drills, mixers, scaffolding), tracked one by one.
 * Separate from consumable stock: no quantities, no cost to projects. Each movement is an append-only record.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipment', function (Blueprint $t) {
            $t->id();
            $t->string('asset_no', 40)->unique();
            $t->string('name');
            $t->string('category', 100)->nullable()->index();
            $t->string('serial_no', 100)->nullable();
            $t->string('barcode', 64)->nullable()->unique();
            $t->date('purchased_on')->nullable();
            $t->decimal('purchase_cost', 15, 2)->nullable();
            $t->string('status', 20)->default('available')->index(); // available | checked_out | maintenance | lost | retired
            $t->string('condition', 10)->default('good');           // good | fair | poor | damaged
            $t->foreignId('home_store_id')->constrained('stores')->restrictOnDelete();
            // While checked out:
            $t->foreignId('project_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('holder_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->string('holder_name')->nullable();
            $t->timestamp('checked_out_at')->nullable();
            $t->date('due_on')->nullable()->index();
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->timestamps();
            $t->index(['project_id', 'status']);
        });

        Schema::create('equipment_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('equipment_id')->constrained('equipment')->restrictOnDelete();
            $t->string('type', 20); // check_out | check_in | maintenance | repaired | lost | found | retired
            $t->foreignId('project_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('holder_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->string('holder_name')->nullable();
            $t->foreignId('store_id')->nullable()->constrained('stores')->restrictOnDelete();
            $t->date('due_on')->nullable();
            $t->string('condition', 10)->nullable();
            $t->string('notes', 1000)->nullable();
            $t->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $t->timestamp('created_at')->useCurrent(); // explicit default: MariaDB would otherwise add ON UPDATE CURRENT_TIMESTAMP
            $t->index(['equipment_id', 'id']);
            $t->index(['project_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('equipment_movements');
        Schema::dropIfExists('equipment');
    }
};
