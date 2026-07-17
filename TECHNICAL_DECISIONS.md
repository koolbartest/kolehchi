# TECHNICAL DECISIONS — Koolbar Vancouver Platform (ADR Log)

این سند مستقل از `PROJECT_SOURCE_OF_TRUTH.md` است. `PROJECT_SOURCE_OF_TRUTH.md` فقط بازتاب محتوای بسته مرجع (`KoolbarVancouver_Claude_Complete_Project_v1_FA.md`) است و تصمیم‌های فنی پیاده‌سازی که این تیم مهندسی اتخاذ می‌کند اینجا و جداگانه ثبت می‌شود.

هر تصمیم وضعیت `Decided` یا `Open` دارد. هیچ تصمیم `Open` نباید مبنای شروع کدنویسی قرار گیرد.

---

## TD-001 — نسخه Laravel و PHP

**وضعیت: Decided (16 ژوئیه 2026)**

### تصمیم قطعی
- **PHP: 8.3** — تأیید شده توسط کاربر که روی هاست GoDaddy cPanel در دسترس است (فقط برای Web؛ نسخه CLI/Cron جداگانه باید طبق `INSTALL_CPANEL.md` بررسی شود — رجوع به TD-008)
- **Framework: Laravel 13.x**

### زمینه
سند منبع فقط «PHP نسخه سازگار با نسخه Laravel انتخاب‌شده» را خواسته و انتخاب دقیق را به عهده تیم گذاشته. نسخه PHP روی هاست GoDaddy cPanel (بخش Web) توسط کاربر بررسی و PHP 8.3 تأیید شد.

### وضعیت واقعی نسخه‌های Laravel (بررسی‌شده در وب، تیر ۱۴۰۵ / جولای ۲۰۲۶)

| نسخه | تاریخ انتشار | حداقل PHP | پایان Bug Fix | پایان Security Fix |
|---|---|---|---|---|
| Laravel 12 | 24 Feb 2025 | PHP 8.2 (سازگار با 8.2 / 8.3 / 8.4) | 13 Aug 2026 | 24 Feb 2027 |
| Laravel 13 | 17 Mar 2026 | PHP 8.3 | حدود Q3 2027 | حدود Q1 2028 |

نکته مهم زمانی: تا تاریخ امروز (۱۶ جولای ۲۰۲۶)، دوره Bug Fix رسمی Laravel 12 کمتر از یک ماه دیگر (13 اوت 2026) به پایان می‌رسد و پروژه فقط وارد دوره Security-only Fix می‌شود. این نکته مستقیماً روی تصمیم اثر دارد.

### گزینه‌های تصمیم (شرطی، بر اساس نسخه واقعی PHP هاست)

**اگر PHP 8.3 یا بالاتر در دسترس باشد → پیشنهاد: Laravel 13**
- تازه‌ترین نسخه با طولانی‌ترین بازه پشتیبانی باقی‌مانده (Bug Fix تا Q3 2027، Security تا Q1 2028)
- بدون نیاز به Upgrade نزدیک بعد از شروع پروژه

**اگر فقط PHP 8.2 در دسترس باشد → پیشنهاد: Laravel 12 (با برنامه Upgrade مشخص)**
- تنها گزینه‌ای که با PHP 8.2 کار می‌کند
- هشدار: Bug Fix آن ظرف حدود یک ماه (13 اوت 2026) تمام می‌شود؛ از آن پس فقط Security Fix تا 24 فوریه 2027 دریافت می‌کند
- برنامه Upgrade پیشنهادی: به‌محض ارتقای PHP هاست به 8.3 (که در GoDaddy معمولاً با تغییر تنظیمات MultiPHP Manager ممکن است، اما باید تأیید شود)، پروژه در پایان یکی از فازهای اولیه (ترجیحاً بعد از Phase 2 یا Phase 3) به Laravel 13 Upgrade شود. این کار باید به‌عنوان یک Task مشخص در Backlog درج و پیگیری شود.

