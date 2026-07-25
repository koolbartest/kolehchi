<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Revision 3 مورد ۴ → Revision 4 مورد ۳ (بازبینی امنیتی).
 *
 * مشکل Revision 3: این Middleware مسیر `/livewire/update` را به‌طور
 * *کامل و بدون قید* از حالت Maintenance مستثنا می‌کرد تا فرم Login کار
 * کند. اما `/livewire/update` یک Endpoint **مشترک** بین همهٔ Componentهای
 * Livewire است — یعنی همان استثنا، بدون قصد، اکشن‌های Register، ذخیره
 * پروفایل/Password، ذخیره Settings و همهٔ عملیات پنل Admin (Ban/Suspend/
 * Role...) را هم در زمان Maintenance کاملاً فعال نگه می‌داشت. بازبینی
 * مستقل این را به‌درستی به‌عنوان یک حفرهٔ عملکردی/امنیتی علامت زد.
 *
 * چرا راه‌حل «Parse کردن Payload» رد شد: تشخیص این‌که یک POST به
 * `/livewire/update` مربوط به کدام Component/متد است فقط با خواندن
 * ساختار داخلی و نسخه‌وابستهٔ Payload سریال‌شدهٔ Livewire ممکن است — یک
 * وابستگی شکننده به جزئیات پیاده‌سازی که با هر Upgrade می‌تواند بی‌صدا
 * از کار بیفتد. این یک روش «امن» به معنای موردنظر بازبینی نیست.
 *
 * راه‌حل دو لایه‌ای اتخاذشده:
 *
 *  لایه ۱ (این Middleware، در سطح HTTP): فقط مسیرهای *غیر-Livewire* که
 *  با نام مشخص شناسایی می‌شوند به‌صراحت مستثنا هستند: صفحهٔ Login
 *  (`routeIs('login')`) و هر دو Route کنترلر Password Confirmation
 *  (`password.confirm`, `password.confirm.store`). مسیر عمومی
 *  `/livewire/update` دیگر با شرط بدون‌قید عبور داده نمی‌شود؛ در عوض چون
 *  بستن کامل آن باعث می‌شود حتی خودِ فرم Login (که ارسال آن هم از طریق
 *  همین Endpoint مشترک انجام می‌شود) کار نکند، این مسیر همچنان به لایهٔ
 *  بعدی (Component) سپرده می‌شود — نه این‌که این Middleware اجازهٔ کامل
 *  بدهد.
 *
 *  لایه ۲ (سطح Component، اجرای واقعی قاعده): تریت
 *  `App\Http\Livewire\Concerns\BlocksDuringMaintenance` (متد
 *  `bootBlocksDuringMaintenance()`) روی همهٔ Componentهای Livewire *به‌جز*
 *  `Auth\Login` اعمال شده — یعنی Register، ForgotPassword، ResetPassword،
 *  Profile\EditProfile، Profile\ChangePassword، Admin\SettingsManager،
 *  Admin\UserManagement، Admin\AuditLogViewer و Admin\Dashboard. این متد
 *  طبق قرارداد نام‌گذاری «bootXxx» در Livewire در ابتدای **هر** درخواست به
 *  آن Component اجرا می‌شود — چه بارگذاری اول صفحه، چه هر Action بعدی
 *  ارسالی از طریق `/livewire/update` — و در صورت روشن‌بودن Maintenance
 *  (برای غیر از Owner/Super Admin) با `abort(503, ...)` متوقف می‌کند. به
 *  همین دلیل این کنترل واقعی «به ازای هر Component» است، نه صرفاً «به ازای
 *  مسیر URL»، و دقیقاً محدودیت گزارش‌شدهٔ Revision 3 را برطرف می‌کند.
 *
 * نتیجه: صفحهٔ Login و اکشن Submit آن (چون Component خودش تریت را ندارد)
 * در Maintenance کار می‌کند؛ Password Confirmation (کنترلر معمولی، نه
 * Livewire) با استثنای نام‌مسیر کار می‌کند؛ Register/Profile/Settings/
 * Admin با ۵۰۳ متوقف می‌شوند، چه در بارگذاری اول صفحه (این Middleware) و
 * چه در اکشن بعدی از طریق `/livewire/update` (تریت Component).
 *
 * قواعد بدون‌تغییر (از Revision 3):
 * ۱) maintenance_mode خاموش → بدون تغییر عبور.
 * ۲) Owner/Super Admin همیشه عبور می‌کنند (طبق ROLE_PERMISSION_MATRIX.md).
 * ۳) درخواست API با Envelope یکنواخت ۵۰۳ پاسخ می‌گیرد، نه صفحهٔ HTML.
 * ۴) مسیر Health Check (`/up`) از این Middleware عبور نمی‌کند (ثبت‌شده با
 *    کلید جدای `health:` در bootstrap/app.php، خارج از گروه web/api).
 *
 * محدودیت شناخته‌شده (مستند در KNOWN_ISSUES_R4.md): اگر در آینده یک
 * Component تازه به پروژه اضافه شود و توسعه‌دهنده فراموش کند تریت
 * `BlocksDuringMaintenance` را به آن اضافه کند، آن Component به‌اشتباه در
 * زمان Maintenance فعال می‌ماند. این یک تصمیم طراحی آگاهانه است (به‌جای
 * تلاش برای اجرای خودکار/Reflection-based که پیچیدگی و شکنندگی بیشتری
 * ایجاد می‌کند) و باید در Code Review هر Component جدید بررسی شود.
 *
 * Phase 13B (owner-approved decision) — `advertisements.show` was added to
 * EXEMPT_ROUTE_NAMES below: the public advertisement detail page must stay
 * viewable during maintenance mode, so a first-time page load (not just an
 * already-open page's subsequent action) is never blocked. This is the
 * first public *content* route ever added to this list — previously only
 * `login`/`password.confirm*` were exempt. The *write* action on that same
 * page (App\Http\Livewire\Advertisements\Show::requestContact()) is a
 * separate concern, deliberately still blocked during maintenance via
 * App\Support\MaintenanceMode::abortIfBlockingCurrentActor() called
 * directly inside that method — this middleware's exemption only ever
 * covers the read-only page load, never any write.
 */
class CheckMaintenanceMode
{
    /**
     * نام Routeهایی که مستقل از Component بودن/نبودن، همیشه در زمان
     * Maintenance برای غیر از Owner/Super Admin هم در دسترس می‌مانند.
     * محدود به «لازم برای Login یا Password Confirmation» طبق درخواست
     * صریح بازبینی Revision 4 (مورد ۳).
     */
    protected const EXEMPT_ROUTE_NAMES = [
        'login',
        'password.confirm',
        'password.confirm.store',
        // Phase 13B (owner-approved) — read-only page load only; see the
        // class docblock. The write action on this same page is still
        // blocked, independently, inside Show::requestContact() itself.
        'advertisements.show',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! (bool) Setting::value('maintenance_mode', false)) {
            return $next($request);
        }

        $user = $this->resolveActor($request);

        if ($user && collect($user->getRoleNames())->intersect(['owner', 'super_admin'])->isNotEmpty()) {
            return $next($request);
        }

        if ($request->routeIs(self::EXEMPT_ROUTE_NAMES)) {
            return $next($request);
        }

        // مسیر مشترک Livewire به لایهٔ دوم (تریت BlocksDuringMaintenance
        // روی خود Component) سپرده می‌شود؛ رجوع به توضیح بالا. این
        // Middleware به‌تنهایی دیگر آن را «مجاز» تلقی نمی‌کند — فقط عبور
        // بدون قضاوت اجازه می‌دهد تا Component تصمیم واقعی را بگیرد.
        if ($request->is('livewire/update')) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'MAINTENANCE_MODE',
                    'message' => __('common.maintenance_body'),
                    'fields' => (object) [],
                ],
            ], 503);
        }

        return response()->view('errors.maintenance', [], 503);
    }

    /**
     * چرا این متد لازم است: این Middleware به گروه سراسری `web`/`api`
     * اضافه شده (رجوع به bootstrap/app.php) و بنابراین **قبل از**
     * Middleware اختصاصی مسیر (`auth:sanctum`) اجرا می‌شود. Middleware
     * `auth:sanctum` تا زمانی که خودش اجرا نشود Guard پیش‌فرض را روی
     * `sanctum` تنظیم نمی‌کند (`Auth::shouldUse('sanctum')`)، پس فراخوانی
     * ساده `$request->user()` در این نقطه از Pipeline برای یک درخواست
     * API معتبر همچنان `null` برمی‌گرداند — حتی برای Owner/Super Admin
     * واقعی — و اشتباهاً آن‌ها را هم Block می‌کند. برای رفع این مشکل،
     * این متد مستقیماً Token واردشده در هدر Authorization را (اگر
     * `$request->user()` هنوز چیزی برنگردانده) از طریق مدل رسمی
     * `Laravel\Sanctum\PersonalAccessToken` جست‌وجو می‌کند — بدون وابستگی
     * به ترتیب اجرای Middlewareها.
     */
    protected function resolveActor(Request $request): mixed
    {
        if ($user = $request->user()) {
            return $user;
        }

        $bearerToken = $request->bearerToken();

        if (! $bearerToken) {
            return null;
        }

        $accessToken = PersonalAccessToken::findToken($bearerToken);

        return $accessToken?->tokenable;
    }
}
