<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * جدول مرکزی و واحد برای هر سه نوع آگهی (ارسال بار/مسافر/همسفر). رجوع به
 * Migration `create_advertisements_table` برای دلیل انتخاب یک جدول واحد
 * به‌جای سه جدول جدا، و برای این‌که چرا فیلدهای اختصاصی هر نوع در
 * meta_json نگه داشته می‌شوند نه ستون‌های جدا.
 *
 * این کلاس فقط پایه دامنه (Phase 2 — کوچک‌ترین برش امن اول) است: هیچ
 * Service/Controller/Policy ای هنوز روی آن ساخته نشده. تنها منطق کسب‌وکاری
 * که همین حالا در سطح مدل اجرا می‌شود، قید booted() زیر است — چون این یک
 * تصمیم محصول قطعی (Phase 2) است که باید صرف‌نظر از این‌که چه Caller ای
 * (وب، API آینده، Telegram آینده) رکورد را ذخیره می‌کند، یکسان اجرا شود؛
 * دقیقاً همان الگویی که AdminAuditLog::booted() برای Append-only و
 * User::healExpiredSuspensionIfNeeded() برای انقضای Suspend در Phase 1
 * استفاده کرده‌اند.
 *
 * Kolehchi Koolbar Import Bridge:
 * Advertisementهای واردشده از Koolbar Telegram می‌توانند user_id=null
 * داشته باشند. منبع Import و شناسه خارجی و metadata فنی آن‌ها در ستون‌های
 * مستقل source/source_external_id/source_metadata_json/imported_at
 * نگهداری می‌شود و به User جعلی متصل نمی‌شوند.
 */
class Advertisement extends Model
{
    /** @use HasFactory<\Database\Factories\AdvertisementFactory> */
    use HasFactory, SoftDeletes;

    public const TYPE_CARGO = 'cargo';

    public const TYPE_TRAVELER = 'traveler';

    public const TYPE_COMPANION = 'companion';

    public const TYPES = [self::TYPE_CARGO, self::TYPE_TRAVELER, self::TYPE_COMPANION];

    public const STATUS_PENDING_REVIEW = 'pending_review';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_EXPIRED = 'expired';

    /**
     * Phase 2 Slice 2 — گردش‌کار مدیریتی: یک آگهی published را که یک
     * Moderator موقتاً از دسترس عموم خارج می‌کند (متمایز از «rejected»
     * که فقط برای آگهی هنوز بازبینی‌نشده معنا دارد). جفت متقارن آن
     * «restore» است.
     */
    public const STATUS_SUSPENDED = 'suspended';

    /**
     * Phase 2 Slice 2 — پایان چرخه حیات یک آگهی به تصمیم مالک/Staff
     * (مثلاً «معامله انجام شد»/«سفر تمام شد»)، متمایز از Soft Delete
     * واقعی (که برای این Slice ساخته نشده) و متمایز از «expired» (که
     * خودکار و بر پایه زمان است).
     */
    public const STATUS_ARCHIVED = 'archived';

    public const STATUSES = [
        self::STATUS_PENDING_REVIEW,
        self::STATUS_PUBLISHED,
        self::STATUS_REJECTED,
        self::STATUS_EXPIRED,
        self::STATUS_SUSPENDED,
        self::STATUS_ARCHIVED,
    ];

    /**
     * فیلدهای «عمومی/محتوایی» که تغییرشان روی یک آگهی «مسافر» منتشرشده
     * باید دوباره به pending_review برگرداند (تصمیم محصول Phase 2، مورد
     * ۲: «هر تغییر فیلد عمومی/محتوایی در آگهی مسافر منتشرشده باید دوباره
     * به pending_review برگردد؛ بار و همسفر منتشرشده باقی می‌مانند»).
     *
     * فیلدهای اداری/داخلی (status, rejection_reason, published_at,
     * expires_at, approved_by, approved_at, views_count) عمداً اینجا
     * نیستند — تغییر آن‌ها (مثلاً توسط بازبینی Staff یا انقضای خودکار
     * فاز بعد) نباید این قید را دوباره فعال کند.
     *
     * فیلدهای Import Bridge نیز عمداً MATERIAL_FIELDS نیستند؛ تغییر
     * metadata فنی منبع Import نباید یک Traveler منتشرشده را به
     * pending_review برگرداند.
     */
    public const MATERIAL_FIELDS = [
        'type',
        'origin_country',
        'origin_city',
        'destination_country',
        'destination_city',
        'travel_date',
        'airline',
        'title',
        'description',
        'price',
        'currency',
        'meta_json',
    ];

