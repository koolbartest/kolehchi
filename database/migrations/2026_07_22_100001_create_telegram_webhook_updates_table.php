<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 Slice 11A — idempotency ledger for inbound Telegram Bot API
 * updates. Telegram retries a webhook delivery it did not get a timely 200
 * for, so the same update_id can arrive more than once;
 * App\Http\Controllers\Api\Telegram\TelegramWebhookController relies on
 * the unique constraint on update_id (not application-level locking) to
 * guarantee a given update is only ever queued for processing once.
 * processed_at is set by App\Jobs\ProcessTelegramUpdateJob after a
 * successful run, purely for operational visibility (distinguishing
 * "received" from "actually handled").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_webhook_updates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('update_id')->unique();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_webhook_updates');
    }
};
