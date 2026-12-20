<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SMS (Africa's Talking) and WhatsApp (Cloud API) alerts: per-user opt-in and a delivery log. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('notify_sms')->default(false)->after('notify_push');
            $t->boolean('notify_whatsapp')->default(false)->after('notify_sms');
        });
        Schema::create('message_logs', function (Blueprint $t) {
            $t->id();
            $t->string('channel', 10); // sms | whatsapp
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('to', 30);
            $t->string('subject', 255)->nullable();
            $t->string('status', 10); // sent | failed
            $t->string('provider_id', 191)->nullable();
            $t->string('cost', 30)->nullable();
            $t->text('error')->nullable();
            $t->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_logs');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['notify_sms', 'notify_whatsapp']));
    }
};
