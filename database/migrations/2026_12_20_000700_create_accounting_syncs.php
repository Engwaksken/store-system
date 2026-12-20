<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** One row per document pushed (or tried) to the accounting package: supplier invoices, supplier payments, expenses. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_syncs', function (Blueprint $t) {
            $t->id();
            $t->string('provider', 20);
            $t->morphs('syncable');
            $t->string('status', 10); // synced | failed
            $t->string('external_id', 191)->nullable();
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->text('last_error')->nullable();
            $t->timestamp('synced_at')->nullable();
            $t->timestamps();
            $t->unique(['provider', 'syncable_type', 'syncable_id']);
            $t->index(['provider', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_syncs');
    }
};
