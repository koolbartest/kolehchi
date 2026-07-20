<?php

namespace App\Http\Livewire\Advertisements;

use App\Services\AdvertisementQueryService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Phase 2 Slice 6 — «آگهی‌های من»: هر کاربر واردشده فقط آگهی‌های خودش (با
 * هر Status ای) را می‌بیند. تمام مالکیت/دیدپذیری از
 * AdvertisementQueryService::query() می‌آید (رجوع به docblock آن کلاس) —
 * هیچ Query مستقیم یا منطق فیلتر دیگری اینجا نوشته نمی‌شود.
 *
 * فیلتر `user_id` عمداً همیشه صریح actor فعلی است، حتی برای کاربر عادی که
 * query() به‌طور پیش‌فرض هم او را به آگهی‌های خودش محدود می‌کند: چون همان
 * متد برای actor ای که طبق AdvertisementPolicy::viewAnyStatus() مجاز به
 * Moderate باشد (مثلاً یک Admin که برای خودش هم آگهی ثبت کرده)، بدون این
 * فیلتر صریح، همه آگهی‌های همه کاربران را برمی‌گرداند، نه فقط آگهی‌های خودِ
 * او. ارسال صریح user_id همان مسیر مستندشده Common Filter را برای هر دو
 * شاخه (Privileged/Regular) به‌درستی به «فقط آگهی‌های خودم» محدود می‌کند.
 */
class MyAdvertisements extends Component
{
    use WithPagination;

    public function render(AdvertisementQueryService $advertisements)
    {
        $actor = Auth::user();

        $results = $advertisements
            ->query($actor, ['user_id' => $actor->id])
            ->paginate(10);

        return view('livewire.advertisements.my-advertisements', ['advertisements' => $results])
            ->layout('layouts.app');
    }
}
