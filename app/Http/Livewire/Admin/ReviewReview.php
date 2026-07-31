<?php

namespace App\Http\Livewire\Admin;

use App\Exceptions\Review\ReviewException;
use App\Models\Review;
use App\Services\ReviewService;
use App\Support\MaintenanceMode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/**
 * Phase 15C — Review Staff Moderation. Single-review detail view and the
 * only place any Review moderation mutation happens in this UI. mount()
 * authorizes on `viewAny` (the class-level reviewer ability), not an
 * instance-level ability — there is no instance-level `view` ability at all
 * in this Slice (participant-facing review viewing is out of scope), so the
 * class-level check is what actually keeps a review's own reviewer/reviewee
 * out (on top of the `admin.staff` route middleware, which is only a coarse
 * role filter — see routes/web.php), mirroring ReportReview exactly.
 *
 * hide()/restore() decide nothing about who may act or which transition is
 * valid — that is entirely ReviewService's/ReviewPolicy's job. This
 * Component only: (1) calls MaintenanceMode::abortIfBlockingCurrentActor()
 * as the very first line of each action (mirrors ReportReview's identical
 * precedent — deliberately does NOT `use BlocksDuringMaintenance`); (2)
 * validates $hiddenReason (required, max:1000 — this Slice's one deviation
 * from Report's optional-resolutionNotes convention, since "required
 * moderation reason" is an approved authoritative rule; see
 * ReviewService::hide()'s own docblock for why the Service *also*
 * independently re-validates it, unlike Report's caller-only convention);
 * (3) delegates to ReviewService, which independently re-checks
 * authorization and the transition rule; (4) maps the two exceptions it can
 * throw (AuthorizationException, ReviewException) to a safe, localized
 * message, exactly like every other admin review page in this project.
 *
 * Never reads or renders phone/telegram_username/identity documents/
 * released contact details anywhere in this class or its view — only
 * reviewer:id,name, reviewee:id,name, the parent Interaction (rendered
 * type-safely by the view — status plus participant names only, never
 * phone/Telegram, mirroring ReportReview's own Interaction-target
 * rendering), and hiddenBy:id,name are ever eager-loaded.
 */
class ReviewReview extends Component
{
    public Review $review;

    public string $hiddenReason = '';

    public function mount(Review $review): void
    {
        Gate::authorize('viewAny', Review::class);

        $this->review = $this->loadReview($review);
    }

    public function hide(ReviewService $reviewService): void
    {
        $this->validate(['hiddenReason' => ['required', 'string', 'max:1000']]);

        MaintenanceMode::abortIfBlockingCurrentActor();

        try {
            $reviewService->hide(Auth::user(), $this->review, $this->hiddenReason);
        } catch (AuthorizationException) {
            $this->addError('review_moderation', __('admin.review_not_authorized'));

            return;
        } catch (ReviewException $e) {
            $this->addError('review_moderation', __('admin.review_'.$e->reason));

            return;
        }

        $this->hiddenReason = '';
        $this->review = $this->loadReview($this->review->fresh());
        session()->flash('review_moderation_status', 'hidden');
    }

    public function restore(ReviewService $reviewService): void
    {
        MaintenanceMode::abortIfBlockingCurrentActor();

        try {
            $reviewService->restore(Auth::user(), $this->review);
        } catch (AuthorizationException) {
            $this->addError('review_moderation', __('admin.review_not_authorized'));

            return;
        } catch (ReviewException $e) {
            $this->addError('review_moderation', __('admin.review_'.$e->reason));

            return;
        }

        $this->review = $this->loadReview($this->review->fresh());
        session()->flash('review_moderation_status', 'restored');
    }

    private function loadReview(Review $review): Review
    {
        return $review->load(['reviewer:id,name', 'reviewee:id,name', 'interaction', 'interaction.owner:id,name', 'interaction.requester:id,name', 'hiddenBy:id,name']);
    }

    public function render()
    {
        return view('livewire.admin.review-review')->layout('layouts.admin');
    }
}
