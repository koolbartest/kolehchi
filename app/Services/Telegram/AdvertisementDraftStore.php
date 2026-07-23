<?php

namespace App\Services\Telegram;

use Illuminate\Support\Facades\Cache;

/**
 * Phase 2 Slice 11C-B-1 — Cache-backed storage for an in-progress
 * Advertisement conversation, keyed by telegram_user_id (not by resolved
 * actor id — PostAdvertisementCommandHandler re-resolves the actor on
 * every step, since a Telegram account can be unlinked mid-conversation).
 * No new table: this rides on the existing `cache`/`cache_locks` tables
 * (Slice 11A already relies on the same mechanism for
 * TelegramLinkToken-style TTLs). Draft shape: ['step' => string,
 * 'data' => array<string, mixed>].
 *
 * TTL is 30 minutes of inactivity — every put() (i.e. every answered
 * step) refreshes it. Once it lapses, get() simply returns null and the
 * user must start over with `/post` (no proactive expiry notice is sent;
 * same accepted trade-off as App\Services\Telegram\ChannelMembershipChecker's
 * 15-minute cache).
 */
class AdvertisementDraftStore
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
        return "telegram_ad_draft:{$telegramUserId}";
    }
}
