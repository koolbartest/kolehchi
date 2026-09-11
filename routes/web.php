<?php

use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\TravelerVerificationDocumentController;
use App\Http\Livewire\Admin\AdvertisementModeration;
use App\Http\Livewire\Admin\AdvertisementReview;
use App\Http\Livewire\Admin\AuditLogViewer;
use App\Http\Livewire\Admin\CommercialAdvertisementCreate;
use App\Http\Livewire\Admin\CommercialAdvertisementEdit;
use App\Http\Livewire\Admin\CommercialAdvertisementManagement;
use App\Http\Livewire\Admin\Dashboard as AdminDashboard;
use App\Http\Livewire\Admin\InteractionDisputeModeration;
use App\Http\Livewire\Admin\InteractionDisputeReview;
use App\Http\Livewire\Admin\ReportModeration;
use App\Http\Livewire\Admin\ReportReview;
use App\Http\Livewire\Admin\ReviewModeration;
use App\Http\Livewire\Admin\ReviewReview;
use App\Http\Livewire\Admin\SettingsManager;
use App\Http\Livewire\Admin\TravelerVerificationModeration;
use App\Http\Livewire\Admin\TravelerVerificationReview;
use App\Http\Livewire\Admin\UserManagement;
use App\Http\Livewire\Advertisements\Browse as AdvertisementBrowse;
use App\Http\Livewire\Advertisements\Create as AdvertisementCreate;
use App\Http\Livewire\Advertisements\Edit as AdvertisementEdit;
use App\Http\Livewire\Advertisements\MyAdvertisements;
use App\Http\Livewire\Advertisements\Show as AdvertisementShow;
use App\Http\Livewire\Auth\ForgotPassword;
use App\Http\Livewire\Auth\Login;
use App\Http\Livewire\Auth\Register;
use App\Http\Livewire\Auth\ResetPassword;
use App\Http\Livewire\ContactRequests\ReceivedRequests;
use App\Http\Livewire\ContactRequests\SentRequests;
use App\Http\Livewire\Interactions\MyInteractions;
use App\Http\Livewire\Landing;
use App\Http\Livewire\Profile\ActivateTelegram;
use App\Http\Livewire\Profile\ChangePassword;
use App\Http\Livewire\Profile\CompleteProfile;
use App\Http\Livewire\Profile\EditProfile;
use App\Http\Livewire\Profile\LinkTelegram;
use App\Http\Livewire\TravelerVerifications\Create as TravelerVerificationCreate;
use App\Http\Livewire\TravelerVerifications\Directory as TravelerVerificationDirectory;
use App\Http\Livewire\TravelerVerifications\MyVerifications as TravelerVerificationMyVerifications;
use App\Http\Livewire\TravelerVerifications\Show as TravelerVerificationShow;
use Illuminate\Support\Facades\Auth as AuthFacade;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Phase 1 Routes
|--------------------------------------------------------------------------
| فقط Authentication، Profile، Admin Foundation. هیچ Route مربوط به
| Listings/Search/Verification/Payments/Contact/Reviews/Reports/Ads/Telegram
| در این فایل تعریف نمی‌شود (طبق محدوده قطعی Phase 1).
*/

// Sprint 21A — production landing page. Read-only: reuses
// AdvertisementQueryService::publicQuery() for its recent-listings
// preview, the same entry point Advertisements\Browse uses (see
// App\Http\Livewire\Landing docblock) — no new query/visibility logic.
Route::get('/', Landing::class)->name('home');

// Sprint 21A — Privacy/Terms placeholders linked from the landing page
// footer. Static content only, matching the existing /offline pattern;
// no route parameters, no auth, no business logic. Real legal copy is
// still open per ARCHITECTURAL_KNOWLEDGE.md §6/§7 — these intentionally
// say "not published yet" rather than presenting placeholder text as
// the genuine policy.
Route::view('/privacy', 'privacy')->name('privacy');
Route::view('/terms', 'terms')->name('terms');

