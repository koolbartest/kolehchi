<?php

namespace App\Services;

use App\Models\Advertisement;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * Phase 2 Slice 3 — تک نقطه مرکزی جست‌وجو/فیلتر آگهی، طبق همان الزام
 * معماری AdvertisementService (رجوع به docblock آن کلاس): وب، پنل ادمین،
 * تلگرام و API آینده موبایل/PWA همه باید از همین سرویس عبور کنند تا هیچ
 * منطق جست‌وجو/فیلتر در Controller/Livewire/Telegram Handler تکرار نشود.
 *
 * دو نقطه ورود عمدی و کاملاً متمایز:
 * - publicQuery(): همیشه فقط Advertisement::scopePubliclyVisible() —
 *   هیچ Caller ای (نه Controller API، نه هیچ‌کس دیگر) نمی‌تواند با ارسال
 *   فیلتر status این محدودیت را دور بزند، چون این متد اصلاً فیلتر status
 *   را نمی‌پذیرد.
 * - query($actor, $filters): مسیر داخلی/مدیریتی. اگر actor طبق
 *   AdvertisementPolicy::viewAnyStatus() مجاز به Moderate باشد، به همه
 *   Status/Owner ها دسترسی کامل دارد (فیلتر status/user_id/active/expired
 *   قابل استفاده است). در غیر این صورت (کاربر عادی) Query به آگهی‌های
 *   خودش (هر Status) محدود می‌شود — دقیقاً هم‌راستا با
 *   AdvertisementPolicy::view() که مالک را حتی روی آگهی pending/rejected
 *   خودش مجاز می‌داند — و فیلتر user_id ارسالی نادیده گرفته می‌شود تا
 *   کاربر عادی نتواند با آن به آگهی‌های غیرمنتشر کاربر دیگر دسترسی بگیرد.
 */
class AdvertisementQueryService
{
    public function publicQuery(array $filters = []): Builder
    {
        $query = Advertisement::query()->publiclyVisible();

        $this->applyCommonFilters($query, $filters);

        return $query->orderByDesc('published_at')->orderByDesc('id');
    }

    public function query(?User $actor, array $filters = []): Builder
    {
        if ($actor === null) {
            return $this->publicQuery($filters);
        }

        if (Gate::forUser($actor)->allows('viewAnyStatus', Advertisement::class)) {
            $query = Advertisement::query();
            $this->applyCommonFilters($query, $filters);
            $this->applyInternalOnlyFilters($query, $filters);

            return $query->orderByDesc('created_at')->orderByDesc('id');
        }

        $ownFilters = $filters;
        unset($ownFilters['user_id']);

        $query = Advertisement::query()->ownedBy($actor->id);
        $this->applyCommonFilters($query, $ownFilters);
        $this->applyInternalOnlyFilters($query, $ownFilters);

        return $query->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * فیلترهایی که هم برای Query عمومی و هم داخلی معنا دارند — هیچ‌کدام
     * توانایی افشای آگهی غیرقابل‌مشاهده را ندارند (user_id فقط محدودتر
     * می‌کند، هیچ وقت محدودیت publiclyVisible/ownedBy پایه را کنار
     * نمی‌زند).
     */
    private function applyCommonFilters(Builder $query, array $filters): void
    {
        $query
            ->when($filters['type'] ?? null, fn (Builder $q, string $v) => $q->ofType($v))
            ->when($filters['origin_country'] ?? null, fn (Builder $q, string $v) => $q->where('origin_country', $v))
            ->when($filters['origin_city'] ?? null, fn (Builder $q, string $v) => $q->where('origin_city', $v))
            ->when($filters['destination_country'] ?? null, fn (Builder $q, string $v) => $q->where('destination_country', $v))
            ->when($filters['destination_city'] ?? null, fn (Builder $q, string $v) => $q->where('destination_city', $v))
            ->when($filters['user_id'] ?? null, fn (Builder $q, int $v) => $q->ownedBy($v))
            ->when($filters['published_from'] ?? null, fn (Builder $q, string $v) => $q->where('published_at', '>=', $v))
            ->when($filters['published_to'] ?? null, fn (Builder $q, string $v) => $q->where('published_at', '<=', $v))
            // whereDate() (نه where() ساده) — travel_date به‌صورت Carbon 'date'
            // Cast شده اما هنگام ذخیره با فرمت کامل datetime (مثلاً
            // «2026-09-01 00:00:00») سریالایز می‌شود؛ مقایسهٔ رشته‌ای ساده با
            // یک رشتهٔ فقط-تاریخ (مثلاً «2026-09-01») برای کران بالا (<=)
            // به‌اشتباه شکست می‌خورد چون «2026-09-01 00:00:00» از نظر رشته‌ای
            // بزرگ‌تر از «2026-09-01» است. whereDate() هر دو طرف را روی
            // بخش تاریخ (بدون زمان) مقایسه می‌کند، مستقل از Driver دیتابیس.
            ->when($filters['travel_date_from'] ?? null, fn (Builder $q, string $v) => $q->whereDate('travel_date', '>=', $v))
            ->when($filters['travel_date_to'] ?? null, fn (Builder $q, string $v) => $q->whereDate('travel_date', '<=', $v))
            ->when($filters['keyword'] ?? null, fn (Builder $q, string $v) => $this->applyKeyword($q, $v));
    }

    /**
     * فقط در مسیر داخلی/مدیریتی معتبرند: انتخاب صریح یک Status خاص، یا
     * تقاطع «فقط فعال/غیرمنقضی» (همان publiclyVisible) و «فقط منقضی»
     * (effectivelyExpired) — رجوع به docblock آن دو Scope در مدل.
     */
    private function applyInternalOnlyFilters(Builder $query, array $filters): void
    {
        $query
            ->when($filters['status'] ?? null, fn (Builder $q, string $v) => $q->where('status', $v))
            ->when($filters['active'] ?? false, fn (Builder $q) => $q->publiclyVisible())
            ->when($filters['expired'] ?? false, fn (Builder $q) => $q->effectivelyExpired());
    }

    private function applyKeyword(Builder $query, string $keyword): Builder
    {
        return $query->where(function (Builder $q) use ($keyword) {
            $q->where('title', 'like', "%{$keyword}%")
                ->orWhere('description', 'like', "%{$keyword}%");
        });
    }
}
