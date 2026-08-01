<?php

namespace App\Services\Telegram;

use Illuminate\Support\Facades\Cache;

/**
 * Phase 16D — Cache-backed storage for a pending, not-yet-confirmed
 * Advertisement cancellation, keyed by telegram_user_id. Deliberately a
 * separate store from App\Services\Telegram\AdvertisementDraftStore — a
 * different concept (a single already-validated advertisement id awaiting
 * `/confirmcancel`, not a multi-step creation draft) — with its own cache
 * key prefix, so the two can never collide or clobber each other for the
 * same telegram_user_id. No new table: rides on the existing `cache`/
 * `cache_locks` tables, same mechanism every other Telegram TTL state in
 * this project already uses.
 *
 * TTL is 10 minutes, mirroring App\Services\Telegram\TelegramLinkService's
 * identical "short-lived, must be acted on soon" rationale. Once it lapses,
 * get() simply returns null and `/confirmcancel` safely reports nothing
 * pending — the same accepted trade-off as AdvertisementDraftStore's own
 * TTL (no proactive expiry notice is ever sent).
 */
class AdvertisementCancellationStore
{
    private const TTL_MINUTES = 10;

    public function get(int $telegramUserId): ?int
    {
        return Cache::get($this->key($telegramUserId));
    }

    public function put(int $telegramUserId, int $advertisementId): void
    {
        Cache::put($this->key($telegramUserId), $advertisementId, now()->addMinutes(self::TTL_MINUTES));
    }

    public function forget(int $telegramUserId): void
    {
        Cache::forget($this->key($telegramUserId));
    }

    private function key(int $telegramUserId): string
    {
        return "telegram_ad_cancel_pending:{$telegramUserId}";
    }
}
