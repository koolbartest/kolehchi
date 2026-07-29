<?php

namespace App\Http\Livewire\Interactions;

use App\Enums\ReportCategory;
use App\Exceptions\Interaction\InteractionException;
use App\Exceptions\Report\ReportException;
use App\Models\Interaction;
use App\Services\InteractionService;
use App\Services\ReportService;
use App\Support\MaintenanceMode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Phase 14C — "My Interactions": the single unified authenticated page
 * showing every Interaction where the current user is either owner_id or
 * requester_id (never a separate inbox/outbox pair, unlike ContactRequest's
 * Received/Sent — an explicit, approved Phase 14C decision). Mirrors
 * App\Http\Livewire\ContactRequests\ReceivedRequests/SentRequests's exact
 * design: every action re-reads its target row through ownedInteraction(),
 * a query scoped to (owner_id = me OR requester_id = me), never trusting a
 * stale Livewire property or the route/route-model-binding — an id
 * belonging to another user's Interaction 404s before
 * InteractionPolicy/InteractionService is ever reached, satisfying "a user
 * must never see an Interaction where they are neither owner nor
 * requester" even under a crafted direct call.
 *
 * confirm()/cancel()/dispute() decide nothing about whether a transition is
 * legal — that is entirely App\Services\InteractionService's/
 * App\Policies\InteractionPolicy's job (see that Service's docblock for the
 * full confirm/cancel/dispute rules). This class only: (1) re-reads and
 * scopes the target row as above; (2) maps the two exceptions those methods
 * can throw (AuthorizationException, InteractionException) to a safe,
 * localized message, exactly like ReceivedRequests/SentRequests already do
 * for ContactRequestException; (3) calls
 * MaintenanceMode::abortIfBlockingCurrentActor() as the very first line of
 * each state-changing action — this component deliberately does not `use
 * BlocksDuringMaintenance`, so the read-only list itself stays viewable
 * during maintenance mode for an already-open page; only confirm()/
 * cancel()/dispute() are blocked. The page's own GET load is still fully
 * blocked like every other authenticated "my X" page via
 * App\Http\Middleware\CheckMaintenanceMode (this route is not in that
 * middleware's exemption list).
 *
 * dispute()'s reason is read from $disputeReasons, a per-row array
 * property keyed by interaction id (the same wire:model-bound array-
 * property pattern already used by
 * App\Http\Livewire\Admin\UserManagement::$selectedRole and
 * App\Http\Livewire\ContactRequests\SentRequests::$revealedContacts), and
 * passed to InteractionService::dispute() verbatim — the required/min:10/
 * max:1000 validation rule is enforced exactly once, inside that Service,
 * never duplicated here.
 *
 * Never reads or renders phone/telegram_username anywhere in this class or
 * its view — Interaction has no such column at all (see that model's own
 * privacy docblock), and only owner:id,name / requester:id,name are ever
 * eager-loaded. Staff dispute resolution (Phase 14D) and Interaction
 * expiration are both out of scope and have no code path here.
 *
 * Phase 15B-B1 — adds reportInteraction(): any Interaction the current user
 * is a participant of may be reported regardless of status (active/
 * completed/disputed/cancelled — unlike dispute(), which only applies to an
 * `active` row), reusing the exact same per-row array-property pattern as
 * $disputeReasons/toggleDisputeForm() above, keyed by interaction id rather
 * than a single component-wide property, since this list page shows many
 * rows at once. Report is deliberately a distinct concept from dispute (see
 * App\Models\Interaction::reports()'s own docblock) — reporting never
 * changes the Interaction's own status/lifecycle.
 */
class MyInteractions extends Component
{
    use WithPagination;

    public array $disputeReasons = [];

    public ?int $disputingInteractionId = null;

    public array $reportCategories = [];

    public array $reportExplanations = [];

    public ?int $reportingInteractionId = null;

    public function confirm(InteractionService $interactionService, int $interactionId): void
    {
        MaintenanceMode::abortIfBlockingCurrentActor();

        $interaction = $this->ownedInteraction($interactionId);

        try {
            $interactionService->confirm(Auth::user(), $interaction);
        } catch (AuthorizationException) {
            $this->addError('interaction', __('interactions.not_authorized'));

            return;
        } catch (InteractionException $e) {
            $this->addError('interaction', __('interactions.'.$e->reason));

            return;
        }

        session()->flash('interaction_status', __('interactions.confirm_success'));
    }

    public function cancel(InteractionService $interactionService, int $interactionId): void
    {
        MaintenanceMode::abortIfBlockingCurrentActor();

        $interaction = $this->ownedInteraction($interactionId);

        try {
            $interactionService->cancel(Auth::user(), $interaction);
        } catch (AuthorizationException) {
            $this->addError('interaction', __('interactions.not_authorized'));

            return;
        } catch (InteractionException $e) {
            $this->addError('interaction', __('interactions.'.$e->reason));

            return;
        }

        session()->flash('interaction_status', __('interactions.cancel_success'));
    }

    /**
     * Toggles the inline dispute-reason form for one row open/closed — pure
     * UI state, not a state-changing action, so it deliberately does not
     * call MaintenanceMode::abortIfBlockingCurrentActor() (the same
     * reasoning SentRequests::reveal() documents for why a non-mutating
     * method is left callable while a page is already open).
     */
    public function toggleDisputeForm(int $interactionId): void
    {
        $this->disputingInteractionId = $this->disputingInteractionId === $interactionId ? null : $interactionId;
    }

    public function dispute(InteractionService $interactionService, int $interactionId): void
    {
        MaintenanceMode::abortIfBlockingCurrentActor();

        $interaction = $this->ownedInteraction($interactionId);
        $reason = (string) ($this->disputeReasons[$interactionId] ?? '');

        try {
            $interactionService->dispute(Auth::user(), $interaction, $reason);
        } catch (AuthorizationException) {
            $this->addError('interaction', __('interactions.not_authorized'));

            return;
        } catch (InteractionException $e) {
            $this->addError('interaction', __('interactions.'.$e->reason));

            return;
        }

        unset($this->disputeReasons[$interactionId]);
        $this->disputingInteractionId = null;

        session()->flash('interaction_status', __('interactions.dispute_success'));
    }

    public function toggleReportForm(int $interactionId): void
    {
        $this->reportingInteractionId = $this->reportingInteractionId === $interactionId ? null : $interactionId;
    }

    public function reportInteraction(ReportService $reportService, int $interactionId): void
    {
        MaintenanceMode::abortIfBlockingCurrentActor();

        $interaction = $this->ownedInteraction($interactionId);
        $category = ReportCategory::tryFrom((string) ($this->reportCategories[$interactionId] ?? ''));

        if (! $category) {
            $this->addError('report', __('reports.category_required'));

            return;
        }

        $explanation = $this->reportExplanations[$interactionId] ?? null;

        try {
            $reportService->submit(Auth::user(), $interaction, $category, $explanation ?: null);
        } catch (AuthorizationException) {
            $this->addError('report', __('reports.not_authorized'));

            return;
        } catch (ReportException $e) {
            $this->addError('report', __('reports.'.$e->reason));

            return;
        }

        unset($this->reportCategories[$interactionId], $this->reportExplanations[$interactionId]);
        $this->reportingInteractionId = null;

        session()->flash('interaction_status', __('reports.submit_success'));
    }

    private function ownedInteraction(int $interactionId): Interaction
    {
        return $this->scopedToCurrentUser()->findOrFail($interactionId);
    }

    private function scopedToCurrentUser(): Builder
    {
        return Interaction::query()->where(function ($query) {
            $query->where('owner_id', Auth::id())->orWhere('requester_id', Auth::id());
        });
    }

    public function render()
    {
        $interactions = $this->scopedToCurrentUser()
            ->with([
                'contactRequest.advertisement:id,title',
                'owner:id,name',
                'requester:id,name',
            ])
            ->latest()
            ->paginate(10);

        return view('livewire.interactions.my-interactions', ['interactions' => $interactions])
            ->layout('layouts.app');
    }
}
