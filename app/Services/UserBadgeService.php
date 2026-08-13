<?php

namespace App\Services;

use App\Models\Advertisement;
use App\Models\TravelerVerification;
use App\Models\User;

/**
 * System-assigned Profile badges — never user-selectable or manually
 * editable (App\Http\Livewire\Profile\EditProfile has no badge input of
 * any kind). Every badge is derived from real backend data at read time;
 * nothing is stored, because none of these three checks is expensive
 * enough (all are single-user-scoped queries against already-indexed
 * columns) to justify a cache/table and the staleness risk that comes
 * with one. Pure read logic only — no side effects, no Auth::user()
 * implicitly — so Web, API, Telegram, and a future App can all call the
 * same rules against an explicit $user.
 *
 * Only the three approved badges exist here. Future badges (مسافر برتر،
 * ارسال‌کننده تأییدشده، پاسخ‌گوی سریع، امتیاز بالا/قابل اعتماد) require
 * completion/review/response-time systems that don't exist yet and must
 * never be faked with a placeholder rule — deliberately not started.
 */
class UserBadgeService
{
    public const TRIP_APPROVED_TRAVELER = 'trip_approved_traveler';

    public const VETERAN_MEMBER = 'veteran_member';

    public const ACTIVE_MEMBER = 'active_member';

    private const VETERAN_MEMBER_MONTHS = 6;

    private const ACTIVE_MEMBER_MIN_ADS = 3;

    /**
     * Stable badge identifiers only — never presentation HTML/labels, so
     * every consumer (Web Blade, API JSON, a future Telegram reply) can
     * render/translate them however it needs.
     *
     * @return list<string>
     */
    public function badgesFor(User $user): array
    {
        return array_values(array_filter([
            $this->hasTripApprovedTravelerBadge($user) ? self::TRIP_APPROVED_TRAVELER : null,
            $this->hasVeteranMemberBadge($user) ? self::VETERAN_MEMBER : null,
            $this->hasActiveMemberBadge($user) ? self::ACTIVE_MEMBER : null,
        ]));
    }

    /**
     * Approved product decision (naming corrected after the Traveler
     * Verification product-contract audit): this badge means "the user
     * currently has a valid, admin-approved traveler trip/ad" — trip-
     * specific, not a claim about reusable identity-document verification
     * (which does not exist in the data model yet; see
     * App\Models\TravelerVerification's migration docblock — verification
     * is per-trip, not a permanent account flag). The badge reflects a
     * *currently* valid approval, not "was approved at some point," so
     * this deliberately reuses the model's own existing
     * scopePubliclyActive() (status=approved AND not yet due for
     * expiration) — the exact same definition already used to decide
     * whether a verification is safe to show on the public Registered
     * Traveler directory. An expired or revoked verification (status
     * moved off "approved", or past its flight_date+1 grace day even
     * before the expiry sweep flips the column) never qualifies, no
     * matter how many times this user was approved in the past.
     *
     * A separate, persistent "identity verified" badge is intentionally
     * NOT implemented — it would require a reusable identity-document
     * verification concept that doesn't exist anywhere in the current
     * schema (no document/passport upload exists on this flow at all).
     * Do not fake it here; add it only once that architecture exists.
     */
    public function hasTripApprovedTravelerBadge(User $user): bool
    {
        return TravelerVerification::ownedBy($user->id)->publiclyActive()->exists();
    }

    /**
     * Threshold: account age >= 6 months, from the real users.created_at
     * — approved product decision (not the 90-day figure floated during
     * the audit).
     */
    public function hasVeteranMemberBadge(User $user): bool
    {
        return $user->created_at->lte(now()->subMonths(self::VETERAN_MEMBER_MONTHS));
    }

    /**
     * Threshold: >= 3 currently published/valid advertisements. Reuses
     * Advertisement::scopePubliclyVisible() unchanged — the exact same
     * canonical "published and not expired" definition already used
     * elsewhere in this codebase (e.g. AdvertisementQueryService, the
     * Profile mini-hero ad count) — no new status invented. Draft
     * (pending_review), rejected, suspended, archived, expired, and
     * soft-deleted advertisements are all excluded purely by not
     * matching that scope.
     */
    public function hasActiveMemberBadge(User $user): bool
    {
        return Advertisement::ownedBy($user->id)->publiclyVisible()->count() >= self::ACTIVE_MEMBER_MIN_ADS;
    }
}
