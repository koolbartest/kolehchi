<?php

namespace App\Http\Controllers\Api;

use App\Http\Concerns\ApiResponses;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\ApiVerifyEmailNotification;
use App\Rules\AllowedEmailDomain;
use App\Rules\NotReservedUsername;
use App\Rules\UniqueUsernameCaseInsensitive;
use Illuminate\Auth\Events\PasswordReset as PasswordResetEvent;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Endpointهای AUTH-001..003 طبق API_ENDPOINT_PLAN_V1.md بخش Authentication.
 * Auth وب از Session استفاده می‌کند؛ این کنترلر مسیر /api/v1 برای مصرف‌کنندگان
 * API (مثل کلاینت‌های آینده) با Sanctum Token است.
 */
class AuthController extends Controller
{
    use ApiResponses;

    /**
     * Kolehchi registration redesign Slice 1: collects only
     * username/email/password/password_confirmation, mirroring the web
     * Livewire flow (App\Http\Livewire\Auth\Register). name/phone and
     * Profile creation move to the post-verification profile-completion
     * step (a later slice) — deliberately not built here.
     *
     * PRE-BETA Alpha smoke-test adjustment — username must be ASCII/Latin
     * only (English letters, digits, underscore); see Register.php's own
     * docblock for the full rationale, identical here. Password minimum
     * lowered to 8 for registration only (App\Support\PasswordPolicy's
     * docblock) — resetPassword() below is untouched, still 10.
     */
    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'username' => [
                'required',
                'string',
                'min:3',
                'max:30',
                'regex:/^[a-zA-Z0-9_]+$/',
                new NotReservedUsername(),
                new UniqueUsernameCaseInsensitive(),
            ],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email'),
                new AllowedEmailDomain(),
            ],
            'password' => ['required', 'confirmed', \App\Support\PasswordPolicy::rules(8)],
        ], [
            'username.regex' => __('auth.username_format_invalid'),
        ]);

        $user = DB::transaction(function () use ($validated) {
            $user = User::create([
                'username' => Str::lower($validated['username']),
                'email' => Str::lower($validated['email']),
                'password' => Hash::make($validated['password']),
            ]);
            $user->assignRole('user');

            return $user;
        });

        // رفع اشکال Revision 3 مورد ۵: به‌جای event(new Registered($user))
        // (که Listener پیش‌فرض وب‌محور Laravel را فعال می‌کند و لینکی
        // می‌سازد که به Session وب نیاز دارد)، مستقیماً پیام‌رسان
        // API-محور فرستاده می‌شود که لینک آن بدون Session هم کار می‌کند.
        $user->notify(new ApiVerifyEmailNotification());

        $token = $user->createToken('api')->plainTextToken;

        return $this->success(['user' => $user->only(['id', 'username', 'email']), 'token' => $token], [], 201);
    }

    /**
     * ورود API — بدون Auth::attempt()/Session (رفع اشکال Revision 1: قبلاً
     * از Auth::attempt() مبتنی بر Session Guard استفاده می‌شد که برای یک
     * Endpoint Token-based نامناسب است و به‌طور ناخواسته Session وب هم
     * می‌ساخت). اکنون کاربر با ایمیل پیدا می‌شود، Password با Hash::check
     * بررسی می‌شود، وضعیت حساب کنترل می‌شود و فقط در صورت active بودن
     * Token صادر می‌شود — کاربر suspended/banned هرگز Token دریافت نمی‌کند.
     */
    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $throttleKey = Str::lower($request->input('email')).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            return $this->fail('TOO_MANY_ATTEMPTS', __('auth.too_many_attempts_generic'), [], 429);
        }

        $user = User::where('email', $request->input('email'))->first();

        if (! $user || ! Hash::check($request->input('password'), $user->password)) {
            RateLimiter::hit($throttleKey, 60);

            return $this->fail('INVALID_CREDENTIALS', __('auth.invalid_credentials'), [], 401);
        }

        if (! $user->isActive()) {
            RateLimiter::hit($throttleKey, 60);

            return $this->fail('ACCOUNT_NOT_ACTIVE', __('auth.account_not_active'), [], 403);
        }

        RateLimiter::clear($throttleKey);

        $user->forceFill(['last_login_at' => now()])->save();
        $token = $user->createToken('api')->plainTextToken;

        return $this->success(['user' => $user->only(['id', 'name', 'email']), 'token' => $token]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return $this->success([], ['message' => 'logged_out']);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        Password::sendResetLink($request->only('email'));

        // عدم افشای وجود/عدم‌وجود ایمیل — همیشه پاسخ موفق یکسان.
        return $this->success([], ['message' => 'reset_link_sent_if_exists']);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', \App\Support\PasswordPolicy::rules()],
        ]);

        $status = Password::reset($validated, function ($user) use ($validated) {
            $user->forceFill([
                'password' => Hash::make($validated['password']),
                'remember_token' => Str::random(60),
            ])->save();

            // رفع اشکال Revision 4 مورد ۱۰: قبلاً بعد از Reset موفق، هیچ
            // Sanctum Token یا Session قبلی کاربر باطل نمی‌شد — یک Token
            // افشاشده همچنان بعد از Reset کار می‌کرد. رجوع به تحلیل کامل
            // تصمیم در docblock App\Models\User::revokeAllTokensAndOtherSessions().
            $user->revokeAllTokensAndOtherSessions();

            event(new PasswordResetEvent($user));
        });

        if ($status !== Password::PASSWORD_RESET) {
            return $this->fail('INVALID_RESET_TOKEN', __('auth.invalid_reset_token'));
        }

        return $this->success([], ['message' => 'password_reset']);
    }

    public function sendVerification(Request $request): JsonResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return $this->success([], ['message' => 'already_verified']);
        }

        // رفع اشکال Revision 3 مورد ۵: Resend هم باید همان پیام‌رسان
        // API-محور را بفرستد، نه sendEmailVerificationNotification()
        // پیش‌فرض (که لینک وب‌محور می‌سازد).
        $request->user()->notify(new ApiVerifyEmailNotification());

        return $this->success([], ['message' => 'verification_sent']);
    }

    /**
     * رفع اشکال Revision 3 مورد ۵: قبلاً این متد از `EmailVerificationRequest`
     * (که یک Session/Auth Guard معتبر لازم دارد تا `$request->user()` کار
     * کند) استفاده می‌کرد — برای کاربری که صرفاً روی لینک ایمیل کلیک کرده
     * (بدون هیچ Token در Header آن درخواست) همیشه Unauthorized می‌شد.
     *
     * اکنون کاربر مستقیماً از پارامتر Route (`id`) پیدا می‌شود و `hash`
     * با همان الگوریتم استاندارد Laravel (`sha1(email)`) به‌صورت
     * Timing-safe (`hash_equals`) مقایسه می‌شود — دقیقاً همان تضمین امنیتی
     * `EmailVerificationRequest` پیش‌فرض، بدون نیاز به Session. صحت خود URL
     * (که تغییر نکرده و منقضی نشده) توسط Middleware `signed` مسیر تضمین
     * می‌شود (رجوع به routes/api.php).
     */
    public function verifyEmail(Request $request, int $id, string $hash): JsonResponse
    {
        $user = User::findOrFail($id);

        if (! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return $this->fail('INVALID_VERIFICATION_LINK', __('auth.invalid_verification_link'), [], 403);
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));
        }

        return $this->success([], ['message' => 'email_verified']);
    }
}
