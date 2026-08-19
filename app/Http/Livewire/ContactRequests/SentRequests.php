<?php

namespace App\Http\Livewire\ContactRequests;

use App\Exceptions\ContactRequest\ContactRequestException;
use App\Exceptions\UserBlock\UserBlockException;
use App\Http\Livewire\Concerns\RedirectsToOnboarding;
use App\Models\ContactRequest;
use App\Models\User;
use App\Models\UserBlock;
use App\Services\ContactRequestService;
use App\Services\UserBlockService;
use App\Support\MaintenanceMode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Phase 13C-2 — "Sent Contact Requests": lists only ContactRequest rows
 * whose requester_id is the current authenticated user. See
 * App\Http\Livewire\ContactRequests\ReceivedRequests's docblock for the
 * full design rationale (scoped re-read before every action, maintenance
 * mode handling, privacy) — this class mirrors it exactly, scoped to
 * requester_id instead of owner_id, and exposes cancel() instead of
 * accept()/decline().
 *
 * Phase 13D — reveal(). Populates $revealedContacts[$contactRequestId]
 * with whatever App\Services\ContactRequestService::releasedContact()
 * authorizes and returns for that one row, on demand — nothing is
 * fetched or rendered speculatively for every accepted row on page load,
 * only for the specific request the user explicitly clicked "reveal" on.
 * This method decides nothing about who may see what: the Service (via
 * ContactRequestPolicy::viewContactDetails()) is the sole authority, this
 * method only re-reads the row scoped to the current requester (same
 * "never trust a stale id" pattern as cancel()) and stores whatever comes
 * back.
 *
 * Deliberately does NOT call MaintenanceMode::abortIfBlockingCurrentActor()
 * — unlike cancel(), reveal() makes no state change at all, and accepted
 * contact information is allowed to remain read-only during maintenance
 * mode per the approved convention (the page's own GET load is still
 * fully blocked like every other authenticated "my X" page, unchanged
 * from 13C-2 — this only affects a user who already had the page open
 * before maintenance began).
 */
class SentRequests extends Component
{
    use WithPagination, RedirectsToOnboarding;

    public array $revealedContacts = [];

    public function cancel(ContactRequestService $contactRequestService, int $contactRequestId): void
    {
        MaintenanceMode::abortIfBlockingCurrentActor();

        $contactRequest = ContactRequest::query()
            ->where('requester_id', Auth::id())
            ->findOrFail($contactRequestId);

        try {
            $contactRequestService->cancel(Auth::user(), $contactRequest);
        } catch (AuthorizationException) {
            $this->addError('contact_request', __('contact_requests.not_authorized'));

            return;
        } catch (ContactRequestException $e) {
            $this->addError('contact_request', __('contact_requests.'.$e->reason));

            return;
        }

        session()->flash('contact_request_status', __('contact_requests.cancel_success'));
    }

    /**
     * Phase 15B-B1 — releasedContact() now also independently re-checks
     * block status (App\Services\ContactRequestService::guardNotBlocked())
     * and throws ContactRequestException('blocked') if either party has
     * blocked the other, even for a request accepted long before any block
     * existed — "never reveal contact details while either direction is
     * actively blocked" (approved requirement). That reason is caught here
     * exactly like every other ContactRequestException reason already is
     * throughout this project — mapped to a safe `contact_requests.blocked`
     * message, never left uncaught.
     */
    public function reveal(ContactRequestService $contactRequestService, int $contactRequestId): void
    {
        // Kolehchi registration redesign Slice 5 — same onboarding gate as
        // Advertisements\Show::requestContact(), applied to the contact
        // disclosure step itself (ContactRequestPolicy::viewContactDetails(),
        // via User::isActiveForPlatform()). Extremely rare to actually
        // trigger in practice (create() already requires full onboarding
        // before a request can exist at all, and nothing in this codebase
        // ever un-completes a user's onboarding after the fact), but the
        // gate must hold regardless — "protected contact disclosure cannot
        // bypass gating" — and the Policy/Service call below still enforces
        // it unconditionally even if this redirect is ever skipped.
        if ($this->redirectToOnboardingIfIncomplete(Auth::user())) {
            return;
        }

        $contactRequest = ContactRequest::query()
            ->where('requester_id', Auth::id())
            ->findOrFail($contactRequestId);

        try {
            $this->revealedContacts[$contactRequestId] = $contactRequestService->releasedContact(Auth::user(), $contactRequest);
        } catch (AuthorizationException) {
            $this->addError('contact_request', __('contact_requests.not_authorized'));
        } catch (ContactRequestException $e) {
            $this->addError('contact_request', __('contact_requests.'.$e->reason));
        }
    }

    /**
     * Phase 15B-B1 — blocks the owner of any request in this list. See
     * App\Http\Livewire\ContactRequests\ReceivedRequests::blockUser()'s
     * docblock for the shared design (this is its exact mirror, scoped to
     * the owner rather than the requester).
     */
    public function blockUser(UserBlockService $userBlockService, int $userId): void
    {
        MaintenanceMode::abortIfBlockingCurrentActor();

        $target = User::findOrFail($userId);

        try {
            $userBlockService->block(Auth::user(), $target);
        } catch (AuthorizationException) {
            $this->addError('block', __('blocks.not_authorized'));

            return;
        } catch (UserBlockException $e) {
            $this->addError('block', __('blocks.'.$e->reason));

            return;
        }

        session()->flash('block_status', __('blocks.block_success'));
    }

    public function unblockUser(UserBlockService $userBlockService, int $userId): void
    {
        MaintenanceMode::abortIfBlockingCurrentActor();

        $target = User::findOrFail($userId);

        try {
            $userBlockService->unblock(Auth::user(), $target);
        } catch (AuthorizationException) {
            $this->addError('block', __('blocks.not_authorized'));

            return;
        } catch (UserBlockException $e) {
            $this->addError('block', __('blocks.'.$e->reason));

            return;
        }

        session()->flash('block_status', __('blocks.unblock_success'));
    }

    public function render()
    {
        $contactRequests = ContactRequest::query()
            ->where('requester_id', Auth::id())
            ->with(['advertisement:id,title', 'owner:id,name'])
            ->latest()
            ->paginate(10);

        $blockedUserIds = UserBlock::query()
            ->where('status', 'active')
            ->where(function ($query) {
                $query->where('blocker_id', Auth::id())->orWhere('blocked_id', Auth::id());
            })
            ->get()
            ->map(fn (UserBlock $block) => $block->blocker_id === Auth::id() ? $block->blocked_id : $block->blocker_id)
            ->all();

        return view('livewire.contact-requests.sent-requests', [
            'contactRequests' => $contactRequests,
            'blockedUserIds' => $blockedUserIds,
        ])->layout('layouts.app');
    }
}
