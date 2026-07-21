<?php

namespace App\Http\Livewire\Admin;

use App\Http\Livewire\Concerns\BlocksDuringMaintenance;
use App\Models\TravelerVerification;
use App\Services\TravelerVerificationQueryService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Phase 2 Slice 10B-2 — reviewer-only browse/filter surface for
 * TravelerVerification requests. Mirrors AdvertisementModeration's
 * architecture exactly: (1) page-level authorization is the same
 * `viewAnyStatus` ability TravelerVerificationQueryService itself uses to
 * decide full-vs-owned access (Slice 10A) — checked here on the *class*
 * (not a specific instance), which is what keeps an owner (who would pass
 * the instance-level `view` ability on their own record) out of this admin
 * surface entirely; (2) filtering is entirely TravelerVerificationQueryService's
 * job (including the origin/destination/flight-date/owner-search keys added
 * in this slice — see that class's docblock); (3) no mutating action lives
 * on this page at all — approve/reject/expire/cancel live on
 * TravelerVerificationReview, where the full record context is visible
 * before a reviewer decides.
 */
class TravelerVerificationModeration extends Component
{
    use WithPagination, BlocksDuringMaintenance;

    public string $status = '';

    public string $originCountry = '';

    public string $originCity = '';

    public string $destinationCountry = '';

    public string $destinationCity = '';

    public string $flightDateFrom = '';

    public string $flightDateTo = '';

    public string $ownerSearch = '';

    public function mount(): void
    {
        Gate::authorize('viewAnyStatus', TravelerVerification::class);
    }

    public function updating(string $name): void
    {
        if ($name !== 'page') {
            $this->resetPage();
        }
    }

    public function render(TravelerVerificationQueryService $travelerVerifications)
    {
        $actor = Auth::user();

        $filters = array_filter([
            'status' => $this->status,
            'origin_country' => $this->originCountry,
            'origin_city' => $this->originCity,
            'destination_country' => $this->destinationCountry,
            'destination_city' => $this->destinationCity,
            'flight_date_from' => $this->flightDateFrom,
            'flight_date_to' => $this->flightDateTo,
            'owner_search' => $this->ownerSearch,
        ]);

        $results = $travelerVerifications->query($actor, $filters)->with('user')->paginate(15);

        return view('livewire.admin.traveler-verification-moderation', ['verifications' => $results])
            ->layout('layouts.admin');
    }
}
