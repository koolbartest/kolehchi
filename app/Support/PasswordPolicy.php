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
 */
final class PasswordPolicy
{
    public static function rules(): Password
    {
        $rule = Password::min(10)->mixedCase()->numbers();

        if (config('koolbar.password_check_uncompromised')) {
            $rule = $rule->uncompromised();
        }

        return $rule;
    }
}
