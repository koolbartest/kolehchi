# استقرار روی GoDaddy cPanel

**وضعیت این سند: `Generated but not runtime-verified`.** هیچ مرحله زیر روی هاست واقعی اجرا نشده است.

این سند بخشی از یک Application Layer است، نه یک پروژه Laravel مستقل — پیش از استقرار باید طبق `INSTALL_LOCAL.md` روی اسکلت رسمی Laravel 13 ادغام شود.

## پیش‌نیاز تأییدشده تا این مرحله

- نسخه PHP بخش **Web** از طریق MultiPHP Manager روی **8.3** تأیید شده (رجوع به `TECHNICAL_DECISIONS.md` — TD-001).
- نسخه/مسیر PHP برای **CLI و Cron** هنوز تأیید نشده (TD-008 در `TECHNICAL_DECISIONS.md` — وضعیت Open). این سند فقط روش بررسی را می‌دهد؛ هیچ نسخه‌ای حدس زده نشده است.

## چرا PHP وب و PHP CLI/Cron می‌توانند متفاوت باشند (واقعیت مستندشده cPanel/EasyApache)

در هاست‌های مبتنی بر cPanel/EasyApache 4 (که اکثر پلن‌های GoDaddy از آن استفاده می‌کنند)، نسخه PHP انتخاب‌شده در MultiPHP Manager فقط PHP-FPM/CGI مربوط به درخواست‌های **Web** را تنظیم می‌کند. Cron Job و دستورات SSH/Terminal به‌صورت پیش‌فرض از باینری `php` موجود در `$PATH` سیستم استفاده می‌کنند که می‌تواند نسخه دیگری (اغلب قدیمی‌تر) باشد، مگر صراحتاً به باینری نسخه‌دار (`ea-php`) اشاره شود.

