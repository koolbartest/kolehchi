<?php

namespace App\Policies;

use App\Models\Advertisement;
use App\Models\ContactRequest;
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
 *
 * Kolehchi registration redesign Slice 5 — create() and
 * viewContactDetails() below now use User::isActiveForPlatform() (which
 * itself starts with the same isActive() check) instead of a bare
 * isActive(), so submitting a contact request and reading the disclosed
 * phone/email both require the same full onboarding standing as ad
 * creation. accept()/decline()/cancel() are deliberately left on bare
 * isActive() — unchanged, out of this slice's scope.
 */
class ContactRequestPolicy
{
    public function create(User $actor, Advertisement $advertisement): bool
    {
        if (! $actor->isActiveForPlatform()) {
            return false;
        }

        return $actor->id !== $advertisement->user_id;
    }

    /**
     * Phase 13C-1 — accept/decline are owner-only; cancel is requester-only.
     * `owner_id`/`requester_id` are immutable snapshots set once at
     * creation (see ContactRequest's own docblock), so checking them here
     * against the caller-supplied instance (before the Service's own
     * lockForUpdate() re-read) is safe — only `status`/`expires_at` can
     * change between this check and the transaction, and the Service
     * re-verifies those itself inside the lock. isActive() is checked here
     * for defense in depth for the same documented reason as create()
     * above; ContactRequestService independently re-guards it too.
     */
    public function accept(User $actor, ContactRequest $contactRequest): bool
    {
        return $this->isActiveOwner($actor, $contactRequest);
    }

    public function decline(User $actor, ContactRequest $contactRequest): bool
    {
        return $this->isActiveOwner($actor, $contactRequest);
    }

    public function cancel(User $actor, ContactRequest $contactRequest): bool
    {
        return $this->isActiveRequester($actor, $contactRequest);
    }

    /**
     * Phase 13D — requester-only, and only once the request has actually
     * transitioned to `accepted` (ContactRequest::isAccepted()): the
     * owner never needs this ability at all (they already see their own
     * phone/Telegram on their own profile page), and a pending/declined/
     * cancelled/expired request has nothing to disclose. isActive() is
     * checked here for defense in depth for the same documented reason as
     * every other ability above; ContactRequestService independently
     * re-guards it too via guardActorIsActive().
     */
    public function viewContactDetails(User $actor, ContactRequest $contactRequest): bool
    {
        return $actor->isActiveForPlatform()
            && $actor->id === $contactRequest->requester_id
            && $contactRequest->isAccepted();
    }

    protected function isActiveOwner(User $actor, ContactRequest $contactRequest): bool
    {
        return $actor->isActive() && $actor->id === $contactRequest->owner_id;
    }

    protected function isActiveRequester(User $actor, ContactRequest $contactRequest): bool
    {
        return $actor->isActive() && $actor->id === $contactRequest->requester_id;
    }
}
