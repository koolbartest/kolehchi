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
 */
class SentRequests extends Component
{
    use WithPagination;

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
