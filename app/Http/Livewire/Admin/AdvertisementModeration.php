<?php

namespace App\Http\Livewire\Admin;

use App\Http\Livewire\Concerns\BlocksDuringMaintenance;
use App\Models\Advertisement;
use App\Services\AdvertisementQueryService;
use App\Services\AdvertisementService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Phase 2 Slice 9 — پنل مدیریتی گردش‌کار آگهی. این Component سه مسئولیت
 * دارد: (۱) مجوزدهی ورود به کل صفحه از طریق همان Ability ای که Slice 3
 * دقیقاً برای همین منظور ساخت — AdvertisementPolicy::viewAnyStatus() —
 * (۲) فهرست/فیلتر کاملاً از AdvertisementQueryService::query() (بدون
 * فیلتر user_id، بر خلاف MyAdvertisements Slice 6، چون این صفحه عمداً
 * باید آگهی همه کاربران را ببیند)، (۳) هر عملیات مدیریتی مستقیماً به
 * AdvertisementService سپرده می‌شود. هیچ قانون گردش‌کار/انتقال Status/
 * دیدپذیری/انقضا اینجا تصمیم‌گیری نمی‌شود — این Component حتی اگر یک
 * دکمه را رندر کند، تصمیم واقعی مجاز/غیرمجاز و صحت انتقال کاملاً توسط
 * Policy/Service (که هرکدام دوباره و مستقل خودشان Gate را بررسی می‌کنند)
 * گرفته می‌شود.
 *
 * الگوی «دلیل» (reject/suspend) دقیقاً از
 * App\Http\Livewire\Admin\UserManagement::validateReason() پیروی می‌کند
 * (Validator::make() صریح، نه $this->validate()) — با یک تفاوت عمدی:
 * برای reject «required» است (نه «nullable» مثل suspend/ban کاربر)، چون
 * AdvertisementService::reject() خودش reason را nullable نگه می‌دارد
 * (این Slice اجازه تغییر آن را ندارد) — پس الزامی‌بودن واقعی این فیلد
 * فقط می‌تواند در همین لایه UI (یک بررسی شکل ورودی، نه یک قانون
 * کسب‌وکاری تازه) اعمال شود.
 *
 * دقیقاً مثل UserManagement، خود Service با app() فراخوانی می‌شود (نه
 * Method Injection کنار یک آرگومان Scalar از wire:click) تا از هرگونه
 * ابهام ترتیب پارامتر جلوگیری شود.
 *
 * Phase 17A — render() now eager-loads telegramPublications() alongside
 * user, for the Telegram publication panel added to the view
 * (resources/views/livewire/admin/partials/
 * advertisement-telegram-publications.blade.php).
 *
 * Phase 17D — that panel is no longer purely display-only: retractTelegramPublications()
 * below is its one action method, following the exact same
 * findOrFail()+delegate-to-Service shape as approve()/reject()/suspend()/
 * restore()/archive() above. Authorization and eligibility are decided
 * entirely by AdvertisementService::retractTelegramPublicationsManually()
 * (and, beneath it, AdvertisementPolicy::retractTelegramPublication()) —
 * never here.
 */
class AdvertisementModeration extends Component
{
    use WithPagination, BlocksDuringMaintenance;

    public string $status = '';

    public string $type = '';

    public string $originCountry = '';

    public string $originCity = '';

    public string $destinationCountry = '';

    public string $destinationCity = '';

    public string $keyword = '';

    /**
     * Key = شناسه آگهی. جدا از سایر فیلترها نگه‌داشته می‌شود چون این‌ها
     * ورودی فرم یک عملیات مشخص‌اند، نه یک فیلتر جست‌وجو.
     */
    public array $rejectReasons = [];

    public array $suspendReasons = [];

    public function mount(): void
    {
        Gate::authorize('viewAnyStatus', Advertisement::class);
    }

    public function updating(string $name): void
    {
        if ($name !== 'page') {
            $this->resetPage();
        }
    }