// --- Phase 2 Slice 5 — فهرست/جزئیات عمومی آگهی (بدون auth، طبق همان قید
// AdvertisementPolicy::viewAny()/view() که API عمومی Slice 3 هم استفاده
// می‌کند). هیچ فیلتر/منطق دیدپذیری اینجا نیست — همه از
// AdvertisementQueryService/Advertisement::isPubliclyVisible() می‌آید
// (رجوع به docblock هر دو Livewire Component).
Route::get('/advertisements', AdvertisementBrowse::class)->name('advertisements.index');

// Phase 2 Slice 7 — فرم ثبت آگهی. باید *قبل* از
// /advertisements/{advertisement} پایین‌تر ثبت شود، وگرنه Laravel رشته
// "create" را به‌عنوان مقدار پارامتر {advertisement} تفسیر می‌کند (هر دو
// Route روی یک پیشوند مسیر مشترکند؛ ترتیب ثبت، نه Middleware، تعیین‌کننده
// اولویت تطبیق است). مالکیت/Status کاملاً توسط AdvertisementService::create()
// تصمیم‌گیری می‌شود (رجوع به docblock Livewire\Advertisements\Create).
// Phase 2 Slice 8 — فرم ویرایش آگهی. مالکیت/مجوزدهی کاملاً توسط
// AdvertisementPolicy::update() (از طریق Gate::authorize در mount() و
// دوباره مستقل داخل AdvertisementService::update()) تصمیم‌گیری می‌شود
// (رجوع به docblock Livewire\Advertisements\Edit). هیچ خطر تداخل ترتیب
// Route ای مثل create وجود ندارد چون تعداد Segment های مسیر
// (/advertisements/{id}/edit) با /advertisements/{advertisement} و
// /advertisements/create متفاوت است.
Route::middleware(['auth', 'verified', 'account.active'])->group(function () {
    Route::get('/advertisements/create', AdvertisementCreate::class)->name('advertisements.create');
    Route::get('/advertisements/{advertisement}/edit', AdvertisementEdit::class)->name('advertisements.edit');
});

Route::get('/advertisements/{advertisement}', AdvertisementShow::class)->name('advertisements.show');

// --- Phase 2 Slice 10D — فهرست عمومی «مسافران احرازهویت‌شده» فعال
// (بدون auth). این مسیر یک Segment ثابت و بدون Wildcard است
// (/traveler-verifications) — با /traveler-verifications/create و
// /traveler-verifications/{travelerVerification} (هر دو داخل گروه auth
// پایین‌تر، هر دو دو-Segmentی) هیچ ابهام تطبیقی ندارد، پس ترتیب ثبت اینجا
// اهمیتی ندارد. هیچ فیلتر/منطق دیدپذیری اینجا نیست — همه از
// TravelerVerificationQueryService::publicQuery()/
// TravelerVerification::isPubliclyActive() می‌آید (رجوع به docblock
// Livewire\TravelerVerifications\Directory). TravelerVerificationPolicy
// عمداً اینجا مصرف نمی‌شود، دقیقاً مثل مسیر عمومی /advertisements بالاتر.
Route::get('/traveler-verifications', TravelerVerificationDirectory::class)->name('traveler-verifications.index');

// --- Guest only ---
Route::middleware('guest')->group(function () {
    Route::get('/register', Register::class)->name('register');
    Route::get('/login', Login::class)->name('login');
    Route::get('/forgot-password', ForgotPassword::class)->name('password.request');
    Route::get('/reset-password/{token}', ResetPassword::class)->name('password.reset');
});

Route::post('/logout', function () {
    AuthFacade::logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();

    return redirect()->route('home');
})->middleware('auth')->name('logout');

