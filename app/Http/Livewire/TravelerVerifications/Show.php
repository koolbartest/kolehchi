<?php

namespace App\Http\Livewire\TravelerVerifications;

use App\Models\TravelerVerification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/**
 * Phase 2 Slice 10C-C — جزئیات یک درخواست احرازهویت برای مالک آن. برخلاف
 * Admin\TravelerVerificationReview (که reviewer-only است و روی
 * `viewAnyStatus` مجوزدهی می‌کند)، این صفحه عمداً owner-only است:
 * `Gate::authorize('view', ...)` هم مالک و هم Staff را مجاز می‌داند
 * (رجوع به TravelerVerificationPolicy::view())، پس یک بررسی مالکیت صریح
 * دومی هم لازم است تا Staff را از این صفحه (که صفحه اختصاصی خودشان —
 * TravelerVerificationReview — را دارند) بیرون نگه دارد.
 *
 * هیچ فیلد contact_phone یا هویت reviewer اینجا Render نمی‌شود — دقیقاً
 * همان قرارداد افشای فیلد TravelerVerificationResource (رجوع به docblock
 * آن کلاس): rejection_reason و notes به مالک نشان داده می‌شوند (داده خودِ
 * او)، اما contact_phone و نام/هویت reviewed_by هرگز.
 */
class Show extends Component
{
    public TravelerVerification $verification;

    public function mount(TravelerVerification $travelerVerification): void
    {
        Gate::authorize('view', $travelerVerification);
        abort_unless(Auth::id() === $travelerVerification->user_id, 403);

        $this->verification = $travelerVerification->load('advertisement');
    }

    public function render()
    {
        return view('livewire.traveler-verifications.show')->layout('layouts.app');
    }
}
