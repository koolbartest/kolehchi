<?php

namespace App\Http\Controllers\Auth;

use App\Http\Concerns\RateLimitsSensitiveActions;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Re-authentication برای عملیات بسیار حساس (تغییر Role، Ban دائم، تغییر
 * تنظیمات حساس) — طبق ROLE_PERMISSION_MATRIX.md: «Owner و Super Admin برای
 * عملیات بسیار حساس Re-authentication داشته باشند» و درخواست صریح بازبینی
 * Revision 2. از همان کلید Session استاندارد Laravel
 * (`auth.password_confirmed_at`) استفاده می‌شود تا با Middleware استاندارد
 * `password.confirm` (`Illuminate\Auth\Middleware\RequirePassword`) سازگار
 * بماند و هم توسط Livewire Components (بررسی مستقیم Session) قابل استفاده باشد.
 */
class ConfirmablePasswordController extends Controller
{
    use RateLimitsSensitiveActions;

    public function show(): \Illuminate\View\View
    {
        return view('auth.confirm-password');
    }

    /**
     * رفع اشکال Revision 3 مورد ۷: این مسیر از قبل middleware `throttle:6,1`
     * سطح Route دارد (که چون یک Controller/Route معمولی است، برخلاف
     * Componentهای Livewire، واقعاً هم اثر می‌کند). این بررسی درون‌متدی
     * اضافه به‌عنوان لایه دفاعی دوم و برای هم‌راستایی صریح با سایر
     * Actionهای حساس (Register/ForgotPassword/ResetPassword) اضافه شده.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->ensureActionIsNotRateLimited('password-confirm', maxAttempts: 6, decaySeconds: 60);

        $request->validate(['password' => ['required', 'string']]);

        if (! Hash::check($request->input('password'), Auth::user()->password)) {
            throw ValidationException::withMessages([
                'password' => __('auth.password_incorrect'),
            ]);
        }

        $request->session()->put('auth.password_confirmed_at', time());

        $safeRedirect = $this->sanitizeRedirectTarget($request->query('redirect')) ?? route('dashboard');

        return redirect($safeRedirect);
    }

    /**
     * رفع اشکال Revision 4 مورد ۱۱ (Open Redirect): بررسی قبلی
     * (`str_starts_with($redirectTo, url('/'))`) یک آسیب‌پذیری واقعی
     * Open Redirect داشت — چون این فقط تطبیق پیشوند رشته‌ای (String
     * Prefix) بود، نه بررسی واقعی Host، مقداری مثل
     * `https://koolbarvancouver.com.evil.com/phish` هم با پیشوند
     * `https://koolbarvancouver.com` (خروجی url('/')) مطابقت پیدا می‌کرد
     * و به‌عنوان «امن» پذیرفته می‌شد («Host مشابه» دقیقاً همین سناریو
     * است). این متد اکنون بر پایه ساختار واقعی URL (نه تطبیق رشته‌ای)
     * تصمیم می‌گیرد:
     *
     * ۱) مقدار باید دقیقاً با یک "/" تنها شروع شود — نه دو‌تا («//evil.com»
     *    یک URL کاملاً معتبر Protocol-relative است که مرورگر آن را به
     *    Host فعلی صفحه نسبت نمی‌دهد، بلکه به‌عنوان یک Host کاملاً جدید
     *    (evil.com) تفسیر می‌کند) و نه با بک‌اسلش («/\evil.com» یا
     *    «\evil.com») — برخی مرورگرها (به‌خصوص قدیمی‌تر/IE-سازگار) `\`
     *    را معادل `/` تفسیر می‌کنند و همین مقدار را هم به یک Protocol-
     *    relative URL واقعی تبدیل می‌کنند.
     * ۲) حتی بعد از عبور از شرط بالا، خروجی `parse_url()` به‌صورت صریح
     *    بررسی می‌شود تا اگر با هر الگوی غیرمنتظره‌ای باز هم `scheme` یا
     *    `host` استخراج شد (Defense in depth، نه تکیه صرف به یک لایه)،
     *    مقدار رد شود.
     *
     * مقدار null یعنی «نامعتبر/ناامن» — فراخوان باید به یک مسیر پیش‌فرض
     * امن (اینجا: route('dashboard')) برگردد.
     */
    protected function sanitizeRedirectTarget(?string $target): ?string
    {
        if (! $target) {
            return null;
        }

        if (! str_starts_with($target, '/')) {
            return null;
        }

        // "//evil.com" (Protocol-relative) و "/\evil.com"/"\evil.com"
        // (برخی مرورگرها بک‌اسلش را معادل forward slash تفسیر می‌کنند و
        // همین مقدار را هم به یک URL کامل خارجی تبدیل می‌کنند) هر دو رد
        // می‌شوند — با بررسی مستقیم کاراکتر دوم به‌جای Regex (خواناتر و
        // بدون ریسک اشتباه در Escape کردن بک‌اسلش داخل الگو).
        $secondCharacter = substr($target, 1, 1);

        if ($secondCharacter === '/' || $secondCharacter === '\\') {
            return null;
        }

        $parts = parse_url($target);

        if ($parts === false || isset($parts['scheme']) || isset($parts['host'])) {
            return null;
        }

        return $target;
    }
}