// --- Email verification (وب) ---
Route::middleware('auth')->group(function () {
    Route::get('/verify-email', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/verify-email/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:6,1')
        ->name('verification.send');
});

// --- Re-authentication برای عملیات حساس (Password Confirmation استاندارد Laravel) ---
Route::middleware('auth')->group(function () {
    Route::get('/confirm-password', [ConfirmablePasswordController::class, 'show'])->name('password.confirm');
    Route::post('/confirm-password', [ConfirmablePasswordController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('password.confirm.store');
});

// Kolehchi registration redesign Slice 3 — profile completion. Deliberately
// its own middleware group (auth + verified only, not account.active): a
// suspended/banned-but-verified user is still allowed to complete their
// profile data here; account-standing gating is a separate, later slice's
// concern (see App\Http\Middleware\EnsureAccountActive) and is not extended
// by this route.
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/profile/complete', CompleteProfile::class)->name('profile.complete');
});

// --- Authenticated + verified + active account ---
Route::middleware(['auth', 'verified', 'account.active'])->group(function () {
    Route::view('/dashboard', 'dashboard')->name('dashboard');
    Route::get('/profile', EditProfile::class)->name('profile.edit');
    Route::get('/profile/password', ChangePassword::class)->name('profile.password');

    // Phase 2 Slice 11A — تولید لینک اتصال Telegram توسط کاربر احرازشده.
    // رجوع به docblock App\Http\Livewire\Profile\LinkTelegram برای این‌که
    // چرا این مسیر مستقل از فرم دستی telegram_username/telegram_user_id
    // موجود در EditProfile است.
    Route::get('/profile/telegram', LinkTelegram::class)->name('profile.telegram');

    // Kolehchi registration redesign Slice 4 — Telegram OTP account
    // activation. Deliberately the same middleware group as /profile/telegram
    // above (auth + verified + account.active), not the looser auth+verified
    // group Slice 3's /profile/complete uses: activation is downstream of
    // linking, which already requires an active account, so activation must
    // be at least as strict. ActivateTelegram::mount() itself redirects to
    // /profile/complete or /profile/telegram when either prerequisite is
    // still missing, and to /dashboard when already activated.
    Route::get('/profile/telegram/activate', ActivateTelegram::class)->name('profile.telegram.activate');

    // Phase 2 Slice 6 — «آگهی‌های من». مالکیت کاملاً توسط
    // AdvertisementQueryService::query() تضمین می‌شود (رجوع به docblock
    // MyAdvertisements) — همین گروه Middleware دقیقاً همان محافظت
    // /dashboard و /profile را اعمال می‌کند (بدون هیچ محافظت تازه‌ای).
    Route::get('/my-advertisements', MyAdvertisements::class)->name('advertisements.mine');

    // Phase 2 Slice 10C-A — «درخواست‌های احرازهویت من». مالکیت کاملاً
    // توسط TravelerVerificationQueryService::query() تضمین می‌شود (رجوع
    // به docblock MyVerifications) — همین گروه Middleware دقیقاً همان
    // محافظت /my-advertisements را اعمال می‌کند (بدون هیچ محافظت تازه‌ای).
    Route::get('/my-traveler-verifications', TravelerVerificationMyVerifications::class)->name('traveler-verifications.mine');

    // Phase 13C-2 — inbox/outbox for Contact Requests. Ownership/visibility
    // is entirely enforced by each Component's own query
    // (where('owner_id'/'requester_id', Auth::id())) — same Middleware
    // group as /my-advertisements above, no fresh protection added here.
    // No {contactRequest} route parameter exists for either page: accept/
    // decline/cancel are Livewire actions, not separate routes, so there is
    // no route-ordering concern like /advertisements/create above.
    Route::get('/contact-requests/received', ReceivedRequests::class)->name('contact-requests.received');
    Route::get('/contact-requests/sent', SentRequests::class)->name('contact-requests.sent');

    // Phase 14C — single unified "My Interactions" page. Ownership/
    // visibility is entirely enforced by the Component's own query
    // (where owner_id/requester_id = Auth::id()), same Middleware group as
    // /contact-requests/received|sent above, no fresh protection added
    // here. No {interaction} route parameter exists: confirm/cancel/
    // dispute are Livewire actions, not separate routes, matching
    // ContactRequest's identical convention.
    Route::get('/my-interactions', MyInteractions::class)->name('interactions.mine');

    // Phase 2 Slice 10C-B — فرم ثبت درخواست احرازهویت مسافر. باید *قبل*
    // از یک Route جزئیات آینده مثل /traveler-verifications/{id} ثبت شود
    // (همان دلیل ترتیب‌بندی مستندشده برای /advertisements/create بالاتر).
    // مالکیت/Status کاملاً توسط TravelerVerificationService::register()
    // تصمیم‌گیری می‌شود (رجوع به docblock Livewire\TravelerVerifications\Create).
    Route::get('/traveler-verifications/create', TravelerVerificationCreate::class)->name('traveler-verifications.create');

    // Phase 2 Slice 10C-C/10C-D — جزئیات/لغو یک درخواست برای مالک آن.
    // باید *بعد* از /traveler-verifications/create ثبت شود، وگرنه Laravel
    // رشته "create" را به‌عنوان مقدار پارامتر {travelerVerification}
    // تفسیر می‌کند (همان دلیل ترتیب‌بندی مستندشده برای
    // /advertisements/{advertisement}/edit بالاتر). owner-only بودن
    // (برخلاف صفحه Admin\TravelerVerificationReview) کاملاً در mount()
    // این Component اجرا می‌شود (رجوع به docblock Livewire\TravelerVerifications\Show).
    Route::get('/traveler-verifications/{travelerVerification}', TravelerVerificationShow::class)->name('traveler-verifications.show');

    // Kolehchi traveler-review — the single authenticated route serving a
    // traveler document's actual bytes, for both its owner and staff (see
    // App\Http\Controllers\TravelerVerificationDocumentController's own
    // docblock for why this is the ONLY read path, and why one route is
    // enough: TravelerVerificationPolicy::viewDocument() already covers
    // both branches). $documentType is a plain string constrained to the
    // fixed enum inside the Controller itself, not via a Route parameter
    // regex, to keep an invalid value a clean 404 rather than a route-miss.
    Route::get('/traveler-verifications/{travelerVerification}/documents/{documentType}', [TravelerVerificationDocumentController::class, 'show'])
        ->name('traveler-verifications.documents.show');
});

// --- Admin Panel (Phase 1: Users, Settings, Audit Log) ---
// account.active اضافه شد: کاربر suspended/banned (حتی اگر نقش Staff داشته
// باشد) نباید به پنل مدیریت دسترسی داشته باشد (رفع اشکال Revision 1).
Route::middleware(['auth', 'verified', 'admin.staff', 'account.active'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', AdminDashboard::class)->name('dashboard');
    Route::get('/users', UserManagement::class)->name('users');
    Route::get('/settings', SettingsManager::class)->name('settings');
    Route::get('/audit-log', AuditLogViewer::class)->name('audit-log');

    // Phase 2 Slice 9 — پنل مدیریتی گردش‌کار آگهی. admin.staff فقط یک
    // صافی درشت (هر Staff Role ای) است؛ محدودیت دقیق («فقط Moderator با
    // Permission صریح manage-advertisements») توسط
    // AdvertisementPolicy::viewAnyStatus() در mount() این Component اجرا
    // می‌شود (رجوع به docblock AdvertisementModeration).
    Route::get('/advertisements', AdvertisementModeration::class)->name('advertisements');

    // Kolehchi traveler-review — full advertisement detail page, added so
    // an admin clicking a pending traveler advertisement can review it
    // (including the new "Traveler document review" section) on its own
    // page, mirroring the TravelerVerificationModeration/
    // TravelerVerificationReview list+detail split below rather than the
    // list-only/inline-actions shape AdvertisementModeration itself has
    // always had. Must come after the list route above for the same
    // "/advertisements" vs "/advertisements/{advertisement}" ordering
    // reason documented throughout this file.
    Route::get('/advertisements/{advertisement}', AdvertisementReview::class)->name('advertisements.show');

    // Phase 2 Slice 10B-2 — Registered Traveler admin review UI. Same
    // pattern as the advertisements group above: admin.staff is only a
    // coarse role filter; the real restriction (owner/super_admin, or a
    // moderator with the explicit approve-traveler-verifications
    // permission) is enforced by TravelerVerificationPolicy::viewAnyStatus()
    // in each Component's mount() (see their docblocks). The show route
    // must come after the list route so "/traveler-verifications" itself
    // is never captured as an {travelerVerification} parameter.
    Route::get('/traveler-verifications', TravelerVerificationModeration::class)->name('traveler-verifications');
    Route::get('/traveler-verifications/{travelerVerification}', TravelerVerificationReview::class)->name('traveler-verifications.show');

    // Phase 14D — staff dispute resolution. Same pattern as the
    // traveler-verifications group above: admin.staff is only a coarse
    // role filter; the real restriction (owner/super_admin, or a
    // staff member with the explicit resolve-interaction-disputes
    // permission, and never the Interaction's own owner/requester) is
    // enforced by InteractionPolicy::viewDisputes()/resolveDispute() in
    // each Component's mount()/InteractionService call (see their
    // docblocks). The show route must come after the list route so
    // "/admin/interaction-disputes" itself is never captured as an
    // {interaction} parameter.
    Route::get('/interaction-disputes', InteractionDisputeModeration::class)->name('interaction-disputes');
    Route::get('/interaction-disputes/{interaction}', InteractionDisputeReview::class)->name('interaction-disputes.show');

    // Phase 15B-C — staff Report moderation. Same pattern as the
    // interaction-disputes group above: admin.staff is only a coarse role
    // filter; the real restriction (owner/super_admin, or a staff member
    // with the explicit moderate-reports permission) is enforced by
    // ReportPolicy::viewAny() in each Component's mount() (see their
    // docblocks). The show route must come after the list route so
    // "/admin/reports" itself is never captured as a {report} parameter.
    Route::get('/reports', ReportModeration::class)->name('reports');
    Route::get('/reports/{report}', ReportReview::class)->name('reports.show');

    // Phase 15C — Review Staff Moderation. Same pattern as the reports
    // group above: admin.staff is only a coarse role filter; the real
    // restriction (owner/super_admin, or a staff member with the explicit
    // moderate-reviews permission) is enforced by ReviewPolicy::viewAny()
    // in each Component's mount() (see their docblocks). The show route
    // must come after the list route so "/admin/reviews" itself is never
    // captured as a {review} parameter.
    Route::get('/reviews', ReviewModeration::class)->name('reviews');
    Route::get('/reviews/{review}', ReviewReview::class)->name('reviews.show');

    // Phase 18C — staff-only Commercial Advertisement (sponsor placement)
    // management. Same pattern as the reviews group above: admin.staff is
    // only a coarse role filter; the real restriction (owner/super_admin,
    // or a staff member with the explicit manage-commercial-ads
    // permission) is enforced by CommercialAdvertisementPolicy in each
    // Component's mount() (see their docblocks). /create is registered
    // before /{commercialAdvertisement}/edit for the same reason
    // documented above the public /advertisements/create route: they sit
    // on the same path prefix and registration order (not Middleware)
    // decides match priority — though here the two routes also differ in
    // segment count (2 vs 3), so there is no actual ambiguity risk,
    // registration order is kept purely for readability/consistency with
    // every other admin group above.
    Route::get('/commercial-advertisements', CommercialAdvertisementManagement::class)->name('commercial-advertisements');
    Route::get('/commercial-advertisements/create', CommercialAdvertisementCreate::class)->name('commercial-advertisements.create');
    Route::get('/commercial-advertisements/{commercialAdvertisement}/edit', CommercialAdvertisementEdit::class)->name('commercial-advertisements.edit');
});

// --- PWA offline fallback ---
Route::view('/offline', 'offline')->name('offline');
