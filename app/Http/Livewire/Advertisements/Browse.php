<?php

namespace App\Http\Livewire\Advertisements;

use App\Models\Advertisement;
use App\Services\AdvertisementQueryService;
use Illuminate\Support\Collection;
use Livewire\Component;
use Livewire\WithPagination;
use Nnjeim\World\Models\City as WorldCity;
use Nnjeim\World\Models\Country as WorldCountry;

/**
 * Phase 2 Slice 5 — فهرست عمومی و قابل‌جست‌وجوی آگهی‌ها. تمام فیلتر/جست‌وجو
 * مستقیماً از AdvertisementQueryService::publicQuery() می‌آید (رجوع به
 * docblock آن کلاس، همان سرویسی که Api\AdvertisementController::index()
 * هم استفاده می‌کند) — هیچ منطق فیلتر/دیدپذیری اینجا تکرار نمی‌شود؛ این
 * Component فقط ورودی فرم را به آرایه Filter تبدیل می‌کند.
 *
 * بازبینی Draft/Applied (این مرحله) — دو دسته کاملاً مجزای Property:
 * - Draft (type/originCountry/originCity/destinationCountry/destinationCity/
 *   travelDate): همان چیزی که کاربر در فرم دست‌کاری می‌کند؛ تغییر این‌ها
 *   هرگز به‌تنهایی Query نتایج را عوض نمی‌کند.
 * - Applied (appliedType/appliedOriginCountry/...): تنها منبع واقعی
 *   render() برای ساخت آرایه Filter — فقط search() این‌ها را از روی Draft
 *   پر می‌کند.
 * این تفکیک عمداً است: کاربر باید بتواند چند فیلتر (نوع + مبدأ + مقصد +
 * تاریخ) را قبل از هر Query ای انتخاب کند و فقط با کلیک صریح «جستجو» یک
 * Round-trip واقعی به دیتابیس بزند، نه با هر تغییر فیلد. کشور→شهر (پاک‌شدن
 * شهر با تغییر کشور) و نوع→نمایش تاریخ (پنهان/پاک‌شدن تاریخ برای Cargo/همه)
 * عمداً هنوز فوری‌اند — این دو فقط ظاهر خودِ فرم را کنترل می‌کنند، نه Query.
 */
class Browse extends Component
{
    use WithPagination;

    public string $type = '';

    public string $originCountry = '';

    public string $originCity = '';

    public string $destinationCountry = '';

    public string $destinationCity = '';

    public string $travelDate = '';

    public string $appliedType = '';

    public string $appliedOriginCountry = '';

    public string $appliedOriginCity = '';

    public string $appliedDestinationCountry = '';

    public string $appliedDestinationCity = '';

    public string $appliedTravelDate = '';

    /**
     * فقط برای رنگ دکمهٔ «جستجو» — «آیا نتایج فعلی واقعاً حاصل یک اقدام
     * Apply صریح (جستجو یا Reset) هستند؟». عمداً مستقل از مقایسهٔ صرف
     * Draft==Applied است (رجوع کامل به updating() پایین‌تر و docblock
     * browse.blade.php):
     * - false در بارگذاری اولیه (حتی وقتی Draft/Applied هر دو پیش‌فرض‌اند)
     *   — «هنوز هیچ جست‌وجویی زده نشده» با «همین الان با آخرین جست‌وجو
     *   یکی است» دو مفهوم متفاوت‌اند؛ دکمه باید تا کلیک اول کاربر روی
     *   «جستجو» تیره بماند.
     * - search() آن را true می‌کند.
     * - resetFilters() هم آن را true می‌کند، نه false — Reset خودش یک
     *   اقدام Apply است (رجوع به docblock آن متد): بلافاصله بعد از Reset،
     *   نتایج واقعاً همان حالت پاک‌شده/نوع حفظ‌شده را نشان می‌دهند، پس
     *   دکمه نباید کاربر را مجبور کند دوباره صریح روی «جستجو» کلیک کند.
     * - فقط تغییر Draft معنادار (نوع/مبدأ/مقصد/تاریخ) بعد از یکی از آن دو
     *   اقدام دوباره false می‌کند (رجوع به updating()).
     */
    public bool $hasSearched = false;

    /**
     * دقیقاً مثل originCityQuery/destinationCityQuery در Create — متن
     * تایپ‌شده در Search Box منوی شهر، جدا از خودِ مقدار ذخیره‌شده، چون
     * فهرست شهر یک کشور می‌تواند بسیار بزرگ باشد و همیشه از سرور/Scoped
     * به همان کشور خوانده می‌شود (رجوع به originCities()/destinationCities()).
     */
    public string $originCityQuery = '';

    public string $destinationCityQuery = '';

