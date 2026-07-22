<?php

namespace App\Http\Livewire\Advertisements;

use App\Exceptions\Advertisement\AdvertisementEligibilityException;
use App\Http\Livewire\Concerns\BlocksDuringMaintenance;
use App\Models\Advertisement;
use App\Services\AdvertisementService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Phase 2 Slice 7 — فرم وب ثبت آگهی. تک نقطه‌ای که این Component به آن
 * می‌سپارد AdvertisementService::create() است (رجوع به docblock آن کلاس)؛
 * هیچ Status/مالکیت/قانون کسب‌وکاری اینجا تصمیم‌گیری نمی‌شود.
 *
 * عمداً هیچ Property عمومی برای user_id، status، approved_by، approved_at،
 * rejection_reason، views_count یا meta_json وجود ندارد — نه فقط این‌که
 * ورودی آن‌ها نادیده گرفته شود، بلکه اصلاً مسیری برای ارسال آن‌ها از
 * کلاینت وجود ندارد. $data ورودی save() همیشه فقط از خروجی $this->validate()
 * می‌آید (نه هرگز یک آرایه خام درخواست)، که خودش زیرمجموعه‌ای از
 * Advertisement::MATERIAL_FIELDS است؛ AdvertisementService::onlyMaterialFields()
 * این محدودیت را دوباره و مستقل در لایه Service اعمال می‌کند.
 *
 * meta_json (فیلدهای اختصاصی هر نوع مثل وزن بار/ظرفیت مسافر) عمداً در این
 * Slice نیست — تصمیم صریح محصول: فقط منطق مرکزی/Service مورداعتماد در یک
 * Slice کنترل‌شده بعدی مجاز به پر/تغییر آن است.
 */
class Create extends Component
{
    use BlocksDuringMaintenance;

    public string $type = '';

    public string $origin_country = '';

    public string $origin_city = '';

    public string $destination_country = '';

    public string $destination_city = '';

    public string $travel_date = '';

    public string $title = '';

    public string $description = '';

    public string $price = '';

    public string $currency = '';

    protected function rules(): array
    {
        return [
            'type' => ['required', Rule::in(Advertisement::TYPES)],
            'origin_country' => ['nullable', 'string', 'max:2'],
            'origin_city' => ['nullable', 'string', 'max:255'],
            'destination_country' => ['nullable', 'string', 'max:2'],
            'destination_city' => ['nullable', 'string', 'max:255'],
            'travel_date' => ['nullable', 'date'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'max:3'],
        ];
    }

    public function save(AdvertisementService $advertisementService): void
    {
        $data = $this->validate();

        try {
            $advertisement = $advertisementService->create(Auth::user(), $data);
        } catch (AdvertisementEligibilityException $e) {
            $this->addError('eligibility', __('advertisements.'.$e->reason));

            return;
        }

        session()->flash('advertisement_created_status', $advertisement->status);

        $this->redirect(route('advertisements.mine'), navigate: true);
    }

    public function render()
    {
        return view('livewire.advertisements.create')->layout('layouts.app');
    }
}
