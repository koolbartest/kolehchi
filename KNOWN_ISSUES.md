# KNOWN ISSUES — Phase 1 (Revision 2)

## محدودیت اصلی: بدون محیط اجرای واقعی

محیطی که این کد در آن تولید شد فاقد PHP، Composer، و دسترسی آزاد به اینترنت (npm/Packagist/GitHub) بود. در نتیجه موارد زیر **قابل بررسی در این نشست نبودند** و باید توسط کاربر روی محیط واقعی انجام شوند:

| مورد | چرا بررسی نشد | باید چه کاری انجام شود |
|---|---|---|
| نصب واقعی `composer.json` (حل Dependency، تشخیص تعارض نسخه) | نبود Composer/اینترنت | `composer install` و بررسی خروجی خطا در صورت وجود |
| نصب واقعی `package.json` (Tailwind v4، Vite) | نبود دسترسی npm registry | `npm install && npm run build` |
| صحت نحوی (Syntax) دقیق تمام فایل‌های PHP | نبود مفسر PHP برای Lint | `php -l` روی هر فایل یا `vendor/bin/pint --test` |
| اجرای واقعی Migration روی MySQL/MariaDB | نبود Database و PHP | `php artisan migrate` و بررسی خطای احتمالی (مثل طول کلید Unique در MySQL برای ستون‌های بلند) |
| اجرای واقعی ۳۴ تست نوشته‌شده | نبود PHPUnit/PHP | `php artisan test` — رجوع به `TEST_PLAN.md` |
| سازگاری دقیق نسخه‌های Composer (Livewire ^4.2, Sanctum ^4.3, spatie/laravel-permission ^8.0) با یکدیگر | تحقیق فقط از طریق جست‌وجوی وب انجام شد، نه `composer why`/`composer why-not` واقعی | `composer install` و بررسی هر Conflict گزارش‌شده |
| رفتار واقعی Livewire v4 API (ممکن است تفاوت‌های جزئی نحوی نسبت به v3 داشته باشد که این کد بر پایه آن نوشته شده) | نبود امکان اجرای نمونه واقعی v4 برای مقایسه | مطالعه Upgrade Guide رسمی Livewire v4 قبل از اولین اجرا و اصلاح موارد ناسازگار در صورت وجود |
| صحت نهایی Tailwind v4 CSS Build (نحو `@source`/`@theme`) | نبود Vite/npm برای Build واقعی | `npm run build` و بررسی خروجی CSS |
| مسیر و نسخه دقیق PHP CLI/Cron روی هاست GoDaddy cPanel (TD-008) | نیازمند دسترسی SSH/Terminal به هاست واقعی که در این نشست وجود نداشت | روش دقیق در `INSTALL_CPANEL.md` — باید توسط کاربر اجرا شود |
| رفتار واقعی Rate Limiter (`RateLimiter::hit/tooManyAttempts`) تحت بار واقعی | نیازمند اجرای واقعی HTTP requests متعدد | تست دستی یا Load Test پس از Deploy |
| صحت Query جدول `model_has_permissions`/`model_has_roles` دستی‌نویس‌شده در مقابل Migration رسمی پکیج | migration دستی معادل مستندات عمومی پکیج نوشته شده، نه کپی مستقیم از فایل واقعی composer نصب‌شده | مقایسه با migration واقعی داخل `vendor/spatie/laravel-permission/database/migrations/` پس از `composer install` و در صورت تفاوت، migration رسمی پکیج جایگزین شود |

## سایر محدودیت‌های شناخته‌شده (مستقل از نبود محیط اجرا)

- آیکون‌های PWA (`public/icons/*.png`) هنوز Placeholder واقعی (فایل تصویری) ندارند؛ فقط یک یادداشت متنی جایگزین است.
- `EnsureAccountActive` middleware فقط روی مسیرهای Phase 1 اعمال شده؛ در Phase 2 باید روی Routeهای Listings هم اضافه شود.
- محدودیت مشاهده Audit Log برای نقش `admin` (فقط رکوردهای خودش) یک تصمیم محافظه‌کارانه Phase 1 است؛ دقیق‌سازی آن (مثلاً مشاهده رکوردهای مربوط به کاربران غیر-Staff بدون توجه به actor) به Phase بعد موکول شده.
- هیچ Rate Limit اختصاصی روی Endpoint تغییر Role/Suspend/Ban در پنل Admin تعریف نشده (این Endpointها فقط برای Staff قابل‌دسترس‌اند، اما یک لایه Rate Limit اضافه برای دفاع در عمق در Phase بعد توصیه می‌شود).
- Policy `assignRole` در `UserPolicy` سه پارامتری است و با امضای استاندارد Laravel Gate (`authorize($ability, $arguments)`) هماهنگ اما به‌صورت دستی (نه از طریق `Gate::authorize` خودکار) در `UserManagement::assignRole()` فراخوانی می‌شود؛ این طراحی عمدی است اما در Code Review باید تأیید شود.

## اصل شفافیت

هیچ بخشی از این پروژه یا اسناد همراه آن ادعا نمی‌کند که کد اجرا شده، تست شده، یا روی محیط واقعی Deploy شده است. عبارت وضعیت رسمی همه‌جا: **`Generated but not runtime-verified`**.


## موارد جدید Revision 2 (اضافه به فهرست بالا، همان علت ریشه‌ای)

| مورد | چرا بررسی نشد | باید چه کاری انجام شود |
|---|---|---|
| Password Confirmation Flow (`password.confirm`) | نیازمند مرورگر واقعی + Session واقعی | تست دستی طبق `INSTALL_LOCAL.md` گام ۵ Smoke Check |
| تضمین تک‌بودن Owner هنگام `--force` در `SeedOwnerCommand` | نیازمند Database واقعی | اجرای `tests/Feature/Console/SeedOwnerCommandTest.php` |
| اعتبار رندر واقعی آیکون‌های PWA در مرورگر/موبایل | فقط PNG Signature برنامه‌نویسی‌شده بررسی شد، نه رندر بصری | باز کردن `/manifest.json` در Chrome DevTools → Application |
| Redaction بازگشتی `AuditLogService` با داده واقعی چندسطحی از یک Request HTTP واقعی | فقط با داده Test در حافظه بررسی شد | اجرای `AuditLogTest::test_redaction_is_recursive_for_nested_sensitive_keys` |
| سازگاری دقیق Livewire v4 API با کدی که برای نحو v3-مانند نوشته شده (مثل `$this->redirect(..., navigate: true)`) | عدم امکان اجرای Livewire v4 واقعی | مطالعه Upgrade Guide رسمی + اجرای `composer install` |
| صحت `php artisan route:cache` بدون خطای تداخل نام (رفع‌شده در کد، تأییدنشده در اجرا) | نبود PHP CLI | اجرای `php artisan route:cache` طبق `TEST_PLAN.md` گام ۷ |
