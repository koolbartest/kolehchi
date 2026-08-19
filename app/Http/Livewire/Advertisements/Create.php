<?php

namespace App\Http\Livewire\Advertisements;

use App\Exceptions\Advertisement\AdvertisementEligibilityException;
use App\Http\Livewire\Concerns\BlocksDuringMaintenance;
use App\Http\Livewire\Concerns\RedirectsToOnboarding;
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
 * فرم فشردهٔ سه‌گانه (این بازبینی) — فقط UI/Validation، هیچ تغییری در
 * AdvertisementService/سیاست تأیید مسافر (رجوع به commit 530697f):
 * - title/price/currency هرگز از هیچ کاربری (هر سه نوع) خواسته نمی‌شوند:
 *   title همیشه پیش از validate() سرور-محور ساخته می‌شود (generateTitle())،
 *   price/currency صریحاً خالی می‌مانند (ستون‌های دیتابیس already nullable،
 *   فقط ورودی کاربر حذف شده).
 * - کشور و شهر (هر سه نوع، یکسان) از طریق انتخاب‌گرهای جست‌وجوپذیر مشترک
 *   (resources/views/components/advertisements/{country,city}-select.blade.php
 *   + resources/js/app.js، بدون هیچ بستهٔ تازه) انتخاب می‌شوند، اما مقدار
 *   نهایی ذخیره‌شده همان ستون‌های رشته‌ای موجود (origin_country/origin_city/
 *   destination_country/destination_city) است — بدون هیچ تغییر Schema.
 * - اعتبارسنجی سرور مستقل از UI و یکسان برای هر سه نوع: کشور باید در جدول
 *   World موجود باشد و شهر باید واقعاً متعلق به همان کشور باشد — یک ترکیب
 *   کشور/شهر جعلی رد می‌شود، حتی اگر Dropdown خودش هرگز چنین ترکیبی تولید
 *   نکند.
 * - فقط Traveler/Companion تاریخ سفر/ایرلاین دارند؛ Cargo ندارد —
 *   updatedType() این دو فیلد را هنگام انتخاب Cargo پاک می‌کند تا مقدار
 *   قدیمی/نامرتبط هرگز Submit نشود.
 */
class Create extends Component
{
    use BlocksDuringMaintenance, RedirectsToOnboarding;

    public string $type = '';

    public string $origin_country = '';

    public string $origin_city = '';

    public string $destination_country = '';

    public string $destination_city = '';

    public string $travel_date = '';

    public string $airline = '';

    /**
     * Property مستقل UI — متن تایپ‌شده در Search Box داخل منوی شهر (نه
     * خودِ مقدار ذخیره‌شدهٔ origin_city/destination_city). جدا نگه‌داشته
     * می‌شود چون فهرست شهرهای برخی کشورها بسیار بزرگ است (مثلاً آمریکا
     * ~۲۰هزار ردیف در دیتاست محلی) — نمی‌توان کل آن را یک‌جا به مرورگر
     * فرستاد؛ در عوض هر تایپ یک Query تازهٔ محدود/Scoped به همان کشور اجرا
     * می‌کند (رجوع به originCities()/destinationCities()).
     */
    public string $originCityQuery = '';

    public string $destinationCityQuery = '';

    public string $title = '';

    public string $description = '';

    public string $price = '';

    public string $currency = '';

    /**
     * Kolehchi registration redesign Slice 5 — the actual, unbypassable
     * gate is still AdvertisementPolicy::create() (via
     * User::isActiveForPlatform(), inside AdvertisementService::create());
     * this mount()-time redirect is purely a UX improvement so an
     * incomplete user sees the right onboarding step instead of a bare
     * form they'll be rejected from on submit.
     */
    public function mount(): void
    {
        $this->redirectToOnboardingIfIncomplete(Auth::user());
    }

    /**
     * تغییر نوع آگهی می‌تواند فیلدهایی را که نوع تازه اصلاً استفاده
     * نمی‌کند نامعتبر/قدیمی باقی بگذارد — Cargo هم اکنون کشور/شهر مبدأ و
     * مقصد را دقیقاً مثل Traveler/Companion دارد (بازبینی این مرحله)،
     * فقط تاریخ/ایرلاین ندارد. این دو فیلد هنگام انتخاب Cargo صریحاً پاک
     * می‌شوند تا مقدار باقی‌ماندهٔ Traveler/Companion به‌اشتباه Submit
     * نشود. کشور/شهر مبدأ/مقصد عمداً پاک نمی‌شوند — هر سه نوع اکنون این
     * چهار فیلد را به‌طور یکسان استفاده می‌کنند، پس یک انتخاب قبلی
     * همچنان معنادار/قابل‌استفاده است.
     */
    public function updatedType(): void
    {
        if ($this->type === Advertisement::TYPE_CARGO) {
            $this->travel_date = '';
            $this->airline = '';
        }
    }

