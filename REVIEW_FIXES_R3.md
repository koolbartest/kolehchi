# REVIEW FIXES — Revision 2 → Revision 3 (`phase1-r3`)

این سند هر ۱۵ مورد گزارش‌شده در بازبینی مستقل Revision 2 را، به همان ترتیب شماره‌گذاری پیام بازبینی، مستند می‌کند: مشکل، فایل(های) اصلاح‌شده، و نحوه رفع. طبق دستور صریح شما: هیچ ادعایی درباره اجرا/Migration/Test موفق نمی‌شود و وارد Phase 2 نشده‌ایم — همه این تغییرات کد و تست نوشته‌شده است، نه نتیجه اجرای واقعی (`Generated but not runtime-verified`).

---

## 1) تکمیل Sanctum (دستور رسمی `install:api`، بدون Migration حدسی)

**قبل:** جدول `personal_access_tokens` هرگز به‌صراحت به روش رسمی مستند نشده بود؛ ترتیب نصب فرض می‌کرد Sanctum «به‌نحوی» کار می‌کند.
**فایل‌ها:** `INSTALL_LOCAL.md`، `INSTALL_CPANEL.md`، `TEST_PLAN.md`، `tests/Feature/Api/AuthApiTest.php`.
**رفع:** دستور رسمی `php artisan install:api` به‌صورت یک مرحله جداگانه و اجباری **قبل از** `migrate` به هر دو راهنمای نصب اضافه شد؛ توضیح داده شد که Migration جدول Token از خروجی واقعی خود پکیج می‌آید، نه از فایلی در این تحویل. سه تست جدید اضافه شد: وجود جدول (`test_personal_access_tokens_table_exists`)، صدور واقعی رکورد Token هنگام Login، و حذف واقعی رکورد هنگام Logout.

## 2) اصلاح API Settings (Validation per-key، Re-auth، حفظ metadata)

**قبل:** `SettingController::update()` فقط `['value' => ['required']]` را بررسی می‌کرد (بدون توجه به نوع واقعی کلید)؛ تغییر `maintenance_mode` از API هیچ Re-authentication نمی‌خواست؛ `Setting::set()` همیشه `group`/`is_public` را با مقدار پیش‌فرض بازنویسی می‌کرد.
**فایل‌ها:** `app/Support/SettingsRegistry.php` (متد جدید `rules()`)، `app/Http/Controllers/Api/Admin/SettingController.php`، `app/Models/Setting.php`، `app/Http/Livewire/Admin/SettingsManager.php`، `tests/Feature/Admin/SettingsAccessTest.php`.
**رفع:** هر کلید قاعده Validation اختصاصی خودش را دارد (ایمیل واقعی، Regex نام‌کاربری تلگرام، Boolean واقعی). تغییر کلید حساس از API اکنون به `current_password` صحیح در همان درخواست نیاز دارد (مقایسه با `Hash::check`). `Setting::set()` اکنون `group`/`is_public` را فقط وقتی صریحاً پاس داده شود می‌نویسد؛ در غیر این صورت مقدار موجود حفظ می‌شود. هفت تست جدید اضافه شد.

## 3) منع کامل عملیات مدیریتی روی خود Actor (Self-action)

**قبل:** `RoleHierarchy::actorCanActOn` به Owner اجازه می‌داد روی «هرکسی از جمله خودش» عمل کند؛ هیچ قید صریحی برای Self-ban/Self-suspend/Self-role-change وجود نداشت.
**فایل‌ها:** `app/Policies/UserPolicy.php` (`ban`, `suspend`, `reactivate`, `assignRole`)، `tests/Feature/Admin/RolePermissionTest.php`.
**رفع:** هر چهار متد اکنون در همان ابتدا `$actor->id === $target->id` را بررسی و رد می‌کنند — قبل از هر بررسی Role/Rank دیگر، و **حتی برای Owner**. ۸ تست جدید (سطح Policy و سطح Livewire Action واقعی) اضافه شد.

## 4) عملیاتی‌کردن واقعی Maintenance Mode

