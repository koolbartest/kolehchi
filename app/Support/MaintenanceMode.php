<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Auth;

/**
 * Phase 13B — extracted out of
 * App\Http\Livewire\Concerns\BlocksDuringMaintenance (Phase 1) so a caller
 * that needs the exact same "is maintenance mode currently blocking this
 * actor" decision, without that trait's whole-component `bootXxx()` side
 * effect (which runs on *every* request to the component, including a
 * plain read-only page load), can reuse the identical check instead of
 * re-implementing it.
 *
 * BlocksDuringMaintenance itself now delegates here — its own behavior for
 * every existing consumer (Create, Edit, Register, ChangePassword, etc.)
 * is completely unchanged; this is a pure extraction, not a new rule.
 *
 * App\Http\Livewire\Advertisements\Show::requestContact() (Phase 13B) is
 * the first caller that needs the check at the action level only, leaving
 * the surrounding read-only page (guests must still be able to view
 * listings during maintenance) untouched.
 */
class MaintenanceMode
{
    public static function blocksCurrentActor(): bool
    {
        if (! (bool) Setting::value('maintenance_mode', false)) {
            return false;
        }

        $user = Auth::user();

        if ($user && collect($user->getRoleNames())->intersect(['owner', 'super_admin'])->isNotEmpty()) {
            return false;
        }

        return true;
    }

    public static function abortIfBlockingCurrentActor(): void
    {
        if (self::blocksCurrentActor()) {
            abort(503, __('common.maintenance_body'));
        }
    }
}