    /**
     * انتخاب کشور مبدأ تازه، شهر مبدأ قبلاً انتخاب‌شده را باطل می‌کند —
     * چون شهر متعلق به کشور قبلی دیگر با کشور جدید سازگار نیست.
     */
    public function updatedOriginCountry(): void
    {
        $this->origin_city = '';
        $this->originCityQuery = '';
    }

    public function updatedDestinationCountry(): void
    {
        $this->destination_city = '';
        $this->destinationCityQuery = '';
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
     * شهرهای متعلق به کشور مبدأ انتخاب‌شده — همیشه Scoped به همان کشور و
     * محدود به یک سقف معقول (۵۰ ردیف)، هرگز کل فهرست یک کشور یک‌جا. برای
     * کشورهای کوچک (مثل کانادا) همین سقف عملاً کل فهرست را پوشش می‌دهد؛
     * برای کشورهای خیلی بزرگ (مثلاً آمریکا با ~۲۰هزار شهر در دیتاست
     * محلی) originCityQuery (متن تایپ‌شده در Search Box منوی شهر) واقعاً
     * فهرست را روی سرور محدودتر می‌کند تا هر شهر معتبر همچنان با تایپ
     * چند حرف قابل‌دسترسی بماند، بدون رندر چند ده‌هزار ردیف در مرورگر.
     */
    public function originCities(): Collection
    {
        if ($this->origin_country === '') {
            return collect();
        }

        return WorldCity::query()
            ->where('country_code', $this->origin_country)
            ->when($this->originCityQuery !== '', fn ($q) => $q->where('name', 'like', $this->originCityQuery.'%'))
            ->orderBy('name')
            ->limit(50)
            ->get(['id', 'name']);
    }

    public function destinationCities(): Collection
    {
        if ($this->destination_country === '') {
            return collect();
        }

        return WorldCity::query()
            ->where('country_code', $this->destination_country)
            ->when($this->destinationCityQuery !== '', fn ($q) => $q->where('name', 'like', $this->destinationCityQuery.'%'))
            ->orderBy('name')
            ->limit(50)
            ->get(['id', 'name']);
    }

    protected function rules(): array
    {
        // هر سه نوع اکنون کشور/شهر مبدأ و مقصد را یکسان استفاده می‌کنند —
        // فقط تاریخ سفر مخصوص Traveler/Companion است (Cargo آن را ندارد).
        $isValidType = in_array($this->type, Advertisement::TYPES, true);
        $needsTravelDate = in_array($this->type, [Advertisement::TYPE_TRAVELER, Advertisement::TYPE_COMPANION], true);

        return [
            'type' => ['required', Rule::in(Advertisement::TYPES)],
            'origin_country' => [
                $isValidType ? 'required' : 'nullable',
                'string',
                'max:2',
                function (string $attribute, mixed $value, \Closure $fail) use ($isValidType): void {
                    if (! $isValidType || $value === '') {
                        return;
                    }

                    if (! WorldCountry::query()->where('iso2', $value)->exists()) {
                        $fail(__('advertisements.origin_country_invalid'));
                    }
                },
            ],
            'origin_city' => [
                $isValidType ? 'required' : 'nullable',
                'string',
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail) use ($isValidType): void {
                    if (! $isValidType || $value === '') {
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
                $isValidType ? 'required' : 'nullable',
                'string',
                'max:2',
                function (string $attribute, mixed $value, \Closure $fail) use ($isValidType): void {
                    if (! $isValidType || $value === '') {
                        return;
                    }

                    if (! WorldCountry::query()->where('iso2', $value)->exists()) {
                        $fail(__('advertisements.destination_country_invalid'));
                    }
                },
            ],
            'destination_city' => [
                $isValidType ? 'required' : 'nullable',
                'string',
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail) use ($isValidType): void {
                    if (! $isValidType || $value === '') {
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
            'travel_date' => [$needsTravelDate ? 'required' : 'nullable', 'date'],
            'airline' => ['nullable', 'string', 'max:255'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'max:3'],
        ];
    }

    public function save(AdvertisementService $advertisementService): void
    {
        $this->title = $this->generateTitle();
        $this->price = '';
        $this->currency = '';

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
     * سرور-محور، نه از UI — هیچ کاربری (هر سه نوع) خودش عنوانی وارد
     * نمی‌کند. هر سه نوع اکنون از شهر مبدأ/مقصد می‌سازند؛ فقط Traveler/
     * Companion علاوه بر آن تاریخ سفر را هم اضافه می‌کنند (Cargo تاریخ
     * ندارد).
     */
    private function generateTitle(): string
    {
        $route = trim("{$this->origin_city} → {$this->destination_city}");

        if ($this->type === Advertisement::TYPE_CARGO || $this->travel_date === '') {
            return $route;
        }

        return "{$route} | {$this->travel_date}";
    }

    public function render()
    {
        return view('livewire.advertisements.create')->layout('layouts.app');
    }
}
