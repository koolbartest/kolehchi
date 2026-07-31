<?php

namespace App\Http\Livewire\Admin;

use App\Models\Review;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Phase 15C — Review Staff Moderation. Reviewer-only queue of Reviews.
 * Mirrors ReportModeration's architecture exactly: mount() authorizes on
 * the class-level ability (ReviewPolicy::viewAny()) the admin sidebar
 * nav-link visibility check also uses — this is what keeps a review's own
 * reviewer/reviewee out of this reviewer surface entirely, on top of the
 * `admin.staff` route middleware, which is only a coarse role filter (see
 * routes/web.php). There is no instance-level `view` ability for a
 * participant to fall back on at all in this Slice — participant-facing
 * review viewing is out of scope.
 *
 * Filtering (status only) is applied directly in render(), the same inline
 * `when()`-chain style ReportModeration/AdvertisementModeration already
 * use.
 *
 * Default ordering — newest first: unlike Report (which prioritizes `open`
 * items needing attention), a Review has no urgency ordering requirement —
 * hide/restore are corrective actions, not a queue that must be worked down.
 *
 * No mutating action lives here — hide()/restore() live on ReviewReview,
 * where full record context (rating/body/hidden metadata) is visible before
 * a reviewer decides, matching every other list/detail split in this
 * project. Only reviewer:id,name / reviewee:id,name / a light Interaction
 * summary (id/status) are ever eager-loaded — never the reviewer's/
 * reviewee's phone/Telegram/email, and never the Review's own `body` (that
 * is a detail-page-only field, mirroring Report's own explanation/target
 * split).
 */
class ReviewModeration extends Component
{
    use WithPagination;

    public string $status = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Review::class);
    }

    public function updating(string $name): void
    {
        if ($name !== 'page') {
            $this->resetPage();
        }
    }

    public function render()
    {
        $reviews = Review::query()
            ->when($this->status, fn (Builder $q, string $v) => $q->where('status', $v))
            ->with(['reviewer:id,name', 'reviewee:id,name', 'interaction:id,status'])
            ->orderByDesc('created_at')
            ->paginate(15);

        return view('livewire.admin.review-moderation', [
            'reviews' => $reviews,
        ])->layout('layouts.admin');
    }
}
