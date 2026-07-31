<?php

namespace App\Policies;

use App\Models\Advertisement;
use App\Models\Interaction;
use App\Models\Report;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Phase 15B-A — domain foundation. `submit()` is the only ability
 * App\Services\ReportService actually calls in this Phase; `viewAny()`/
 * `view()` exist now (staff moderation visibility, no new UI) so the
 * foundation is ready for Phase 15B-C without another authorization change.
 *
 * `submit()` dispatches by the concrete class of $target — the approved
 * report targets each carry a different "does this actor have standing to
 * report this" rule:
 *  - User: cannot report yourself (approved requirement).
 *  - Advertisement: cannot report your own listing, and must be able to
 *    legitimately view it in the first place (published, or owner/staff) —
 *    mirrors AdvertisementPolicy::view()'s exact visibility rule; a user
 *    cannot report something they have no standing to see.
 *  - Interaction: must be a participant (owner or requester) — mirrors
 *    InteractionPolicy::isParticipant() exactly; an outsider has no
 *    standing to report a transaction they were never part of.
 *  - Review (Phase 15D-A): only the Review's own reviewee — the person the
 *    Review is about — may report it. Deliberately narrower than
 *    Interaction's "either participant" rule: a Review has exactly one
 *    author (reviewer_id) and one subject (reviewee_id), and only the
 *    subject has a legitimate grievance to raise about content written
 *    about them. This also structurally satisfies "a user cannot report
 *    their own Review" (approved requirement) — reviewer_id and
 *    reviewee_id can never be equal (App\Services\ReviewService::submit()
 *    always derives them as the two distinct Interaction participants), so
 *    the reviewer already fails this check by construction, the same way
 *    canReportUser()'s self-report guard works, without a separate
 *    explicit reviewer-exclusion branch.
 *
 * canModerate() intentionally does NOT grant `admin` a default pass —
 * mirrors InteractionPolicy::canModerate()/TravelerVerificationPolicy::
 * canModerate(), not AdvertisementPolicy::canModerate(): report moderation
 * is a judgment call about user conduct, gated by the explicit
 * `moderate-reports` permission (RoleSeeder) independently of the `admin`
 * role. owner/super_admin still get access via hasAnyRole() and via the
 * global Gate::before bypass in AppServiceProvider.
 */
class ReportPolicy
{
    public function submit(User $actor, Model $target): bool
    {
        if (! $actor->isActive()) {
            return false;
        }

        return match (true) {
            $target instanceof User => $this->canReportUser($actor, $target),
            $target instanceof Advertisement => $this->canReportAdvertisement($actor, $target),
            $target instanceof Interaction => $this->canReportInteraction($actor, $target),
            $target instanceof Review => $this->canReportReview($actor, $target),
            default => false,
        };
    }

    public function viewAny(User $actor): bool
    {
        return $this->canModerate($actor);
    }

    public function view(User $actor, Report $report): bool
    {
        return $actor->id === $report->reporter_id || $this->canModerate($actor);
    }

    /**
     * Phase 15B-C — the three staff moderation transitions. No participant/
     * reporter-exclusion rule applies here (unlike
     * InteractionPolicy::resolveDispute()'s exclusion of the Interaction's
     * own owner/requester) — deliberately not part of the approved scope
     * for this domain: a report is a one-sided complaint about a target,
     * not a two-party dispute a staff member could have a personal stake
     * in merely by having separately filed one of many reports.
     */
    public function markUnderReview(User $actor, Report $report): bool
    {
        return $this->canModerate($actor);
    }

    public function resolve(User $actor, Report $report): bool
    {
        return $this->canModerate($actor);
    }

    public function dismiss(User $actor, Report $report): bool
    {
        return $this->canModerate($actor);
    }

    protected function canReportUser(User $actor, User $target): bool
    {
        return $actor->id !== $target->id;
    }

    protected function canReportAdvertisement(User $actor, Advertisement $target): bool
    {
        if ($actor->id === $target->user_id) {
            return false;
        }

        return $target->isPubliclyVisible() || $this->canModerate($actor);
    }

    protected function canReportInteraction(User $actor, Interaction $target): bool
    {
        return $actor->id === $target->owner_id || $actor->id === $target->requester_id;
    }

    protected function canReportReview(User $actor, Review $target): bool
    {
        return $actor->id === $target->reviewee_id;
    }

    protected function canModerate(User $actor): bool
    {
        if (! $actor->isActive()) {
            return false;
        }

        return $actor->hasAnyRole(['owner', 'super_admin'])
            || $actor->can('moderate-reports');
    }
}
