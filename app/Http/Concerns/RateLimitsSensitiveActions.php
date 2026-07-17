<?php

namespace App\Http\Concerns;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * رفع اشکال Revision 3 مورد ۷: Middleware استاندارد `throttle:X,Y` فقط
 * روی خود Route HTTP اولیه اثر دارد. برای Livewire Componentهای تمام‌صفحه
 * (Register/ForgotPassword/ResetPassword)، فرم واقعی از طریق Endpoint
 * مشترک داخلی Livewire (`/livewire/update`) ارسال می‌شود — نه Route
 * نام‌گذاری‌شده‌ای که middleware `throttle` رویش تعریف شده. یعنی Action
 * واقعی (کلیک دکمه ثبت‌نام/ارسال) عملاً هیچ Rate Limit واقعی نداشت، فقط
 * بارگذاری اول صفحه محافظت می‌شد (که اصلاً محل حمله Brute-force/Spam
 * نیست). این Trait یک بررسی Rate Limit مستقل و درون‌متدی (نه سطح
 * Middleware) اضافه می‌کند که مستقیماً داخل متد حساس Component فراخوانی
 * می‌شود و بنابراین صرف‌نظر از این‌که درخواست از کدام Route/Endpoint آمده،
 * همیشه اجرا می‌شود.
 */
trait RateLimitsSensitiveActions
{
    /**
     * @throws ValidationException در صورت عبور از سقف مجاز
     */
    protected function ensureActionIsNotRateLimited(string $actionKey, int $maxAttempts = 5, int $decaySeconds = 60): void
    {
        $limiterKey = $actionKey.'|'.request()->ip();

        if (RateLimiter::tooManyAttempts($limiterKey, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($limiterKey);

            throw ValidationException::withMessages([
                'rate_limit' => trans('auth.too_many_attempts_wait', ['seconds' => $seconds]),
            ]);
        }

        RateLimiter::hit($limiterKey, $decaySeconds);
    }
}
