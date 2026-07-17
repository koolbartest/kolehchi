# KNOWN ISSUES — Phase 1 (Revision 4)

این سند جایگزین `KNOWN_ISSUES_R3.md` است و **فقط موارد واقعاً باز** را بعد از رفع ۱۶ مورد Revision 4 فهرست می‌کند — طبق دستور صریح شما. طبق همان دستور، این تحویل فقط شامل ۵ فایل مشخص است (`koolbarvancouver-phase1-app-layer-r4.zip`, `REVIEW_FIXES_R4.md`, `PHASE1_R4_FILE_LIST.txt`, `TEST_PLAN_R4.md`, `KNOWN_ISSUES_R4.md`)؛ نسخه‌های قبلی (`KNOWN_ISSUES.md`, `KNOWN_ISSUES_R2.md`... در صورت وجود، `KNOWN_ISSUES_R3.md`) در تحویل‌های قبلی باقی می‌مانند اما مرجع فعلی همین فایل است.

## وضعیت کلی: همچنان `Generated but not runtime-verified`

هیچ‌کدام از موارد Revision 4 (کد یا تست) در این نشست اجرا نشده‌اند؛ محیط اجرا کماکان فاقد PHP، Composer و دسترسی آزاد اینترنت است.

## موارد Revision 3 که در این Revision واقعاً حل شدند (نه فقط carry‌forward)

برای شفافیت کامل، این‌ها دیگر «Known Issue» نیستند و در این سند تکرار نشده‌اند — رجوع به `REVIEW_FIXES_R4.md` برای جزئیات:

- استثنای عمومی Maintenance Mode برای `/livewire/update` (مورد ۳؛ راه‌حل دولایه با `BlocksDuringMaintenance`).
- Event Listener صریح دستی `Registered → SendEmailVerificationNotification` که در Revision 3 با یک فرض نادرست اضافه شده بود (مورد ۲؛ حذف شد، تصحیح مستند در کد).

## محدودیت‌های شناخته‌شده و عمدی **جدید** (Revision 4)

| مورد | توضیح | چرا مسدودکننده نیست |
|---|---|---|
| `BlocksDuringMaintenance` نیازمند اعمال دستی روی هر Component جدید | تریت جدید Maintenance Mode (مورد ۳) باید به‌صورت صریح به هر Livewire Component تازه اضافه شود؛ خودکار/Reflection-based اعمال نمی‌شود (تصمیم آگاهانه طراحی، رجوع به docblock `App\Http\Middleware\CheckMaintenanceMode`) | یک Trade-off عمدی به نفع سادگی/قابل‌پیش‌بینی‌بودن است؛ باید در Code Review هر PR که یک Component تمام‌صفحه جدید اضافه می‌کند بررسی شود (یک نکته Checklist، نه یک باگ) |
| وابستگی «Session های دیگر باطل شوند» (مورد ۱۰) به `SESSION_DRIVER=database` | `User::revokeAllTokensAndOtherSessions()` مستقیماً ردیف‌های جدول `sessions` را حذف می‌کند؛ اگر در آینده `SESSION_DRIVER` به `file`/`redis`/`cookie` (بدون امکان Query بر اساس `user_id`) تغییر کند، بخش Session (نه Sanctum Token، که مستقل است) دیگر واقعاً اثر ندارد — بدون خطا، فقط سکوت (۰ ردیف حذف می‌شود) | طبق `.env.example` فعلی (`SESSION_DRIVER=database`) و Migration پایه (`0001_01_01_000000_create_users_table.php`، شامل جدول `sessions` با ستون `user_id`) این وابستگی از قبل برقرار است؛ مستند شده در docblock همان متد تا در صورت تغییر آینده Config، این اثر جانبی فراموش نشود |
| `warn-users` Permission بدون Gate واقعی | مورد ۶ این Permission را Seed می‌کند (برای هم‌راستایی با ماتریس نقش‌ها) اما هیچ ویژگی «Warning» واقعی در Phase 1 ساخته نشده؛ این Permission فعلاً بدون اثر عملی است | خارج از Scope عمدی Phase 1 (طبق `ROLE_PERMISSION_MATRIX.md`، Warning بخشی از ماژول Moderation فاز بعد است)؛ Permission از هم‌اکنون Seed شده تا فاز بعد بدون Migration جدید از آن استفاده کند |
| Self-healing `isActive()` بدون Row Lock در برابر Race Condition نادر | `User::healExpiredSuspensionIfNeeded()` یک `forceFill()->save()` ساده است، بدون `lockForUpdate()`؛ در تئوری، دو درخواست هم‌زمان (خیلی نادر) روی همان کاربر منقضی‌شده می‌توانند هر دو یک ردیف Audit Log تکراری (`user.suspension_auto_expired`) بسازند | وضعیت نهایی `status`/`suspended_until` در هر دو حالت به یک مقدار صحیح همگرا می‌شود (بدون Data Corruption)؛ تنها اثر جانبی احتمالی یک ردیف Audit Log تکراری بی‌ضرر است — ریسک آن‌قدر کم و اثر آن‌قدر کم‌اهمیت است که اضافه‌کردن Row Locking (با هزینه Deadlock احتمالی در بار بالا) توجیه ندارد در Phase 1 |
| فرمول انقضای Reset Password Token (`config('auth.passwords.users.expire')`) بدون `config/auth.php` سفارشی | متن ایمیل فارسی Reset Password (مورد ۱۲) شامل تعداد دقیقه انقضا از این Config است؛ چون این پروژه `config/auth.php` سفارشی ندارد (تصمیم آگاهانه Application Layer، رجوع به Revision 4 بخش Sanctum)، این مقدار از پیش‌فرض فریم‌ورک Laravel (۶۰ دقیقه) می‌آید | رفتار صحیح و مورد‌انتظار طبق همان تصمیم «بدون Migration/Config حدسی»؛ اگر در آینده این مقدار سفارشی شود، متن ایمیل به‌طور خودکار مقدار جدید را نشان می‌دهد (کد Hard-code نشده) |

