<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

/**
 * قاعده واحد Password برای کل پروژه (Register، Reset، Change Password، API).
 *
 * `uncompromised()` مقدار ورودی را با سرویس خارجی Have I Been Pwned از طریق
 * اینترنت بررسی می‌کند. در محیط‌هایی که خروجی اینترنت تضمین‌شده نیست
 * (مثل محیط تولید همین کد یا برخی Pipeline های CI/هاست محدود)، این وابستگی
 * می‌تواند ثبت‌نام، تغییر رمز و Testها را غیرقابل‌اعتماد یا کند کند.
 *
 * به همین دلیل این بررسی به‌صورت پیش‌فرض **غیرفعال** است و فقط با
 * `PASSWORD_CHECK_UNCOMPROMISED=true` در `.env` فعال می‌شود — تصمیمی که
 * صراحتاً در بازبینی Revision 2 خواسته شد (Feature Flag + عدم وابستگی
 * اجباری به سرویس خارجی).
 *
 * PRE-BETA Alpha smoke-test adjustment — $min defaults to 10 (unchanged
 * for App\Http\Livewire\Profile\ChangePassword, App\Http\Livewire\Auth\
 * ResetPassword, App\Console\Commands\SeedOwnerCommand, and the API's
 * resetPassword()); only App\Http\Livewire\Auth\Register and
 * App\Http\Controllers\Api\AuthController::register() pass 8. mixedCase()/
 * numbers()/uncompromised() are unaffected either way — only the length
 * bound is now caller-configurable, and every existing caller that didn't
 * ask for a shorter minimum keeps the original 10-character bar exactly
 * as before.
 */
final class PasswordPolicy
{
    public static function rules(int $min = 10): Password
    {
        $rule = Password::min($min)->mixedCase()->numbers();

        if (config('koolbar.password_check_uncompromised')) {
            $rule = $rule->uncompromised();
        }

        return $rule;
    }
}
