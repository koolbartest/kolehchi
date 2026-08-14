<?php

namespace App\Http\Livewire\Advertisements;

use App\Exceptions\Advertisement\AdvertisementEligibilityException;
use App\Http\Livewire\Concerns\BlocksDuringMaintenance;
use App\Models\Advertisement;
use App\Services\AdvertisementService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Nnjeim\World\Models\City as WorldCity;
use Nnjeim\World\Models\Country as WorldCountry;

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
 *
 * فرم فشردهٔ مسافر (این بازبینی) — فقط UI/Validation، هیچ تغییری در
 * AdvertisementService/سیاست تأیید مسافر (رجوع به commit 530697f):
 * - title/price/currency هرگز از کاربر مسافر خواسته نمی‌شوند: title پیش از
 *   validate() از مبدأ/مقصد/تاریخ به‌صورت سرور-محور ساخته می‌شود، price/
 *   currency صریحاً خالی می‌مانند (ستون‌های دیتابیس already nullable، فقط
 *   ورودی کاربر حذف شده).
 * - کشور/شهر مبدأ و مقصد برای نوع مسافر از طریق Dropdown وابسته
 *   (nnjeim/world، کاملاً محلی/بدون API خارجی) انتخاب می‌شوند، اما مقدار
 *   نهایی ذخیره‌شده همان دو ستون رشته‌ای موجود (origin_country/origin_city/
 *   destination_country/destination_city) است — بدون هیچ تغییر Schema.
 * - اعتبارسنجی سرور مستقل از UI: کشور باید در جدول World موجود باشد و شهر
 *   باید واقعاً متعلق به همان کشور باشد (Closure Rule جداگانه برای هرکدام)
 *   — یک ترکیب کشور/شهر جعلی (مثلاً City واقعی اما Country نامرتبط) رد
 *   می‌شود، حتی اگر Dropdown خودش هرگز چنین ترکیبی تولید نکند.
 * - Cargo/Companion کاملاً دست‌نخورده‌اند: همان Input های متنی آزاد قبلی،
 *   همان قوانین 'nullable' قبلی برای این چهار فیلد.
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

    public string $airline = '';

    public string $title = '';

    public string $description = '';

    public string $price = '';

    public string $currency = '';

    /**
     * انتخاب کشور مبدأ تازه، شهر مبدأ قبلاً انتخاب‌شده را باطل می‌کند —
     * چون شهر متعلق به کشور قبلی دیگر با کشور جدید سازگار نیست.
     */
    public function updatedOriginCountry(): void
    {
        $this->origin_city = '';
    }

    public function updatedDestinationCountry(): void
    {
        $this->destination_city = '';
    }

    /**
     * فهرست کامل کشورها (۲۵۰ ردیف، از دیتاست محلی World) — بار سبک، برای
     * هر دو Dropdown کشور مبدأ/مقصد یک‌بار در هر Render خوانده می‌شود.
     */
    public function countries(): Collection
    {
        return WorldCountry::query()->orderBy('name')->get(['iso2', 'name']);
    }

    /**
     * شهرهای متعلق به کشور مبدأ انتخاب‌شده — فقط وقتی کشوری انتخاب شده
     * Query واقعی اجرا می‌شود (هرگز کل ۱۵۰هزار شهر بارگذاری نمی‌شود).
     */
    public function originCities(): Collection
    {
        if ($this->origin_country === '') {
            return collect();
        }

        return WorldCity::query()
            ->where('country_code', $this->origin_country)
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public function destinationCities(): Collection
    {
        if ($this->destination_country === '') {
            return collect();
        }

        return WorldCity::query()
            ->where('country_code', $this->destination_country)
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    protected function rules(): array
    {
        $isTraveler = $this->type === Advertisement::TYPE_TRAVELER;

        return [
            'type' => ['required', Rule::in(Advertisement::TYPES)],
            'origin_country' => [
                $isTraveler ? 'required' : 'nullable',
                'string',
                'max:2',
                function (string $attribute, mixed $value, \Closure $fail) use ($isTraveler): void {
                    if (! $isTraveler || $value === '') {
                        return;
                    }

                    if (! WorldCountry::query()->where('iso2', $value)->exists()) {
                        $fail(__('advertisements.origin_country_invalid'));
                    }
                },
            ],
            'origin_city' => [
                $isTraveler ? 'required' : 'nullable',
                'string',
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail) use ($isTraveler): void {
                    if (! $isTraveler || $value === '') {
                        return;
                    }

                    $belongsToCountry = WorldCity::query()
                        ->where('country_code', $this->origin_country)
                        ->where('name', $value)
                        ->exists();

                    if (! $belongsToCountry) {
                        $fail(__('advertisements.origin_city_invalid'));
                    }
                },
            ],
            'destination_country' => [
                $isTraveler ? 'required' : 'nullable',
                'string',
                'max:2',
                function (string $attribute, mixed $value, \Closure $fail) use ($isTraveler): void {
                    if (! $isTraveler || $value === '') {
                        return;
                    }

                    if (! WorldCountry::query()->where('iso2', $value)->exists()) {
                        $fail(__('advertisements.destination_country_invalid'));
                    }
                },
            ],
            'destination_city' => [
                $isTraveler ? 'required' : 'nullable',
                'string',
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail) use ($isTraveler): void {
                    if (! $isTraveler || $value === '') {
                        return;
                    }

                    $belongsToCountry = WorldCity::query()
                        ->where('country_code', $this->destination_country)
                        ->where('name', $value)
                        ->exists();

                    if (! $belongsToCountry) {
                        $fail(__('advertisements.destination_city_invalid'));
                    }
                },
            ],
            'travel_date' => [$isTraveler ? 'required' : 'nullable', 'date'],
            'airline' => ['nullable', 'string', 'max:255'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'max:3'],
        ];
    }

    public function save(AdvertisementService $advertisementService): void
    {
        if ($this->type === Advertisement::TYPE_TRAVELER) {
            $this->title = $this->generateTravelerTitle();
            $this->price = '';
            $this->currency = '';
        }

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

    /**
     * سرور-محور، نه از UI: «مبدأ ← مقصد | تاریخ»، از همان مقادیر
     * origin_city/destination_city/travel_date که کاربر انتخاب کرده —
     * کاربر مسافر هرگز خودش عنوانی وارد نمی‌کند.
     */
    private function generateTravelerTitle(): string
    {
        $route = trim("{$this->origin_city} → {$this->destination_city}");

        if ($this->travel_date === '') {
            return $route;
        }

        return "{$route} | {$this->travel_date}";
    }

    public function render()
    {
        return view('livewire.advertisements.create')->layout('layouts.app');
    }
}
