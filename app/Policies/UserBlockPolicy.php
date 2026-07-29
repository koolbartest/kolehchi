<?php

namespace App\Policies;

use App\Models\User;

/**
 * Phase 15B-A — domain foundation. Both abilities take the target User
 * directly (via `Gate::authorize('block', [UserBlock::class, $target])` —
 * the same "ability + related model" shape ContactRequestPolicy::create()
 * already uses) rather than an existing UserBlock instance.
 *
 * `unblock()` deliberately does not need to inspect any UserBlock row to
 * enforce "only the blocker may unblock their own block": App\Services\
 * UserBlockService::unblock() only ever looks up a row filtered by
 * `blocker_id = $actor->id`, so there is structurally no row it could find
 * where $actor is anything other than the blocker — the ownership rule is
 * enforced by that query shape, not by this Policy.
 */
class UserBlockPolicy
{
    public function block(User $actor, User $target): bool
    {
        if (! $actor->isActive()) {
            return false;
        }

        return $actor->id !== $target->id;
    }

    public function unblock(User $actor, User $target): bool
    {
        if (! $actor->isActive()) {
            return false;
        }

        return $actor->id !== $target->id;
    }
}
