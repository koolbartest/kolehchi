<?php

use App\Http\Middleware\CheckMaintenanceMode;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsureIsAdminStaff;
use App\Http\Middleware\VerifyTelegramWebhookSecret;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'account.active' => EnsureAccountActive::class,
            'admin.staff' => EnsureIsAdminStaff::class,
            // ثبت صریح (حتی اگر پیش‌فرض Laravel از قبل این alias را دارد) —
            // برای Re-authentication عملیات حساس (رجوع به ROLE_PERMISSION_MATRIX.md).
            'password.confirm' => RequirePassword::class,
            // Phase 2 Slice 11A — تنها لایه Authentication مسیر Webhook تلگرام
            // (رجوع به docblock VerifyTelegramWebhookSecret).
            'telegram.webhook' => VerifyTelegramWebhookSecret::class,
        ]);

        // تضمین اجرای CheckMaintenanceMode قبل از Authenticate ('auth') در
        // Pipeline نهایی: Laravel ترتیب Middlewareها را طبق فهرست داخلی
        // $middlewarePriority بازچینی می‌کند، نه صرفاً طبق ترتیب ثبت. چون
        // Authenticate در آن فهرست حضور دارد ولی CheckMaintenanceMode ندارد،
        // بدون این خط Authenticate می‌تواند زودتر اجرا شود و برای یک Guest
        // با ۳۰۲ (ریدایرکت به Login) پاسخ دهد، پیش از آن‌که Maintenance
        // Middleware اصلاً فرصت اجرا پیدا کند.
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: CheckMaintenanceMode::class,
        );

        $middleware->web(append: [
            // Revision 3 مورد ۴: اعمال واقعی Setting «maintenance_mode» روی
            // همه Routeهای وب (به‌جز login/livewire-update که داخل خود
            // Middleware صراحتاً مستثنا شده‌اند — رجوع به توضیح کامل در
            // App\Http\Middleware\CheckMaintenanceMode).
            CheckMaintenanceMode::class,
        ]);

        $middleware->api(append: [
            CheckMaintenanceMode::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // اطمینان از عدم افشای اطلاعات حساس در پاسخ خطای Production (SECURITY_PRIVACY_BASELINE.md بخش 6).

        // رفع اشکال Revision 3 مورد ۹: قبل از این تغییر، `$request->validate()`
        // در Controllerهای API (مثل AuthController, SettingController) با
        // خطا مواجه که JSON خطای *پیش‌فرض* Laravel را برمی‌گرداند
        // (`{"message": "...", "errors": {...}}`)، نه Envelope استاندارد
        // پروژه (`{"success": false, "error": {"code","message","fields"}}`
        // — طبق API_ENDPOINT_PLAN_V1.md و همان قالبی که App\Http\Concerns\
        // ApiResponses::fail() برای خطاهای دستی تولید می‌کند). این باعث
        // می‌شد یک کلاینت API مجبور شود دو فرمت خطای متفاوت را جداگانه
        // Parse کند: یکی برای خطاهای دستی (fail())، یکی برای خطاهای
        // خودکار Validation. این تابع همه انواع خطای رایج API را به همان
        // یک Envelope یکسان تبدیل می‌کند — فقط برای درخواست‌هایی که واقعاً
        // API هستند (مسیر زیر /api یا Accept: application/json)؛ رفتار
        // صفحات وب (Redirect Back With Errors) دست‌نخورده می‌ماند.
        $isApiRequest = function (Request $request): bool {
            return $request->is('api/*') || $request->expectsJson();
        };

        $exceptions->render(function (ValidationException $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'VALIDATION_ERROR',
                    'message' => $e->getMessage(),
                    'fields' => (object) $e->errors(),
                ],
            ], $e->status);
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'UNAUTHENTICATED',
                    'message' => __('auth.unauthenticated'),
                    'fields' => (object) [],
                ],
            ], 401);
        });

        $exceptions->render(function (AuthorizationException $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'FORBIDDEN',
                    'message' => $e->getMessage() ?: __('auth.admin_access_denied'),
                    'fields' => (object) [],
                ],
            ], 403);
        });

        $exceptions->render(function (ModelNotFoundException $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'NOT_FOUND',
                    'message' => __('common.resource_not_found'),
                    'fields' => (object) [],
                ],
            ], 404);
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'NOT_FOUND',
                    'message' => __('common.resource_not_found'),
                    'fields' => (object) [],
                ],
            ], 404);
        });

        // Fallback عمومی برای هر HttpException دیگر (مثل 429 Too Many
        // Requests از throttle) که هنوز به یکی از انواع بالا تبدیل نشده.
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'HTTP_ERROR',
                    'message' => $e->getMessage() ?: __('common.generic_error'),
                    'fields' => (object) [],
                ],
            ], $e->getStatusCode());
        });

        /**
         * رفع اشکال Revision 4 مورد ۱۵: تمام Renderer های بالا فقط انواع
         * *شناخته‌شده و پیش‌بینی‌شده* خطا را می‌پوشانند (Validation، Auth،
         * 404، و هر HttpExceptionInterface دیگر). یک خطای غیرمنتظره واقعی
         * — مثلاً یک `\TypeError`، `\RuntimeException` ساده، یا هر
         * `\Throwable` دیگری که از یک Bug واقعی در کد ناشی شود و
         * هیچ‌کدام از Interfaceهای بالا را پیاده‌سازی نمی‌کند — قبلاً به
         * این Renderer های سفارشی نمی‌رسید و به مسیر پیش‌فرض Laravel
         * سقوط می‌کرد؛ در Production این یعنی یا صفحه HTML عمومی «500»
         * (نه Envelope یکنواخت JSON که کلاینت API انتظار دارد) یا، اگر
         * به‌اشتباه APP_DEBUG روشن مانده باشد، افشای کامل Stack Trace.
         *
         * این Fallback نهایی (کلی‌ترین نوع ممکن، `\Throwable`، آخرین
         * Renderer ثبت‌شده — همه Renderer های بالا برای انواع دقیق‌تر،
         * زودتر ثبت شده‌اند و اگر خودشان با نوع Exception مطابقت داشته
         * باشند اول اجرا می‌شوند) تضمین می‌کند:
         * ۱) پاسخ همیشه همان Envelope یکنواخت پروژه با کد HTTP ۵۰۰ است.
         * ۲) در Production (APP_DEBUG=false) پیام همیشه یک متن عمومی
         *    امن (`common.generic_error`) است — هرگز $e->getMessage()
         *    خام (که می‌تواند شامل جزئیات حساس مثل قطعه Query دیتابیس یا
         *    مسیر فایل سرور باشد) یا Stack Trace نمایش داده نمی‌شود.
         * ۳) در محیط توسعه (APP_DEBUG=true) پیام واقعی Exception برای
         *    کمک به Debug نمایش داده می‌شود (همچنان بدون Stack Trace
         *    کامل در بدنه JSON) — رفتار Laravel در حالت Debug هم مشابه
         *    این اصل است (اطلاعات بیشتر فقط در محیط توسعه).
         *
         * توجه: خود گزارش‌گیری/Log این خطا (`Handler::report()`) از این
         * Callback مستقل است و توسط خود Laravel به‌صورت خودکار انجام
         * می‌شود؛ این Callback فقط مسئول شکل پاسخ HTTP برگشتی است.
         */
        $exceptions->render(function (\Throwable $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            $message = config('app.debug')
                ? $e->getMessage()
                : __('common.generic_error');

            return response()->json([
                'success' => false,
                'error' => [
                    'code' => 'INTERNAL_ERROR',
                    'message' => $message ?: __('common.generic_error'),
                    'fields' => (object) [],
                ],
            ], 500);
        });
    })->create();
