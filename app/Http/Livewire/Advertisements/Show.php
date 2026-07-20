<?php

namespace App\Http\Livewire\Advertisements;

use App\Models\Advertisement;
use Livewire\Component;

/**
 * Phase 2 Slice 5 — نمای جزئیات یک آگهی عمومی. دقیقاً همان قید
 * Advertisement::isPubliclyVisible() که Api\AdvertisementController::show()
 * استفاده می‌کند (رجوع به docblock آن) — بدون افشای این‌که آیا آگهی
 * غیرقابل‌مشاهده اصلاً وجود دارد یا فقط قابل‌مشاهده نیست، هر دو حالت با
 * همان ۴۰۴ پاسخ داده می‌شوند. اطلاعات مالک عمداً فقط به نام محدود است
 * (بدون تلفن/تلگرام) — افشای اطلاعات تماس یک Slice جداگانه و بعدی است.
 */
class Show extends Component
{
    public Advertisement $advertisement;

    public function mount(Advertisement $advertisement): void
    {
        if (! $advertisement->isPubliclyVisible()) {
            abort(404);
        }

        $this->advertisement = $advertisement->load('user');
    }

    public function render()
    {
        return view('livewire.advertisements.show')->layout('layouts.app');
    }
}
