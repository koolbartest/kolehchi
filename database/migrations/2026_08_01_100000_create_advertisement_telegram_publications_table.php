<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 16F-A — durable record of every Advertisement broadcast Telegram
 * actually accepted (one row per advertisement/destination/event that got
 * a real `message_id` back from Telegram — see
 * App\Jobs\PublishAdvertisementToTelegramJob). Before this migration,
 * nothing persisted the chat_id/message_id Telegram returns, so a
 * previously-sent message could never be safely retracted later: there is
 * no existing column safe to repurpose for this (`meta_json` is a live,
 * publicly-exposed, API-writable field on Advertisement — see the Phase
 * 16F-A architecture report for why that was rejected as a no-migration
 * alternative).
 *
 * `status` starts at `sent` and is only ever moved to `retracted` by
 * App\Jobs\RetractAdvertisementTelegramPublicationsJob after a real
 * successful (or already-gone, which is treated the same — see that job's
 * docblock) Telegram response — never a third value, never reversed. No
 * soft deletes and no hard-delete path: a row is a durable audit trail of
 * what was actually sent/retracted, not disposable state.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('advertisement_telegram_publications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('advertisement_id')->constrained()->cascadeOnDelete();

            $table->string('destination');
            $table->string('event');

            $table->bigInteger('chat_id');
            $table->unsignedBigInteger('telegram_message_id');

            $table->string('status')->default('sent');
            $table->timestamp('retracted_at')->nullable();

            $table->timestamps();

            $table->index(['advertisement_id', 'status'], 'advertisement_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('advertisement_telegram_publications');
    }
};
