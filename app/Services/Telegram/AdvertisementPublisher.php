<?php

namespace App\Services\Telegram;

use App\Jobs\PublishAdvertisementToTelegramJob;
use App\Models\Advertisement;
use App\Models\Setting;

/**
 * Phase 2 Slice 11E-1 — the single decision point for "should this
 * Advertisement be broadcast to Telegram, and to which destinations".
 * Called only from App\Services\AdvertisementService (the one central
 * entry point Web/API/Telegram all already funnel through — see that
 * class's docblock), never from a Controller/Livewire/Telegram command
 * handler directly. This is what makes broadcasting automatic for every
 * current and future caller of AdvertisementService, with zero duplicated
 * logic anywhere else — the same architectural role
 * AdvertisementEligibilityService already plays for eligibility checks.
 *
 * Gated entirely behind the `telegram_publish_enabled` Setting (identical
 * pattern to AdvertisementEligibilityService's three flags: off by
 * default, so enabling nothing here changes zero existing behavior for
 * any caller).
 *
 * Per-destination availability (a missing chat_id_group/chat_id_channel)
 * is deliberately NOT decided here — this class always dispatches one job
 * per known destination when the feature is enabled; each
 * PublishAdvertisementToTelegramJob independently checks its own
 * destination's config at execution time (not at dispatch time) and fails
 * open. This keeps the two destinations fully independent: if only one of
 * the two is configured, that one still gets published; nothing about the
 * other missing destination is decided or short-circuited here.
 *
 * Phase 17E-B — reviewed, not changed. This class never reads a chat id
 * itself (only the destination *label*, 'group'/'channel'); the actual
 * chat id resolution — now via App\Models\TelegramDestination::
 * resolveChatId(), with a config() fallback — happens independently inside
 * each PublishAdvertisementToTelegramJob at execution time, exactly as it
 * already did before this Phase. No code here needed to change.
 */
class AdvertisementPublisher
{
    private const DESTINATIONS = ['group', 'channel'];

    public function publishIfEnabled(Advertisement $advertisement, string $event): void
    {
        if (! (bool) Setting::value('telegram_publish_enabled', false)) {
            return;
        }

        foreach (self::DESTINATIONS as $destination) {
            PublishAdvertisementToTelegramJob::dispatch($advertisement->id, $destination, $event);
        }
    }
}
