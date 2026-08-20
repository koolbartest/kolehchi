<?php

namespace App\Services\Telegram;

use App\Models\Advertisement;

/**
 * PERMANENT KOLEHCHI POLICY — website advertisements must NEVER be
 * published, mirrored, syndicated, or reposted to Telegram, under any
 * circumstance. Telegram is inbound-only: acquisition, account linking
 * (App\Services\Telegram\TelegramLinkService), account activation
 * (App\Services\Telegram\TelegramActivationService), and personal
 * notifications that send a user back to the website
 * (App\Jobs\NotifyAdvertisementOwnerJob, NotifyTravelerVerificationApplicantJob)
 * — never outbound ad broadcasting.
 *
 * publishIfEnabled() is called from exactly two places in
 * App\Services\AdvertisementService (create(), publishModeratorEvent() —
 * itself called from approve()/restore()) and is now an unconditional
 * no-op: this is the single choke point every one of those call sites
 * already funneled through (Phase 2 Slice 11E-1's original design), so
 * disabling it here permanently disables ad publication for every current
 * and future caller — web, API, and Telegram-bot-driven staff approval
 * (`/staffapprovead`) alike — with zero changes needed at any call site.
 *
 * Previously gated behind the `telegram_publish_enabled` Setting
 * (database/seeders/SettingsSeeder.php), which defaulted to false and was
 * deliberately never added to SettingsRegistry::EDITABLE_KEYS, so no
 * admin UI/API could ever turn it on. That was a *soft* gate — the
 * capability was fully wired and one database value away from live. This
 * is now a *hard* gate: nothing reads that Setting anymore, so a
 * pre-existing `telegram_publish_enabled=true` row left over in an
 * existing database (or any future attempt to add it back to
 * EDITABLE_KEYS) has no effect whatsoever — re-enabling ad publication
 * requires an actual code change to this method, not a settings flip.
 *
 * App\Jobs\PublishAdvertisementToTelegramJob and the destination-resolution
 * code it depends on (App\Models\TelegramDestination) are deliberately
 * retained, not deleted — TelegramDestination is shared with
 * App\Services\Telegram\ChannelMembershipChecker (an unrelated, still-
 * legitimate feature), and the Job class itself is dead-but-harmless
 * legacy code, kept for a later dedicated cleanup rather than removed
 * here. Nothing in this project ever dispatches it anymore.
 */
class AdvertisementPublisher
{
    public function publishIfEnabled(Advertisement $advertisement, string $event): void
    {
        // Permanently disabled — see class docblock. Do not reintroduce a
        // Setting/config-driven branch here; re-enabling this must always
        // require a deliberate code change, never a data change.
    }
}
