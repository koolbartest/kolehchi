<?php

namespace App\Policies;

use App\Models\Interaction;
use App\Models\User;

/**
 * Phase 14A added `view`, the first ability defined here. Phase 14B adds
 * confirmCompletion/cancel/dispute — still no Livewire/UI surface calls
 * any of them yet (that is Phase 14C); App\Services\InteractionService
 * is currently the only caller.
 *
 * Every ability requires the actor be an active participant (owner or
 * requester) of the specific Interaction — none of these four abilities
 * distinguish owner from requester the way ContactRequestPolicy's
 * accept/decline (owner-only) vs cancel (requester-only) do, since either
 * party may confirm/cancel/dispute per the approved Phase 14B rules.
 *
 * isActive() is checked here for defense in depth, for the exact same
 * documented reason ContactRequestPolicy already does: AppServiceProvider's
 * Gate::before bypasses every ability string not in its
 * $selfActionSensitiveAbilities exclusion list for owner/super_admin —
 * none of these four abilities are in that list.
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

    private function isParticipant(User $actor, Interaction $interaction): bool
    {
        return $actor->isActive()
            && ($actor->id === $interaction->owner_id || $actor->id === $interaction->requester_id);
    }
}