    protected $fillable = [
        'user_id',

        // Koolbar Telegram → Kolehchi Import Bridge.
        'source',
        'source_external_id',
        'source_metadata_json',
        'imported_at',

        'type',
        'status',
        'origin_country',
        'origin_city',
        'destination_country',
        'destination_city',
        'travel_date',
        'airline',
        'title',
        'description',
        'price',
        'currency',
        'meta_json',
        'rejection_reason',
        'published_at',
        'expires_at',
        'approved_by',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'travel_date' => 'date',
            'price' => 'decimal:2',
            'meta_json' => 'array',

            // Koolbar Telegram → Kolehchi Import Bridge.
            'source_metadata_json' => 'array',
            'imported_at' => 'datetime',

            'views_count' => 'integer',
            'published_at' => 'datetime',
            'expires_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    /**
     * اجرای تصمیم محصول Phase 2 مورد ۲ در سطح مدل (نه در یک Service/
     * Controller که فردا ممکن است فراموش شود یا چندبار پیاده‌سازی شود).
     * فقط زمانی فعال می‌شود که:
     * ۱) نوع آگهی «مسافر» باشد (بار/همسفر منتشرشده هرگز به این قید
     *    برخورد نمی‌کنند)،
     * ۲) وضعیت *قبل* از این Update واقعاً published بوده (نه در حال
     *    اولین انتشار)،
     * ۳) خودِ همین Update عمداً status را تغییر نداده باشد (مثلاً Staff
     *    که صریحاً آن را reject/expire می‌کند نباید این قید بازنویسی‌اش
     *    کند)،
     * ۴) حداقل یکی از فیلدهای عمومی/محتوایی (MATERIAL_FIELDS) واقعاً
     *    Dirty باشد — تغییر فقط فیلدهای اداری (مثل approved_at,
     *    views_count) هرگز این قید را فعال نمی‌کند.
     */
    protected static function booted(): void
    {
        static::updating(function (self $advertisement) {
            if ($advertisement->type !== self::TYPE_TRAVELER) {
                return;
            }

            if ($advertisement->getOriginal('status') !== self::STATUS_PUBLISHED) {
                return;
            }

            if ($advertisement->isDirty('status')) {
                return;
            }

            if (! $advertisement->isDirty(self::MATERIAL_FIELDS)) {
                return;
            }

            $origin = strtoupper(trim((string) $advertisement->origin_country));
            $destination = strtoupper(trim((string) $advertisement->destination_country));

            $isRestrictedIranCanadaRoute =
                ($origin === 'IR' && $destination === 'CA')
                || ($origin === 'CA' && $destination === 'IR');

            if ($isRestrictedIranCanadaRoute) {
                $advertisement->status = self::STATUS_PENDING_REVIEW;
            }
        });
    }

    /**
     * برای Advertisementهای Native یک User واقعی وجود دارد.
     * Imported Advertisementهای Koolbar می‌توانند user_id=null داشته
     * باشند؛ Eloquent در آن حالت این Relationship را به null Resolve
     * می‌کند و User جعلی ساخته نمی‌شود.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Phase 15B-A — Reports filed against this advertisement. Polymorphic —
     * resolves via the morph map registered in
     * App\Providers\AppServiceProvider.
     */
    public function reports(): MorphMany
    {
        return $this->morphMany(Report::class, 'reportable');
    }

    /**
     * Phase 17A — every Telegram broadcast row this advertisement ever
     * accumulated (see App\Models\AdvertisementTelegramPublication's own
     * docblock for why more than one row per advertisement is normal: one
     * per destination, and a new row per publish-worthy event over the
     * advertisement's lifetime). Ordered newest-first purely for display
     * (App\Http\Livewire\Admin\AdvertisementModeration) — no caller relies
     * on this ordering for any business rule.
     */
    public function telegramPublications(): HasMany
    {
        return $this->hasMany(AdvertisementTelegramPublication::class)->latest();
    }

    /**
     * Kolehchi traveler-review — the TravelerVerification linked to this
     * exact advertisement, if any (App\Models\TravelerVerification::
     * advertisement_id remains the sole per-advertisement authorization
     * boundary — see that model's docblock). Nothing prevents more than one
     * row from sharing the same advertisement_id at the database level, so
     * `latest()` deterministically picks the most recently created one —
     * consumed by App\Http\Livewire\Admin\AdvertisementReview and by
     * AdvertisementService::approve()'s document-completeness gate.
     */
    public function travelerVerification(): HasOne
    {
        return $this->hasOne(TravelerVerification::class)->latest();
    }

    public function isPendingReview(): bool
    {
        return $this->status === self::STATUS_PENDING_REVIEW;
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }

    public function isExpired(): bool
    {
        return $this->status === self::STATUS_EXPIRED;
    }

    public function isSuspended(): bool
    {
        return $this->status === self::STATUS_SUSPENDED;
    }

    public function isArchived(): bool
    {
        return $this->status === self::STATUS_ARCHIVED;
    }

    /**
     * تشخیص محض (بدون هیچ نوشتن/Side effect) این‌که یک آگهی published
     * باید منقضی تلقی شود اما هنوز status آن expired نشده — چون طبق
     * الزام صریح Phase 2 Slice 2 هیچ Scheduled Command/Cron ای هنوز
     * ساخته نشده که واقعاً این انتقال را انجام دهد. مصرف‌کننده این متد
     * (یک Command در فاز بعد) مسئول واقعاً تغییردادن status است.
     */
    public function isDueForExpiration(): bool
    {
        return $this->isPublished() && $this->expires_at !== null && $this->expires_at->isPast();
    }

    /**
     * جفت Instance-level برای scopePubliclyVisible() — مصرف‌کننده اصلی
     * آن AdvertisementController::show() است (Phase 2 Slice 3): تشخیص
     * ۴۰۴ برای آگهی‌هایی که وجود دارند اما برای عموم نیستند (رجوع به
     * docblock scopePubliclyVisible برای این‌که چرا فقط isPublished()
     * کافی نیست).
     */
    public function isPubliclyVisible(): bool
    {
        return $this->isPublished() && ! $this->isDueForExpiration();
    }

    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED);
    }

    public function scopePendingReview(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING_REVIEW);
    }

    public function scopeExpired(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_EXPIRED);
    }

    /**
     * آگهی‌های published که expires_at آن‌ها گذشته اما هنوز status=expired
     * نشده‌اند (هنوز هیچ Sweep/Self-heal ای برای این Slice ساخته نشده —
     * طبق الزام صریح: «فقط تشخیص، بدون Cron/Scheduled Command»). یک
     * Command در فاز بعد مصرف‌کننده این Scope خواهد بود.
     */
    public function scopeDueForExpiration(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now());
    }

    public function scopeOwnedBy(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Phase 2 Slice 3 — تعریف واحد «قابل‌مشاهده برای عموم» که توسط
     * AdvertisementQueryService (و از طریق آن، وب/API/تلگرام) استفاده
     * می‌شود. عمداً فقط status=published را کافی نمی‌داند: چون هنوز هیچ
     * Scheduled Command ای وجود ندارد که آگهی published با expires_at
     * گذشته را واقعاً به expired تبدیل کند (رجوع به docblock
     * isDueForExpiration()/scopeDueForExpiration())، بدون این قید دوم یک
     * آگهی منقضی‌شده اما هنوز status=published آن به‌اشتباه در نتایج
     * عمومی می‌ماند. suspended/archived/rejected/pending_review همگی به
     * دلیل مقدار متفاوت status به‌طور طبیعی حذف می‌شوند.
     */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED)
            ->where(function (Builder $q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            });
    }

    /**
     * جفت متمم scopePubliclyVisible(): برای فیلتر داخلی/مدیریتی «آگهی‌های
     * منقضی» — هم آگهی‌هایی که رسماً status=expired شده‌اند و هم
     * published هایی که فقط هنوز منتظر Sweep/Self-heal آینده هستند
     * (تا وقتی آن Command ساخته شود، این دو حالت برای مصرف‌کننده فیلتر
     * باید یکسان «منقضی» به‌حساب بیایند).
     */
    public function scopeEffectivelyExpired(Builder $query): Builder
    {
        return $query->where(function (Builder $q) {
            $q->where('status', self::STATUS_EXPIRED)
                ->orWhere(function (Builder $q2) {
                    $q2->where('status', self::STATUS_PUBLISHED)
                        ->whereNotNull('expires_at')
                        ->where('expires_at', '<=', now());
                });
        });
    }

    /**
     * فیلتر مسیر (مبدأ/مقصد) — پایه Scope برای جست‌وجو/فیلتر فاز بعد؛
     * هر دو پارامتر اختیاری‌اند تا با فیلترهای جزئی UI هم سازگار باشد.
     */
    public function scopeForRoute(Builder $query, ?string $originCity = null, ?string $destinationCity = null): Builder
    {
        return $query
            ->when($originCity, fn (Builder $q) => $q->where('origin_city', $originCity))
            ->when($destinationCity, fn (Builder $q) => $q->where('destination_city', $destinationCity));
    }
}