**Sources:**
- [Cron and CLI with cPanel and EasyApache 4](https://www.040support.nl/client/index.php/knowledgebase/321/Cron-and-CLI-with-cPanel-and-EasyApache-4.html)
- [How to Set Up or Force Cron Jobs to Use a PHP Version — InMotion Hosting](https://www.inmotionhosting.com/support/edu/cpanel/force-cron-jobs-php-version/)
- [How to force cron jobs to use chosen php version — Web Hosting Hub](https://www.webhostinghub.com/help/learn/website/how-tos/cron-php-version)

## روش بررسی (باید توسط شما روی هاست واقعی اجرا شود)

### گام ۱ — ورود به Terminal cPanel یا SSH

از داشبورد cPanel گزینه **Terminal** را باز کنید (یا با SSH متصل شوید در صورت فعال بودن دسترسی).

### گام ۲ — بررسی نسخه پیش‌فرض PHP در PATH

```bash
php -v
which php
```

اگر نسخه نمایش‌داده‌شده کمتر از 8.3 بود، این باینری پیش‌فرض برای Cron/CLI مناسب نیست.

### گام ۳ — پیدا کردن باینری‌های نسخه‌دار EasyApache (ea-php)

```bash
ls -la /opt/cpanel/ | grep ea-php
```

خروجی معمولاً پوشه‌هایی مثل `ea-php83` را نشان می‌دهد (در صورت وجود PHP 8.3 روی سرور). سپس نسخه دقیق آن باینری را بررسی کنید:

```bash
/opt/cpanel/ea-php83/root/usr/bin/php -v
```

اگر این مسیر وجود نداشت یا خطا داد، یعنی PHP 8.3 (که برای Web تأیید شده) لزوماً به‌عنوان باینری CLI جداگانه در دسترس نیست و باید با پشتیبانی GoDaddy یا از طریق ابزار "MultiPHP Manager" → بخش CLI/Default (در برخی پنل‌ها با نام "Set as Default" یا مشابه) هماهنگ شود.

### گام ۴ — تنظیم Cron Job با مسیر صریح

**هرگز صرفاً از `php artisan ...` در Cron استفاده نکنید.** به‌جای آن، از مسیر کامل باینری تأییدشده در گام ۳ استفاده کنید:

```
* * * * * /opt/cpanel/ea-php83/root/usr/bin/php /home/USERNAME/path-to-project/artisan schedule:run >> /dev/null 2>&1
```

(`USERNAME` و مسیر پروژه باید با مقادیر واقعی هاست جایگزین شوند.)

### گام ۵ — اجرای دستورات نصب (migrate/seed) با همان باینری

```bash
/opt/cpanel/ea-php83/root/usr/bin/php artisan install:api
/opt/cpanel/ea-php83/root/usr/bin/php artisan migrate --force
/opt/cpanel/ea-php83/root/usr/bin/php artisan db:seed --force
/opt/cpanel/ea-php83/root/usr/bin/php artisan koolbar:seed-owner
```

### گام ۶ — ثبت نتیجه

نسخه دقیق و مسیر باینری CLI/Cron تأییدشده باید در `TECHNICAL_DECISIONS.md` (TD-008) ثبت شود تا از Open به Decided تغییر کند.

## مراحل کلی استقرار (پس از حل TD-008)

1. آپلود سورس (بدون `vendor`, `node_modules`, `.env`)
2. `composer install --no-dev --optimize-autoloader` (با باینری PHP تأییدشده)
3. تنظیم Document Root روی `public/`
4. `cp .env.example .env` و تکمیل مقادیر واقعی مستقیم روی سرور

   **چک‌لیست امنیتی الزامی Production (قبل از باز کردن سایت به کاربر واقعی):**
   دو مقدار زیر در `.env.example` روی مقدار امنِ توسعه محلی هستند و
   **باید صریحاً روی هاست واقعی (HTTPS اجباری طبق همین سند) تغییر کنند** —
   کپی مستقیم `.env.example` بدون این دو تغییر یک نقص امنیتی واقعی است، نه
   صرفاً یک تنظیم اختیاری:

   - [ ] **`APP_DEBUG=false`**
     دلیل فنی: وقتی `true` باشد، پیام خام Exception (نه Stack Trace کامل،
     ولی همچنان جزئیات داخلی) در پاسخ خطای ۵۰۰ API افشا می‌شود (رجوع به
     `bootstrap/app.php`، Handler عمومی `\Throwable`). مقدار پیش‌فرض
     `.env.example` (`true`) فقط برای توسعه محلی است.
   - [ ] **`SESSION_SECURE_COOKIE=true`** (رفع اشکال Revision 3 مورد ۸)
     دلیل فنی: وقتی `true` است، مرورگر Cookie Session را فقط روی اتصال HTTPS
     می‌فرستد (محافظت در برابر Session Hijacking روی شبکه ناامن). مقدار
     پیش‌فرض `.env.example` (`false`) فقط برای توسعه محلی بدون HTTPS است.

   ```
   APP_DEBUG=false
   SESSION_SECURE_COOKIE=true
   ```

   **خلاصه قانون برای هر دو مقدار: Local = مقدار پیش‌فرض `.env.example`، Production = مقدار مقابل آن — هرگز برعکس.**
5. `php artisan key:generate`
6. **`php artisan install:api`** — دستور رسمی نصب Laravel Sanctum. جدول
   `personal_access_tokens` **از خروجی واقعی همین دستور** (نه از یک
   Migration دستی/حدسی در این تحویل) ساخته می‌شود؛ رجوع به توضیح کامل
   در `INSTALL_LOCAL.md` بخش ۴ و چک‌لیست تأیید در `TEST_PLAN.md` بخش
   «Sanctum». **این مرحله باید حتماً قبل از مرحله بعد (`migrate`) اجرا شود.**
7. `php artisan migrate --force`
8. `php artisan db:seed --force`
9. `php artisan koolbar:seed-owner`
10. `php artisan storage:link`
11. `php artisan config:cache && php artisan route:cache && php artisan view:cache`
12. `npm install && npm run build` (یا Build محلی و آپلود پوشه `public/build`)
13. بررسی HTTPS و Cron (طبق گام ۴ بالا)
14. تأیید وجود جدول `personal_access_tokens` (طبق باینری PHP تأییدشده در گام ۳):
    ```bash
    /opt/cpanel/ea-php83/root/usr/bin/php artisan tinker --execute="var_dump(Schema::hasTable('personal_access_tokens'));"
    ```

## Queue

Database Queue Driver (بدون Redis). روی cPanel اشتراکی، Cron همان باینری تأییدشده را برای `queue:work --stop-when-empty` هر دقیقه اجرا کند؛ صفحات اصلی سایت نباید به اجرای صف وابسته باشند.
