<?php

namespace App\Http\Livewire;

use App\Services\AdvertisementQueryService;
use Livewire\Component;

/**
 * Sprint 21A — public landing page (`/`). The recent-listings preview
 * reuses AdvertisementQueryService::publicQuery() exactly as
 * Http\Livewire\Advertisements\Browse does (same publiclyVisible() scope
 * — see that service's docblock), so this page can never surface an
 * advertisement Browse itself wouldn't. No new query or business logic is
 * introduced here; this class only shapes read-only data for the view.
 */
class Landing extends Component
{
    public function render(AdvertisementQueryService $advertisements)
    {
        $recentListings = $advertisements->publicQuery()
            ->with('user')
            ->limit(6)
            ->get();

        return view('livewire.landing', ['recentListings' => $recentListings])
            ->layout('layouts.app');
    }
}
