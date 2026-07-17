<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Policies\SettingPolicy;
use App\Services\AuditLogService;
use App\Support\SettingsRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class SettingController extends Controller
{
    use ApiResponses;

    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', Setting::class);

        return $this->success(Setting::all());
    }

    /**
     * فقط کلیدهای Whitelist‌شده در SettingsRegistry قابل تغییر از این
     * Endpoint هستند (رفع اشکال Revision 1: قبلاً هر کلید دلخواه پذیرفته
     * می‌شد). دسترسی هر کلید بر اساس نقش actor بررسی می‌شود.
     *
     * رفع اشکالات Revision 3 مورد ۲:
     * - Validation دیگر عمومی (`required` روی هر مقدار) نیست؛ هر کلید
     *   قاعده اختصاصی خودش را از SettingsRegistry::rules() می‌گیرد
     *   (ایمیل واقعی برای support_email، Regex نام‌کاربری تلگرام برای
     *   support_telegram_username، boolean واقعی برای maintenance_mode).
     * - چون API با Sanctum Stateless است و Session وب (و در نتیجه
     *   `auth.password_confirmed_at`) روی این مسیر معنی ندارد، تغییر یک
     *   کلید «حساس» (SettingsRegistry::SENSITIVE_KEYS) از طریق API به
     *   ارسال صریح `current_password` در همان درخواست نیاز دارد که با
     *   Hash Password فعلی actor مطابقت داده می‌شود — معادل API-محور
     *   همان Re-authentication که در Livewire وب با Password Confirmation
     *   انجام می‌شود.
     * - متادیتای موجود رکورد (`group`, `is_public`) دیگر با مقدار پیش‌فرض
     *   بازنویسی نمی‌شود (رجوع به Setting::set()).
     */
    public function update(Request $request, string $key): JsonResponse
    {
        Gate::authorize('viewAny', Setting::class);

        if (! SettingsRegistry::isKeyEditable($key)) {
            return $this->fail('SETTING_KEY_NOT_EDITABLE', __('admin.setting_key_not_editable'), [], 404);
        }

        if (! app(SettingPolicy::class)->updateKey($request->user(), $key)) {
            return $this->fail('SETTING_KEY_FORBIDDEN', __('admin.setting_key_forbidden'), [], 403);
        }

        $rules = ['value' => SettingsRegistry::rules($key)];

        if (SettingsRegistry::isSensitive($key)) {
            $rules['current_password'] = ['required', 'string'];
        }

        $validated = $request->validate($rules);

        // رفع اشکال Revision 4 مورد ۸: بررسی current_password قبلاً هیچ
        // Rate Limit مستقلی نداشت — یک Token معتبر می‌توانست بدون هیچ
        // محدودیتی برای حدس Password فعلی actor (Brute-force روی همان
        // حساب) استفاده شود. این Limiter مستقل از throttle سطح Route است
        // (که فقط تعداد کل درخواست به این Endpoint را محدود می‌کند، نه
        // مشخصاً تلاش‌های ناموفق Re-authentication) و بر اساس شناسه actor
        // کلید می‌خورد (نه IP) تا مستقل از تغییر IP هم مؤثر بماند.
        if (SettingsRegistry::isSensitive($key)) {
            $limiterKey = 'settings-reauth:'.$request->user()->id;

            if (RateLimiter::tooManyAttempts($limiterKey, 5)) {
                $seconds = RateLimiter::availableIn($limiterKey);

                return $this->fail(
                    'SETTING_REAUTH_RATE_LIMITED',
                    __('admin.setting_reauth_rate_limited', ['seconds' => $seconds]),
                    [],
                    429,
                );
            }

            if (! Hash::check($validated['current_password'], $request->user()->password)) {
                RateLimiter::hit($limiterKey, 60);

                return $this->fail('SETTING_REAUTH_FAILED', __('admin.setting_invalid_current_password'), [], 403);
            }

            RateLimiter::clear($limiterKey);
        }

        $newValue = $validated['value'];

        $setting = DB::transaction(function () use ($key, $newValue, $request) {
            $before = Setting::value($key);
            $setting = Setting::set($key, $newValue, $request->user()->id);

            app(AuditLogService::class)->log(
                $request->user(),
                'settings.update',
                Setting::class,
                $setting->id,
                [$key => $before],
                [$key => $newValue],
                $request,
            );

            return $setting;
        });

        return $this->success($setting);
    }
}