    /**
     * میانبر UX برای «مشاهده آگهی‌های مسافر در انتظار بررسی» — فقط یک
     * Preset روی همان دو فیلتر موجود (status/type)، نه یک مسیر جست‌وجوی
     * تازه.
     */
    public function filterPendingTravelers(): void
    {
        $this->status = Advertisement::STATUS_PENDING_REVIEW;
        $this->type = Advertisement::TYPE_TRAVELER;
        $this->resetPage();
    }

    public function approve(int $advertisementId): void
    {
        $advertisement = Advertisement::findOrFail($advertisementId);

        app(AdvertisementService::class)->approve(Auth::user(), $advertisement);
    }

    public function reject(int $advertisementId): void
    {
        $reason = $this->validateRequiredReason($advertisementId, $this->rejectReasons[$advertisementId] ?? null);

        $advertisement = Advertisement::findOrFail($advertisementId);

        app(AdvertisementService::class)->reject(Auth::user(), $advertisement, $reason);

        unset($this->rejectReasons[$advertisementId]);
    }

    public function suspend(int $advertisementId): void
    {
        $reason = $this->validateOptionalReason($advertisementId, $this->suspendReasons[$advertisementId] ?? null);

        $advertisement = Advertisement::findOrFail($advertisementId);

        app(AdvertisementService::class)->suspend(Auth::user(), $advertisement, $reason);

        unset($this->suspendReasons[$advertisementId]);
    }

    public function restore(int $advertisementId): void
    {
        $advertisement = Advertisement::findOrFail($advertisementId);

        app(AdvertisementService::class)->restore(Auth::user(), $advertisement);
    }

    public function archive(int $advertisementId): void
    {
        $advertisement = Advertisement::findOrFail($advertisementId);

        app(AdvertisementService::class)->archive(Auth::user(), $advertisement);
    }

    /**
     * Phase 17D — manual, staff-triggered Telegram retraction/retry.
     * Exactly the same shape as every other action above: no decision
     * made here, entirely delegated to AdvertisementService::
     * retractTelegramPublicationsManually() (which itself re-checks
     * authorization and eligibility independently).
     */
    public function retractTelegramPublications(int $advertisementId): void
    {
        $advertisement = Advertisement::findOrFail($advertisementId);

        app(AdvertisementService::class)->retractTelegramPublicationsManually(Auth::user(), $advertisement);
    }

    /**
     * کلید Validation عمداً به شناسه آگهی مقید است (نه یک کلید ثابت
     * "reason" مثل UserManagement::validateReason()) — چون این صفحه
     * هم‌زمان چند ردیف/کارت را نمایش می‌دهد؛ یک کلید مشترک باعث می‌شد
     * خطای Validation یک ردیف در همه ردیف‌های دیگر هم (به‌اشتباه) نمایش
     * داده شود.
     */
    private function validateRequiredReason(int $advertisementId, ?string $reason): string
    {
        Validator::make(
            ["reject_reason_{$advertisementId}" => $reason],
            ["reject_reason_{$advertisementId}" => ['required', 'string', 'max:500']],
        )->validate();

        return $reason;
    }

    private function validateOptionalReason(int $advertisementId, ?string $reason): ?string
    {
        Validator::make(
            ["suspend_reason_{$advertisementId}" => $reason],
            ["suspend_reason_{$advertisementId}" => ['nullable', 'string', 'max:500']],
        )->validate();

        return $reason;
    }

    public function render(AdvertisementQueryService $advertisements)
    {
        $actor = Auth::user();

        $filters = array_filter([
            'status' => $this->status,
            'type' => $this->type,
            'origin_country' => $this->originCountry,
            'origin_city' => $this->originCity,
            'destination_country' => $this->destinationCountry,
            'destination_city' => $this->destinationCity,
            'keyword' => $this->keyword,
        ]);

        $results = $advertisements->query($actor, $filters)->with(['user', 'telegramPublications'])->paginate(15);

        return view('livewire.admin.advertisement-moderation', ['advertisements' => $results])
            ->layout('layouts.admin');
    }
}
