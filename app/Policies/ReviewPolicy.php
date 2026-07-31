<?php

namespace App\Policies;

use App\Models\Interaction;
use App\Models\User;

/**
 * Phase 15C — Review Domain and Submission. `submit()` is the only ability
 * App\Services\ReviewService actually calls this Slice — no view/hide/
 * restore ability exists yet (future moderation Slice).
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
 */
class ReviewPolicy
{
    public function submit(User $actor, Interaction $interaction): bool
    {
        return $this->isParticipant($actor, $interaction);
    }

    private function isParticipant(User $actor, Interaction $interaction): bool
    {
        return $actor->isActive()
            && ($actor->id === $interaction->owner_id || $actor->id === $interaction->requester_id);
    }
}
