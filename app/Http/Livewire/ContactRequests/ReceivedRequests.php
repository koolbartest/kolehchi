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
 * Phase 13C-2 — "Received Contact Requests": lists only ContactRequest rows
 * whose owner_id is the current authenticated user. The query is always
 * explicitly scoped with where('owner_id', Auth::id()) directly here (no
 * shared QueryService exists for this domain yet), the same pattern
 * MyAdvertisements uses for its own user_id filter.
 *
 * accept()/decline() decide nothing about whether a transition is legal —
 * that is entirely ContactRequestService's/ContactRequestPolicy's job (see
 * that Service's docblock). This class only: (1) re-reads the target row
 * scoped to the current actor's owner_id — never trusting a stale Livewire
 * public property, and never unscoped, so any id belonging to another
 * user's request 404s before the Service/Policy is even reached; (2) maps
 * the two exceptions that method can throw (AuthorizationException,
 * ContactRequestException) to a safe, localized message, exactly like
 * App\Http\Livewire\Advertisements\Show::requestContact() already does;
 * (3) calls MaintenanceMode::abortIfBlockingCurrentActor() as the very
 * first line of each action — this component deliberately does not `use
 * BlocksDuringMaintenance`, so the read-only list itself stays viewable
 * during maintenance mode; only accept()/decline() are blocked.
 *
 * Never touches phone/telegram_username anywhere in this class or its
 * view — only requester->id/name are ever read (see the model's own
 * privacy conventions already established in Phase 13A/13B).
 */
class ReceivedRequests extends Component
{
    use WithPagination;

    public function accept(ContactRequestService $contactRequestService, int $contactRequestId): void
    {
        MaintenanceMode::abortIfBlockingCurrentActor();

        $contactRequest = ContactRequest::query()
            ->where('owner_id', Auth::id())
            ->findOrFail($contactRequestId);

        try {
            $contactRequestService->accept(Auth::user(), $contactRequest);
        } catch (AuthorizationException) {
            $this->addError('contact_request', __('contact_requests.not_authorized'));

            return;
        } catch (ContactRequestException $e) {
            $this->addError('contact_request', __('contact_requests.'.$e->reason));

            return;
        }

        session()->flash('contact_request_status', __('contact_requests.accept_success'));
    }

    public function decline(ContactRequestService $contactRequestService, int $contactRequestId): void
    {
        MaintenanceMode::abortIfBlockingCurrentActor();

        $contactRequest = ContactRequest::query()
            ->where('owner_id', Auth::id())
            ->findOrFail($contactRequestId);

        try {
            $contactRequestService->decline(Auth::user(), $contactRequest);
        } catch (AuthorizationException) {
            $this->addError('contact_request', __('contact_requests.not_authorized'));

            return;
        } catch (ContactRequestException $e) {
            $this->addError('contact_request', __('contact_requests.'.$e->reason));

            return;
        }

        session()->flash('contact_request_status', __('contact_requests.decline_success'));
    }

    public function render()
    {
        $contactRequests = ContactRequest::query()
            ->where('owner_id', Auth::id())
            ->with(['advertisement:id,title', 'requester:id,name'])
            ->latest()
            ->paginate(10);

        return view('livewire.contact-requests.received-requests', ['contactRequests' => $contactRequests])
            ->layout('layouts.app');
    }
}