### پشتیبانی نسخه انتخاب‌شده
Laravel 13 (منتشرشده 17 مارس 2026) حداقل PHP 8.3 نیاز دارد؛ Bug Fix تا حدود Q3 2027 و Security Fix تا حدود Q1 2028 ادامه دارد. بلندترین بازه پشتیبانی در میان نسخه‌های فعلی Laravel است — بدون نیاز به Upgrade نزدیک بعد از شروع پروژه.

**Sources:**
- [Release Notes | Laravel 13.x](https://laravel.com/docs/13.x/releases)
- [Release Notes | Laravel 12.x](https://laravel.com/docs/12.x/releases)
- [Laravel | endoflife.date](https://endoflife.date/laravel)
- [What PHP version is required for Laravel 12](https://nabilhassen.com/laravel-12-php-version)

---

## TD-002 — نوع Primary Key

**وضعیت: Decided**

`bigint` auto-increment برای همه جداول (به‌جز کلیدهای Unique/Idempotency که از نوع string هستند، مثل `idempotency_key` در `telegram_publications`).

**دلیل:** سند منبع صراحتاً می‌گوید «id UUID یا bigint؛ انتخاب باید در کل پروژه یکسان باشد» و از تیم مهندسی خواسته یک انتخاب یکسان اتخاذ شود. `bigint` سازگاری کامل با Eloquent پیش‌فرض، Index/Join ساده‌تر و سربار کمتر روی MySQL/MariaDB مشترک cPanel دارد. این یک جزئیات پیاده‌سازی داخلی است، نه قابلیت محصول، و ریسکی برای تغییر ندارد.

**Consequences:** همه Migration و Factory از `$table->id()` و `foreignId()->constrained()` استفاده می‌کنند.

---

## TD-003 — UI تعاملی

**وضعیت: Decided**

Laravel Livewire + Blade + Tailwind CSS.

**دلیل:** سند منبع می‌گوید «Blade + Livewire یا معادل ساده و پایدار». Livewire روی معماری Monolith cPanel بدون نیاز به Build جدای Node در Runtime کار می‌کند و برای PWA/RTL ساده‌تر است.

---

## TD-004 — پکیج Role/Permission

**وضعیت: Decided**

`spatie/laravel-permission`.

**دلیل:** ساختار جدولی دقیقی که سند منبع در بخش «roles / permissions» خواسته (`roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`) دقیقاً معادل خروجی استاندارد این پکیج است.

---

## TD-005 — API Authentication

**وضعیت: Decided**

Laravel Sanctum.

**دلیل:** سند منبع می‌گوید «Token API با Sanctum یا معادل استاندارد»؛ Sanctum انتخاب پیش‌فرض اکوسیستم Laravel برای این سناریو است.

---

## TD-006 — Queue Driver

**وضعیت: Decided**

Database Queue Driver (بدون Redis).

**دلیل:** الزام صریح سند منبع: «Database Queue + Cron، بدون وابستگی اجباری به Redis».

---

## TD-007 — نسخه دقیق پکیج‌ها (سازگاری با Laravel 13)

**وضعیت: Decided (بررسی‌شده در وب، 16 ژوئیه 2026)**

| پکیج | نسخه پیشنهادی | یادداشت سازگاری |
|---|---|---|
| `livewire/livewire` | `^4.2` | نسخه‌های Livewire 3.x به‌صراحت Laravel 13 را پشتیبانی نمی‌کنند؛ پشتیبانی رسمی از Laravel 13 در Livewire v4.2.0 اضافه شده است. باید حتماً از سری 4.x (حداقل 4.2) استفاده شود، نه 3.x که در تصمیم اولیه (TD-003) ذکر شده بود |
| `laravel/sanctum` | `^4.3` | نسخه 4.3.1 به بعد با Laravel 13 سازگار است؛ خود Laravel 13 هم از Sanctum به‌عنوان راه‌حل پیش‌فرض API Auth استفاده می‌کند |
| `spatie/laravel-permission` | `^8.0` | آخرین نسخه پایدار (8.1.0) پشتیبانی از Laravel 12 به بعد از جمله Laravel 13 را اعلام کرده است |
| `tailwindcss` (npm, نه Composer) | `^4.0` + `@tailwindcss/vite ^4.0` | Tailwind v4 از طریق پلاگین رسمی `@tailwindcss/vite` با Vite ادغام می‌شود؛ نیازی به `tailwind.config.js` سنتی نیست، پیکربندی از طریق `@source`/`@theme` در فایل CSS انجام می‌شود |

**اصلاح نسبت به TD-003 قبلی:** تصمیم اولیه «Livewire + Blade + Tailwind» بدون شماره نسخه ثبت شده بود. اکنون نسخه دقیق Livewire ^4.2 (نه 3.x) به‌عنوان بخشی از این تصمیم قطعی می‌شود تا با Laravel 13 سازگار باشد.

**Sources:**
- [Livewire v4.2.0 Released with Security Hardening and Laravel 13 Support](https://laravel-news.com/livewire-v4-2-0)
- [livewire/livewire - Packagist](https://packagist.org/packages/livewire/livewire)
- [Laravel Sanctum | Laravel 13.x](https://laravel.com/docs/13.x/sanctum)
- [laravel/sanctum - Packagist](https://packagist.org/packages/laravel/sanctum)
- [spatie/laravel-permission - Packagist](https://packagist.org/packages/spatie/laravel-permission)
- [GitHub - spatie/laravel-permission](https://github.com/spatie/laravel-permission)
- [Install Tailwind CSS with Laravel](https://tailwindcss.com/docs/guides/laravel)

**محدودیت این بررسی:** این تحقیق از طریق جست‌وجوی وب انجام شده، نه با اجرای واقعی `composer require` در محیط پروژه (که به دلیل نبود PHP/Composer/اینترنت آزاد در محیط اجرای این نشست ممکن نیست — رجوع به `KNOWN_ISSUES.md`). نسخه‌های دقیق باید در اولین اجرای واقعی `composer install` توسط کاربر تأیید یا با `composer why-not` اصلاح شوند.

---

## TD-008 — مسیر و نسخه PHP برای CLI / Cron روی cPanel

**وضعیت: Open — نیازمند بررسی توسط کاربر روی هاست واقعی**

نسخه PHP تأییدشده (8.3) فقط برای بخش Web (از طریق MultiPHP Manager) تأیید شده است. نسخه و مسیر باینری PHP که Cron Job و دستورات CLI (`php artisan ...`) روی هاست GoDaddy cPanel استفاده می‌کنند، ممکن است متفاوت باشد (بسیاری از هاست‌های cPanel یک باینری PHP پیش‌فرض جداگانه برای SSH/Cron دارند که با نسخه انتخاب‌شده برای Web یکی نیست، مگر صریحاً تنظیم شود).

**این مقدار حدس زده نشده است.** روش دقیق بررسی آن در `INSTALL_CPANEL.md` (بخش «تأیید PHP CLI/Cron») مستند شده و باید توسط کاربر روی هاست واقعی اجرا شود. تا آن زمان این مورد Open می‌ماند.

---

## TD-009 — فرمت Canonical شماره تلفن

**وضعیت: Decided (Revision 3، رفع اشکال گزارش‌شده در بازبینی مستقل)**

### تصمیم قطعی

فرمت Canonical ذخیره/مقایسه شماره تلفن (`App\Support\PhoneNormalizer`) همیشه یک «+» ابتدایی به همراه فقط ارقام است (سبک E.164 ساده‌شده)، مثال: `+16045550199`. اگر ورودی کاربر «+» نداشته باشد، به‌صورت خودکار اضافه می‌شود. ارقام فارسی (۰-۹) و عربی-هندی (٠-٩) قبل از این مرحله به معادل لاتین تبدیل می‌شوند.

### زمینه / اشکال قبلی

پیاده‌سازی قبلی فقط «+» موجود در ورودی را (در صورت وجود) حفظ می‌کرد. یعنی دو ورودی با ارقام کاملاً یکسان — یکی با «+» ابتدایی و یکی بدون آن (مثل `+16045550199` و `16045550199`) — به دو رشته Normalize متفاوت و در نتیجه دو مقدار `phone_hash` متفاوت تبدیل می‌شدند. چون Unique Check کاملاً بر پایه `phone_hash` است (نه مقدار خام)، این یعنی این دو ورودی می‌توانستند دو حساب کاملاً جدا با همان شماره واقعی بسازند — نقض مستقیم الزام «شماره تلفن باید Unique باشد».

### محدودیت شناخته‌شده و عمدی

این یک Parser کامل بین‌المللی شماره تلفن نیست (مثل کتابخانه `giggsey/libphonenumber-for-php`). یعنی `6045550199` (بدون کد کشور) و `+16045550199` (با کد کشور ۱) هنوز دو رشته متفاوت محسوب می‌شوند — چون از نظر رشته‌ای واقعاً متفاوتند و بدون دانستن کد کشور پیش‌فرض کاربر نمی‌توان با اطمینان کامل آن‌ها را یکی فرض کرد (ریسک False Positive: یکی‌کردن اشتباه دو شماره واقعاً متفاوت از دو کشور مختلف). افزودن یک کتابخانه Parsing کامل (که یک تصمیم معماری جدید و یک Composer Dependency جدید است) خارج از Scope این اصلاح مشخص است.

### پیامد عملی

- `PhoneNormalizer::normalize()` همیشه رشته‌ای با «+» ابتدایی برمی‌گرداند (یا رشته خالی اگر ورودی هیچ رقمی نداشته باشد).
- `PhoneNormalizer::isValidFormat()` اکنون «+» ابتدایی را الزامی می‌داند.
- تست‌های `tests/Unit/PhoneNormalizerTest.php` و `tests/Feature/Profile/PhoneDuplicateTest.php` این رفتار (از جمله سناریوی دقیق گزارش‌شده در بازبینی) را می‌سنجند.

---

## خلاصه وضعیت تصمیم‌ها

| شناسه | موضوع | وضعیت |
|---|---|---|
| TD-001 | نسخه Laravel / PHP (Web) | **Decided** — PHP 8.3 / Laravel 13 |
| TD-002 | نوع Primary Key | Decided |
| TD-003 | UI تعاملی | Decided (به‌روزشده در TD-007: Livewire ^4.2) |
| TD-004 | Role/Permission | Decided (به‌روزشده در TD-007: نسخه ^8.0) |
| TD-005 | API Auth | Decided (به‌روزشده در TD-007: نسخه ^4.3) |
| TD-006 | Queue Driver | Decided |
| TD-007 | نسخه دقیق پکیج‌ها | Decided (بر پایه جست‌وجوی وب؛ نیازمند تأیید نهایی با اجرای واقعی) |
| TD-008 | مسیر/نسخه PHP CLI و Cron | **Open** — رجوع به `INSTALL_CPANEL.md` |
| TD-009 | فرمت Canonical شماره تلفن | Decided (Revision 3) |

Phase 1 با وضعیت **Generated but not runtime-verified** پیش می‌رود: کد بر اساس تصمیم‌های Decided بالا نوشته می‌شود، اما تا اجرای واقعی روی محیطی با PHP 8.3، Composer، Node.js و Database (توسط کاربر)، Done محسوب نمی‌شود. TD-008 مانع شروع کدنویسی نیست چون فقط به مرحله Deploy روی cPanel مربوط است، نه به توسعه کد.
