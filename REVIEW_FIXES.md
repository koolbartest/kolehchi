# REVIEW FIXES — Revision 1 → Revision 2 (`phase1-r2`)

این سند هر ۲۰ ایراد گزارش‌شده در بازبینی مستقل Revision 1 را، به همان ترتیب شماره‌گذاری پیام بازبینی، مستند می‌کند: مشکل، فایل(های) اصلاح‌شده، و نحوه رفع. هیچ ادعایی درباره اجرای واقعی نمی‌شود — همه این تغییرات کد است، نه نتیجه تست.

---

## 1) اعلام دقیق وضعیت بسته

**قبل:** بسته Revision 1 به‌گونه‌ای ارائه شد که می‌توانست به‌اشتباه «سورس کامل و مستقل» تلقی شود.
**فایل‌ها:** `README.md` (بازنویسی کامل)، نام ZIP.
**رفع:** README اکنون در همان خط اول صراحتاً می‌گوید این بسته یک پروژه Laravel مستقل نیست، فقط Application Layer است، و دلیل فنی آن (نبود PHP/Composer/اینترنت برای بازتولید امن اسکلت رسمی) را توضیح می‌دهد. فایل ZIP با نام `koolbarvancouver-phase1-app-layer-r2.zip` تحویل داده شده (نه نام عمومی‌تر قبلی).

## 2) انتخاب صریح بین اسکلت کامل یا Application Layer

**تصمیم:** بدون دسترسی به Packagist/GitHub امکان ندارد اسکلت رسمی `laravel/laravel:^13.0` (که شامل صدها فایل تولیدشده توسط Composer است) بدون حدس بازتولید شود. تلاش برای نوشتن دستی آن دقیقاً همان «ساخت دستی ناقص» است که در بازخورد شما رد شده بود.
**نتیجه:** گزینه دوم انتخاب شد — تحویل با نام صریح `-app-layer-` و توضیح کامل در README و `INSTALL_LOCAL.md` درباره نحوه ادغام با اسکلت رسمی.

## 3) رفع Mass Assignment

**قبل:** `UserManagement::suspend/ban/reactivate` از `$target->update([...])` استفاده می‌کردند؛ `status` و `suspended_until` در `$fillable` مدل `User` نیستند (عمداً، برای امنیت)، پس این مقادیر هرگز واقعاً ذخیره نمی‌شدند. `SeedOwnerCommand` هم از `updateOrCreate` با همین مشکل برای `email_verified_at`/`status` رنج می‌برد.
**فایل‌ها:** `app/Http/Livewire/Admin/UserManagement.php`، `app/Console/Commands/SeedOwnerCommand.php`.
**رفع:** همه‌جا `forceFill([...])->save()` صریح جایگزین `update()` عمومی شد. `$fillable` مدل `User` بدون تغییر باقی ماند (هنوز فقط `name, email, password, locale`) — یعنی این ستون‌های حساس هرگز از طریق ورودی کاربر (فرم‌های عمومی) قابل‌نوشتن نیستند، فقط از مسیرهای کنترل‌شده داخلی.

## 4) Transaction اتمی برای عملیات حساس + Audit

**قبل:** `AuditLogService::log()` بعد از `save()`ی اصلی و خارج از هر Transaction فراخوانی می‌شد؛ اگر ثبت Audit شکست می‌خورد، تغییر اصلی همچنان ذخیره مانده بود.
**فایل‌ها:** `UserManagement.php` (suspend/ban/reactivate/assignRole)، `SettingsManager.php`، `Api/Admin/SettingController.php`.
**رفع:** هر عملیات حساس اکنون داخل `DB::transaction(function () {...})` تغییر اصلی و `AuditLogService::log()` را با هم اجرا می‌کند. اگر هرکدام Exception بیندازد، کل تراکنش Rollback می‌شود.

## 5) اصلاح Role Hierarchy و تک‌بودن Owner

