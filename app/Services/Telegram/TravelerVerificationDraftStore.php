<?php

namespace App\Services\Telegram;

use Illuminate\Support\Facades\Cache;

/**
 * Phase 2 Slice 11D-2 — Cache-backed storage for an in-progress Registered
 * Traveler (TravelerVerification) conversation, keyed by telegram_user_id —
 * same shape and same reasoning as App\Services\Telegram\
 * AdvertisementDraftStore (see its docblock): no new table, re-resolved
 * actor on every step (not cached in the draft), 30-minute inactivity TTL
 * refreshed on every put(). Draft shape: ['step' => string,
 * 'data' => array<string, mixed>].
 *
 * A distinct cache key prefix (`telegram_verify_draft:`, vs
 * AdvertisementDraftStore's `telegram_ad_draft:`) keeps the two draft
 * stores independent — TelegramCommandRouter enforces that only one of the
 * two is ever active per telegram_user_id (see its docblock), not this
 * class.
 */
class TravelerVerificationDraftStore
{
    private const TTL_MINUTES = 30;

    public function get(int $telegramUserId): ?array
    {
        return Cache::get($this->key($telegramUserId));
    }

    public function put(int $telegramUserId, array $draft): void
    {
        Cache::put($this->key($telegramUserId), $draft, now()->addMinutes(self::TTL_MINUTES));
    }

    public function forget(int $telegramUserId): void
    {
        Cache::forget($this->key($telegramUserId));
    }

    private function key(int $telegramUserId): string
    {
        return "telegram_verify_draft:{$telegramUserId}";
    }
}
