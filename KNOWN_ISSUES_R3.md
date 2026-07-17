# KNOWN ISSUES — Phase 1 (Revision 3)

این سند جایگزین `KNOWN_ISSUES_R2.md` است و وضعیت را پس از رفع ۱۵ مورد Revision 3 به‌روزرسانی می‌کند. طبق دستور صریح کاربر، این تحویل فقط شامل ۵ فایل مشخص است (`koolbarvancouver-phase1-app-layer-r3.zip`, `REVIEW_FIXES_R3.md`, `PHASE1_R3_FILE_LIST.txt`, `TEST_PLAN.md`, `KNOWN_ISSUES_R3.md`)؛ نسخه‌های قبلی (`KNOWN_ISSUES.md`/`KNOWN_ISSUES_R2.md`) در تحویل‌های قبلی باقی می‌مانند اما مرجع فعلی همین فایل است.

## وضعیت کلی: همچنان `Generated but not runtime-verified`

هیچ‌کدام از موارد Revision 3 (کد یا تست) در این نشست اجرا نشده‌اند؛ محیط اجرا کماکان فاقد PHP، Composer و دسترسی آزاد اینترنت است. همه محدودیت‌های ریشه‌ای فهرست‌شده در `KNOWN_ISSUES.md` (نسخه اصلی) هنوز به قوت خود باقی‌اند — این سند فقط موارد **جدید یا تغییریافته** در Revision 3 را اضافه می‌کند، نه یک جایگزین کامل تحلیل ریشه‌ای قبلی.

## آنچه در Revision 3 واقعاً حل شد (نه فقط مستند شد)

خلاصه بسیار کوتاه (جزئیات کامل در `REVIEW_FIXES_R3.md`): تکمیل مستندسازی نصب Sanctum، Validation و Re-authentication واقعی Settings API، منع کامل Self-action (حتی برای Owner)، Middleware واقعی Maintenance Mode، جریان کامل Email Verification API (**بدون نیاز به Known Issue مسدودکننده — طبق تحلیل امنیتی مستند در کد، این مورد ایمن قابل‌حل بود**)، Gate::before برای Owner/Super Admin + محدودسازی Verification Admin + UI واقعی تغییر Role، Rate Limiting مستقل سطح Action، اصلاح SESSION_SECURE_COOKIE، فرمت یکنواخت خطای API، رفع تست متناقض Ban، Transaction کامل پروفایل/آواتار، فرمت Canonical شماره تلفن، مستندسازی محدودیت Audit Log + Audit شدن عملیات Owner، و بهبودهای Mobile-first.

## محدودیت‌های شناخته‌شده و عمدی جدید (Revision 3)