    /**
     * پیش از هر Commit واقعی به سرور اجرا می‌شود (Livewire Lifecycle
     * Hook استاندارد) — تنها نقطه‌ای که hasSearched را «کثیف» (false)
     * می‌کند، مستقل از این‌که مقدار تازه واقعاً با مقدار قبلی فرق داشته
     * باشد یا نه (همان رفتار محافظه‌کارانه‌ای که این Spec می‌خواهد: هر
     * تغییر Draft معنادار، حتی یک فیلد، جست‌وجوی قبلی را «قدیمی» می‌کند).
     * عمداً فقط شش فیلد Draft معنادار را نگاه می‌کند — originCityQuery/
     * destinationCityQuery (متن تایپ‌شده در Search Box منوی شهر) و page
     * جزو این‌ها نیستند، چون هیچ‌کدام فیلتر واقعی نیستند.
     */
    public function updating(string $name): void
    {
        if (in_array($name, ['type', 'originCountry', 'originCity', 'destinationCountry', 'destinationCity', 'travelDate'], true)) {
            $this->hasSearched = false;
        }
    }

    /**
     * انتخاب کشور مبدأ تازه، شهر مبدأ Draft قبلاً انتخاب‌شده را باطل
     * می‌کند — چون شهر متعلق به کشور قبلی دیگر با کشور جدید سازگار نیست
     * (همان قید Create::updatedOriginCountry()). این پاک‌شدن فوری است
     * (روی Draft)، نه چیزی که منتظر کلیک «جستجو» بماند — کشور→شهر همیشه
     * باید بی‌درنگ باشد.
     */
    public function updatedOriginCountry(): void
    {
        $this->originCity = '';
        $this->originCityQuery = '';
    }

    public function updatedDestinationCountry(): void
    {
        $this->destinationCity = '';
        $this->destinationCityQuery = '';
    }

    /**
     * تغییر نوع Draft به چیزی غیر از Traveler/Companion (یعنی Cargo یا
     * «همه») تاریخ سفر Draft قبلاً انتخاب‌شده را هم فوراً پاک می‌کند —
     * چون آن Input دیگر در View نمایش داده نمی‌شود. این پاک‌سازی روی
     * Draft کافی است تا مقدار قدیمی هرگز به Applied نرسد: search() فقط
     * از روی همین Draft (که همین الان پاک شده) کپی می‌کند، پس یک تاریخ
     * قدیمی هرگز نمی‌تواند یک جست‌وجوی بعدی Cargo/همه را تحت تأثیر قرار
     * دهد.
     */
    public function updatedType(): void
    {
        if (! in_array($this->type, [Advertisement::TYPE_TRAVELER, Advertisement::TYPE_COMPANION], true)) {
            $this->travelDate = '';
        }
    }

    /**
     * تنها نقطه‌ای که Draft را به Applied کپی می‌کند — یعنی تنها لحظه‌ای
     * که یک جست‌وجوی واقعی جدید ممکن است نتایج را عوض کند. Pagination هم
     * همین‌جا به صفحهٔ اول برمی‌گردد (نه با هر تغییر Draft).
     */
    public function search(): void
    {
        $this->appliedType = $this->type;
        $this->appliedOriginCountry = $this->originCountry;
        $this->appliedOriginCity = $this->originCity;
        $this->appliedDestinationCountry = $this->destinationCountry;
        $this->appliedDestinationCity = $this->destinationCity;
        $this->appliedTravelDate = $this->travelDate;
        $this->hasSearched = true;

        $this->resetPage();
    }