**قبل:** Setting «maintenance_mode» فقط در دیتابیس ذخیره می‌شد؛ هیچ Middleware واقعی آن را اعمال نمی‌کرد.
**فایل‌ها (جدید):** `app/Http/Middleware/CheckMaintenanceMode.php`، `resources/views/errors/maintenance.blade.php`.
**فایل‌های ویرایش‌شده:** `bootstrap/app.php` (ثبت Middleware در گروه `web` و `api`)، `resources/lang/{fa,en}/common.php`، `tests/Feature/MaintenanceModeTest.php` (جدید).
**رفع:** Middleware جدید بررسی می‌کند: Owner/Super Admin همیشه عبور می‌کنند (با یک راه‌حل مقاوم به ترتیب اجرای Middleware برای شناسایی Actor از طریق Token، نه فقط `$request->user()`)؛ درخواست‌های API با پاسخ ۵۰۳ یکنواخت (همان Envelope استاندارد پروژه) پاسخ داده می‌شوند؛ Route `login` و مسیر داخلی `/livewire/update` صراحتاً مستثنا هستند (با توضیح کامل چرایی در کد)؛ Health Check (`/up`) به‌طور طبیعی خارج از این Middleware است چون در `bootstrap/app.php` جدا ثبت شده. ۸ تست جدید اضافه شد.

## 5) اصلاح کامل جریان Email Verification API

**قبل:** `AuthController::verifyEmail()` از `EmailVerificationRequest` استفاده می‌کرد که به Session/Guard معتبر نیاز دارد؛ کاربری که فقط روی لینک ایمیل کلیک می‌کرد (بدون هیچ Token در همان درخواست) هرگز نمی‌توانست ایمیلش را تأیید کند.
**فایل‌ها (جدید):** `app/Notifications/ApiVerifyEmailNotification.php`، `tests/Feature/Api/EmailVerificationApiTest.php`.
**فایل‌های ویرایش‌شده:** `app/Http/Controllers/Api/AuthController.php` (`register`, `sendVerification`, `verifyEmail`)، `routes/api.php` (حذف `auth:sanctum` از Route لینک)، `app/Models/User.php`، `app/Providers/AppServiceProvider.php`.
**رفع:** پیام‌رسان اختصاصی جدید لینکی می‌سازد که به Route API (`api.verification.verify`) اشاره می‌کند که اکنون فقط به `signed` نیاز دارد، نه `auth:sanctum`. کاربر مستقیماً از پارامتر Route پیدا و `hash` به‌صورت Timing-safe مقایسه می‌شود — همان تضمین امنیتی قبلی، بدون نیاز به Session. **باگ جانبی جدی کشف‌شده حین این کار:** مدل `User` فقط Contract «MustVerifyEmail» را پیاده‌سازی می‌کرد، بدون Trait واقعی که متدهای لازم را فراهم کند؛ این هم رفع شد. طبق دستور صریح شما، چون این مورد قابل حل امن بود، هیچ Known Issue مسدودکننده ثبت نشد. ۶ تست API جدید اضافه شد.

## 6) تکمیل Role/Permission Matrix

**قبل:** Owner/Super Admin هیچ Permission واقعی Spatie نداشتند (فقط `hasAnyRole` پراکنده)؛ Verification Admin دسترسی کامل به User Management داشت (مغایر با ماتریس: «مشاهده محدود»)؛ هیچ UI برای تغییر Role وجود نداشت؛ دکمه‌ها بدون توجه به مجوز واقعی رندر می‌شدند.
**فایل‌ها:** `app/Providers/AppServiceProvider.php` (`Gate::before`)، `app/Policies/UserPolicy.php` (`viewAny`)، `app/Http/Livewire/Admin/UserManagement.php` (متد جدید `grantableRolesFor`, Property `selectedRole`)، `resources/views/livewire/admin/user-management.blade.php`، `resources/views/livewire/admin/partials/user-row-actions.blade.php` (جدید)، `tests/Feature/Admin/RolePermissionTest.php`, `tests/Feature/Admin/AdminAccessTest.php`.
**رفع:** `Gate::before` به Owner/Super Admin دسترسی کامل به هر Ability می‌دهد — **به‌جز** Ability‌های حساس به Self-action (`ban`, `suspend`, `reactivate`, `assignRole`) که عمداً از این Bypass مستثنا شدند تا رفع مورد ۳ خراب نشود (این یک تله واقعی بود که در حین پیاده‌سازی کشف و اصلاح شد). `verification_admin` از `UserPolicy::viewAny()` حذف شد. UI واقعی تغییر Role با `wire:model` آرایه‌ای اضافه شد؛ هر دکمه اکنون با `@can` واقعی Policy محافظت می‌شود. ۷ تست جدید اضافه شد.

## 7) Rate Limiting مستقل سطح Action (نه فقط Route Middleware)

