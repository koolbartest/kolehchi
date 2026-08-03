<?php

namespace App\Http\Livewire\Admin;

use App\Enums\ReportStatus;
use App\Http\Livewire\Concerns\BlocksDuringMaintenance;
use App\Models\Advertisement;
use App\Models\Report;
use App\Models\TravelerVerification;
use App\Models\User;
use Livewire\Component;

/**
 * ADM-001 — داشبورد ادمین.
 *
 * Phase 19A — `pending_listings`/`pending_verifications`/`open_reports`
 * were Phase 1 placeholders (`null`, rendered as a static "—") until each
 * underlying module existed. All three now exist and are fully built
 * (Advertisement moderation, Traveler Verification review, Report
 * moderation), so these are real counts here — plain, direct Eloquent
 * counts against each domain's own status column, matching how this
 * method already computes the four User KPIs above them. No dedicated
 * query service is introduced for this: unlike AdvertisementQueryService/
 * CommercialAdvertisementQueryService (which centralize "eligible to
 * display" business rules reused across multiple surfaces), a bare status
 * count has no rule to centralize and no second caller — mirrors this same
 * class's own existing User count precedent.
 */
class Dashboard extends Component
{
    use BlocksDuringMaintenance;

    public function render()
    {
        $stats = [
            'total_users' => User::count(),
            'active_users' => User::where('status', User::STATUS_ACTIVE)->count(),
            'suspended_users' => User::where('status', User::STATUS_SUSPENDED)->count(),
            'banned_users' => User::where('status', User::STATUS_BANNED)->count(),
            'pending_listings' => Advertisement::where('status', Advertisement::STATUS_PENDING_REVIEW)->count(),
            'pending_verifications' => TravelerVerification::where('status', TravelerVerification::STATUS_PENDING)->count(),
            'open_reports' => Report::where('status', ReportStatus::Open->value)->count(),
        ];

        return view('livewire.admin.dashboard', compact('stats'))->layout('layouts.admin');
    }
}
