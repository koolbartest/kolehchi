<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Phase 17E-B — durable, admin-editable-in-a-future-phase replacement for
 * the two flat `koolbar.telegram.chat_id_*` env vars. Exactly one row is
 * expected to have `is_default = true` at any time — enforced at the
 * application level only (this project avoids DB-level constraints that
 * aren't portable between MySQL and the sqlite test driver; see the
 * `traveler_verifications` migration's identical reasoning), not a unique
 * index.
 *
 * `code`/`label` exist for a future multi-destination admin UI (per-route
 * Telegram groups/channels) but are not consulted by anything yet —
 * deliberately deferred until a real second route exists (see the Phase
 * 17E architecture report). Today there is only ever the one seeded
 * 'default' row (database/seeders/TelegramDestinationsSeeder).
 *
 * resolveChatId() is the only way any caller in this project ever reads a
 * chat id: the default row's own column when it exists and is non-null,
 * otherwise the legacy `koolbar.telegram.chat_id_*` config value. This
 * per-field fallback (not "does a default row exist at all") is what
 * keeps this migration provably behavior-preserving even if the seeded
 * row ever ends up with only one of its two chat ids populated, and what
 * keeps every environment safe where the seeder simply hasn't run yet.
 */
class TelegramDestination extends Model
{
    protected $fillable = [
        'code',
        'label',
        'chat_id_group',
        'chat_id_channel',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }

    public static function resolveDefault(): ?self
    {
        return static::query()->where('is_default', true)->first();
    }

    /**
     * @param  string  $destination  'group' or 'channel' — the same two
     *         literal values App\Services\Telegram\AdvertisementPublisher::
     *         DESTINATIONS already uses everywhere else in this project.
     */
    public static function resolveChatId(string $destination): ?string
    {
        $default = static::resolveDefault();

        $fromDestination = match ($destination) {
            'group' => $default?->chat_id_group,
            'channel' => $default?->chat_id_channel,
            default => null,
        };

        return $fromDestination ?? config("koolbar.telegram.chat_id_{$destination}");
    }
}
