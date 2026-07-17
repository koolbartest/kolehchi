# نصب و اجرا روی محیط توسعه محلی

**هشدار وضعیت:** هیچ‌کدام از مراحل زیر در محیط تولید این کد اجرا نشده‌اند (نبود PHP/Composer/اینترنت — رجوع به `KNOWN_ISSUES.md`). این سند فقط دستورالعمل است، نه گزارش اجرای واقعی.

**یادآوری:** این تحویل فقط Application Layer است، نه یک پروژه Laravel مستقل و قابل نصب بدون مرحله اول («ساخت اسکلت Laravel 13 و ادغام کد این تحویل»). بدون آن مرحله، دستورهای زیر کار نمی‌کنند.

## پیش‌نیاز

- PHP 8.3+ (رجوع به `TECHNICAL_DECISIONS.md` — TD-001)
- Composer 2.x
- Node.js 20+ و npm
- MySQL/MariaDB (یا SQLite برای توسعه سریع/تست)

## مراحل

### ۱. ساخت اسکلت Laravel 13 و ادغام کد این تحویل

```bash
composer create-project laravel/laravel:^13.0 koolbarvancouver-app
cd koolbarvancouver-app
```

سپس محتوای این تحویل را در پوشه بالا کپی/جایگزین کنید (بازنویسی فایل‌های هم‌نام مثل `composer.json`، `bootstrap/app.php`، `bootstrap/providers.php`، `phpunit.xml`، `routes/web.php`، `routes/api.php`، `routes/console.php` مجاز و لازم است؛ این‌ها بخشی از تحویل هستند، نه نسخه پیش‌فرض Laravel).

### ۲. نصب Dependencyها

```bash
composer install
npm install
```

### ۳. تنظیم Environment

```bash
cp .env.example .env
php artisan key:generate
```

مقادیر `DB_*`، `MAIL_*`، `OWNER_EMAIL`، `OWNER_NAME` را در `.env` تکمیل کنید. **هرگز رمز عبور Owner را در `.env` ننویسید.**

**نکته (رفع اشکال Revision 3 مورد ۸):** `.env.example` مقدار `SESSION_SECURE_COOKIE=false` دارد چون این محیط توسعه معمولاً روی HTTP ساده (بدون HTTPS) اجرا می‌شود؛ اگر `true` باشد، مرورگر Cookie Session را ذخیره نمی‌کند و ورود همیشه شکست می‌خورد. این مقدار را در `.env` محلی خودتان تغییر ندهید مگر HTTPS محلی واقعی راه‌اندازی کرده باشید. در Production (cPanel) این مقدار حتماً باید `true` شود — رجوع به `INSTALL_CPANEL.md`.

### ۴. نصب Sanctum (دستور رسمی پکیج — نه Migration دستی)

```bash
php artisan install:api
```

**چرا این مرحله جدا و صریح است (رفع اشکال Revision 3 مورد ۱):** جدول `personal_access_tokens` که Laravel Sanctum برای نگهداری API Tokenها استفاده می‌کند، در این تحویل **به‌صورت دستی نوشته نشده و حدس زده نشده است**. این دستور رسمی پکیج (`laravel/sanctum`) است که:
- فایل Migration واقعی و رسمی `create_personal_access_tokens_table` را از خود پکیج در `database/migrations/` منتشر می‌کند (محتوای دقیق آن به نسخه واقعی `laravel/sanctum` نصب‌شده در سرور شما بستگی دارد، نه به چیزی در این تحویل).
- `HasApiTokens` را در صورت نیاز به `bootstrap/providers.php`/تنظیمات مرتبط اضافه می‌کند (بسته به نسخه دقیق Sanctum ممکن است مراحل جزئی متفاوت باشد؛ خروجی واقعی دستور را دنبال کنید).

**اگر این مرحله را رد کنید یا قبل از آن `migrate` بزنید، migration جدول `personal_access_tokens` وجود نخواهد داشت و صدور Token در Login/Register API با خطای «جدول یافت نشد» شکست می‌خورد.**

### ۵. دیتابیس

```bash
php artisan migrate
php artisan db:seed
```

پس از این مرحله، وجود جدول `personal_access_tokens` را بررسی کنید (طبق چک‌لیست `TEST_PLAN.md` بخش «Sanctum»):

```bash
php artisan tinker --execute="var_dump(Schema::hasTable('personal_access_tokens'));"
```

### ۶. ساخت Owner اولیه (امن، تعاملی)

```bash
php artisan koolbar:seed-owner
```

### ۷. Build فرانت‌اند

```bash
npm run dev    # توسعه
# یا
npm run build  # Production
```

### ۸. اجرای سرور توسعه

```bash
php artisan serve
```

### ۹. اجرای تست‌ها

```bash
php artisan test
```

خروجی واقعی این دستور باید در گزارش تحویل بعدی (پس از اجرای واقعی) درج شود؛ در این بسته چنین خروجی‌ای وجود ندارد (`TEST_PLAN.md`).

## بررسی سریع صحت نصب (Manual Smoke Check)

پس از بالا آمدن سرور:
1. صفحه `/` باز شود و دکمه‌های ورود/ثبت‌نام نمایش داده شوند.
2. `/register` یک کاربر بسازد و لینک تأیید ایمیل ارسال شود (با `MAIL_MAILER=log` در `.env` قابل مشاهده در `storage/logs/laravel.log`).
3. `php artisan koolbar:seed-owner` اجرا و با آن کاربر وارد `/admin` شوید.
4. کاربر عادی (نقش `user`) نتواند به `/admin` دسترسی پیدا کند (باید 403 بگیرد).
5. از پنل `/admin/users` تلاش برای تغییر Role یک کاربر → باید ابتدا به صفحه `/confirm-password` هدایت شوید (Re-authentication).
6. کاربر Staff را Suspend/Ban کنید و با همان کاربر وارد شوید → نباید به `/admin` دسترسی داشته باشد.
7. `/manifest.json` و `/sw.js` را در مرورگر باز کنید؛ در DevTools → Application بررسی کنید که Service Worker ثبت شده و آیکون‌های 192/512 بارگذاری می‌شوند.
8. تلاش برای تغییر یک Setting Key خارج از Whitelist (مثل `registration_fee_cad`) از طریق API → باید 404 برگرداند.
