<?php

namespace App\Services;

use App\Exceptions\Advertisement\AdvertisementEligibilityException;
use App\Models\Advertisement;
use App\Models\Setting;
use App\Models\TravelerVerification;
use App\Models\User;
use App\Services\Telegram\ChannelMembershipChecker;

/**
 * Phase 2 Slice 11C-A — central, cross-channel preconditions for creating
 * an Advertisement. Called from inside AdvertisementService::create()
 * itself (not from any Controller/Livewire/Telegram caller), so Website,
 * API, and the future Telegram bot (Slice 11C-B) all pass through the
 * exact same checks with zero duplicated logic.
 *
 * Every rule is independently gated behind its own Setting, each
 * defaulting to false (SettingsSeeder), so enabling none of them — the
 * default today — changes zero existing behavior.
 *
 * A boolean Policy method would collapse three completely different
 * user-facing situations ("join the channel first", "you've reached your
 * monthly quota", "you need an approved Registered Traveler verification
 * first") into a single generic 403 message. AdvertisementEligibilityException
 * carries a `reason` instead, mirroring
 * App\Exceptions\Telegram\TelegramLinkException's exact pattern, so every
 * caller can render the correct specific message from the same three
 * lang keys in lang/*\/advertisements.php.
 */
class AdvertisementEligibilityService
{
    public function __construct(private readonly ChannelMembershipChecker $membershipChecker)
    {
    }

    /**
     * @throws AdvertisementEligibilityException
     */
    public function ensureEligible(User $actor, string $type): void
    {
        $this->ensureChannelMembership($actor);
        $this->ensureMonthlyQuotaNotExceeded($actor);

        if ($type === Advertisement::TYPE_TRAVELER) {
            $this->ensureRegisteredTraveler($actor);
        }
    }

    private function ensureChannelMembership(User $actor): void
    {
        if (! (bool) Setting::value('advertisement_channel_membership_required', false)) {
            return;
        }

        if (! $this->membershipChecker->isMember($actor)) {
            throw new AdvertisementEligibilityException('channel_membership_required');
        }
    }

    /**
     * Product decision (Slice 11C-A): this is a per-calendar-month
     * *creation quota*, not a concurrent-active cap. Counting is therefore
     * based purely on `created_at` falling within the current calendar
     * month (per config('app.timezone'), via now()) — never on the row's
     * current status. A row later approved/rejected/suspended/expired/
     * archived/cancelled, or even soft-deleted, still counts against the
     * month it was created in; `withTrashed()` is deliberate so a deleted
     * advertisement can never be used to "refund" quota. A draft that
     * never became a real Advertisement row (an incomplete Telegram
     * conversation, a validation failure, or a duplicate Telegram update
     * that idempotency already discarded) was never inserted in the first
     * place, so it is naturally never counted — no extra bookkeeping
     * needed beyond this single query.
     */
    private function ensureMonthlyQuotaNotExceeded(User $actor): void
    {
        if (! (bool) Setting::value('advertisement_monthly_limit_enabled', false)) {
            return;
        }

        $limit = (int) Setting::value('free_active_listings_per_month', 0);

        if ($limit <= 0) {
            return;
        }

        $count = Advertisement::withTrashed()
            ->where('user_id', $actor->id)
            ->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])
            ->count();

        if ($count >= $limit) {
            throw new AdvertisementEligibilityException('monthly_limit_reached');
        }
    }

    /**
     * Reuses TravelerVerification::scopeOwnedBy()/scopePubliclyActive() as
     * they already exist (approved AND not yet due for expiration) — no
     * new business rule, just a read-only existence check composed from
     * two rules the Registered Traveler domain already defines and tests
     * for itself. Only ever runs for type === TYPE_TRAVELER.
     */
    private function ensureRegisteredTraveler(User $actor): void
    {
        if (! (bool) Setting::value('advertisement_registered_traveler_required', false)) {
            return;
        }

        $hasActiveVerification = TravelerVerification::query()
            ->ownedBy($actor->id)
            ->publiclyActive()
            ->exists();

        if (! $hasActiveVerification) {
            throw new AdvertisementEligibilityException('registered_traveler_required');
        }
    }
}
