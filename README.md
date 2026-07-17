# Koolbar Vancouver Platform — Phase 1 (Revision 4)

## وضعیت این تحویل — بخوانید قبل از هر کاری

**این بسته یک پروژه کامل و مستقل Laravel نیست.** این بسته فقط **Application
Layer** (لایه اپلیکیشن اختصاصی Koolbar Vancouver) است: `app/`, `database/`,
`resources/`, `routes/`, `bootstrap/app.php`, `bootstrap/providers.php`،
پیکربندی‌های اضافه، و تست‌ها.

این بسته شامل اسکلت رسمی فریم‌ورک Laravel 13 (فایل‌های `vendor/`, `artisan`,
`public/index.php` استاندارد، و صدها فایل زیرساختی دیگر که معمولاً از طریق
`composer create-project laravel/laravel` تولید می‌شوند) **نیست**.

**دلیل:** محیط اجرای این کد هیچ PHP، Composer یا دسترسی اینترنت به
Packagist/GitHub نداشت. تلاش برای بازتولید دستی و از حفظ اسکلت رسمی Laravel
(هزاران خط کد Framework که واقعاً متعلق به این پروژه نیست) دقیقاً همان «حدس
زدن و ساخت دستی ناقص» است که باید از آن پرهیز شود. به‌جای آن، این تحویل
صادقانه به‌عنوان **Patch/Application Layer روی یک اسکلت رسمی Laravel 13**
عرضه می‌شود — نام فایل ZIP این موضوع را صریح اعلام می‌کند:
`koolbarvancouver-phase1-app-layer-r4.zip`.

**وضعیت رسمی: `Generated but not runtime-verified`.**

- هیچ `composer install`، `npm install`، `php artisan migrate` یا
  `php artisan test`ی در این نشست واقعاً اجرا نشده است.
- هیچ ادعایی درباره سبز بودن تست‌ها، موفقیت Migration یا صحت نصب Packageها
  در این سند یا هر سند دیگر این بسته وجود ندارد.
- Phase 1 تا اجرای واقعی روی محیطی با PHP 8.3، Composer، Node.js و Database
  (توسط شما) **Done محسوب نمی‌شود**.

فهرست دقیق دستورهایی که باید اجرا شوند در `TEST_PLAN_R4.md` آمده (به‌روزترین
نسخه؛ تعداد تست‌ها به‌صورت خودکار از فایل‌ها تولید شده، رجوع به همان سند).
مشکلات شناخته‌شده در `KNOWN_ISSUES_R4.md` (به‌روزترین نسخه). فهرست کامل
رفع‌اشکالات نسبت به Revision 3 (نتیجه بازبینی مستقل) در `REVIEW_FIXES_R4.md`؛
تاریخچه کامل‌تر (Revision 1 → 2 → 3) در `REVIEW_FIXES.md`/`REVIEW_FIXES_R3.md` باقی مانده.

## محدوده Phase 1

فقط: Authentication، Email Verification، Password Reset، Profile، Contact
Privacy، Roles and Permissions، Account Status، Settings (بخش پایه)، Admin
Foundation، Base Audit Log، RTL/PWA Shell، Tests، مستندات نصب.

هیچ کدی برای Listings، Search، Traveler Verification، Payments، Contact
Requests، Interactions، Reviews، Reports، Blocks، Advertisements یا Telegram
Integration در این تحویل وجود ندارد.

## نحوه دریافت این کد به‌صورت پروژه اجراپذیر

مراحل دقیق در `INSTALL_LOCAL.md`. خلاصه:

1. `composer create-project laravel/laravel:^13.0 koolbarvancouver-app`
2. فایل‌های این تحویل را جایگزین/ادغام با پروژه تازه‌ساخته‌شده کنید (فهرست
   دقیق فایل‌ها در `PHASE1_R4_FILE_LIST.txt`)
3. `composer install`
4. `npm install && npm run build`
5. ادامه طبق `INSTALL_LOCAL.md`

## تغییرات کلیدی نسبت به نسخه‌های قبلی

### نسبت به Revision 3 (این تحویل، Revision 4)

Revision 3 توسط شما (کاربر) به‌صورت مستقل بازبینی شد و ۱۶ ایراد جدید گزارش
شد (فایل‌های ترجمه در مسیر غیراستاندارد، فرض نادرست درباره ثبت خودکار
Listener تأیید ایمیل، Bypass عمومی Maintenance Mode روی `/livewire/update`،
Transaction ناقص Profile/Avatar در API، Status Transition نادرست
Ban/Suspend/Reactivate، Permission واقعی Moderator، Email Verification
اختیاری روی Admin API، Rate Limit ناقص Settings، رفتار نامشخص انقضای
Suspend موقت، عدم بطلان Token بعد از تغییر رمز، Open Redirect در Password
Confirmation، ایمیل‌های انگلیسی، گروه‌بندی نادرست Search+Status، Validation
ناقص Reason/Status، فرمت ناهمگون خطای ۵۰۰، و مستندات قدیمی). همه این موارد
در این Revision رفع شدند — جزئیات کامل در `REVIEW_FIXES_R4.md`.

### نسبت به Revision 2

