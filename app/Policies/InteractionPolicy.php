<?php

namespace App\Policies;

use App\Models\Interaction;
use App\Models\User;

/**
 * Phase 14A added `view`, the first ability defined here. Phase 14B added
 * confirmCompletion/cancel/dispute (participant-only). Phase 14D adds
 * viewDisputes (class-level, staff-only — the reviewer queue) and
 * resolveDispute (instance-level, staff-only AND never the Interaction's
 * own owner/requester, even if that person also holds a staff role) —
 * mirrors TravelerVerificationPolicy's viewAnyStatus/canModerate split
 * exactly: the class-level ability is what keeps a participant who would
 * otherwise pass an instance-level check on their own record out of the
 * reviewer surface entirely (see App\Http\Livewire\Admin\
 * InteractionDisputeModeration/Review's docblocks).
 *
 * canModerate() intentionally does NOT grant `admin` a default pass —
 * mirrors TravelerVerificationPolicy::canModerate(), not
 * AdvertisementPolicy::canModerate() — via the same reasoning: resolving a
 * dispute is a judgment call about two specific users' conduct, not a
 * routine content decision, so it is gated by the explicit
 * `resolve-interaction-disputes` permission (RoleSeeder) independently of
 * the `admin` role. owner/super_admin still get access, both via the
 * explicit hasAnyRole() check below and via the global Gate::before bypass
 * in AppServiceProvider.
 *
 * isActive()/isParticipant() are checked here for defense in depth, for
 * the exact same documented reason ContactRequestPolicy already does:
 * AppServiceProvider's Gate::before bypasses every ability string not in
 * its $selfActionSensitiveAbilities exclusion list for owner/super_admin —
 * none of these six abilities are in that list. This matters especially
 * for resolveDispute(): an owner/super_admin who happens to also be a
 * participant in this specific Interaction would otherwise slip through
 * that global bypass and resolve their own dispute, which is exactly what
 * the explicit `$actor->id !== $interaction->owner_id && ... requester_id`
 * check below prevents — App\Services\InteractionService::
 * resolveDisputeAsCompleted()/resolveDisputeAsCancelled() independently
 * re-run this same check for the same reason (see that Service's
 * docblock).
 */
class InteractionPolicy
{
    public function view(User $actor, Interaction $interaction): bool
    {
        return $this->isParticipant($actor, $interaction);
    }

    public function confirmCompletion(User $actor, Interaction $interaction): bool
    {
        return $this->isParticipant($actor, $interaction);
    }

    public function cancel(User $actor, Interaction $interaction): bool
    {
        return $this->isParticipant($actor, $interaction);
    }

    public function dispute(User $actor, Interaction $interaction): bool
    {
        return $this->isParticipant($actor, $interaction);
    }

    /**
     * Phase 14D — consumed by the class-level authorization check in
     * App\Http\Livewire\Admin\InteractionDisputeModeration::mount() and
     * InteractionDisputeReview::mount(), and by the admin sidebar nav-link
     * visibility check (resources/views/layouts/admin.blade.php).
     */
    public function viewDisputes(User $actor): bool
    {
        return $this->canModerate($actor);
    }

    public function resolveDispute(User $actor, Interaction $interaction): bool
    {
        if ($actor->id === $interaction->owner_id || $actor->id === $interaction->requester_id) {
            return false;
        }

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
            || $actor->can('resolve-interaction-disputes');
    }
}