## موارد باقی‌مانده از Revision 3 که هنوز Open هستند (بدون تغییر)

| مورد | توضیح | چرا مسدودکننده نیست |
|---|---|---|
| Audit Log — محدودیت سطح Query Builder | قید Append-only فقط Eloquent Events را می‌پوشاند؛ نوشتن مستقیم `DB::table('admin_audit_logs')` از آن عبور می‌کند | کد اپلیکیشن هرگز از این مسیر استفاده نمی‌کند؛ محافظت واقعی در برابر دسترسی مستقیم DB باید در لایه دیتابیس/زیرساخت زمان استقرار واقعی اضافه شود — توصیه Hardening، نه نقص کد |
| فرمت Canonical شماره تلفن (TD-009) | فقط ارقام + یک «+» ابتدایی؛ کد کشور پیش‌فرض حدس زده نمی‌شود | تصمیم آگاهانه برای جلوگیری از یکی‌کردن اشتباه دو شماره متفاوت؛ افزودن Parsing بین‌المللی کامل نیازمند ADR و Dependency جدید است |
| Scope دقیق `wire:target` روی دکمه‌های تکراری هر ردیف کاربر | دکمه «اعمال» تغییر Role با `wire:target="assignRole"` بدون قیدشدن به شناسه ردیف، حین ارسال یک درخواست دکمه مشابه ردیف‌های دیگر را هم موقتاً غیرفعال می‌کند | ساده‌سازی پذیرفته‌شده UX (نه باگ داده‌ای)؛ رفع کامل نیازمند Scoping پیشرفته‌تر Livewire است |
| `personal_access_tokens` از خروجی واقعی `install:api`، نه Migration دستی | صحت دقیق نام/ستون‌های این جدول تا اجرای واقعی `php artisan install:api` تأیید نشده | تصمیم آگاهانه برای جلوگیری از نگارش یک Migration حدسی که ممکن است با نسخه واقعی Sanctum ^4.3 ناسازگار باشد |

## موارد ریشه‌ای که هنوز Open هستند (بدون تغییر نسبت به نسخه‌های قبلی)

- TD-008 (مسیر/نسخه دقیق PHP CLI و Cron روی GoDaddy cPanel) — همچنان Open؛ روش بررسی در `INSTALL_CPANEL.md`.
- عدم اجرای واقعی `composer install`/`npm install`/Migration/Test — رجوع به `TEST_PLAN_R4.md`.
- صحت نحوی دقیق (`php -l`) تمام فایل‌های PHP این Revision با مفسر واقعی PHP تأیید نشده؛ فقط تعادل آکولاد/پرانتز به‌صورت برنامه‌نویسی‌شده در این نشست بررسی شد (رجوع به بخش پایانی `TEST_PLAN_R4.md`).

## اصل شفافیت (بدون تغییر)

هیچ بخشی از این پروژه یا اسناد همراه آن ادعا نمی‌کند که کد اجرا شده، تست شده، یا روی محیط واقعی Deploy شده است. عبارت وضعیت رسمی همه‌جا: **`Generated but not runtime-verified`**. Phase 1 با این تحویل (Revision 4) کامل‌تر و از نظر امنیتی/منطقی صحیح‌تر شده، اما همچنان تا اجرای واقعی روی محیطی با PHP 8.3 + Composer + Node.js + Database، **Done** محسوب نمی‌شود.
