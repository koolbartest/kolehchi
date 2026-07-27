<?php

namespace App\Policies;

use App\Models\Interaction;
use App\Models\User;

/**
 * Phase 14A — foundation only. `view` is the sole ability defined here;
 * nothing in this Slice calls it yet (no Livewire/UI surface exists —
 * that is Phase 14C). It is added now, alongside the model/migration,
 * because App\Providers\AppServiceProvider::boot() registers this Policy
 * class at the same time (owner-approved convention), and a registered
 * Policy with zero abilities would be meaningless.
 *
 * confirmCompletion/dispute/cancel abilities are deliberately NOT added
 * here — they belong to Phase 14B, once those transitions actually exist.
 *
 * isActive() is checked here for defense in depth, for the exact same
 * documented reason ContactRequestPolicy already does: AppServiceProvider's
 * Gate::before bypasses every ability string not in its
 * $selfActionSensitiveAbilities exclusion list for owner/super_admin —
 * 'view' is not in that list.
 */
class InteractionPolicy
{
    public function view(User $actor, Interaction $interaction): bool
    {
        return $actor->isActive()
            && ($actor->id === $interaction->owner_id || $actor->id === $interaction->requester_id);
    }
}
