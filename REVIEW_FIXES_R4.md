# REVIEW FIXES — Revision 3 → Revision 4 (`phase1-r4`)

این سند هر ۱۶ مورد گزارش‌شده در بازبینی مستقل Revision 3 را، به همان ترتیب شماره‌گذاری پیام بازبینی، مستند می‌کند: قبل، فایل(های) اصلاح‌شده، و نحوه رفع. طبق دستور صریح شما: هیچ ادعایی درباره اجرا/Migration/Test موفق نمی‌شود و وارد Phase 2 نشده‌ایم — همه این تغییرات کد و تست نوشته‌شده است، نه نتیجه اجرای واقعی (`Generated but not runtime-verified`).

---

## 1) Localization — انتقال به `lang/`، فایل Validation، تست ترجمه واقعی

**قبل:** فایل‌های ترجمه در `resources/lang/{fa,en}` بودند، نه مسیر استاندارد Laravel 11+ (`lang/{locale}`). هیچ فایل `validation.php` فارسی/انگلیسی وجود نداشت — متن خطاهای Validation انگلیسی پیش‌فرض Laravel بود.
**فایل‌ها:** `lang/fa/*.php`، `lang/en/*.php` (منتقل‌شده با `git mv`)، `lang/fa/validation.php`، `lang/en/validation.php` (جدید)، `lang/fa/admin.php`، `lang/en/admin.php` (کلید `users` اضافه شد)، `README.md`، `tests/Unit/LocalizationTest.php` (جدید).
**رفع:** انتقال کامل با `git mv` (بدون تغییر محتوا)؛ فایل کامل ترجمه پیام‌های استاندارد Validation فارسی/انگلیسی (`accepted`, `email`, `required`, `unique`, `password` rules, `attributes`, `custom`) نوشته شد. ۶ تست جدید: `__('admin.users')` متن واقعی برمی‌گرداند نه Key، بارگذاری از مسیر استاندارد، Fallback کلید ناموجود، پیام‌های Validation فارسی، ترجمه نام Attributeها.

## 2) Email Verification — حذف Listener دستی، دقیقاً یک Notification

**قبل:** `AppServiceProvider::boot()` به‌صورت دستی `Event::listen(Registered::class, SendEmailVerificationNotification::class)` ثبت می‌کرد — بر پایه این فرض که Laravel 11+ دیگر این را خودکار ثبت نمی‌کند. بازبینی مستقل این فرض را نادرست تشخیص داد: `Illuminate\Auth\AuthServiceProvider` هسته فریم‌ورک این Mapping را برای هر مدل `MustVerifyEmail` خودکار ثبت می‌کند.
**فایل‌ها:** `app/Providers/AppServiceProvider.php`، `tests/Feature/Auth/RegistrationTest.php`، `tests/Feature/Api/EmailVerificationApiTest.php`.
**رفع:** ثبت دستی حذف شد و با یک کامنت توضیحی کامل جایگزین شد (چرا حذف شد، رفتار واقعی Laravel). تست جدید `assertSentToTimes($user, VerifyEmail::class, 1)` برای اثبات «دقیقاً یک بار، نه صفر و نه دو بار»، به‌علاوه تست جداسازی Flow وب/API (`assertNotSentTo`).

## 3) Maintenance Mode — رفع Bypass عمومی `/livewire/update`

