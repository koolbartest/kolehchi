<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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

    public const STATUSES = [
        self::STATUS_PENDING_REVIEW,
        self::STATUS_PUBLISHED,
        self::STATUS_REJECTED,
        self::STATUS_EXPIRED,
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
     */
    public const MATERIAL_FIELDS = [
        'type',
        'origin_country',
        'origin_city',
        'destination_country',
        'destination_city',
        'travel_date',
        'title',
        'description',
        'price',
        'currency',
        'meta_json',
    ];

    protected $fillable = [
        'user_id',
        'type',
        'status',
        'origin_country',
        'origin_city',
        'destination_country',
        'destination_city',
        'travel_date',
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

            if ($advertisement->isDirty(self::MATERIAL_FIELDS)) {
                $advertisement->status = self::STATUS_PENDING_REVIEW;
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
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

    public function scopeOwnedBy(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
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