    /**
     * مسیر/تاریخ (هم Draft هم Applied) را کامل پاک می‌کند — اما عمداً
     * «type» را دست‌نخورده می‌گذارد. تصمیم محصول: نوع آگهی یک SELECTION
     * پایدار است، نه یک فیلتر فرعیِ فرم که Reset باید آن را هم مثل
     * مبدأ/مقصد/تاریخ به حالت اولیه برگرداند — کاربری که مثلاً «مسافر» را
     * انتخاب کرده و بعد می‌خواهد فقط مسیر/تاریخ را پاک کند، نباید با یک
     * کلیک Reset به «همه» پرتاب شود. appliedType هم صریحاً با همان مقدار
     * فعلی type (نه با reset()) پر می‌شود تا نتایج بعد از Reset دقیقاً
     * «همهٔ آگهی‌های عمومی همان نوع» باشد، نه «همهٔ آگهی‌های عمومی هر نوع».
     * وقتی type از قبل «همه» (رشتهٔ خالی) بوده، همین رفتار طبیعتاً روی
     * «همه» باقی می‌ماند — هیچ حالت خاصی برای آن لازم نیست.
     *
     * hasSearched هم صریحاً true می‌شود، نه false — بازبینی این مرحله:
     * Reset خودش یک اقدام Apply است، نه یک پاک‌سازی صرف. بلافاصله بعد از
     * این متد، Draft و Applied هر دو دقیقاً همین حالت پاک‌شده/حفظ‌شدهٔ
     * نوع را نشان می‌دهند و نتایج هم واقعاً همین را Query می‌کنند — یعنی
     * جست‌وجوی فعلی «به‌روز» است، پس دکمهٔ «جستجو» باید بلافاصله زرد
     * بماند/بشود، نه این‌که کاربر مجبور شود برای همان حالت از قبل صریح
     * روی «جستجو» دوباره کلیک کند. $this->reset([...]) پایین از مسیر
     * Lifecycle استاندارد Livewire (updating()) عبور نمی‌کند، پس این‌جا
     * صریحاً ست می‌شود، نه با تکیه بر updating().
     */
    public function resetFilters(): void
    {
        $this->reset([
            'originCountry',
            'originCity',
            'originCityQuery',
            'destinationCountry',
            'destinationCity',
            'destinationCityQuery',
            'travelDate',
        ]);

        $this->appliedType = $this->type;
        $this->appliedOriginCountry = '';
        $this->appliedOriginCity = '';
        $this->appliedDestinationCountry = '';
        $this->appliedDestinationCity = '';
        $this->appliedTravelDate = '';
        $this->hasSearched = true;

        $this->resetPage();
    }

    /**
     * فهرست کامل کشورها (۲۵۰ ردیف، از دیتاست محلی World) — همان
     * Create::countries()، هیچ بار سنگینی ندارد.
     */
    public function countries(): Collection
    {
        return WorldCountry::query()->orderBy('name')->get(['iso2', 'name']);
    }

    /**
     * شهرهای متعلق به کشور مبدأ Draft انتخاب‌شده — همیشه Scoped به همان
     * کشور و محدود به سقف معقول (۵۰ ردیف)، هرگز کل فهرست یک کشور یک‌جا
     * (همان دلیل Create::originCities(): برخی کشورها ده‌ها هزار شهر در
     * دیتاست محلی دارند).
     */
    public function originCities(): Collection
    {
        if ($this->originCountry === '') {
            return collect();
        }

        return WorldCity::query()
            ->where('country_code', $this->originCountry)
            ->when($this->originCityQuery !== '', fn ($q) => $q->where('name', 'like', $this->originCityQuery.'%'))
            ->orderBy('name')
            ->limit(50)
            ->get(['id', 'name']);
    }

    public function destinationCities(): Collection
    {
        if ($this->destinationCountry === '') {
            return collect();
        }

        return WorldCity::query()
            ->where('country_code', $this->destinationCountry)
            ->when($this->destinationCityQuery !== '', fn ($q) => $q->where('name', 'like', $this->destinationCityQuery.'%'))
            ->orderBy('name')
            ->limit(50)
            ->get(['id', 'name']);
    }

    public function render(AdvertisementQueryService $advertisements)
    {
        // فقط Applied — هرگز Draft — منبع Query نتایج است (رجوع به
        // docblock بالای کلاس).
        $filters = array_filter([
            'type' => $this->appliedType,
            'origin_country' => $this->appliedOriginCountry,
            'origin_city' => $this->appliedOriginCity,
            'destination_country' => $this->appliedDestinationCountry,
            'destination_city' => $this->appliedDestinationCity,
        ]);

        // Cargo ندارد و «همه» عمداً مبهم است — فیلتر تاریخ فقط زمانی اعمال
        // می‌شود که هم نوع Applied واقعاً Traveler/Companion باشد و هم
        // مقداری واقعاً ست شده باشد.
        if ($this->appliedTravelDate !== '' && in_array($this->appliedType, [Advertisement::TYPE_TRAVELER, Advertisement::TYPE_COMPANION], true)) {
            $filters['travel_date_from'] = $this->appliedTravelDate;
            $filters['travel_date_to'] = $this->appliedTravelDate;
        }

        $results = $advertisements->publicQuery($filters)
            ->with('user')
            ->paginate(12);

        // نگاشت کد کشور -> نام کشور برای نمایش کارت‌ها (رجوع به Blade)؛
        // یک‌بار در هر Render خوانده می‌شود، نه یک Query جدا به‌ازای هر
        // کارت — همان ۲۵۰ ردیف سبک countries() بالا.
        $countryNames = $this->countries()->pluck('name', 'iso2');

        return view('livewire.advertisements.browse', [
            'advertisements' => $results,
            'countryNames' => $countryNames,
        ])->layout('layouts.app');
    }
}
