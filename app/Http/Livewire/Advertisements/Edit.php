<?php

namespace App\Http\Livewire\Advertisements;

use App\Http\Livewire\Concerns\BlocksDuringMaintenance;
use App\Models\Advertisement;
use App\Services\AdvertisementService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Phase 2 Slice 8 — فرم وب ویرایش آگهی. تک نقطه‌ای که این Component به آن
 * می‌سپارد AdvertisementService::update() است (رجوع به docblock آن کلاس)؛
 * هیچ Status/مالکیت/قانون کسب‌وکاری اینجا تصمیم‌گیری نمی‌شود — بازگشت
 * خودکار آگهی «مسافر» منتشرشده به pending_review همچنان کاملاً در سطح
 * مدل (Advertisement::booted()) اجرا می‌شود، نه اینجا.
 *
 * دقیقاً مثل Create (Slice 7)، عمداً هیچ Property عمومی برای user_id،
 * status، approved_by، approved_at، rejection_reason، views_count یا
 * meta_json وجود ندارد. $advertisement (مدل واقعی) از طریق Route Model
 * Binding با شناسه موجود در URL Resolve می‌شود، نه از هیچ ورودی کلاینتی —
 * یعنی هیچ Property ای وجود ندارد که یک Caller بتواند با آن این ویرایش را
 * به سمت آگهی کاربر دیگری هدایت کند. مجوزدهی (Gate::authorize('update', ...))
 * در mount() دقیقاً همان Ability ای است که AdvertisementService::update()
 * خودش دوباره (و مستقل) بررسی می‌کند — این یک بررسی زودهنگام برای تجربه
 * کاربری بهتر (۴۰۳ فوری به‌جای رندر فرم و شکست بعدی در Submit) است، نه
 * یک قانون مجوزدهی تازه یا تکراری.
 */
class Edit extends Component
{
    use BlocksDuringMaintenance;

    public Advertisement $advertisement;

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

    public function mount(Advertisement $advertisement): void
    {
        Gate::authorize('update', $advertisement);

        $this->advertisement = $advertisement;
        $this->type = $advertisement->type;
        $this->origin_country = (string) $advertisement->origin_country;
        $this->origin_city = (string) $advertisement->origin_city;
        $this->destination_country = (string) $advertisement->destination_country;
        $this->destination_city = (string) $advertisement->destination_city;
        $this->travel_date = $advertisement->travel_date?->toDateString() ?? '';
        $this->title = $advertisement->title;
        $this->description = (string) $advertisement->description;
        $this->price = $advertisement->price !== null ? (string) $advertisement->price : '';
        $this->currency = (string) $advertisement->currency;
    }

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

        $advertisement = $advertisementService->update(Auth::user(), $this->advertisement, $data);

        session()->flash('advertisement_updated_status', $advertisement->status);

        $this->redirect(route('advertisements.mine'), navigate: true);
    }

    public function render()
    {
        return view('livewire.advertisements.edit')->layout('layouts.app');
    }
}