**قبل:** Middleware `throttle` فقط بارگذاری اول صفحه‌های Register/ForgotPassword/ResetPassword را می‌پوشاند، نه فراخوانی واقعی Action که از طریق Endpoint مشترک داخلی Livewire ارسال می‌شود — یعنی این سه فرم عملاً هیچ Rate Limit واقعی نداشتند.
**فایل‌ها (جدید):** `app/Http/Concerns/RateLimitsSensitiveActions.php`.
**فایل‌های ویرایش‌شده:** `Register.php`, `ForgotPassword.php`, `ResetPassword.php` (هرکدام)، `ConfirmablePasswordController.php` (لایه دفاعی دوم)، تست‌های مربوطه.
**رفع:** یک Trait مشترک، بررسی درون‌متدی `RateLimiter` مستقل از هر Route/Middleware به هر چهار Action اضافه شد. ۴ تست جدید اضافه شد.

## 8) اصلاح `SESSION_SECURE_COOKIE` (Local ≠ Production)

**قبل:** `.env.example` مقدار `true` داشت — روی محیط توسعه محلی بدون HTTPS، این یعنی Cookie Session اصلاً ذخیره نمی‌شود و Login همیشه بی‌صدا شکست می‌خورد.
**فایل‌ها:** `.env.example`، `INSTALL_LOCAL.md`، `INSTALL_CPANEL.md`.
**رفع:** مقدار پیش‌فرض به `false` تغییر کرد (برای Local)؛ `INSTALL_CPANEL.md` اکنون صریحاً می‌گوید این مقدار در Production **باید** `true` شود و دلیل امنیتی آن را توضیح می‌دهد.

## 9) قالب یکنواخت خطای Validation API (Exception Handler مرکزی)

**قبل:** `$request->validate()` در Controllerهای API خطای *پیش‌فرض* Laravel (`{"message","errors"}`) برمی‌گرداند، نه Envelope استاندارد پروژه (`{"success","error":{"code","message","fields"}}`).
**فایل‌ها:** `bootstrap/app.php` (`withExceptions`)، `resources/lang/{fa,en}/{auth,common}.php`، `tests/Feature/Api/ApiErrorFormatTest.php` (جدید).
**رفع:** Renderer های مرکزی برای `ValidationException`, `AuthenticationException`, `AuthorizationException`, `ModelNotFoundException`, `NotFoundHttpException`, و یک Fallback عمومی `HttpExceptionInterface` اضافه شد — همه فقط برای درخواست‌های API فعال می‌شوند (رفتار صفحات وب دست‌نخورده ماند). ۴ تست جدید اضافه شد.

## 10) رفع تست متناقض Ban

**قبل:** `AuditLogTest::test_audit_log_never_stores_raw_password_field` فرض می‌کرد یک Admin ساده (بدون هیچ Permission) می‌تواند Ban کند — مغایر با `UserPolicy::ban()` که `can('ban-users')` می‌خواهد.
**فایل‌ها:** `tests/Feature/Admin/AuditLogTest.php`.
**رفع:** Permission لازم صریحاً در همان تست به actor داده شد (گزینه اول پیشنهادی شما). یک تست متقارن جدید (`test_admin_without_ban_users_permission_cannot_ban`) هم اضافه شد که رفتار «بدون Permission» را صریحاً Forbidden می‌سنجد.

## 11) Transaction کامل Profile/Avatar + جلوگیری Orphan File

**قبل:** فایل آواتار قدیمی بلافاصله (قبل از اطمینان از موفقیت ذخیره جدید) حذف می‌شد؛ تغییرات User و Profile در یک Transaction اتمی نبودند.
**فایل‌ها:** `app/Http/Livewire/Profile/EditProfile.php`، `tests/Feature/Profile/ProfileUpdateTest.php`.
**رفع:** فایل جدید قبل از Transaction آپلود می‌شود؛ تغییرات User+Profile در `DB::transaction()` انجام می‌شوند؛ اگر Transaction شکست بخورد، فایل تازه‌آپلودشده فوراً پاک می‌شود (نه فایل قدیمی) و Exception دوباره Throw می‌شود؛ فایل قدیمی فقط بعد از موفقیت قطعی حذف می‌شود. `updateOrCreate` از قبل استفاده می‌شد (بدون تغییر). ۳ تست جدید اضافه شد (شامل شبیه‌سازی شکست Transaction با Mock).

## 12) فرمت Canonical شماره تلفن + ارقام فارسی/عربی