**قبل:** `UserPolicy::suspend/ban` فقط نقش actor را چک می‌کردند، نه رتبه target را؛ یک Moderator نظری می‌توانست روی Admin عمل کند. `RoleHierarchy::canGrant` به Owner اجازه می‌داد نقش «owner» را هم به دیگری بدهد (امکان چند-Owner). `SeedOwnerCommand` با `--force` می‌توانست Owner دوم بسازد بدون حذف نقش از اولی.
**فایل‌ها:** `app/Support/RoleHierarchy.php` (بازنویسی کامل + متد جدید `actorCanActOn`)، `app/Policies/UserPolicy.php` (بازنویسی)، `app/Console/Commands/SeedOwnerCommand.php`.
**رفع:**
- `RoleHierarchy::actorCanActOn(actorRoles, targetRoles)`: فقط Owner می‌تواند روی Owner عمل کند؛ هیچ Staff نمی‌تواند روی هم‌رتبه یا بالاتر از خودش عمل کند.
- `RoleHierarchy::canGrant`: نقش `owner` و هر رشته خارج از `ASSIGNABLE_ROLES` همیشه رد می‌شود — حتی وقتی actor خودِ Owner است.
- `UserPolicy::suspend/ban/reactivate/assignRole` اکنون از `actorCanActOn` استفاده می‌کنند.
- `SeedOwnerCommand`: هنگام `--force` با ایمیل جدید، نقش `owner` صریحاً از تمام Ownerهای قبلی حذف می‌شود (`removeRole('owner')` + `assignRole('user')`) تا همیشه دقیقاً یک Owner وجود داشته باشد. انتقال مالکیت کامل (Transfer Workflow) پیاده‌سازی نشد — طبق دستور صریح شما خارج از Scope است؛ این فقط یک قفل ایمنی جلوگیری از حالت چند-Owner است.
- Role ورودی در `UserManagement::assignRole()` با `Rule::in(RoleHierarchy::ASSIGNABLE_ROLES)` Validate می‌شود.

## 6) Re-authentication برای عملیات بسیار حساس

**قبل:** هیچ Password Confirmation‌ای برای تغییر Role، Ban دائم یا تغییر تنظیمات حساس وجود نداشت.
**فایل‌ها (جدید):** `app/Http/Controllers/Auth/ConfirmablePasswordController.php`، `app/Http/Concerns/RequiresPasswordConfirmation.php`، `resources/views/auth/confirm-password.blade.php`، route جدید در `routes/web.php` (`password.confirm`, `password.confirm.store`)، middleware alias `password.confirm` در `bootstrap/app.php`.
**فایل‌های ویرایش‌شده:** `UserManagement::ban()` و `assignRole()`، `SettingsManager::save()` (فقط برای کلید حساس `maintenance_mode`).
**رفع:** از همان کلید Session استاندارد Laravel (`auth.password_confirmed_at`) استفاده شده — هم با middleware استاندارد `Illuminate\Auth\Middleware\RequirePassword` سازگار است، هم مستقیماً در متدهای Livewire بررسی می‌شود (چون Middleware مسیر فقط بار اول صفحه را می‌پوشاند، نه هر Action داخلی Livewire).

## 7) اعمال `account.active` روی همه مسیرهای Admin وب و API

**قبل:** گروه Route وب `/admin` فقط `auth, verified, admin.staff` داشت؛ گروه API `admin.staff` تنها. کاربر Suspended/Banned با نقش Staff همچنان می‌توانست وارد شود.
**فایل‌ها:** `routes/web.php`، `routes/api.php`.
**رفع:** `account.active` به هر دو گروه اضافه شد.

## 8) اصلاح Login API

**قبل:** `AuthController::login` از `Auth::attempt()` استفاده می‌کرد که مبتنی بر Session Guard وب است — برای یک Endpoint Token-based نامناسب، و به‌طور ناخواسته Session وب هم می‌ساخت. هیچ بررسی وضعیت حساب هم نبود.
**فایل:** `app/Http/Controllers/Api/AuthController.php`.
**رفع:** کاربر با `User::where('email', ...)->first()` پیدا می‌شود، Password با `Hash::check()` بررسی می‌شود، سپس `isActive()` چک می‌شود؛ فقط در آن صورت `createToken()` صدا زده می‌شود. کاربر suspended/banned هرگز Token نمی‌گیرد (403).

## 9) رفع تداخل نام Route `verification.verify`

