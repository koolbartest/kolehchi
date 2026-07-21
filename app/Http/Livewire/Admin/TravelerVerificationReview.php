<?php

namespace App\Http\Livewire\Admin;

use App\Http\Livewire\Concerns\BlocksDuringMaintenance;
use App\Models\TravelerVerification;
use App\Services\TravelerVerificationService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/**
 * Phase 2 Slice 10B-2 — single-request detail view and the only place any
 * TravelerVerification mutation happens in this UI. mount() authorizes on
 * `viewAnyStatus` (the class-level reviewer ability), not the instance-level
 * `view` ability — TravelerVerificationPolicy::view() also grants the
 * owner access to their own record, and this page is reviewer-only by
 * requirement, so the class-level check is what actually keeps an owner
 * out (on top of the `admin.staff` route middleware, which is only a
 * coarse role filter — see routes/web.php).
 *
 * Every action delegates to TravelerVerificationService, which re-checks
 * authorization and the transition rule independently (see its docblock) —
 * this Component decides nothing about who may act or which transition is
 * valid; it only renders what the Service/Policy already decided, same as
 * AdvertisementModeration.
 */
class TravelerVerificationReview extends Component
{
    use BlocksDuringMaintenance;

    public TravelerVerification $verification;

    public string $rejectReason = '';

    public function mount(TravelerVerification $travelerVerification): void
    {
        Gate::authorize('viewAnyStatus', TravelerVerification::class);

        $this->verification = $travelerVerification->load(['user', 'advertisement', 'reviewedBy']);
    }

    public function approve(): void
    {
        app(TravelerVerificationService::class)->approve(Auth::user(), $this->verification);

        $this->refreshVerification();
        session()->flash('traveler_verification_status', 'approved');
    }

    public function reject(): void
    {
        $this->validate(['rejectReason' => ['required', 'string', 'max:500']]);

        app(TravelerVerificationService::class)->reject(Auth::user(), $this->verification, $this->rejectReason);

        $this->rejectReason = '';
        $this->refreshVerification();
        session()->flash('traveler_verification_status', 'rejected');
    }

    public function expire(): void
    {
        app(TravelerVerificationService::class)->expire(Auth::user(), $this->verification);

        $this->refreshVerification();
        session()->flash('traveler_verification_status', 'expired');
    }

    public function cancel(): void
    {
        app(TravelerVerificationService::class)->cancel(Auth::user(), $this->verification);

        $this->refreshVerification();
        session()->flash('traveler_verification_status', 'cancelled');
    }

    private function refreshVerification(): void
    {
        $this->verification = $this->verification->fresh(['user', 'advertisement', 'reviewedBy']);
    }

    public function render()
    {
        return view('livewire.admin.traveler-verification-review')->layout('layouts.admin');
    }
}
