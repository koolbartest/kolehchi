<?php

namespace App\Http\Livewire\Interactions;

use App\Enums\ReportCategory;
use App\Exceptions\Interaction\InteractionException;
use App\Exceptions\Report\ReportException;
use App\Exceptions\Review\ReviewException;
use App\Http\Concerns\RateLimitsSensitiveActions;
use App\Models\Interaction;
use App\Models\Review;
use App\Services\InteractionService;
use App\Services\ReportService;
use App\Services\ReviewService;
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
 *
 * Phase 15C — adds submitReview(): the participant-facing entry point for
 * App\Services\ReviewService::submit(), the final required Phase 15C Slice.
 * Reuses the exact same per-row array-property/toggle pattern as
 * $disputeReasons/$reportCategories above ($reviewRatings/$reviewBodies,
 * keyed by interaction id) and ownedInteraction() for the same row-scoping
 * guarantee — an id belonging to another user's Interaction 404s before
 * ReviewService is ever reached, so "outsiders and staff cannot submit on
 * behalf of users" holds even under a crafted direct call, on top of
 * ReviewService's own independent Gate + guardActorIsParticipant() checks
 * (see that Service's docblock). submitReview() decides nothing about
 * rating/body validity, completion state, or duplicate submission — those
 * are entirely ReviewService's job; this method only re-scopes the target
 * row, calls submit(), and maps AuthorizationException/ReviewException to a
 * safe, localized message, exactly like confirm()/cancel()/dispute()/
 * reportInteraction() above.
 *
 * render() eager-loads `reviews`, scoped to `where('reviewer_id',
 * Auth::id())` — never the counterpart's own Review — so each participant
 * only ever sees their own submitted Review in this context (approved
 * requirement). A non-empty result there is what the view uses to decide
 * "already submitted" (render a safe summary, never the form again) vs.
 * "not yet submitted" (render the form, only once the Interaction is
 * `completed` — InteractionStatus::Completed, never `active`/`disputed`/
 * `cancelled`).
 *
 * Phase 15D-C — adds reportReview(): the participant-facing entry point for
 * reporting a Review received about them, wiring up the Review-target
 * reportability App\Services\ReportService/App\Policies\ReportPolicy
 * already supported since Phase 15D-A but had no UI caller for. render()
 * additionally eager-loads `receivedReviews`, scoped to `where('reviewee_id',
 * Auth::id())` (see App\Models\Interaction::receivedReviews()'s own docblock
 * for why this is a second relation rather than an alias) — a non-empty
 * result there is both what the view renders as "a review was written about
 * you" and, by construction, the only Review a participant can ever pass to
 * reportReview() without hitting reviewAboutCurrentUser()'s 404 guard, so
 * the reviewer never sees (or can successfully invoke) a Report control for
 * their own authored Review, and neither can an outsider.
 */
class MyInteractions extends Component
{
    use WithPagination;
    use RateLimitsSensitiveActions;

    public array $disputeReasons = [];

    public ?int $disputingInteractionId = null;

    public array $reportCategories = [];

    public array $reportExplanations = [];

    public ?int $reportingInteractionId = null;

    public array $reviewRatings = [];

    public array $reviewBodies = [];

    public ?int $reviewingInteractionId = null;

    public array $reviewReportCategories = [];

    public array $reviewReportExplanations = [];

    public ?int $reportingReviewId = null;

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

    /**
     * Phase 15D-B — rate-limited via App\Http\Concerns\RateLimitsSensitiveActions
     * using the same 'report:'.$actor->id key and 10-per-60s limit as
     * App\Http\Livewire\Advertisements\Show::submitAdvertisementReport()/
     * submitUserReport() — the three Report-submission surfaces
     * deliberately share one per-user budget rather than three independent
     * ones, since a spammer could otherwise exhaust rate limiting on one
     * surface and continue unthrottled on another.
     */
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

        $this->ensureActionIsNotRateLimited('report:'.Auth::id(), 10, 60);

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

    /**
     * Toggles the inline Review form open/closed — pure UI state, not a
     * state-changing action, mirroring toggleDisputeForm()/
     * toggleReportForm()'s identical reasoning for why this does not call
     * MaintenanceMode::abortIfBlockingCurrentActor().
     */
    public function toggleReviewForm(int $interactionId): void
    {
        $this->reviewingInteractionId = $this->reviewingInteractionId === $interactionId ? null : $interactionId;
    }

    /**
     * $rating is cast to int from the raw wire:model-bound select value (an
     * empty/unselected option casts to 0) and passed straight to
     * ReviewService::submit() without any range pre-check here — an
     * out-of-range value is rejected by that Service's own validation
     * ('rating_invalid'), never duplicated in this Component (approved
     * requirement: "do not duplicate business logic in Livewire"). Same for
     * $body's max-length — ReviewService::submit() is the sole source of
     * truth; the textarea's `maxlength="2000"` attribute in the view is
     * client-side UX only, not enforcement.
     */
    public function submitReview(ReviewService $reviewService, int $interactionId): void
    {
        MaintenanceMode::abortIfBlockingCurrentActor();

        $interaction = $this->ownedInteraction($interactionId);
        $rating = (int) ($this->reviewRatings[$interactionId] ?? 0);
        $body = $this->reviewBodies[$interactionId] ?? null;

        try {
            $reviewService->submit(Auth::user(), $interaction, $rating, $body ?: null);
        } catch (AuthorizationException) {
            $this->addError('review', __('reviews.not_authorized'));

            return;
        } catch (ReviewException $e) {
            $this->addError('review', __('reviews.'.$e->reason));

            return;
        }

        unset($this->reviewRatings[$interactionId], $this->reviewBodies[$interactionId]);
        $this->reviewingInteractionId = null;

        session()->flash('interaction_status', __('reviews.submit_success'));
    }

    /**
     * Toggles the inline Report form for a Review received by the current
     * user open/closed — pure UI state, mirroring toggleReportForm()/
     * toggleReviewForm()'s identical reasoning for why this does not call
     * MaintenanceMode::abortIfBlockingCurrentActor().
     */
    public function toggleReviewReportForm(int $reviewId): void
    {
        $this->reportingReviewId = $this->reportingReviewId === $reviewId ? null : $reviewId;
    }

    /**
     * Phase 15D-C — the participant-facing entry point for reporting a
     * Review, reusing the exact same ReportService::submit()/ReportPolicy/
     * exception-mapping/rate-limit machinery as reportInteraction() above,
     * including the same shared 'report:'.$actor->id rate-limit budget.
     *
     * reviewAboutCurrentUser() (not ownedInteraction()) is what scopes this
     * action: it re-reads the Review row itself, constrained to
     * `reviewee_id = Auth::id()`, before ReportService/ReportPolicy is ever
     * reached — a review the caller did not receive (including their own
     * authored Review, where they are the reviewer, not the reviewee) 404s
     * here exactly like ownedInteraction() already does for every other
     * action in this class, on top of ReportPolicy::canReportReview()'s own
     * independent `reviewee_id` check inside ReportService::submit().
     */
    public function reportReview(ReportService $reportService, int $reviewId): void
    {
        MaintenanceMode::abortIfBlockingCurrentActor();

        $review = $this->reviewAboutCurrentUser($reviewId);
        $category = ReportCategory::tryFrom((string) ($this->reviewReportCategories[$reviewId] ?? ''));

        if (! $category) {
            $this->addError('review_report', __('reports.category_required'));

            return;
        }

        $explanation = $this->reviewReportExplanations[$reviewId] ?? null;

        $this->ensureActionIsNotRateLimited('report:'.Auth::id(), 10, 60);

        try {
            $reportService->submit(Auth::user(), $review, $category, $explanation ?: null);
        } catch (AuthorizationException) {
            $this->addError('review_report', __('reports.not_authorized'));

            return;
        } catch (ReportException $e) {
            $this->addError('review_report', __('reports.'.$e->reason));

            return;
        }

        unset($this->reviewReportCategories[$reviewId], $this->reviewReportExplanations[$reviewId]);
        $this->reportingReviewId = null;

        session()->flash('interaction_status', __('reports.submit_success'));
    }

    private function ownedInteraction(int $interactionId): Interaction
    {
        return $this->scopedToCurrentUser()->findOrFail($interactionId);
    }

    private function reviewAboutCurrentUser(int $reviewId): Review
    {
        return Review::query()->where('reviewee_id', Auth::id())->findOrFail($reviewId);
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
                'reviews' => fn ($query) => $query->where('reviewer_id', Auth::id()),
                'receivedReviews' => fn ($query) => $query->where('reviewee_id', Auth::id()),
            ])
            ->latest()
            ->paginate(10);

        return view('livewire.interactions.my-interactions', ['interactions' => $interactions])
            ->layout('layouts.app');
    }
}
