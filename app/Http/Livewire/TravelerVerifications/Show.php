<?php

namespace App\Http\Livewire\TravelerVerifications;

use App\Http\Livewire\Concerns\BlocksDuringMaintenance;
use App\Models\TravelerVerification;
use App\Services\TravelerVerificationService;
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
 *
 * Phase 2 Slice 10C-D — cancel(). دقیقاً همان الگوی
 * TravelerVerificationReview::cancel() را دنبال می‌کند: تصمیم اعتبار
 * انتقال کاملاً به TravelerVerificationService سپرده می‌شود، این
 * Component چیزی درباره مجاز بودن آن تصمیم نمی‌گیرد (نه Status جدید، نه
 * قانون انتقال، اینجا نوشته نمی‌شود). دکمه لغو در View فقط برای
 * isPending() نشان داده می‌شود (محدوده صریح این Slice — «Cancel pending
 * request») — approved هم توسط Service/Policy قابل‌لغو است، اما آن مسیر
 * عمداً خارج از محدوده این Slice می‌ماند تا تغییری فراتر از آنچه خواسته
 * شده اضافه نشود.
 */
class Show extends Component
{
    use BlocksDuringMaintenance;

    public TravelerVerification $verification;

    public function mount(TravelerVerification $travelerVerification): void
    {
        Gate::authorize('view', $travelerVerification);
        abort_unless(Auth::id() === $travelerVerification->user_id, 403);

        $this->verification = $travelerVerification->load('advertisement');
    }

    public function cancel(TravelerVerificationService $travelerVerificationService): void
    {
        $travelerVerificationService->cancel(Auth::user(), $this->verification);

        $this->verification = $this->verification->fresh('advertisement');

        session()->flash('traveler_verification_cancelled', true);
    }

    public function render()
    {
        return view('livewire.traveler-verifications.show')->layout('layouts.app');
    }
}
