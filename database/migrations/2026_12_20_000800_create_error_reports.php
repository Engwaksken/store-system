<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Unexpected server errors, grouped by where they happen, for the System health page and alert e-mails. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('error_reports', function (Blueprint $t) {
            $t->id();
            $t->string('signature', 64)->unique();
            $t->string('class', 255);
            $t->text('message');
            $t->string('file', 500);
            $t->unsignedInteger('line');
            $t->string('url', 500)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedInteger('count')->default(1);
            $t->timestamp('first_seen_at');
            $t->timestamp('last_seen_at')->index();
            $t->timestamp('alerted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('error_reports');
    }
};