**قبل:** `CheckMaintenanceMode` مسیر `/livewire/update` را به‌طور کامل و بدون قید مستثنا می‌کرد تا فرم Login کار کند — اما این مسیر برای *هر* Component Livewire مشترک است، پس Register/Profile/Settings/Admin هم عملاً در زمان Maintenance کار می‌کردند.
**فایل‌ها (جدید):** `app/Http/Livewire/Concerns/BlocksDuringMaintenance.php`.
**فایل‌های ویرایش‌شده:** `app/Http/Middleware/CheckMaintenanceMode.php`، ۸ Component Livewire (`Auth/Register`, `Auth/ForgotPassword`, `Auth/ResetPassword`, `Profile/EditProfile`, `Profile/ChangePassword`, `Admin/SettingsManager`, `Admin/UserManagement`, `Admin/AuditLogViewer`, `Admin/Dashboard`)، `tests/Feature/MaintenanceModeTest.php`.
**رفع:** راه‌حل دو لایه: (۱) Middleware دیگر `/livewire/update` را «مجاز» تلقی نمی‌کند، فقط بدون قضاوت عبور می‌دهد؛ فقط Route های `login`/`password.confirm*` با نام صریح مستثنا هستند. (۲) تریت جدید `bootBlocksDuringMaintenance()` (طبق قرارداد نام‌گذاری Livewire) در ابتدای هر درخواست به Component — چه بارگذاری اول، چه هر Action بعدی — اجرا می‌شود و برای غیر از Owner/Super Admin با ۵۰۳ متوقف می‌کند. همه Component ها به‌جز `Login` این تریت را دارند. ۳ تست جدید (بلاک‌شدن Register/ChangePassword حتی بعد از mount قبل از روشن‌شدن Maintenance، Login هم‌چنان کار می‌کند).

## 4) API Profile و Avatar — Transaction، Rollback، Orphan File

**قبل:** `ProfileController::updateProfile()` دو نوشتن جدا (User، Profile) غیر-اتمی داشت. `uploadAvatar()`/`deleteAvatar()` ترتیب نادرست عملیات فایل/دیتابیس داشتند (امکان Orphan File یا ارجاع به فایل حذف‌شده).
**فایل‌ها:** `app/Http/Controllers/Api/ProfileController.php`، `tests/Feature/Api/ProfileApiTest.php` (جدید).
**رفع:** `updateProfile()` داخل `DB::transaction()`. `uploadAvatar()`: فایل جدید اول ذخیره، سپس `DB::transaction()` با `updateOrCreate` (پوشش Profile ناموجود)؛ شکست Transaction → حذف فوری فایل جدید، فایل قدیم دست‌نخورده؛ فایل قدیم فقط بعد از موفقیت قطعی حذف می‌شود. `deleteAvatar()`: ترتیب معکوس — ابتدا دیتابیس، فایل فقط بعد از موفقیت. ۸ تست جدید.

## 5) Ban/Suspend/Reactivate — اصلاح Status Transition

**قبل:** `UserPolicy::suspend/reactivate` فقط Role/Rank را بررسی می‌کردند، نه وضعیت فعلی Target: Suspend روی کاربر Banned مجاز بود، Moderator می‌توانست کاربر Banned را Reactivate کند، Reactivate روی کاربر Active هم رد نمی‌شد، Ban مقدار `suspended_until` را پاک نمی‌کرد.
**فایل‌ها:** `app/Policies/UserPolicy.php`، `app/Http/Livewire/Admin/UserManagement.php` (`ban()`).
**رفع:** `suspend()` روی کاربر Banned رد می‌شود. `reactivate()` اکنون Status-aware است: روی Active بی‌معناست (رد)؛ روی Suspended هم‌ارز اختیار خود Suspend؛ روی Banned (خنثی‌کردن Ban) هم‌ارز اختیار خود Ban (owner/super_admin همیشه، admin با `ban-users`، Moderator هرگز). `ban()` اکنون `suspended_until` را با `forceFill` پاک می‌کند.

## 6) Permission واقعی Moderator (`suspend-users`, `warn-users`)

**قبل:** هر Moderator، فقط با داشتن نقش، می‌توانست Suspend موقت انجام دهد — بدون Permission اختصاصی، برخلاف ماتریس («طبق Permission»).
**فایل‌ها:** `database/seeders/RoleSeeder.php`، `app/Policies/UserPolicy.php`، `tests/Feature/Admin/UserStatusTransitionTest.php` (جدید).
**رفع:** Permissionهای جدید `suspend-users` و `warn-users` (دومی فعلاً بدون Gate واقعی — ویژگی Warning در Phase 1 ساخته نشده) به Seeder اضافه شد. `UserPolicy::suspend()`/`reactivate()` اکنون برای Moderator صریحاً `$actor->can('suspend-users')` را بررسی می‌کنند؛ Admin نیازی به Permission اختصاصی ندارد (طبق ماتریس). ۱۶ تست جدید (ماتریس کامل transition + Permission Gate).

