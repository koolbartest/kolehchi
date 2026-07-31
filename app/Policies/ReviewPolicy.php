<?php

namespace App\Policies;

use App\Models\Interaction;
use App\Models\Review;
use App\Models\User;

/**
 * Phase 15C — Review Domain and Submission (submit()) plus Review Staff
 * Moderation (viewAny()/hide()/restore()).
 *
 * `submit()` takes the target Interaction as its second argument
 * (`Gate::authorize('submit', [Review::class, $interaction])` —
 * ReviewService calls it with this exact "ability + related model" shape,
 * not just `authorize('submit', $interaction)`, since Gate::policy() maps
 * Review::class to this Policy, not Interaction::class; passing $interaction
 * bare would make Laravel resolve InteractionPolicy instead. Mirrors
 * ReportPolicy::submit()'s and UserBlockPolicy::block()'s identical shape.
 *
 * `submit()` mirrors InteractionPolicy::isParticipant()'s exact rule: only
 * the Interaction's own owner or requester may act on it. This is an
 * identity/relationship-based authorization decision (does *this* actor
 * have standing on *this* Interaction at all), not a business-rule state
 * check like "is the Interaction currently completed" — that belongs to
 * App\Services\ReviewService::submit() (ReviewException 'interaction_not_completed'),
 * exactly the same line InteractionPolicy/InteractionService already draw
 * for confirm()/cancel()/dispute() vs their own 'not_active' checks.
 *
 * isActive()/participant checks are made here for defense in depth, but
 * ReviewService::submit() independently re-checks participant status too
 * against the freshly locked Interaction row — see that method's docblock
 * for why: AppServiceProvider's Gate::before bypasses every ability string
 * not in its $selfActionSensitiveAbilities exclusion list for owner/
 * super_admin, so a staff member holding that role but who is not actually
 * a participant in this specific Interaction would otherwise slip through
 * that global bypass and submit a review "on behalf of" a participant —
 * exactly what the approved requirement forbids. This Policy method alone
 * cannot prevent that specific bypass; the Service's independent guard is
 * what actually does.
 *
 * viewAny()/hide()/restore() — the Review Staff Moderation Slice — mirror
 * ReportPolicy::viewAny()/markUnderReview()/resolve()/dismiss() exactly:
 * canModerate() intentionally does NOT grant `admin` a default pass (the
 * explicit `moderate-reviews` permission, independent of the `admin` role,
 * is what a moderator needs — owner/super_admin still get access via
 * hasAnyRole() and via the global Gate::before bypass in
 * AppServiceProvider). `viewAny()` is the class-level ability both
 * ReviewModeration and ReviewReview authorize on in their mount() — this is
 * what keeps a Review's own reviewer/reviewee out of the reviewer surface
 * (there is no instance-level `view` ability for a participant to fall back
 * on in this Slice at all — participant-facing review viewing is out of
 * scope).
 *
 * No participant-exclusion rule applies to hide()/restore() — unlike
 * InteractionPolicy::resolveDispute()'s exclusion of the Interaction's own
 * owner/requester, this is deliberately not part of the approved scope for
 * this domain: mirrors ReportPolicy::resolve()/dismiss()'s identical
 * absence of any reporter-exclusion rule (a report is a one-sided complaint
 * a staff member could have separately filed one of many of, and a Review
 * is analogous — moderating review content is a routine content decision,
 * not a two-party judgment call about a specific dispute a staff member
 * could have a personal stake in the way resolving *their own* Interaction
 * dispute would be).
 */
class ReviewPolicy
{
    public function submit(User $actor, Interaction $interaction): bool
    {
        return $this->isParticipant($actor, $interaction);
    }

    public function viewAny(User $actor): bool
    {
        return $this->canModerate($actor);
    }

    public function hide(User $actor, Review $review): bool
    {
        return $this->canModerate($actor);
    }

    public function restore(User $actor, Review $review): bool
    {
        return $this->canModerate($actor);
    }

    private function isParticipant(User $actor, Interaction $interaction): bool
    {
        return $actor->isActive()
            && ($actor->id === $interaction->owner_id || $actor->id === $interaction->requester_id);
    }

    private function canModerate(User $actor): bool
    {
        if (! $actor->isActive()) {
            return false;
        }

        return $actor->hasAnyRole(['owner', 'super_admin'])
            || $actor->can('moderate-reviews');
    }
}
