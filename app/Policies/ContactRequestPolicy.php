<?php

namespace App\Policies;

use App\Models\Advertisement;
use App\Models\User;

/**
 * Phase 13A — only the `create` ability exists so far (no accept/decline/
 * cancel ability yet; those belong to whichever slice actually implements
 * those transitions).
 *
 * `create()` takes the target Advertisement as its second argument
 * (`Gate::authorize('create', [ContactRequest::class, $advertisement])`),
 * the same "ability + related model" shape already used throughout this
 * project's Policies wherever an action's legality depends on a specific
 * related record, not just the actor's own role.
 *
 * Self-request rejection ("cannot request contact for your own
 * advertisement") lives here, not as a RuntimeException in
 * ContactRequestService — this is an identity/relationship-based
 * authorization decision (does *this* actor have standing to act on *this*
 * advertisement), exactly the same category of check
 * AdvertisementPolicy::update() already makes for ownership, not a
 * business-rule state check like "is it currently published."
 *
 * isActive() is checked here for defense in depth, but
 * ContactRequestService::request() independently re-checks it too (via
 * its own guardActorIsActive()) for the exact same documented reason
 * AdvertisementService/TravelerVerificationService already do: AppServiceProvider's
 * Gate::before bypasses every ability string not in its
 * $selfActionSensitiveAbilities exclusion list for owner/super_admin,
 * regardless of which Policy or model it would have routed to — 'create'
 * is not in that list, so a banned/suspended owner/super_admin could
 * otherwise bypass this check entirely through that global shortcut. The
 * Service's independent guard is the one that actually protects against
 * that; this Policy method still documents/enforces the same rule for any
 * ordinary (non-owner/non-super_admin) caller.
 */
class ContactRequestPolicy
{
    public function create(User $actor, Advertisement $advertisement): bool
    {
        if (! $actor->isActive()) {
            return false;
        }

        return $actor->id !== $advertisement->user_id;
    }
}
