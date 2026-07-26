<?php

namespace App\Http\Livewire\ContactRequests;

use App\Exceptions\ContactRequest\ContactRequestException;
use App\Models\ContactRequest;
use App\Services\ContactRequestService;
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
    use WithPagination;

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

    public function reveal(ContactRequestService $contactRequestService, int $contactRequestId): void
    {
        $contactRequest = ContactRequest::query()
            ->where('requester_id', Auth::id())
            ->findOrFail($contactRequestId);

        try {
            $this->revealedContacts[$contactRequestId] = $contactRequestService->releasedContact(Auth::user(), $contactRequest);
        } catch (AuthorizationException) {
            $this->addError('contact_request', __('contact_requests.not_authorized'));
        }
    }

    public function render()
    {
        $contactRequests = ContactRequest::query()
            ->where('requester_id', Auth::id())
            ->with(['advertisement:id,title', 'owner:id,name'])
            ->latest()
            ->paginate(10);

        return view('livewire.contact-requests.sent-requests', ['contactRequests' => $contactRequests])
            ->layout('layouts.app');
    }
}