**قبل:** `PhoneNormalizer` فقط «+» موجود در ورودی را حفظ می‌کرد — یعنی `+16045550199` و `16045550199` (همان ارقام) به دو مقدار متفاوت Normalize و Hash می‌شدند (می‌توانستند دو حساب جدا بسازند). هیچ تبدیل رقم فارسی/عربی وجود نداشت.
**فایل‌ها:** `app/Support/PhoneNormalizer.php` (بازنویسی)، `TECHNICAL_DECISIONS.md` (TD-009 جدید)، `tests/Unit/PhoneNormalizerTest.php`، `tests/Feature/Profile/PhoneDuplicateTest.php`.
**رفع:** فرمت Canonical اکنون همیشه با یک «+» ابتدایی شروع می‌شود (اگر نبود، اضافه می‌شود)؛ ارقام فارسی/عربی-هندی قبل از این مرحله به لاتین تبدیل می‌شوند. تصمیم و محدودیت شناخته‌شده آن (بدون Parser کامل بین‌المللی) در TD-009 مستند شد. ۵ تست جدید اضافه شد.

## 13) مستندسازی محدودیت Audit Log + Audit شدن عملیات Owner

**قبل:** قید Append-only فقط سطح Eloquent مستند نشده بود که محدود است؛ ساخت/انتقال Owner (حساس‌ترین عملیات سیستم) هرگز در Audit Log ثبت نمی‌شد.
**فایل‌ها:** `app/Models/AdminAuditLog.php` (Docblock کامل)، `app/Services/AuditLogService.php` (ارجاع متقابل)، `app/Console/Commands/SeedOwnerCommand.php`، `tests/Unit/AuditLogBypassTest.php` (جدید)، `tests/Feature/Console/SeedOwnerCommandTest.php`.
**رفع:** محدودیت Query Builder Bypass به‌طور کامل و صریح در Docblock مدل مستند شد، همراه با پیشنهاد Hardening سطح دیتابیس برای Production (رجوع به `KNOWN_ISSUES_R3.md`). یک تست جدید عمداً این Bypass را نشان می‌دهد (نه رفع می‌کند) تا مستندسازی با رفتار واقعی هم‌راستا بماند. `SeedOwnerCommand` اکنون هر سه رویداد (`owner.create`, `owner.password_reset`, `owner.transfer_out`) را با `AuditLogService` ثبت می‌کند. ۴ تست جدید اضافه شد.

## 14) Mobile-first UI

**قبل:** سایدبار Admin روی موبایل ثابت و کامل رندر می‌شد؛ جدول کاربران هیچ نسخه موبایل نداشت؛ اکثر Labelها فاقد `for`/`id` بودند؛ اکثر Actionهای حساس فاقد وضعیت Loading/Disabled بودند.
**فایل‌ها:** `resources/views/layouts/admin.blade.php` (سایدبار Collapsible با Alpine.js)، `resources/views/livewire/admin/user-management.blade.php` (Card موبایل + جدول دسکتاپ)، `resources/views/livewire/admin/audit-log-viewer.blade.php` (Scroll افقی امن)، همه فرم‌های Auth/Profile/Settings (`login`, `register`, `forgot-password`, `reset-password`, `change-password`, `edit-profile`, `settings-manager`, `confirm-password`)، `resources/css/app.css` (`x-cloak`)، `tests/Feature/Admin/MobileResponsiveUiTest.php` (جدید).
**رفع:** سایدبار اکنون روی موبایل با دکمه Toggle + Backdrop باز/بسته می‌شود و از `md` به بالا به حالت ثابت قبلی برمی‌گردد. جدول کاربران اکنون دو نسخه دارد (جدول دسکتاپ مخفی روی موبایل + Card موبایل مخفی روی دسکتاپ). همه Label ها اکنون `for`/`id` منطبق دارند. همه دکمه‌های ارسال حساس اکنون `wire:loading.attr="disabled"` + متن/نشانگر Loading دارند. ۴ تست جدید اضافه شد.

## 15) محدودیت‌های تحویل (بدون تغییر نسبت به Revision 2)

این تحویل کماکان فقط Application Layer است (نه اسکلت کامل Laravel)، هیچ ادعایی درباره اجرای واقعی نمی‌شود، و فقط ۵ فایل مشخص‌شده تحویل داده شده‌اند. وارد Phase 2 نشده‌ایم.

---

## خلاصه آماری

- تعداد کل تست‌ها: از ۷۵ (Revision 2) به **۱۴۱** افزایش یافت.
- تعداد فایل تغییریافته/جدید: رجوع به `PHASE1_R3_FILE_LIST.txt`.
- همه ۱۵ مورد این بازبینی رفع شدند؛ هیچ‌کدام به‌عنوان Known Issue مسدودکننده باقی نماندند (حتی مورد ۵ که این احتمال صراحتاً پیش‌بینی شده بود).