Revision 2 توسط شما (کاربر) به‌صورت مستقل بازبینی شد و ۱۵ ایراد جدید گزارش
شد (تکمیل Sanctum، Validation/Re-auth ناقص Settings API، عدم منع Self-action
حتی برای Owner، Maintenance Mode بدون اثر واقعی، Email Verification API
غیرقابل‌استفاده، Role/Permission ناقص Owner/Super Admin و Verification Admin،
نبود Rate Limit مستقل سطح Action، SESSION_SECURE_COOKIE نامناسب برای Local،
فرمت ناهمگون خطای Validation API، تست متناقض Ban، عدم Transaction کامل
Profile/Avatar، فرمت ناپایدار شماره تلفن، مستندسازی ناقص محدودیت Audit Log،
و کمبودهای Mobile-first UI). همه این موارد در این Revision رفع شدند —
جزئیات کامل در `REVIEW_FIXES_R3.md`.

### نسبت به Revision 1

Revision 1 توسط شما (کاربر) به‌صورت مستقل بازبینی شد و ۲۰ ایراد گزارش شد
(Mass Assignment، عدم Atomicity، Role Hierarchy ضعیف، نبود Re-authentication،
Login API نادرست، تداخل نام Route، Phone Normalizer ناهماهنگ، Audit Log که
واقعاً Append-only نبود، Settings بدون Whitelist، PWA ناقص، Telegram user_id
ادعاشده اما پیاده‌نشده، Avatar بدون حذف فایل قدیم، متن‌های Hard-code‌شده،
تست ناقص/نادرست، و وابستگی سخت به `uncompromised()`). همه این موارد رفع
شدند — جزئیات کامل در `REVIEW_FIXES.md`.

## ساختار پوشه

```
app/Models/               User, Profile, Setting, AdminAuditLog
app/Http/Livewire/        Auth/*, Profile/*, Admin/*
app/Http/Controllers/Api/ Auth، Profile، Admin (Sanctum)
app/Http/Controllers/Auth/ EmailVerification, ConfirmablePassword (Re-auth)
app/Http/Concerns/        ApiResponses, RequiresPasswordConfirmation
app/Policies/              UserPolicy, SettingPolicy, AuditLogPolicy
app/Services/               AuditLogService (Redaction بازگشتی)
app/Support/                 RoleHierarchy, PhoneNormalizer, PasswordPolicy, SettingsRegistry
app/Rules/                    UniquePhoneNumber
database/migrations/      جداول Phase 1
database/seeders/         RoleSeeder، SettingsSeeder
app/Console/Commands/     SeedOwnerCommand (php artisan koolbar:seed-owner)
resources/views/          Blade + Livewire views، RTL، Tailwind
lang/fa,en/                تمام متن‌های قابل مشاهده کاربر (طبق مسیر استاندارد Laravel 11+)
tests/Feature/            Auth, Profile, Admin, Api, Console, Routing, Pwa
tests/Unit/                RoleHierarchy, PhoneNormalizer, PhoneEncryption
```

## اسناد این تحویل

| فایل | محتوا |
|---|---|
| `README.md` | همین فایل |
| `INSTALL_LOCAL.md` | نصب و اجرا روی محیط توسعه محلی |
| `INSTALL_CPANEL.md` | استقرار روی cPanel، شامل روش بررسی PHP CLI/Cron |
| `TEST_PLAN_R4.md` | تمام دستورهای لازم برای اجرای واقعی ۲۲۷ تست (تعداد خودکار، رجوع به همان سند) — به‌روزترین |
| `TEST_PLAN.md` | نسخه قبلی (Revision 2) — برای تاریخچه نگه داشته شده |
| `CHANGELOG.md` | تاریخچه تغییرات این تحویل |
| `KNOWN_ISSUES_R4.md` | محدودیت‌های ناشی از نبود محیط اجرا و موارد بررسی‌نشده (به‌روزترین) |
| `KNOWN_ISSUES_R3.md` | نسخه قبلی (Revision 3) — برای تاریخچه نگه داشته شده |
| `KNOWN_ISSUES.md` | نسخه Revision 2 — برای تاریخچه نگه داشته شده |
| `REVIEW_FIXES_R4.md` | هر ۱۶ ایراد گزارش‌شده در بازبینی Revision 3 + فایل اصلاح‌شده + نحوه رفع — به‌روزترین |
| `REVIEW_FIXES_R3.md` | هر ۱۵ ایراد گزارش‌شده در بازبینی Revision 2 (تاریخچه) |
| `REVIEW_FIXES.md` | هر ۲۰ ایراد گزارش‌شده در بازبینی Revision 1 (تاریخچه) |
| `TECHNICAL_DECISIONS.md` | تصمیم‌های فنی (ADR)، شامل TD-009 (فرمت Canonical شماره تلفن) |

## Owner اولیه

هیچ Owner با اطلاعات Hard-code شده در Seed وجود ندارد. پس از `migrate` و
`db:seed`، دستور زیر را اجرا کنید:

```
php artisan koolbar:seed-owner
```

این دستور OWNER_EMAIL و OWNER_NAME را از `.env` می‌خواند و رمز عبور را
به‌صورت تعاملی و پنهان (secret prompt) می‌پرسد. تضمین می‌کند همیشه دقیقاً
یک Owner فعال و verified وجود دارد (Revision 2).