| مورد | توضیح | چرا مسدودکننده نیست |
|---|---|---|
| Audit Log — محدودیت سطح Query Builder | قید Append-only فقط Eloquent Events را می‌پوشاند؛ نوشتن مستقیم `DB::table('admin_audit_logs')` از آن عبور می‌کند (رجوع به docblock کامل `App\Models\AdminAuditLog` و `tests/Unit/AuditLogBypassTest.php`) | کد اپلیکیشن این پروژه هرگز از این مسیر برای نوشتن روی این جدول استفاده نمی‌کند؛ محافظت واقعی در برابر تهدید سطح بالاتر (دسترسی مستقیم DB) باید در لایه دیتابیس/زیرساخت (محدودیت Grant سطح کاربر DB یا Trigger) در زمان استقرار واقعی روی cPanel اضافه شود — این یک توصیه Hardening برای Production است، نه یک نقص کد Phase 1 |
| فرمت Canonical شماره تلفن (TD-009) | فقط ارقام + یک «+» ابتدایی؛ کد کشور پیش‌فرض حدس زده نمی‌شود، پس `6045550199` و `+16045550199` هنوز دو رشته متفاوت‌اند (رجوع به TD-009 در `TECHNICAL_DECISIONS.md`) | این یک تصمیم آگاهانه برای جلوگیری از یکی‌کردن اشتباه دو شماره واقعاً متفاوت است؛ افزودن یک کتابخانه Parsing کامل بین‌المللی (مثل libphonenumber) نیازمند یک ADR و Dependency جدید است و خارج از Scope این اصلاح مشخص |
| استثنای Maintenance Mode برای مسیر `/livewire/update` | `App\Http\Middleware\CheckMaintenanceMode` مسیر داخلی پیش‌فرض Livewire را صراحتاً مستثنا می‌کند تا فرم Login کار کند؛ اگر در نسخه واقعی نصب‌شده Livewire این مسیر (`config('livewire.path')`) تغییر کرده باشد، این استثنا باید به‌روزرسانی شود | مقدار پیش‌فرض شناخته‌شده پکیج است؛ تأیید نهایی نیازمند اجرای واقعی `php artisan route:list` بعد از نصب است (رجوع به `TEST_PLAN.md` بخش Routeها) |
| Scope دقیق `wire:target` روی دکمه‌های تکراری هر ردیف کاربر | در `resources/views/livewire/admin/partials/user-row-actions.blade.php`، دکمه «اعمال» فرم تغییر Role با `wire:target="assignRole"` (بدون قیدشدن به شناسه ردیف) غیرفعال می‌شود؛ یعنی حین ارسال یک درخواست assignRole، دکمه مشابه در ردیف‌های دیگر هم موقتاً غیرفعال می‌شود | یک ساده‌سازی پذیرفته‌شده برای Phase 1 است (نه یک باگ داده‌ای — هیچ داده اشتباهی ذخیره نمی‌شود، فقط UX دکمه‌های دیگر یک لحظه غیرفعال می‌شود)؛ رفع کامل نیازمند Scoping پیشرفته‌تر Livewire (مثل یک Property جداگانه per-row برای وضعیت Loading) است |
| Event Listener صریح `Registered → SendEmailVerificationNotification` | این Mapping اکنون صریحاً در `AppServiceProvider::boot()` ثبت شده چون در حین رفع مورد ۵ مشخص شد اسکلت خام Laravel 11+ دیگر آن را خودکار ثبت نمی‌کند (برخلاف نسخه‌های قدیمی‌تر) | یک اصلاح دفاعی است، نه یک مسدودکننده؛ تأیید نهایی رفتار دقیق در نسخه واقعی نصب‌شده Laravel 13 باید در اولین اجرای واقعی بررسی شود |
| باگ کشف‌شده و رفع‌شده حین کار روی مورد ۵: Trait واقعی `MustVerifyEmail` قبلاً روی مدل `User` استفاده نشده بود | فقط Contract (Interface) پیاده‌سازی شده بود، بدون Trait واقعی که متدهای `getEmailForVerification()`/`markEmailAsVerified()`/... را فراهم کند — این می‌توانست کل جریان Email Verification (وب و API) را با خطای Fatal متوقف کند | اکنون رفع شده (`app/Models/User.php`)؛ ذکر شده اینجا فقط برای شفافیت کامل درباره جدیت باگ کشف‌شده |

## موارد ریشه‌ای که هنوز Open هستند (بدون تغییر نسبت به نسخه‌های قبلی)

- TD-008 (مسیر/نسخه دقیق PHP CLI و Cron روی GoDaddy cPanel) — همچنان Open؛ روش بررسی در `INSTALL_CPANEL.md`.
- عدم اجرای واقعی `composer install`/`npm install`/Migration/Test — رجوع به جدول کامل در `KNOWN_ISSUES.md` (نسخه اصلی، همچنان معتبر).
- صحت نحوی دقیق (`php -l`) تمام فایل‌های PHP تغییریافته در Revision 3 تأیید نشده (بدون مفسر PHP در این محیط)؛ فقط تعادل آکولاد/پرانتز به‌صورت برنامه‌نویسی‌شده (نه Syntax کامل) در این نشست بررسی شد.
- Sanctum: جدول `personal_access_tokens` باید از خروجی واقعی `php artisan install:api` بیاید (رجوع به مورد ۱ Revision 3)؛ تا آن اجرای واقعی، صحت دقیق نام/ستون‌های آن تأیید نشده.

## اصل شفافیت (بدون تغییر)

هیچ بخشی از این پروژه یا اسناد همراه آن ادعا نمی‌کند که کد اجرا شده، تست شده، یا روی محیط واقعی Deploy شده است. عبارت وضعیت رسمی همه‌جا: **`Generated but not runtime-verified`**. Phase 1 با این تحویل (Revision 3) کامل‌تر و از نظر منطقی صحیح‌تر شده، اما همچنان تا اجرای واقعی روی محیطی با PHP 8.3 + Composer + Node.js + Database، **Done** محسوب نمی‌شود.