## 7) Admin API — اجباری‌کردن Email Verification

**قبل:** هیچ Route ای زیر `/api/v1/admin` نیازمند Email Verification نبود؛ Staff تأییدنشده با Token معتبر می‌توانست وارد پنل Admin API شود.
**فایل‌ها:** `routes/api.php`، `tests/Feature/Api/AdminApiTest.php` (جدید).
**رفع:** `verified` (Alias پیش‌فرض Laravel) به گروه Middleware مسیرهای Admin API اضافه شد. خطای ۴۰۳ حاصل از همان Renderer عمومی `HttpExceptionInterface` (Revision 3 مورد ۹) عبور می‌کند. ۴ تست جدید (۴۰۳ روی هر سه Endpoint، تست متقارن موفقیت با ایمیل تأییدشده).

## 8) Settings — Rate Limit `current_password` + یکسان‌سازی Validation

**قبل:** بررسی `current_password` در API هیچ Rate Limit مستقلی نداشت (Brute-force ممکن). `SettingsManager` (وب) قواعد Validation جداگانه و ناهم‌راستا با `SettingController` (API) داشت — مثلاً Telegram username در وب فقط `max:32` بود، بدون Regex فرمت رسمی.
**فایل‌ها:** `app/Http/Controllers/Api/Admin/SettingController.php`، `app/Http/Livewire/Admin/SettingsManager.php`، `lang/fa,en/admin.php`، `tests/Feature/Admin/SettingsAccessTest.php`.
**رفع:** `RateLimiter` مستقل (کلیدشده با شناسه actor، ۵ تلاش/۶۰ ثانیه) قبل از `Hash::check`؛ عبور از سقف → ۴۲۹ با کد `SETTING_REAUTH_RATE_LIMITED`. `SettingsManager::save()` اکنون مستقیماً `SettingsRegistry::rules($key)` را برای هر سه کلید صدا می‌زند — دقیقاً همان چیزی که API استفاده می‌کند. ۴ تست جدید.

## 9) Temporary Suspension — تصمیم قطعی و انقضای خودکار

**قبل:** هیچ رفتار مشخصی برای انقضای `suspended_until` وجود نداشت — کاربر Suspended بعد از پایان مدت، همچنان Suspended می‌ماند مگر یک Admin دستی Reactivate کند.
**فایل‌ها (جدید):** `app/Console/Commands/ExpireSuspensionsCommand.php`، `tests/Feature/SuspensionExpiryTest.php`.
**فایل‌های ویرایش‌شده:** `app/Models/User.php` (`isActive()`, `healExpiredSuspensionIfNeeded()`)، `routes/console.php`.
**رفع:** تصمیم مکمل دولایه، کاملاً مستند در docblock: `isActive()` منبع حقیقت رفتاری است — در لحظه بررسی، انقضا را تشخیص و بلافاصله دیتابیس را هم اصلاح می‌کند (Self-healing، جلوگیری از Race Condition با یک Cron). `ExpireSuspensionsCommand` (`koolbar:expire-suspensions`, Scheduler ساعتی) جاروب دوره‌ای مکمل برای کاربرانی که لاگین نکرده‌اند. هر دو با `actor=null` در Audit Log ثبت می‌شوند. ۹ تست جدید با Time Travel واقعی (`travelTo`).

## 10) Token Revocation بعد از Password Reset/Change