**قبل:** هم Route وب و هم API نام `verification.verify` داشتند.
**فایل:** `routes/api.php`.
**رفع:** نام API به `api.verification.verify` تغییر کرد؛ Route وب بدون تغییر ماند. تست `RouteNamesTest` این را صریحاً بررسی می‌کند.

## 10) یکپارچه‌سازی Phone Normalizer

**قبل:** نرمال‌سازی شماره تلفن فقط در `User::setPhoneAttribute` (و فقط حذف Whitespace، نه پرانتز/خط‌تیره) انجام می‌شد؛ خطای تکراری بودن به‌صورت Exception خام Database بروز می‌کرد، نه پیام فارسی.
**فایل‌ها (جدید):** `app/Support/PhoneNormalizer.php`، `app/Rules/UniquePhoneNumber.php`.
**فایل‌های ویرایش‌شده:** `User.php`، `Register.php`، `EditProfile.php`، `Api/AuthController.php`، `Api/ProfileController.php`.
**رفع:** یک نقطه واحد نرمال‌سازی (فاصله/پرانتز/خط‌تیره حذف می‌شوند) در همه ورودی‌ها استفاده می‌شود. یک Validation Rule اختصاصی (`UniquePhoneNumber`) قبل از ذخیره، Duplicate را با پیام فارسی روشن (`profile.phone_duplicate`) رد می‌کند. تست‌های `PhoneNormalizerTest` و `PhoneDuplicateTest` رفتار را می‌آزمایند.

## 11) Audit Log واقعاً Append-only + Redaction بازگشتی

**قبل:** Append-only فقط در مستندات ادعا می‌شد؛ هیچ مانعی در سطح Eloquent برای Update/Delete نبود. Redaction فقط سطح اول کلیدها را پوشش می‌داد و طول `user_agent` کنترل نمی‌شد.
**فایل‌ها:** `app/Models/AdminAuditLog.php`، `app/Services/AuditLogService.php`.
**رفع:** `AdminAuditLog::booted()` روی `updating`/`deleting` یک `RuntimeException` می‌اندازد. `AuditLogService::redactRecursive()` در تمام سطوح آرایه اجرا می‌شود و فهرست کلیدهای حساس گسترش یافت (password, token, secret, authorization, cookie, phone, api_key, remember_token, access_token, session). `user_agent` قبل از ذخیره به ۲۵۵ کاراکتر محدود می‌شود.

## 12) Settings Authorization Whitelist

**قبل:** هر Admin می‌توانست هر کلید دلخواهی (از جمله کلیدهای رزروشده فازهای بعد مثل `registration_fee_cad`) را از API تغییر دهد.
**فایل‌ها (جدید):** `app/Support/SettingsRegistry.php`.
**فایل‌های ویرایش‌شده:** `SettingPolicy.php`، `SettingsManager.php`، `Api/Admin/SettingController.php`.
**رفع:** فقط سه کلید (`support_email`, `support_telegram_username`, `maintenance_mode`) در Phase 1 Whitelist شدند؛ هرکدام نقش‌های مجاز خودشان را دارند (`maintenance_mode` فقط Owner/Super Admin). API کلید خارج از Whitelist را با 404 رد می‌کند.

## 13) تکمیل PWA

**قبل:** هیچ ثبت واقعی Service Worker در JS وجود نداشت؛ آیکون‌ها فقط یک فایل `README.md` متنی بودند، نه تصویر.
**فایل‌ها:** `resources/js/bootstrap.js` (ثبت SW)، `public/sw.js` (بازنویسی با فهرست صریح مسیرهای مستثنا)، `public/icons/icon-192.png` و `icon-512.png` (تصاویر واقعی PNG تولیدشده با PIL)، `public/manifest.json` (ارجاع به فایل‌های واقعی)، 4 فایل Blade (`welcome`, `dashboard`, `verify-email`, `confirm-password`) که حالا `resources/js/app.js` را هم Load می‌کنند.
**رفع:** `sw.js` صریحاً `/admin, /profile, /login, /register, /verify-email, /confirm-password, /dashboard, /api` را از هرگونه مداخله (نه فقط Cache) مستثنی می‌کند.

## 14) Telegram user_id

