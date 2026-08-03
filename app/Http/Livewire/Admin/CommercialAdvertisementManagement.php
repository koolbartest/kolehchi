<?php

namespace App\Http\Livewire\Admin;

use App\Http\Livewire\Concerns\BlocksDuringMaintenance;
use App\Models\CommercialAdvertisement;
use App\Services\CommercialAdvertisementQueryService;
use App\Services\CommercialAdvertisementService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Phase 18C — admin list for the Commercial Advertisement (sponsor
 * placement) domain. Mirrors App\Http\Livewire\Admin\AdvertisementModeration's
 * overall shape (mount()-time Gate::authorize() for an early, better-UX
 * 403; filtering delegated to a query service; no business rule decided
 * here), with one deliberate difference: CommercialAdvertisementQueryService::
 * adminQuery() (Phase 18B) takes no $filters array of its own (unlike
 * AdvertisementQueryService::query()), so status/placement/type filtering
 * is applied directly to the Builder it returns, here in this Component —
 * a narrower, admin-list-only concern that does not belong in the
 * Service's own public contract.
 *
 * Phase 18D — pause()/resume() below follow the exact same
 * findOrFail()+delegate-to-Service shape as every action method on
 * AdvertisementModeration (approve()/reject()/suspend()/restore()/
 * archive()): no decision is made here at all. Authorization
 * (CommercialAdvertisementPolicy::pause()/resume(), via the Service's own
 * Gate::forUser()->authorize() call) and state-transition legality
 * (CommercialAdvertisementService::pause()/resume()'s own
 * lock-then-recheck) are both decided entirely inside the Service, exactly
 * like every other action on this project's admin moderation screens.
 * Mirrors AdvertisementModeration precedent again in *not* catching the
 * Service's CommercialAdvertisementException here: the view only ever
 * renders a pause/resume button when the row's current status already
 * makes that action legal (see the actions partial), so a thrown exception
 * can only happen via a genuine concurrent-edit race — the same accepted
 * behavior as every other moderation action in this project.
 */
class CommercialAdvertisementManagement extends Component
{
    use WithPagination, BlocksDuringMaintenance;

    public string $status = '';

    public string $placement = '';

    public string $type = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', CommercialAdvertisement::class);
    }

    public function updating(string $name): void
    {
        if ($name !== 'page') {
            $this->resetPage();
        }
    }

    public function pause(int $commercialAdvertisementId): void
    {
        $commercialAdvertisement = CommercialAdvertisement::findOrFail($commercialAdvertisementId);

        app(CommercialAdvertisementService::class)->pause(Auth::user(), $commercialAdvertisement);
    }

    public function resume(int $commercialAdvertisementId): void
    {
        $commercialAdvertisement = CommercialAdvertisement::findOrFail($commercialAdvertisementId);

        app(CommercialAdvertisementService::class)->resume(Auth::user(), $commercialAdvertisement);
    }

    public function render(CommercialAdvertisementQueryService $commercialAdvertisements)
    {
        $actor = Auth::user();

        $query = $commercialAdvertisements->adminQuery($actor)
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($this->placement !== '', fn ($q) => $q->where('placement', $this->placement))
            ->when($this->type !== '', fn ($q) => $q->where('type', $this->type));

        $results = $query->with('creator')->paginate(15);

        return view('livewire.admin.commercial-advertisement-management', ['commercialAdvertisements' => $results])
            ->layout('layouts.admin');
    }
}
