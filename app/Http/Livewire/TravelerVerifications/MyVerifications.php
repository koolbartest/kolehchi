<?php

namespace App\Http\Livewire\TravelerVerifications;

use App\Services\TravelerVerificationQueryService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Phase 2 Slice 10C-A — «درخواست‌های احرازهویت من»: هر کاربر واردشده فقط
 * TravelerVerification های خودش (با هر Status ای) را می‌بیند. تمام
 * مالکیت/دیدپذیری از TravelerVerificationQueryService::query() می‌آید
 * (رجوع به docblock آن کلاس) — هیچ Query مستقیم یا منطق فیلتر دیگری اینجا
 * نوشته نمی‌شود، دقیقاً همان الگوی MyAdvertisements (Slice 6).
 *
 * فیلتر `user_id` عمداً همیشه صریح actor فعلی است، حتی برای کاربری که طبق
 * TravelerVerificationPolicy::viewAnyStatus() مجاز به Moderate باشد (مثلاً
 * یک owner/super_admin که برای خودش هم درخواست ثبت کرده) — همان دلیل
 * مستندشده در MyAdvertisements.
 *
 * contact_phone/reviewer identity هرگز اینجا Render نمی‌شوند (رجوع به
 * TravelerVerificationResource — همان قرارداد دقیق افشای فیلد این View هم
 * دنبال می‌کند).
 */
class MyVerifications extends Component
{
    use WithPagination;

    public function render(TravelerVerificationQueryService $travelerVerifications)
    {
        $actor = Auth::user();

        $results = $travelerVerifications
            ->query($actor, ['user_id' => $actor->id])
            ->with('advertisement')
            ->paginate(10);

        return view('livewire.traveler-verifications.my-verifications', ['verifications' => $results])
            ->layout('layouts.app');
    }
}