**قبل:** ستون `telegram_user_id` در دیتابیس بود اما در فرم پروفایل وب یا API قابل‌تنظیم نبود؛ Changelog ادعای پیاده‌سازی می‌کرد.
**فایل‌ها:** `EditProfile.php` + `edit-profile.blade.php`، `Api/ProfileController.php`.
**رفع:** فیلد واقعاً به فرم Livewire و به Endpoint API اضافه شد، با Validation (`integer`, `digits_between:5,15`, `unique`).

## 15) اصلاح Avatar

**قبل:** Validation فقط `image` عمومی بود (شامل svg/gif)؛ هنگام جایگزینی، فایل قبلی حذف نمی‌شد؛ هنگام Delete، فقط مقدار ستون null می‌شد نه فایل واقعی.
**فایل‌ها:** `EditProfile.php`، `Api/ProfileController.php`.
**رفع:** MIME محدود به `jpeg,jpg,png,webp`؛ جایگزینی فایل قدیم را از `Storage::disk('public')` حذف می‌کند؛ متد `removeAvatar()`/`deleteAvatar()` فایل واقعی را حذف می‌کند، نه فقط ستون را.

## 16) انتقال متن‌ها به فایل‌های ترجمه

**قبل:** تقریباً همه متن‌های UI مستقیم در Blade/Livewire فارسی Hard-code بودند؛ پوشه‌های `resources/lang/fa`, `resources/lang/en` خالی بودند.
**فایل‌ها (جدید):** `resources/lang/fa/{auth,profile,admin,common}.php` و معادل `en/`.
**فایل‌های ویرایش‌شده:** تمام ۳۰ فایل Blade/Livewire/Middleware/Controller که متن فارسی داشتند.
**رفع:** همه متن‌های کاربرپسند اکنون از `__('file.key')` می‌آیند. بررسی خودکار (grep) تأیید کرد هیچ متن فارسی خام دیگری در `resources/views` یا فراخوانی‌های `__()` باقی نمانده.

## 17) تست‌ها و مستندات

**قبل:** ۳۴ تست، یکی از آن‌ها (`test_moderator_can_access_admin_dashboard_but_not_settings_update`) واقعاً بخش Settings را تست نمی‌کرد.
**رفع:** آن تست حذف و منطقش به `AdminAccessTest::test_moderator_can_access_admin_dashboard` (فقط بخش صحیح) منتقل شد؛ یک فایل اختصاصی جدید `tests/Feature/Admin/SettingsAccessTest.php` واقعاً Settings Access (شامل Whitelist سطح کلید) را می‌آزماید. ۱۱ تست جدید درخواستی اضافه شدند (فهرست کامل در `TEST_PLAN.md`). مجموع اکنون **۷۵ تست** در ۲۰ فایل است.

## 18) Feature Flag برای `uncompromised()`

**قبل:** `Password::min(10)->...->uncompromised()` همیشه فعال بود و به API خارجی Have I Been Pwned وابسته بود — در محیط بدون اینترنت (مثل همین محیط تولید کد) ثبت‌نام/تغییر رمز/تست را غیرقابل‌اعتماد می‌کرد.
**فایل‌ها (جدید):** `app/Support/PasswordPolicy.php`.
**فایل‌های ویرایش‌شده:** `Register.php`, `ResetPassword.php`, `ChangePassword.php`, `Api/AuthController.php`, `SeedOwnerCommand.php`, `.env.example` (`PASSWORD_CHECK_UNCOMPROMISED=false`), `config/koolbar.php`.
**رفع:** `uncompromised()` فقط وقتی `PASSWORD_CHECK_UNCOMPROMISED=true` فعال می‌شود؛ پیش‌فرض `false`.

## 19) عدم تغییر فایل مرجع و عدم افزودن Secret

فایل `KoolbarVancouver_Claude_Complete_Project_v1_FA.md` (بسته مرجع اصلی) در این نشست اصلاً باز یا ویرایش نشد — فقط در `uploads/` (Read-only) باقی مانده. `.env.example` بدون تغییر در ساختار مقداردهی (همه مقادیر خالی/بی‌خطر) به‌روزرسانی شد (فقط افزودن `PASSWORD_CHECK_UNCOMPROMISED=false`). هیچ Token، Secret یا داده واقعی کاربر در هیچ فایلی اضافه نشد (بررسی مجدد grep برای الگوهای Secret متداول در پایان انجام شد).

