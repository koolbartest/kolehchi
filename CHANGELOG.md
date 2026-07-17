# CHANGELOG

## [Phase 1 — Revision 4 / phase1-r4] — 2026-07-17 — Generated but not runtime-verified

نتیجه بازبینی مستقل کاربر روی Revision 3؛ ۱۶ ایراد گزارش‌شده رفع شد. جزئیات کامل در `REVIEW_FIXES_R4.md`. تعداد تست از ۱۴۱ (Revision 3) به ۲۲۷ افزایش یافت (عدد تولیدشده به‌صورت خودکار، رجوع به `TEST_PLAN_R4.md`).

### رفع اشکال امنیتی/صحت

- فایل‌های ترجمه به مسیر استاندارد Laravel 13 (`lang/fa`, `lang/en`) منتقل شدند؛ فایل‌های `validation.php` فارسی/انگلیسی کامل اضافه شدند
- ثبت دستی اشتباه `Registered → SendEmailVerificationNotification` حذف شد (Laravel این را خودکار برای `MustVerifyEmail` ثبت می‌کند)
- Bypass عمومی Maintenance Mode روی `/livewire/update` رفع شد؛ راه‌حل دولایه با تریت `BlocksDuringMaintenance` روی همه Component های حساس
- API Profile/Avatar اکنون داخل Transaction اتمی با Rollback واقعی و جلوگیری از Orphan File
- Status Transition نادرست Ban/Suspend/Reactivate رفع شد (Suspend روی Banned ممنوع، Reactivate روی Banned نیازمند اختیار Ban، Ban مقدار suspended_until را پاک می‌کند)
- Permission های واقعی `suspend-users`/`warn-users` برای Moderator؛ نقش به‌تنهایی کافی نیست
- Email Verification روی همه Route های Admin API اجباری شد
- Rate Limit مستقل برای `current_password` در Settings API؛ Validation وب/API یکسان‌سازی شد (SettingsRegistry مشترک)
- تصمیم قطعی و پیاده‌سازی انقضای خودکار Suspend موقت (Self-healing در `isActive()` + Scheduler ساعتی مکمل)
- بعد از Change/Reset Password، همه Sanctum Token و Session های دیگر کاربر باطل می‌شوند
- آسیب‌پذیری Open Redirect در Password Confirmation رفع شد (بررسی مبتنی بر ساختار URL، نه تطبیق پیشوند رشته‌ای)
- ایمیل‌های Verify Email و Reset Password فارسی شدند (ساختار انگلیسی برای فعال‌سازی آینده حفظ شد)
- گروه‌بندی نادرست شرط Search+Status در Admin User API رفع شد؛ `per_page` بین ۱ تا ۱۰۰ محدود شد (User و Audit Log API)
- Validation دلیل Suspend/Ban (`nullable|string|max:500`) و Whitelist مقدار Status اضافه شد
- خطاهای غیرمنتظره ۵۰۰ اکنون در همان Envelope یکنواخت API هستند؛ بدون افشای پیام خام/Stack Trace در Production

## [Phase 1 — Revision 3 / phase1-r3] — 2026-07-16 — Generated but not runtime-verified

نتیجه بازبینی مستقل کاربر روی Revision 2؛ ۱۵ ایراد گزارش‌شده رفع شد. جزئیات کامل در `REVIEW_FIXES_R3.md`.

### رفع اشکال امنیتی/صحت

- دستور رسمی `php artisan install:api` به ترتیب نصب اضافه شد؛ هیچ Migration حدسی برای Sanctum نوشته نشد
- Validation اختصاصی هر کلید Settings API + Re-authentication API-محور برای کلیدهای حساس + حفظ metadata موجود هنگام تغییر مقدار
- هیچ Actor — حتی Owner — دیگر نمی‌تواند خودش را Ban/Suspend/Reactivate یا نقش خودش را تغییر دهد
- Setting «maintenance_mode» اکنون واقعاً از طریق Middleware اعمال می‌شود (قبلاً بدون اثر بود)
- جریان کامل Email Verification API بدون نیاز به Session وب بازطراحی شد؛ باگ جدی «Trait واقعی MustVerifyEmail استفاده نشده بود» هم کشف و رفع شد
- Gate::before برای Owner/Super Admin (با استثنای صریح Ability های حساس به Self-action)؛ Verification Admin از دسترسی کامل User Management محدود شد؛ UI واقعی تغییر Role اضافه شد
- Rate Limiting مستقل سطح Action (نه فقط Route Middleware) برای Register/ForgotPassword/ResetPassword/Password Confirmation
- `SESSION_SECURE_COOKIE` پیش‌فرض Local به `false` تغییر کرد؛ الزام `true` در Production صراحتاً مستند شد
- Exception Handler مرکزی همه خطاهای رایج API را به Envelope استاندارد یکسان تبدیل می‌کند
- تست متناقض Ban رفع شد (Permission لازم صریحاً در تست اعطا می‌شود)
- تغییرات Profile/Avatar اکنون در یک Transaction اتمی است؛ فایل تازه‌آپلودشده هنگام شکست Transaction پاک می‌شود (نه فایل قدیمی)
- فرمت Canonical شماره تلفن اصلاح شد (TD-009): همیشه با «+»؛ تبدیل ارقام فارسی/عربی اضافه شد
- محدودیت Query Builder Bypass در Audit Log صریحاً مستند شد؛ ساخت/انتقال Owner اکنون Audit می‌شود

