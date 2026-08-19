<?php

namespace App\Http\Livewire\Concerns;

use App\Models\User;

/**
 * Kolehchi registration redesign Slice 5 — the single place a Livewire
 * component turns User::nextOnboardingStep() into an actual redirect +
 * flash message, used by every entry point to a sensitive action gated by
 * User::isActiveForPlatform() (Advertisements\Create::mount(),
 * TravelerVerifications\Create::mount(), Advertisements\Show::
 * requestContact()). This is a UX convenience only, proactively sending an
 * incomplete user to the right next step before they even see a form —
 * the actual, unbypassable enforcement is always isActiveForPlatform()
 * inside the relevant Policy/Service, which still runs (and still throws)
 * regardless of whether this trait ever ran. "Redirect to the correct
 * next step" is therefore never the security mechanism, only the UX one —
 * per the explicit product decision for this slice.
 *
 * The flash message set here is read/displayed on the *destination*
 * onboarding page (resources/views/auth/verify-email.blade.php,
 * livewire/profile/complete-profile.blade.php, link-telegram.blade.php,
 * activate-telegram.blade.php) — the same "action method flashes, next
 * page displays" convention every other session()->flash() call in this
 * codebase already follows (see e.g. Advertisements\Create::save()'s
 * advertisement_created_status).
 */
trait RedirectsToOnboarding
{
    /**
     * @return bool true if the user was incomplete and a redirect was
     *              issued (the caller must return immediately); false if
     *              the user is fully onboarded (or grandfathered) and the
     *              caller should proceed normally.
     */
    protected function redirectToOnboardingIfIncomplete(User $user): bool
    {
        $step = $user->nextOnboardingStep();

        if ($step === null) {
            return false;
        }

        session()->flash('onboarding_gate_message', __('onboarding.gate_message'));
        $this->redirect(route($step), navigate: true);

        return true;
    }
}
