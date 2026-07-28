<?php

namespace App\Http\Livewire\Admin;

use App\Exceptions\Interaction\InteractionException;
use App\Models\Interaction;
use App\Services\InteractionService;
use App\Support\MaintenanceMode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/**
 * Phase 14D — single-dispute detail view and the only place any staff
 * dispute resolution happens. mount() authorizes on `viewDisputes` (the
 * class-level reviewer ability), not the instance-level `view` ability —
 * InteractionPolicy::view() also grants the owner/requester access to
 * their own record, and this page is reviewer-only, so the class-level
 * check is what actually keeps a participant out (on top of the
 * `admin.staff` route middleware, which is only a coarse role filter —
 * see routes/web.php), mirroring TravelerVerificationReview exactly.
 *
 * resolveAsCompleted()/resolveAsCancelled() validate $resolutionReason
 * (required, min:10, max:1000 — no existing staff-authored-reason
 * convention in this codebase is this strict, since
 * TravelerVerificationReview::reject()/UserManagement::suspend()/ban()
 * are all nullable/max:500; this rule was explicitly approved for this
 * Slice instead, matching Interaction's own dispute() participant-reason
 * rule) via $this->validate() — still following the staff-authored
 * pattern of validating *in the component*, not inside InteractionService
 * (unlike dispute(), which validates server-side in the Service since its
 * submitter is an untrusted end user rather than authorized staff) — call
 * MaintenanceMode::abortIfBlockingCurrentActor() before touching the
 * Service, exactly once per action. Deliberately does NOT `use
 * BlocksDuringMaintenance` (unlike TravelerVerificationModeration/Review):
 * the initial GET page load is already blocked for every non-owner/
 * super_admin actor by the global App\Http\Middleware\CheckMaintenanceMode
 * middleware (this route is not in that middleware's exemption list) with
 * no trait needed — the trait's only additional effect would be blocking
 * a subsequent Livewire action on an already-open page, which the inline
 * guard below already does explicitly and more predictably for a
 * mutating-action page, matching App\Http\Livewire\ContactRequests\
 * ReceivedRequests/SentRequests and App\Http\Livewire\Interactions\
 * MyInteractions's identical convention. Then delegate to
 * InteractionService — which independently re-checks authorization, the
 * participant-exclusion rule, and the `disputed`-only transition rule
 * (see that Service's docblock). This Component decides nothing about who
 * may resolve or which outcome is valid; it only renders what the
 * Service/Policy already decided and maps the two exceptions it can throw
 * (AuthorizationException, InteractionException) to a safe, localized
 * message — the same pattern App\Http\Livewire\ContactRequests\
 * ReceivedRequests/SentRequests and App\Http\Livewire\Interactions\
 * MyInteractions already use.
 *
 * Never reads or renders phone/telegram_username anywhere in this class
 * or its view — Interaction has no such column, and only
 * owner:id,name/requester:id,name are ever loaded.
 */
class InteractionDisputeReview extends Component
{
    public Interaction $interaction;

    public string $resolutionReason = '';

    public function mount(Interaction $interaction): void
    {
        Gate::authorize('viewDisputes', Interaction::class);

        $this->interaction = $interaction->load(['contactRequest.advertisement', 'owner', 'requester', 'resolvedBy']);
    }

    public function resolveAsCompleted(InteractionService $interactionService): void
    {
        $this->resolve($interactionService, 'resolveDisputeAsCompleted', 'resolved_completed');
    }

    public function resolveAsCancelled(InteractionService $interactionService): void
    {
        $this->resolve($interactionService, 'resolveDisputeAsCancelled', 'resolved_cancelled');
    }

    private function resolve(InteractionService $interactionService, string $serviceMethod, string $successStatusKey): void
    {
        $this->validate(['resolutionReason' => ['required', 'string', 'min:10', 'max:1000']]);

        MaintenanceMode::abortIfBlockingCurrentActor();

        try {
            $interactionService->{$serviceMethod}(Auth::user(), $this->interaction, $this->resolutionReason);
        } catch (AuthorizationException) {
            $this->addError('interaction_dispute', __('admin.interaction_dispute_not_authorized'));

            return;
        } catch (InteractionException $e) {
            $this->addError('interaction_dispute', __('admin.interaction_dispute_'.$e->reason));

            return;
        }

        $this->resolutionReason = '';
        $this->refreshInteraction();
        session()->flash('interaction_dispute_status', $successStatusKey);
    }

    private function refreshInteraction(): void
    {
        $this->interaction = $this->interaction->fresh(['contactRequest.advertisement', 'owner', 'requester', 'resolvedBy']);
    }

    public function render()
    {
        return view('livewire.admin.interaction-dispute-review')->layout('layouts.admin');
    }
}
