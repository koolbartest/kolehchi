<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolehchi registration redesign Slice 4 — one-time Telegram activation
 * codes. Deliberately a separate table from telegram_link_tokens (see that
 * migration's docblock): a link token proves Telegram *ownership* and is
 * redeemed from an inbound webhook message, whereas this proves *possession
 * of a code the bot sent*, is redeemed from a website form, and needs
 * attempts/sent_at tracking that a link token has no use for. Only the hash
 * is ever stored (same rationale as telegram_link_tokens.token_hash) — a
 * leaked database row must never let an attacker activate an account
 * themselves.
 *
 * telegram_user_id is a snapshot of the linked identity at issuance time,
 * not a live read of users.telegram_user_id — if the user relinks to a
 * different Telegram account before entering the code,
 * TelegramActivationService::verifyCode() compares this snapshot against
 * the user's *current* telegram_user_id and fails safe rather than
 * silently activating against a Telegram identity the code was never
 * actually sent to.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_activation_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('telegram_user_id');
            $table->string('code_hash');
            $table->timestamp('expires_at');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('used_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_activation_codes');
    }
};