### بهبود UI

- سایدبار پنل Admin روی موبایل Collapsible شد (دکمه Toggle + Backdrop)
- جدول مدیریت کاربران روی موبایل به Card تبدیل می‌شود؛ جدول Audit Log با Scroll افقی امن
- همه Label های فرم به Input مربوطه با `for`/`id` متصل شدند
- دکمه‌های عملیات حساس اکنون وضعیت Loading/Disabled دارند

### آمار

- تعداد تست از ۷۵ به ۱۴۱ افزایش یافت

## [Phase 1 — Revision 2 / phase1-r2] — 2026-07-17 — Generated but not runtime-verified

نتیجه بازبینی مستقل کاربر روی Revision 1؛ ۲۰ ایراد گزارش‌شده رفع شد. جزئیات کامل در `REVIEW_FIXES.md`.

### رفع اشکال امنیتی/صحت

- Mass Assignment در تغییر status/suspended_until/email_verified_at با forceFill کنترل‌شده جایگزین شد
- تغییر وضعیت کاربر، Role و Settings + ثبت Audit اکنون در DB Transaction اتمی است
- Role Hierarchy بازنویسی شد: هیچ Staff نمی‌تواند روی هم‌رتبه یا بالاتر عمل کند؛ نقش owner هرگز از مسیر عمومی assignRole قابل اعطا نیست؛ تک‌بودن Owner در SeedOwnerCommand تضمین شد
- Re-authentication (Password Confirmation) برای تغییر Role، Ban دائم و تغییر تنظیمات حساس اضافه شد
- account.active روی همه مسیرهای Admin وب و API اعمال شد
- Login API بازنویسی شد: بدون Session، با Hash::check دستی، رد Token برای کاربر suspended/banned
- تداخل نام Route verification.verify رفع شد (نام API: api.verification.verify)
- Phone Normalizer یکپارچه (`App\Support\PhoneNormalizer`) + Validation Rule اختصاصی با پیام فارسی واضح
- Audit Log واقعاً Append-only در سطح Eloquent (Update/Delete مسدود) + Redaction بازگشتی + محدودسازی طول user_agent
- Settings Authorization Whitelist (`App\Support\SettingsRegistry`) — فقط ۳ کلید Phase 1 قابل تغییر، با نگاشت دقیق نقش به کلید

### تکمیل قابلیت‌های ناقص

- PWA: Service Worker واقعاً در JS ثبت می‌شود؛ آیکون‌های واقعی 192×192 و 512×512 (PNG)؛ استثنای صریح صفحات Auth/Profile/Admin از هرگونه Cache
- Telegram user_id اکنون واقعاً در فرم پروفایل وب و API قابل تنظیم است (قبلاً فقط در دیتابیس رزرو شده بود)
- Avatar: MIME محدود به jpeg/png/webp؛ حذف واقعی فایل قدیم هنگام جایگزینی یا حذف

### کیفیت کد و مستندسازی

- تمام متن‌های قابل مشاهده کاربر به resources/lang/fa و resources/lang/en منتقل شدند
- Feature Flag برای Password::uncompromised() (پیش‌فرض خاموش؛ وابسته به سرویس خارجی HaveIBeenPwned)
- تعداد تست از ۳۴ به ۷۵ افزایش یافت؛ تست نادرست‌نام‌گذاری‌شده حذف و جایگزین با فایل اختصاصی SettingsAccessTest شد
- وضعیت بسته صریحاً به‌عنوان Application Layer (نه پروژه مستقل) اعلام شد؛ نام فایل تحویل: koolbarvancouver-phase1-app-layer-r2.zip

### بدون تغییر

فایل مرجع اصلی (`KoolbarVancouver_Claude_Complete_Project_v1_FA.md`) دست‌نخورده است. هیچ Secret یا داده واقعی اضافه نشد. محدوده Phase 1 بدون تغییر (بدون Listings/Search/Verification/Payments/Contact/Reviews/Reports/Ads/Telegram).

---

## [Phase 1 — Revision 1] — 2026-07-16 — Generated but not runtime-verified

### افزوده‌شده

- ساختار پروژه Laravel (لایه اپلیکیشن)
- Authentication: Register، Login، Logout، Password Reset (Livewire + API معادل)
- Email Verification
- Profile: اطلاعات پایه، Avatar، Telegram username/user id (فقط ذخیره)، شماره تلفن رمزنگاری‌شده
- تنظیمات حریم خصوصی تماس
- نقش‌ها و مجوزها (spatie/laravel-permission)
- وضعیت حساب: active, suspended, banned
- جدول و مدل Settings + پنل تنظیمات پایه
- Admin Panel اولیه: Dashboard، User Management، Settings، Audit Log
- Audit Log پایه
- PWA پایه (نسخه اولیه، ناقص — تکمیل در Revision 2)
- دستور امن `php artisan koolbar:seed-owner`
- ۳۴ تست اولیه
- مستندات نصب

### شناخته‌شده به‌عنوان اجرانشده

هیچ composer install، npm install، Migration یا Testی واقعاً در این نشست اجرا نشده است.
