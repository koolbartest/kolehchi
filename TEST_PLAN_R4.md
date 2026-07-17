# TEST PLAN — Phase 1 (Revision 4)

**هیچ‌کدام از تست‌های زیر در این نشست اجرا نشده‌اند (بدون PHP/Composer/Database در محیط تولید این تحویل). وضعیت همه: `Not Executed`.**

این سند جایگزین `TEST_PLAN.md` (Revision 2) است. برخلاف نسخه‌های قبلی که تعداد تست را دستی می‌نوشتند (و در طول Revisionها از عدد واقعی عقب می‌ماندند)، تعداد اینجا **مستقیماً و فقط** از خروجی یک دستور قابل‌تکرار می‌آید — همان دستوری که شما هم می‌توانید بعد از دریافت این بسته دوباره اجرا کنید تا صحتش را تأیید کنید:

```bash
grep -rEc "public function test_" tests/ --include="*.php" | awk -F: '{sum+=$2} END {print sum}'
```

## تعداد کل تست‌ها: **227**

در **۳۲ فایل تست** (`tests/Feature` و `tests/Unit`)، تولیدشده در تاریخ ساخت این بسته با دستور بالا. اگر بعداً فایل تستی اضافه/حذف شود، همین دستور را دوباره اجرا کنید — این عدد را در جایی دیگر دستی به‌روزرسانی نکنید.

### تفکیک به ازای هر فایل (خروجی همان دستور، با `-l` per file)

| فایل | تعداد Test |
|---|---:|
| `tests/Feature/Admin/AdminAccessTest.php` | 8 |
| `tests/Feature/Admin/AuditLogTest.php` | 6 |
| `tests/Feature/Admin/MobileResponsiveUiTest.php` | 4 |
| `tests/Feature/Admin/RolePermissionTest.php` | 22 |
| `tests/Feature/Admin/SettingsAccessTest.php` | 16 |
| `tests/Feature/Admin/UserManagementInputValidationTest.php` | 8 |
| `tests/Feature/Admin/UserStatusTransitionTest.php` | 17 |
| `tests/Feature/Api/AdminApiTest.php` | 9 |
| `tests/Feature/Api/ApiErrorFormatTest.php` | 7 |
| `tests/Feature/Api/AuthApiTest.php` | 8 |
| `tests/Feature/Api/EmailVerificationApiTest.php` | 7 |
| `tests/Feature/Api/ProfileApiTest.php` | 7 |
| `tests/Feature/Auth/EmailVerificationTest.php` | 2 |
| `tests/Feature/Auth/LoginTest.php` | 4 |
| `tests/Feature/Auth/PasswordConfirmationTest.php` | 9 |
| `tests/Feature/Auth/PasswordResetTest.php` | 6 |
| `tests/Feature/Auth/RegistrationTest.php` | 6 |
| `tests/Feature/Console/SeedOwnerCommandTest.php` | 3 |
| `tests/Feature/MaintenanceModeTest.php` | 11 |
| `tests/Feature/Notifications/PersianEmailNotificationsTest.php` | 7 |
| `tests/Feature/Profile/ChangePasswordTest.php` | 4 |
| `tests/Feature/Profile/PhoneDuplicateTest.php` | 5 |
| `tests/Feature/Profile/PrivacySettingsTest.php` | 1 |
| `tests/Feature/Profile/ProfileUpdateTest.php` | 5 |
| `tests/Feature/Pwa/PwaTest.php` | 5 |
| `tests/Feature/Routing/RouteNamesTest.php` | 2 |
| `tests/Feature/SuspensionExpiryTest.php` | 8 |
| `tests/Unit/AuditLogBypassTest.php` | 3 |
| `tests/Unit/LocalizationTest.php` | 6 |
| `tests/Unit/PhoneEncryptionTest.php` | 3 |
| `tests/Unit/PhoneNormalizerTest.php` | 9 |
| `tests/Unit/RoleHierarchyTest.php` | 9 |
| **جمع** | **227** |