**قبل:** بعد از Reset یا Change Password، هیچ Sanctum Token یا Session قبلی کاربر باطل نمی‌شد — یک Token افشاشده هم‌چنان کار می‌کرد.
**فایل‌ها (جدید):** —
**فایل‌های ویرایش‌شده:** `app/Models/User.php` (`revokeAllTokensAndOtherSessions()`)، `app/Http/Controllers/Api/AuthController.php`، `app/Http/Livewire/Auth/ResetPassword.php`، `app/Http/Livewire/Profile/ChangePassword.php`، `tests/Feature/Profile/ChangePasswordTest.php` (جدید)، `tests/Feature/Auth/PasswordResetTest.php`، `tests/Feature/Api/AuthApiTest.php`.
**رفع:** تصمیم مستند: همه Sanctum Token ها بدون قید‌وشرط باطل می‌شوند. برای Session های وب دیگر، به‌جای `Auth::logoutOtherDevices()` (که فقط برای Actor از‌قبل‌لاگین‌شده کار می‌کند)، مستقیماً ردیف‌های جدول `sessions` (SESSION_DRIVER=database) برای آن کاربر حذف می‌شوند — برای هر دو مسیر Authenticated و Anonymous به یک شکل کار می‌کند. Session فعلی به‌خاطر رفتار `StartSession::terminate()` دست‌نخورده می‌ماند. ۸ تست جدید مجموع.

## 11) Safe Redirect در Password Confirmation (Open Redirect)