## 20) توقف پس از Revision 2

طبق دستور، پس از این Revision متوقف می‌شوم و وارد Phase 2 نمی‌شوم.

---

## فهرست فایل‌های تغییریافته/جدید در Revision 2 (خلاصه)

**جدید:** `app/Support/PhoneNormalizer.php`, `app/Support/PasswordPolicy.php`, `app/Support/SettingsRegistry.php`, `app/Rules/UniquePhoneNumber.php`, `app/Http/Controllers/Auth/ConfirmablePasswordController.php`, `app/Http/Concerns/RequiresPasswordConfirmation.php`, `resources/views/auth/confirm-password.blade.php`, `resources/lang/{fa,en}/{auth,profile,admin,common}.php`, `public/icons/icon-192.png`, `public/icons/icon-512.png`, ۹ فایل تست جدید، `REVIEW_FIXES.md` (همین فایل).

**ویرایش‌شده:** `app/Models/User.php`, `app/Models/AdminAuditLog.php`, `app/Policies/UserPolicy.php`, `app/Policies/SettingPolicy.php`, `app/Support/RoleHierarchy.php`, `app/Services/AuditLogService.php`, `app/Http/Livewire/Admin/UserManagement.php`, `app/Http/Livewire/Admin/SettingsManager.php`, `app/Http/Livewire/Profile/EditProfile.php`, `app/Http/Livewire/Auth/Register.php`, `app/Http/Livewire/Auth/Login.php`, `app/Http/Livewire/Auth/ResetPassword.php`, `app/Http/Livewire/Profile/ChangePassword.php`, `app/Http/Controllers/Api/AuthController.php`, `app/Http/Controllers/Api/ProfileController.php`, `app/Http/Controllers/Api/Admin/SettingController.php`, `app/Http/Middleware/EnsureAccountActive.php`, `app/Http/Middleware/EnsureIsAdminStaff.php`, `app/Console/Commands/SeedOwnerCommand.php`, `bootstrap/app.php`, `routes/web.php`, `routes/api.php`, `config/koolbar.php`, `.env.example`, `public/sw.js`, `public/manifest.json`, `resources/js/bootstrap.js`, همه ۱۳ فایل Blade، `README.md`, `INSTALL_LOCAL.md`, `INSTALL_CPANEL.md`, `TEST_PLAN.md`, `CHANGELOG.md`, `TECHNICAL_DECISIONS.md` (کپی به‌روزشده)، ۴ فایل تست موجود (`RoleHierarchyTest`, `AdminAccessTest`, `RolePermissionTest`, `AuditLogTest`).

فهرست کامل و دقیق در `PHASE1_R2_FILE_LIST.txt` (تولید خودکار از `find`، نه دستی).

## موارد هنوز runtime-unverified (بدون تغییر نسبت به علت ریشه‌ای)

همه موارد `KNOWN_ISSUES.md` Revision 1 هنوز صادق‌اند (چون علت ریشه‌ای — نبود PHP/Composer/Database/اینترنت در محیط تولید این کد — تغییری نکرده). علاوه بر آن‌ها:

- Password Confirmation Flow (`RequirePassword` Middleware + `ConfirmablePasswordController`) هرگز در مرورگر واقعی امتحان نشده؛ منطق بر اساس مستندات رسمی Laravel نوشته شده اما رفتار واقعی `session(['auth.password_confirmed_at' => ...])` باید تأیید شود.
- تضمین «تک Owner» در `SeedOwnerCommand` (حذف نقش از Ownerهای قبلی) هرگز روی Database واقعی اجرا نشده.
- آیکون‌های PNG تولیدشده با PIL معتبر بودن ساختاری‌شان (PNG Signature) به‌صورت برنامه‌نویسی بررسی شد، اما رندر واقعی در مرورگر/Home Screen موبایل تأیید نشده.
- Recursive Redaction در `AuditLogService` منطقاً بررسی شد اما هرگز با داده واقعی چندسطحی از یک Request واقعی اجرا نشده.

این‌ها در `TEST_PLAN.md` و `KNOWN_ISSUES.md` نیز منعکس شده‌اند.
