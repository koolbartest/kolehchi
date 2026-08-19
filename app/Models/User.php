<?php

namespace App\Models;

use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    // رفع اشکال Revision 3 (کشف‌شده حین کار روی مورد ۵): قبلاً فقط Contract
    // «MustVerifyEmail» (پیشوند Illuminate\Contracts\Auth) پیاده‌سازی شده بود،
    // بدون Trait واقعی «Illuminate\Auth\MustVerifyEmail» که متدهای واقعی
    // getEmailForVerification()/markEmailAsVerified()/hasVerifiedEmail()/
    // sendEmailVerificationNotification() را فراهم می‌کند. بدون این Trait،
    // کل جریان Email Verification (وب و API) با خطای Fatal «Class does not
    // implement...» یا «Call to undefined method» شکست می‌خورد.
    use HasApiTokens, HasFactory, HasRoles, MustVerifyEmailTrait, Notifiable, SoftDeletes;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';
    public const STATUS_BANNED = 'banned';

    /**
     * Whitelist صریح مقادیر معتبر status — رفع اشکال Revision 4 مورد ۱۴:
     * هر جای پروژه که status از ورودی کاربر (Query Param فیلتر، مقدار
     * Select در Livewire) خوانده می‌شود باید در برابر همین فهرست Validate
     * شود، نه این‌که هر رشته دلخواه پذیرفته شود. توجه: خودِ نوشتن ستون
     * status روی رکورد کاربر هرگز مستقیماً از ورودی کاربر نمی‌آید — همیشه
     * از طریق همین ثابت‌ها در UserManagement::suspend/ban/reactivate()
     * با forceFill() تنظیم می‌شود؛ این Whitelist مخصوص ورودی‌های
     * Filter/Query است.
     */
    public const STATUSES = [self::STATUS_ACTIVE, self::STATUS_SUSPENDED, self::STATUS_BANNED];

    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'locale',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'phone_encrypted',
        'phone_hash',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'suspended_until' => 'datetime',
            'last_login_at' => 'datetime',
            'telegram_activated_at' => 'datetime',
        ];
    }

    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class);
    }

    /**
     * Phase 15B-A — Reports this user has submitted about others (any
     * target type). No inverse-side moderation UI/query surface consumes
     * this yet (Phase 15B-C) — added now purely as the required domain
     * relationship.
     */
    public function reportsSubmitted(): HasMany
    {
        return $this->hasMany(Report::class, 'reporter_id');
    }

    /**
     * Phase 15B-A — Reports where this user themselves is the reported
     * target (as opposed to an Advertisement or Interaction they're
     * connected to). Polymorphic — resolves via the morph map registered in
     * App\Providers\AppServiceProvider.
     */
    public function reportsReceived(): MorphMany
    {
        return $this->morphMany(Report::class, 'reportable');
    }

    /**
     * Phase 15B-A — UserBlock rows this user created (they are the
     * blocker). App\Services\UserBlockService is the sole write path.
     */
    public function blocksInitiated(): HasMany
    {
        return $this->hasMany(UserBlock::class, 'blocker_id');
    }

    /**
     * Phase 15B-A — UserBlock rows where this user is the blocked party.
     */
    public function blocksReceived(): HasMany
    {
        return $this->hasMany(UserBlock::class, 'blocked_id');
    }

    /**
     * Phase 15C — Reviews this user has written about the other participant
     * of a completed Interaction. App\Services\ReviewService::submit() is
     * the sole write path.
     */
    public function reviewsWritten(): HasMany
    {
        return $this->hasMany(Review::class, 'reviewer_id');
    }

    /**
     * Phase 15C — Reviews where this user themselves is the reviewee.
     */
    public function reviewsReceived(): HasMany
    {
        return $this->hasMany(Review::class, 'reviewee_id');
    }

    /**
     * شماره تلفن را رمزگشایی و برمی‌گرداند؛ هرگز در Log یا Exception Context
     * قرار نگیرد (طبق SECURITY_PRIVACY_BASELINE.md بخش 3).
     */
    public function getPhoneAttribute(): ?string
    {
        return $this->phone_encrypted ? Crypt::decryptString($this->phone_encrypted) : null;
    }

    /**
     * تنظیم شماره تلفن: هم مقدار رمزنگاری‌شده و هم hash برای Unique Check
     * به‌صورت هم‌زمان به‌روزرسانی می‌شوند. نرمال‌سازی از طریق PhoneNormalizer
     * انجام می‌شود — نقطه واحد و یکسان در کل پروژه (رفع اشکال Revision 1).
     */
    public function setPhoneAttribute(?string $value): void
    {
        if ($value === null || $value === '') {
            $this->attributes['phone_encrypted'] = null;
            $this->attributes['phone_hash'] = null;

            return;
        }

        $normalized = \App\Support\PhoneNormalizer::normalize($value);
        $this->attributes['phone_encrypted'] = Crypt::encryptString($normalized);
        $this->attributes['phone_hash'] = \App\Support\PhoneNormalizer::hash($normalized);
    }

    /**
     * رفع اشکال Revision 4 مورد ۹ — تصمیم قطعی مستندشده درباره انقضای
     * Suspend موقت:
     *
     * دو گزینه مطرح در بازبینی: (الف) یک Job/Scheduler که فقط به‌صورت
     * دوره‌ای کاربران منقضی‌شده را Active می‌کند، یا (ب) isActive() که
     * خودش در لحظه بررسی، انقضا را تشخیص و اصلاح می‌کند. این پروژه **هر
     * دو** را به‌صورت مکمل (نه جایگزین هم) پیاده‌سازی می‌کند، با یک منبع
     * حقیقت روشن برای هرکدام:
     *
     * - isActive() (این متد) منبع حقیقتِ **کنترل دسترسی لحظه‌ای** است: هر
     *   کد مسیری که تصمیم امنیتی می‌گیرد (مثل EnsureAccountActive
     *   Middleware) از طریق این متد عبور می‌کند، پس نباید به اجرای یک
     *   Cron وابسته باشد — اگر فقط به Scheduler متکی بودیم، کاربری که
     *   Suspend او دقیقاً همین لحظه منقضی شده اما Cron هنوز اجرا نشده،
     *   به‌اشتباه هم‌چنان مسدود می‌ماند (یک Race Condition واقعی و بد
     *   برای UX). به همین دلیل این متد در همان لحظه بررسی، انقضا را
     *   تشخیص می‌دهد و بلافاصله وضعیت را در دیتابیس هم اصلاح می‌کند
     *   (Self-healing، نه فقط یک محاسبه موقت در Memory) تا خواندن‌های
     *   بعدی (حتی مسیرهایی که از خود isActive() عبور نمی‌کنند، مثل لیست
     *   Admin) هم داده درست ببینند.
     * - App\Console\Commands\ExpireSuspensionsCommand (زیر، از طریق
     *   Scheduler در routes/console.php) یک جاروب دوره‌ای مکمل است: برای
     *   کاربرانی که مدتی است منقضی شده‌اند اما به هیچ دلیلی وارد سیستم
     *   نشده‌اند (و بنابراین هرگز isActive() آن‌ها فراخوانی نشده)، همچنان
     *   رکورد دیتابیس را اصلاح می‌کند — مثلاً برای درستی گزارش‌ها/فهرست
     *   Admin حتی وقتی خود کاربر هفته‌ها لاگین نکرده است.
     *
     * یعنی isActive() منبع حقیقت رفتاری (Authoritative) است؛ Scheduler
     * فقط تضمین می‌کند دیتای ذخیره‌شده هم دیر یا زود با آن هم‌راستا شود.
     */
    public function isActive(): bool
    {
        $this->healExpiredSuspensionIfNeeded();

        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * اگر این کاربر Suspended است و suspended_until گذشته باشد، وضعیت را
     * فوراً به Active اصلاح می‌کند و suspended_until را پاک می‌کند —
     * دقیقاً همان تغییری که Ban/Reactivate دستی هم اعمال می‌کنند، با این
     * تفاوت که اینجا هیچ actor انسانی وجود ندارد (اصلاح خودکار سیستم).
     * به همین دلیل Audit Log این رویداد با actor=null و Action اختصاصی
     * `user.suspension_auto_expired` ثبت می‌شود (همان قرارداد actor=null
     * برای رویدادهای سیستمی/CLI که در SeedOwnerCommand هم استفاده شده).
     *
     * محافظ `! $this->exists`: از تلاش برای INSERT ناخواسته روی یک
     * Instance ساخته‌شده اما هنوز ذخیره‌نشده (مثل User::factory()->make())
     * جلوگیری می‌کند.
     */
    protected function healExpiredSuspensionIfNeeded(): void
    {
        if (! $this->exists) {
            return;
        }

        if ($this->status !== self::STATUS_SUSPENDED) {
            return;
        }

        if (! $this->suspended_until || ! $this->suspended_until->isPast()) {
            return;
        }

        $this->forceFill([
            'status' => self::STATUS_ACTIVE,
            'suspended_until' => null,
        ])->save();

        app(\App\Services\AuditLogService::class)->log(
            null,
            'user.suspension_auto_expired',
            self::class,
            $this->id,
            ['status' => self::STATUS_SUSPENDED],
            ['status' => self::STATUS_ACTIVE],
        );
    }

    public function isSuspended(): bool
    {
        return $this->status === self::STATUS_SUSPENDED;
    }

    public function isBanned(): bool
    {
        return $this->status === self::STATUS_BANNED;
    }

    /**
     * کاربر suspended یا banned امکان ثبت/ویرایش آگهی ندارد (PROF-002).
     * این متد برای استفاده در فازهای بعدی (Listings) از هم‌اکنون آماده است.
     */
    public function canManageListings(): bool
    {
        return $this->isActive() && $this->hasVerifiedEmail();
    }

    /**
     * Kolehchi registration redesign Slice 3 — profile completion state,
     * deliberately derived from existing data (phone on User, country_code
     * on Profile) rather than a new profile_completed column/timestamp:
     * these two fields are exactly what App\Services\ProfileService::
     * completeProfile() writes together in one transaction, so there is no
     * window where they could disagree with a separately-tracked flag.
     * Name/city/address are intentionally not part of this check — see
     * App\Http\Livewire\Profile\CompleteProfile.
     */
    public function hasCompletedProfile(): bool
    {
        return filled($this->phone) && filled($this->profile?->country_code);
    }

    /**
     * Kolehchi registration redesign Slice 4 — unlike hasCompletedProfile()
     * above, this cannot be derived from data written elsewhere: it is a
     * genuinely new fact about the user, so it gets its own nullable
     * timestamp column (telegram_activated_at) rather than a recombination
     * of existing fields. Set exactly once, by
     * App\Services\Telegram\TelegramActivationService::verifyCode() on a
     * successful OTP check. Not read by any gating logic yet — that is
     * Slice 5.
     */
    public function isTelegramActivated(): bool
    {
        return filled($this->telegram_activated_at);
    }

    /**
     * رفع اشکال Revision 4 مورد ۱۰ — تصمیم قطعی و مستندشده درباره
     * بی‌اعتبارسازی دسترسی‌های موجود بعد از تغییر/بازیابی Password:
     *
     * ۱) Sanctum Token ها: بدون قید‌وشرط همه Tokenهای فعلی این کاربر
     *    باطل می‌شوند (`$this->tokens()->delete()`) — چه تغییر Password
     *    از مسیر وب باشد چه API؛ اگر یک Token قبلاً افشا/سرقت شده باشد،
     *    از این لحظه دیگر کار نمی‌کند.
     * ۲) Session های وب (مرورگرهای/دستگاه‌های دیگر): این پروژه به‌جای
     *    Middleware استاندارد Laravel به‌نام `AuthenticateSession`
     *    (`auth.session` — که فقط سشن‌های *دیگر* را در درخواست *بعدی*
     *    آن‌ها، و فقط وقتی actor از قبل در همین Session لاگین است، باطل
     *    می‌کند) مستقیماً ردیف‌های جدول `sessions` (که از قبل در
     *    Migration پایه `0001_01_01_000000_create_users_table.php` با
     *    ستون `user_id` وجود دارد و طبق `.env.example`
     *    (`SESSION_DRIVER=database`) درایور فعال Session این پروژه است)
     *    را برای این کاربر پاک می‌کند. این روش هم برای جریان وب
     *    Authenticated (تغییر Password توسط خود کاربر) و هم برای جریان
     *    ناشناس Forgot Password (که هیچ Session لاگین‌شده‌ای در لحظه
     *    اجرا وجود ندارد) به‌طور یکسان کار می‌کند — برخلاف
     *    `Auth::logoutOtherDevices()` که فقط در حالت اول قابل استفاده
     *    است.
     *    نکته مهم درباره Session *فعلی*: چون Laravel محتوای Session را در
     *    پایان همان درخواست (`StartSession::terminate()`) دوباره با همان
     *    Session ID ذخیره می‌کند، حذف ردیف جدول در میانه درخواست باعث
     *    خروج ناخواسته خود کاربری که همین الان Password را تغییر داده
     *    نمی‌شود — فقط Session های *دیگر* که در این درخواست فعال نیستند
     *    واقعاً از دست می‌روند (دقیقاً رفتار مطلوب: «من» بیرون نروم،
     *    «بقیه» بیرون بروند).
     *
     * محدودیت شناخته‌شده (مستند در KNOWN_ISSUES_R4.md): اگر در آینده
     * `SESSION_DRIVER` به مقداری غیر از `database` (مثل `file` یا `redis`
     * بدون ستون user_id قابل Query) تغییر کند، این متد دیگر Session های
     * دیگر را واقعاً باطل نمی‌کند (فقط Sanctum Token ها باطل می‌مانند)؛
     * چون این یک وابستگی پیکربندی خارج از کنترل کد است، اینجا فقط مستند
     * می‌شود، نه اینکه در Runtime بررسی/Enforce شود.
     */
    public function revokeAllTokensAndOtherSessions(): void
    {
        $this->tokens()->delete();

        DB::table('sessions')->where('user_id', $this->id)->delete();
    }

    /**
     * رفع اشکال Revision 4 مورد ۱۲: بدون این Override، Laravel Notification
     * پیش‌فرض انگلیسی `Illuminate\Auth\Notifications\VerifyEmail` را از
     * طریق `Illuminate\Auth\MustVerifyEmail` (Trait پایه) ارسال می‌کند. این
     * متد دقیقاً همان الگوی مستندشده رسمی Laravel برای Customize کردن
     * Notification تأیید ایمیل است. فقط مسیر **وب** را پوشش می‌دهد — مسیر
     * API صراحتاً و مستقیماً `ApiVerifyEmailNotification` را در
     * AuthController::register()/sendVerification() صدا می‌زند (رجوع به
     * Revision 3 مورد ۵ و Revision 4 مورد ۲)، هرگز از طریق این متد.
     */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailNotification());
    }

    /**
     * رفع اشکال Revision 4 مورد ۱۲: بدون این Override،
     * `Illuminate\Auth\Passwords\CanResetPassword` (از طریق
     * `Illuminate\Foundation\Auth\User` پایه) Notification پیش‌فرض
     * انگلیسی `Illuminate\Auth\Notifications\ResetPassword` را ارسال
     * می‌کند. این متد توسط `Password::sendResetLink()` فراخوانی می‌شود که
     * هم مسیر وب (App\Http\Livewire\Auth\ForgotPassword) و هم مسیر API
     * (App\Http\Controllers\Api\AuthController::forgotPassword()) از آن
     * استفاده می‌کنند — پس یک Override واحد اینجا هر دو مسیر را پوشش
     * می‌دهد.
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }
}
