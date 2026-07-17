<?php

namespace App\Http\Livewire\Admin;

use App\Models\User;
use Livewire\Component;
use App\Http\Livewire\Concerns\BlocksDuringMaintenance;

/**
 * ADM-001 — داشبورد ادمین. در Phase 1 فقط KPIهای مرتبط با کاربران فعال است؛
 * بقیه KPIها (آگهی pending، verification pending، reports باز) طبق UI_SCREEN_MAP.md
 * تا فعال‌شدن ماژول مربوطه با مقدار صفر/placeholder نمایش داده می‌شوند.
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
            // Placeholder برای ماژول‌های فازهای بعد:
            'pending_listings' => null,
            'pending_verifications' => null,
            'open_reports' => null,
        ];

        return view('livewire.admin.dashboard', compact('stats'))->layout('layouts.admin');
    }
}