(`tests/CreatesApplication.php` و `tests/TestCase.php` فایل پایه‌اند، هیچ متد `test_` ندارند — عمداً در جدول بالا نیستند اما در شمارش کلی دستور اول لحاظ شده‌اند، چون همان دستور خودش صفر برایشان گزارش می‌کند.)

### تست‌های تازه این Revision (مورد به مورد، رجوع به `REVIEW_FIXES_R4.md`)

- مورد ۱ (Localization): `tests/Unit/LocalizationTest.php` (۶ تست، جدید).
- مورد ۲ (Email Verification Listener): ۲ تست در `RegistrationTest.php`/`EmailVerificationApiTest.php`.
- مورد ۳ (Maintenance Mode): ۳ تست در `MaintenanceModeTest.php`.
- مورد ۴ (API Profile/Avatar): `tests/Feature/Api/ProfileApiTest.php` (۷ تست، جدید).
- موارد ۵–۶ (Status Transition + Permission Moderator): `tests/Feature/Admin/UserStatusTransitionTest.php` (۱۷ تست، جدید).
- مورد ۷ (Admin API Verification): `tests/Feature/Api/AdminApiTest.php` (۹ تست، جدید — شامل مورد ۱۳ هم).
- مورد ۸ (Settings Rate Limit): ۴ تست در `SettingsAccessTest.php`.
- مورد ۹ (Suspension Expiry): `tests/Feature/SuspensionExpiryTest.php` (۸ تست، جدید — Time Travel واقعی).
- مورد ۱۰ (Token Revocation): `tests/Feature/Profile/ChangePasswordTest.php` (۴ تست، جدید) + ۲ تست در `PasswordResetTest.php`/`AuthApiTest.php`.
- مورد ۱۱ (Open Redirect): ۷ تست در `PasswordConfirmationTest.php`.
- مورد ۱۲ (فارسی‌سازی ایمیل): `tests/Feature/Notifications/PersianEmailNotificationsTest.php` (۷ تست، جدید).
- مورد ۱۳ (Search+Status، per_page): ۵ تست در `AdminApiTest.php`.
- مورد ۱۴ (Reason/Status Validation): `tests/Feature/Admin/UserManagementInputValidationTest.php` (۸ تست، جدید).
- مورد ۱۵ (خطای ۵۰۰ یکنواخت): ۳ تست در `ApiErrorFormatTest.php`.

## دستورهای لازم برای اجرای واقعی (به ترتیب)

مراحل ۰ تا ۹ دقیقاً همان مراحل مستندشده در `TEST_PLAN.md` (بدون تغییر نسبت به Revision 2/3) هستند — نصب Application Layer روی اسکلت رسمی Laravel 13، `composer install`/`npm install`، `php artisan install:api` (**قبل از** Migration، رجوع به `REVIEW_FIXES_R3.md` مورد ۱)، `php artisan migrate`، Seed، Build فرانت‌اند، و `php artisan test`. برای متن کامل هر مرحله به آن سند یا `INSTALL_LOCAL.md`/`INSTALL_CPANEL.md` رجوع کنید. موارد **جدید و مخصوص Revision 4** زیر اضافه شده‌اند:

### الف. فعال‌سازی Scheduler برای انقضای خودکار Suspend (مورد ۹)

`App\Console\Commands\ExpireSuspensionsCommand` (`koolbar:expire-suspensions`) در `routes/console.php` با `->hourly()` ثبت شده، اما فقط با یک Cron واقعی روی سرور اجرا می‌شود:

```bash
* * * * * /path/to/php /path/to/artisan schedule:run >> /dev/null 2>&1
```

(رجوع به `INSTALL_CPANEL.md` گام ۴ برای دستور دقیق با باینری PHP نسخه‌دار.) بدون این Cron، منطق **Self-healing درون `User::isActive()`** هم‌چنان کار می‌کند (منبع حقیقت رفتاری واقعی است)، اما رکورد کاربرانی که هفته‌ها لاگین نکرده‌اند تا اجرای واقعی این Cron اصلاح نمی‌شود — برای تأیید دستی:

```bash
php artisan koolbar:expire-suspensions
```

### ب. تأیید عدم Bypass عمومی Maintenance Mode (مورد ۳)

بعد از فعال‌کردن `maintenance_mode` از پنل Owner:
1. باز کردن `/register` باید کار کند (بارگذاری صفحه، Route مستثنا نیست چون Component `Register` است نه `Login` — منتظر باشید تلاش برای Submit فرم ثبت‌نام واقعی با ۵۰۳ متوقف شود).
2. تلاش برای Submit فرم ثبت‌نام → باید ۵۰۳ بگیرد (نه موفقیت‌آمیز مثل قبل از این Revision).
3. `/login` باید هم بارگذاری شود و هم Submit واقعی آن کار کند.

### ج. تأیید ایمیل فارسی (مورد ۱۲)

بعد از ثبت‌نام یک کاربر تست (وب یا API)، ایمیل واقعی ارسال‌شده (یا لاگ Mail در محیط `local` با `MAIL_MAILER=log`) را باز کنید و بررسی کنید Subject/متن فارسی است، نه انگلیسی پیش‌فرض Laravel.

### د. نکته مهم درباره تست‌های Time Travel (مورد ۹)

`tests/Feature/SuspensionExpiryTest.php` از `$this->travelTo()`/`$this->travelBack()` (کمک‌متد داخلی Laravel، بدون نیاز به Package اضافه) استفاده می‌کند. این تست‌ها زمان واقعی سیستم را تغییر نمی‌دهند — فقط `Carbon::setTestNow()` را در طول همان تست فریز می‌کنند؛ اجرای موازی این تست‌ها با سایر تست‌ها مشکلی ایجاد نمی‌کند.

### ه. نکته مهم درباره Rate Limiter در تست‌های موازی (مورد ۸، ۱۰)

اگر `php artisan test --parallel` اجرا شود، تست‌های Rate Limit (مثل `test_api_rate_limits_current_password_after_five_failed_attempts`) باید در Processهای جدا با Cache Store مستقل اجرا شوند (رفتار پیش‌فرض Laravel Parallel Testing) تا تداخل بین تست‌ها رخ ندهد.

## بررسی Permissionها و Admin Access (بدون تغییر از Revision 3، هنوز معتبر)

- ورود با کاربر نقش `user` و تلاش برای باز کردن `/admin` → باید 403 بگیرد.
- ورود با Owner (ساخته‌شده با `koolbar:seed-owner`) و بررسی دسترسی کامل به `/admin`.
- تست Ban دائم → باید ابتدا Password Confirmation بخواهد.
- **(Revision 4 جدید)** Moderator بدون Permission `suspend-users` تلاش برای Suspend → ۴۰۳؛ همان Moderator بعد از اعطای Permission → موفق.
- **(Revision 4 جدید)** Staff تأییدنشده (`email_verified_at = null`) با Token معتبر، تلاش برای `/api/v1/admin/*` → ۴۰۳.
- **(Revision 4 جدید)** بعد از Change/Reset Password، Token API قدیمی → باید دیگر کار نکند (۴۰۱).

## اصل شفافیت (بدون تغییر)

هیچ بخشی از این سند یا اسناد همراه آن ادعا نمی‌کند تست‌ها واقعاً اجرا یا سبز شده‌اند. وضعیت رسمی همه‌جا: **`Generated but not runtime-verified`**. صحت نحوی (`php -l`) فایل‌های PHP تغییریافته در این Revision با مفسر واقعی PHP بررسی نشده (محیط این نشست فاقد PHP بود)؛ در عوض تعادل آکولاد/پرانتز هر فایل تغییریافته به‌صورت برنامه‌نویسی‌شده (نه Syntax کامل زبان) بررسی شد — این جایگزین `php -l` واقعی نیست و باید در اولین اجرای واقعی روی محیط دارای PHP تأیید شود.
