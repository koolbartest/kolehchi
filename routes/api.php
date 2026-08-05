<?php

use App\Http\Controllers\Api\Admin\AdvertisementController as AdminAdvertisementController;
use App\Http\Controllers\Api\Admin\AuditLogController;
use App\Http\Controllers\Api\Admin\SettingController;
use App\Http\Controllers\Api\Admin\TravelerVerificationController as AdminTravelerVerificationController;
use App\Http\Controllers\Api\Admin\UserController as AdminUserController;
use App\Http\Controllers\Api\AdvertisementController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\Telegram\TelegramWebhookController;
use App\Http\Controllers\Api\TravelerVerificationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| /api/v1 — فقط Phase 1 API Surface (طبق API_ENDPOINT_PLAN_V1.md بخش پایانی)
|--------------------------------------------------------------------------
*/
Route::prefix('v1')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:6,1');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:6,1');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:6,1');

    // نام Route عمداً متفاوت از نسخه وب (`verification.verify`) است تا
    // تداخل نام هنگام `php artisan route:cache` رخ ندهد (رفع اشکال
    // گزارش‌شده در بازبینی Revision 1).
    //
    // رفع اشکال Revision 3 مورد ۵: قبلاً این Route نیازمند `auth:sanctum`
    // بود — یعنی کاربری که فقط از طریق API ثبت‌نام کرده (بدون Token در
    // Header همان درخواست GET که از کلیک روی لینک ایمیل می‌آید — یک
    // درخواست مرورگر ساده هرگز Header Authorization ندارد) هرگز نمی‌توانست
    // این لینک را با موفقیت باز کند. اکنون این Route فقط به `signed` نیاز
    // دارد؛ صحت درخواست با امضای URL (غیرقابل جعل، مبتنی بر APP_KEY) +
    // تطبیق id/hash داخل AuthController::verifyEmail() تضمین می‌شود، نه با
    // Session/Token. رجوع به App\Notifications\ApiVerifyEmailNotification
    // و REVIEW_FIXES_R3.md مورد ۵ برای تحلیل کامل امنیتی این تصمیم.
    Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('api.verification.verify');

    // Phase 2 Slice 3 — پایه فقط‌خواندنی و عمومی (بدون auth:sanctum، طبق
    // الزام صریح: وب/تلگرام/موبایل آینده بدون Login هم باید بتوانند آگهی‌های
    // منتشرشده را ببینند). محدودسازی واقعی دید (فقط published/غیرمنقضی)
    // در AdvertisementQueryService::publicQuery() اجرا می‌شود، نه اینجا.
    Route::get('/advertisements', [AdvertisementController::class, 'index']);
    Route::get('/advertisements/{advertisement}', [AdvertisementController::class, 'show']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/email/verification-notification', [AuthController::class, 'sendVerification'])->middleware('throttle:6,1');

        // GET /me عمداً بیرون از account.active باقی می‌ماند: طبق
        // docblock صریح EnsureAccountActive، صفحات صرفاً مشاهده‌ای (پروفایل
        // خود) از این قاعده مستثنی‌اند — کاربر Suspended/Banned باید بتواند
        // وضعیت حساب خودش را ببیند.
        Route::get('/me', [ProfileController::class, 'me']);

        // Phase 2 Slice 4 — نوشتن آگهی توسط مالک. account.active اینجا هم
        // اضافه شد (دفاع لایه‌ای مشابه گروه admin پایین‌تر): بدون آن، Token
        // معتبر یک کاربر Suspended/Banned هرگز به AdvertisementService
        // نمی‌رسید که guardActorIsActive() آن را رد کند، اما رد شدن زودتر
        // (در Middleware) هزینه کمتری دارد. مجوزدهی واقعی (مالکیت،
        // ایمیل‌تأییدشده) همچنان فقط در AdvertisementPolicy/Service اجرا
        // می‌شود، نه اینجا.
        //
        // Phase 20 hardening: /me/profile, /me/privacy و /me/avatar (که
        // نوشتن هستند، برخلاف GET /me) هم به این گروه منتقل شدند — قبلاً
        // بیرون از account.active بودند، یعنی Token معتبر یک کاربر
        // Suspended/Banned می‌توانست phone را null کند و uniqueness دور زده
        // شود (رجوع به گزارش Hardening Phase 20، مورد ۴B).
        Route::middleware('account.active')->group(function () {
            Route::patch('/me/profile', [ProfileController::class, 'updateProfile']);
            Route::patch('/me/privacy', [ProfileController::class, 'updatePrivacy']);
            Route::post('/me/avatar', [ProfileController::class, 'uploadAvatar']);
            Route::delete('/me/avatar', [ProfileController::class, 'deleteAvatar']);

            Route::post('/advertisements', [AdvertisementController::class, 'store']);
            Route::patch('/advertisements/{advertisement}', [AdvertisementController::class, 'update']);

            // Phase 2 Slice 10B-1 — Registered Traveler owner-facing API.
            // Shared between owner and reviewer: index()/show()/cancel()
            // already branch on the actor internally via
            // TravelerVerificationQueryService/TravelerVerificationPolicy,
            // so no separate reviewer-only route is needed for read/cancel —
            // only approve/reject/expire are reviewer-only (see the admin
            // group below).
            Route::post('/traveler-verifications', [TravelerVerificationController::class, 'store']);
            Route::get('/traveler-verifications', [TravelerVerificationController::class, 'index']);
            Route::get('/traveler-verifications/{travelerVerification}', [TravelerVerificationController::class, 'show']);
            Route::post('/traveler-verifications/{travelerVerification}/cancel', [TravelerVerificationController::class, 'cancel']);
        });

        // account.active اضافه شد: توکن معتبر کاربر suspended/banned برای
        // Endpointهای Admin API پذیرفته نمی‌شود (رفع اشکال Revision 1).
        //
        // رفع اشکال Revision 4 مورد ۷: قبلاً Email Verification روی هیچ
        // Route ای زیر /api/v1/admin اجباری نبود — یک کاربر Staff که هنوز
        // ایمیلش را تأیید نکرده (اما نقش Admin/Moderator/... دارد) می‌توانست
        // با Token معتبر خودش وارد پنل Admin API شود. اکنون `verified`
        // (Alias پیش‌فرض Laravel برای EnsureEmailIsVerified) به این گروه
        // اضافه شده؛ درخواست بدون ایمیل تأییدشده با abort(403) متوقف
        // می‌شود که (چون `expectsJson()` صادق است) از همان مسیر Envelope
        // یکنواخت خطای API عبور می‌کند (رجوع به bootstrap/app.php، Renderer
        // عمومی HttpExceptionInterface که در Revision 3 مورد ۹ اضافه شد).
        Route::prefix('admin')->middleware(['admin.staff', 'account.active', 'verified'])->group(function () {
            Route::get('/users', [AdminUserController::class, 'index']);
            Route::get('/settings', [SettingController::class, 'index']);
            Route::patch('/settings/{key}', [SettingController::class, 'update']);
            Route::get('/audit-logs', [AuditLogController::class, 'index']);

            // Phase 2 Slice 4 — گردش‌کار مدیریتی آگهی. admin.staff فقط
            // یک صافی درشت (هر Staff Role ای) است؛ محدودیت دقیق («فقط
            // Moderator با Permission صریح manage-advertisements») توسط
            // AdvertisementPolicy::canModerate() از طریق AdvertisementService
            // اجرا می‌شود (رجوع به docblock Api\Admin\AdvertisementController).
            Route::post('/advertisements/{advertisement}/approve', [AdminAdvertisementController::class, 'approve']);
            Route::post('/advertisements/{advertisement}/reject', [AdminAdvertisementController::class, 'reject']);
            Route::post('/advertisements/{advertisement}/suspend', [AdminAdvertisementController::class, 'suspend']);
            Route::post('/advertisements/{advertisement}/restore', [AdminAdvertisementController::class, 'restore']);
            Route::post('/advertisements/{advertisement}/archive', [AdminAdvertisementController::class, 'archive']);

            // Phase 2 Slice 10B-1 — reviewer-only Registered Traveler
            // actions. admin.staff is only a coarse filter; the real
            // restriction ("only a moderator with the explicit
            // approve-traveler-verifications permission, or owner/super_admin")
            // is enforced by TravelerVerificationPolicy::canModerate() via
            // TravelerVerificationService, not here.
            Route::post('/traveler-verifications/{travelerVerification}/approve', [AdminTravelerVerificationController::class, 'approve']);
            Route::post('/traveler-verifications/{travelerVerification}/reject', [AdminTravelerVerificationController::class, 'reject']);
            Route::post('/traveler-verifications/{travelerVerification}/expire', [AdminTravelerVerificationController::class, 'expire']);
        });
    });
});

/*
|--------------------------------------------------------------------------
| /api/telegram/v1 — Phase 2 Slice 11A
|--------------------------------------------------------------------------
| این Namespace مصرف‌کننده‌اش کاربر نیست، سرور Telegram است؛ به همین دلیل
| عمداً بیرون از گروه auth:sanctum بالا تعریف شده و به‌جای Bearer Token از
| Header اختصاصی Telegram (X-Telegram-Bot-Api-Secret-Token، رجوع به
| VerifyTelegramWebhookSecret) احراز هویت می‌شود. هیچ منطق کسب‌وکاری
| Advertisement/TravelerVerification اینجا نیست و نخواهد بود — این مسیر
| فقط دروازه ورودی (Verify + Idempotency + Enqueue) است؛ رجوع به docblock
| TelegramWebhookController.
*/
Route::prefix('telegram/v1')->group(function () {
    Route::post('/webhook', TelegramWebhookController::class)
        ->middleware(['throttle:30,1', 'telegram.webhook'])
        ->name('api.telegram.webhook');
});