**قبل:** `str_starts_with($redirectTo, url('/'))` یک تطبیق پیشوند رشته‌ای بود، نه بررسی واقعی Host — مقداری مثل `https://koolbarvancouver.com.evil.com` هم می‌پذیرفت («Host مشابه»).
**فایل‌ها:** `app/Http/Controllers/Auth/ConfirmablePasswordController.php`، `tests/Feature/Auth/PasswordConfirmationTest.php`.
**رفع:** متد جدید `sanitizeRedirectTarget()`: فقط مسیر با یک `/` تنها (نه `//` یا `/\`) پذیرفته می‌شود، به‌علاوه بررسی `parse_url()` برای عدم وجود `scheme`/`host` (Defense in depth). ۷ تست جدید (مسیر داخلی معتبر، Host مشابه، URL خارجی، Protocol-relative، بک‌اسلش، fallback).

## 12) فارسی‌سازی ایمیل‌های Verify Email و Reset Password

**قبل:** هر دو ایمیل (وب و API) از قالب پیش‌فرض انگلیسی Laravel استفاده می‌کردند.
**فایل‌ها (جدید):** `app/Notifications/VerifyEmailNotification.php`، `app/Notifications/ResetPasswordNotification.php`.
**فایل‌های ویرایش‌شده:** `app/Notifications/ApiVerifyEmailNotification.php`، `app/Models/User.php` (`sendEmailVerificationNotification()`, `sendPasswordResetNotification()`)، `lang/fa,en/auth.php`، `tests/Feature/Api/EmailVerificationApiTest.php`، `tests/Feature/Notifications/PersianEmailNotificationsTest.php` (جدید).
**رفع:** کلاس‌های جدید با `buildMailMessage()` فارسی از `lang/{locale}/auth.php` — ساختار موازی fa/en یعنی فعال‌سازی انگلیسی در آینده فقط با تغییر Locale ممکن است، بدون تغییر کد. `ApiVerifyEmailNotification` از نسخه فارسی وب Extend می‌شود (بدون تکرار متن). `User` مدل Override شد تا این کلاس‌ها را (نه پیش‌فرض Laravel) بفرستد. یک باگ instanceof مرتبط در تست Revision 4 مورد ۲ کشف و رفع شد. ۷ تست جدید Subject/متن/URL.

## 13) Admin User Search — گروه‌بندی Search + محدودیت `per_page`

**قبل:** در `Api\Admin\UserController::index()`، شرط name/email بدون گروه‌بندی Closure بود — ترکیب با status filter به `name LIKE ? OR (email LIKE ? AND status = ?)` تفسیر می‌شد (نتیجه غلط). `per_page` در هر دو UserController و AuditLogController بدون محدودیت بود.
**فایل‌ها:** `app/Http/Controllers/Api/Admin/UserController.php`، `app/Http/Controllers/Api/Admin/AuditLogController.php`، `tests/Feature/Api/AdminApiTest.php`.
**رفع:** شرط OR داخل Closure واقعی گروه‌بندی شد (همان الگوی Livewire که از قبل صحیح بود). `per_page` در هر دو Controller با `min(100, max(1, ...))` محدود شد. ۵ تست جدید (سناریوی دقیق باگ با ۳ کاربر، Clamp حداکثر/حداقل هر دو Endpoint).

## 14) Input Validation — دلیل Suspend/Ban + Whitelist Status

**قبل:** پارامتر `reason` در `suspend()`/`ban()` هیچ Validation سرور نداشت (بدون سقف طول). مقدار `status` در فیلترهای Search (وب و API) از هر رشته دلخواه پذیرفته می‌شد.
**فایل‌ها:** `app/Http/Livewire/Admin/UserManagement.php`، `app/Models/User.php` (ثابت `STATUSES`)، `app/Http/Controllers/Api/Admin/UserController.php`، `tests/Feature/Admin/UserManagementInputValidationTest.php` (جدید).
**رفع:** متد خصوصی جدید `validateReason()` با `nullable|string|max:500`. `statusFilter` وب در برابر `User::STATUSES` بررسی می‌شود (نامعتبر → نادیده گرفته می‌شود). `status` API با `Rule::in(User::STATUSES)` (نامعتبر → ۴۲۲). Role از قبل کاملاً Whitelist شده بود (`RoleHierarchy::ASSIGNABLE_ROLES`) — بدون تغییر. ۸ تست جدید.

## 15) فرمت یکنواخت خطای ۵۰۰ در Production

**قبل:** خطای غیرمنتظره (مثل `\TypeError`/`\RuntimeException` خام که هیچ Interface خاصی پیاده نمی‌کند) به هیچ‌کدام از Renderer های اختصاصی نمی‌رسید — رفتار پیش‌فرض Laravel (صفحه HTML یا افشای Stack Trace در Debug) اجرا می‌شد.
**فایل‌ها:** `bootstrap/app.php`، `tests/Feature/Api/ApiErrorFormatTest.php`.
**رفع:** Renderer نهایی و کلی‌ترین (`\Throwable`) بعد از همه Renderer های اختصاصی موجود ثبت شد؛ همیشه همان Envelope یکنواخت با کد ۵۰۰ (`INTERNAL_ERROR`) برمی‌گرداند. در Production پیام همیشه `common.generic_error` است (هرگز پیام خام/Stack Trace)؛ در Debug Mode پیام واقعی نمایش داده می‌شود، اما همچنان در همان Envelope. ۳ تست جدید با Route موقت و Exception ساختگی.

## 16) اصلاح مستندات (این تحویل)

**فایل‌ها:** `TEST_PLAN_R4.md`، `KNOWN_ISSUES_R4.md`، `PHASE1_R4_FILE_LIST.txt`، `README.md`، `CHANGELOG.md`.
**رفع:** `TEST_PLAN_R4.md` تعداد واقعی تست‌ها را از طریق دستور خودکار (`grep -rEc "public function test_" tests/`) گزارش می‌کند، نه عددی دستی — رجوع به بالای همان فایل برای دستور دقیق قابل‌تکرار. تمام ارجاعات به «۷۵ تست» و `PHASE1_R2_FILE_LIST` در اسناد زنده (`README.md`) به‌روزرسانی شدند (اسناد تاریخی مثل `REVIEW_FIXES.md`/`CHANGELOG.md` که آن اعداد را به‌عنوان رکورد واقعی همان زمان ثبت کرده بودند، دست‌نخورده باقی ماندند — حذف آن‌ها بازنویسی تاریخ می‌بود). `KNOWN_ISSUES_R4.md` فقط موارد واقعاً باز این Revision را فهرست می‌کند.

---

## خلاصه آماری

- تعداد کل تست‌ها (تولید خودکار، رجوع به `TEST_PLAN_R4.md`): از ۱۴۱ (Revision 3) به مقدار گزارش‌شده در همان فایل افزایش یافت.
- تعداد Commit های این Revision: ۱۳ (رجوع به `git log phase1-r3..phase1-r4`).
- هیچ کدی برای Phase 2 (Listings، Search، Traveler Verification، Payments، Reviews، Reports، Advertisements، Telegram Integration) در این تحویل نوشته نشده — طبق دستور صریح.
