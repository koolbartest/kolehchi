<?php

namespace App\Http\Livewire\Admin;

use App\Models\Advertisement;
use App\Models\Interaction;
use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Phase 15B-C — reviewer-only queue of Reports. Mirrors
 * TravelerVerificationModeration's architecture: mount() authorizes on the
 * same class-level ability (ReportPolicy::viewAny()) the admin sidebar
 * nav-link visibility check also uses — this is what keeps a regular
 * reporter (who would pass the instance-level `view` ability on their own
 * submitted report) out of this reviewer surface entirely, on top of the
 * `admin.staff` route middleware, which is only a coarse role filter (see
 * routes/web.php).
 *
 * Filtering (status/category/target type) is applied directly in render(),
 * the same inline `when()`-chain style AdvertisementModeration/
 * TravelerVerificationModeration already use — no dedicated QueryService
 * exists for this domain since, unlike TravelerVerification/Advertisement,
 * Report has no "my own reports" browsing surface to share query logic
 * with; this page is the query's only consumer.
 *
 * Default ordering — open first, then oldest first (approved requirement):
 * a report needing attention should never be buried behind a newer one
 * still in the same or a later state. `(status = 'open') desc` is a
 * portable boolean-comparison expression (evaluates to 1/0 in both MySQL
 * and the sqlite test driver).
 *
 * Target-type filter values are the three morph aliases resolved via
 * getMorphClass() (see App\Providers\AppServiceProvider's own docblock for
 * why `user` is the one exception stored as a raw FQCN, not an alias) —
 * decouples the filter UI from that storage detail so this Component never
 * hardcodes a class-name string into a query.
 *
 * No mutating action lives here — markUnderReview()/resolve()/dismiss()
 * live on ReportReview, where full record context is visible before a
 * reviewer decides, matching every other list/detail split in this
 * project. Only reporter:id,name is ever eager-loaded for the reporter
 * side; `reportable` is loaded polymorphically but the view only ever
 * renders name/title-level safe fields from it (see that view's own
 * docblock) — no email/phone/Telegram column is read here.
 */
class ReportModeration extends Component
{
    use WithPagination;

    public string $status = '';

    public string $category = '';

    public string $targetType = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', Report::class);
    }

    public function updating(string $name): void
    {
        if ($name !== 'page') {
            $this->resetPage();
        }
    }

    public function render()
    {
        $targetTypeMap = [
            'user' => (new User())->getMorphClass(),
            'advertisement' => (new Advertisement())->getMorphClass(),
            'interaction' => (new Interaction())->getMorphClass(),
        ];

        $reports = Report::query()
            ->when($this->status, fn (Builder $q, string $v) => $q->where('status', $v))
            ->when($this->category, fn (Builder $q, string $v) => $q->where('category', $v))
            ->when(
                $this->targetType,
                fn (Builder $q, string $v) => $q->where('reportable_type', $targetTypeMap[$v] ?? $v)
            )
            ->with(['reporter:id,name', 'reportable'])
            ->orderByRaw("(status = 'open') desc")
            ->orderBy('created_at')
            ->paginate(15);

        return view('livewire.admin.report-moderation', [
            'reports' => $reports,
        ])->layout('layouts.admin');
    }
}
