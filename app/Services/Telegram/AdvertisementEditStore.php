<?php

namespace App\Services\Telegram;

use Illuminate\Support\Facades\Cache;

/**
 * Phase 16E — Cache-backed storage for an in-progress, not-yet-confirmed
 * Advertisement edit session, keyed by telegram_user_id. Deliberately a
 * separate store from App\Services\Telegram\AdvertisementDraftStore (a
 * multi-step *creation* draft with no existing row) and from
 * App\Services\Telegram\AdvertisementCancellationStore (a single id awaiting
 * `/confirmcancel`, no field collection) — an edit session needs both an
 * already-validated advertisement id AND a multi-step field collection, so
 * neither existing store's shape fits. Own cache key prefix, so none of the
 * three can ever collide or clobber each other for the same
 * telegram_user_id. No new table: rides on the existing `cache`/
 * `cache_locks` tables, same mechanism every other Telegram TTL state in
 * this project already uses.
 *
 * Session shape: ['advertisement_id' => int, 'step' => string,
 * 'original' => array<string, ?string>, 'data' => array<string, ?string>].
 * `original` is a one-time snapshot of the advertisement's current editable
 * field values, taken when the session starts (mirrors
 * App\Http\Livewire\Advertisements\Edit::mount()'s identical one-time
 * prefill snapshot) — never re-read from the database mid-session, so the
 * "current value" shown at each step is stable and predictable regardless
 * of what happens concurrently on the Website. `data` starts as an exact
 * copy of `original` and is mutated one field at a time as the owner
 * answers each step; the diff between the two at confirmation time is
 * exactly what gets saved and exactly what the pre-save summary displays.
 *
 * TTL is 30 minutes of inactivity, matching AdvertisementDraftStore's exact
 * rationale — every put() (i.e. every answered step) refreshes it. Once it
 * lapses, get() simply returns null and the owner must start over with
 * `/editad <id>` (no proactive expiry notice is ever sent).
 */
class AdvertisementEditStore
{
    private const TTL_MINUTES = 30;

    public function get(int $telegramUserId): ?array
    {
        return Cache::get($this->key($telegramUserId));
    }

    public function put(int $telegramUserId, array $session): void
    {
        Cache::put($this->key($telegramUserId), $session, now()->addMinutes(self::TTL_MINUTES));
    }

    public function forget(int $telegramUserId): void
    {
        Cache::forget($this->key($telegramUserId));
    }

    private function key(int $telegramUserId): string
    {
        return "telegram_ad_edit:{$telegramUserId}";
    }
}
