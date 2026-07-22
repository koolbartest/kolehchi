<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 Slice 11A — proof-of-ownership tokens for linking a platform
 * User to a Telegram account. Only the hash is ever stored (same pattern
 * as Laravel's own password_reset_tokens table): a leaked database row
 * must never let an attacker redeem the token themselves. A token is
 * generated only from an already-authenticated web/API session
 * (App\Services\Telegram\TelegramLinkService::generateLinkToken()) and is
 * single-use (consumed_at) with a short expiry — a raw telegram_user_id
 * sent by a Telegram client is never, by itself, treated as proof of
 * identity.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_link_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash')->unique();
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_link_tokens');
    }
};
