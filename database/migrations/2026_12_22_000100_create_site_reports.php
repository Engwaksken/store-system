<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Site reports: the site team's daily, weekly and monthly report to the project manager. See App\Services\SiteReportService. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_reports', function (Blueprint $t) {
            $t->id();
            $t->string('report_no', 30)->unique();
            $t->foreignId('project_id')->constrained()->restrictOnDelete();
            $t->string('type', 10); // daily | weekly | monthly
            $t->date('period_start');
            $t->date('period_end');
            $t->string('status', 20)->default('draft')->index(); // draft | submitted | returned | accepted | sent
            $t->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $t->unsignedInteger('workers')->nullable();
            $t->string('weather', 100)->nullable();
            $t->text('work_done')->nullable();
            $t->text('successes')->nullable();
            $t->text('challenges')->nullable();
            $t->text('next_plan')->nullable();
            $t->foreignId('submitted_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('submitted_at')->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->string('review_comment', 1000)->nullable();
            $t->foreignId('sent_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('sent_at')->nullable();
            $t->text('manager_summary')->nullable();
            $t->string('idempotency_key', 64)->nullable()->unique();
            $t->timestamps();
            // One report per site and period: the team shares it, so usage is never counted twice.
            $t->unique(['project_id', 'type', 'period_start']);
        });

        Schema::create('site_report_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('site_report_id')->constrained()->cascadeOnDelete();
            $t->foreignId('item_id')->constrained('inventory_items')->restrictOnDelete();
            $t->decimal('used_qty', 14, 3)->default(0);
            $t->decimal('counted_qty', 14, 3)->nullable(); // physically counted at the end of the day
            $t->string('note', 500)->nullable();
            $t->timestamps();
            $t->unique(['site_report_id', 'item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_report_lines');
        Schema::dropIfExists('site_reports');
    }
};
