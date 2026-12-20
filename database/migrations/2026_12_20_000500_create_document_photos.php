<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Photo proof on receipts (delivery note, goods on arrival) and issues (handover). Append-only, kept on the private disk. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_photos', function (Blueprint $t) {
            $t->id();
            $t->morphs('attachable');
            $t->string('kind', 20);
            $t->string('path');
            $t->string('original_name')->nullable();
            $t->string('mime', 100);
            $t->unsignedInteger('size');
            $t->string('caption', 255)->nullable();
            $t->foreignId('uploaded_by')->constrained('users');
            $t->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_photos');
    }
};
