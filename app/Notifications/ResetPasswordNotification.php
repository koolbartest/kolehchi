<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * رفع اشکال Revision 4 مورد ۱۲: قالب پیش‌فرض `Illuminate\Auth\Notifications\ResetPassword`
 * همیشه انگلیسی است. این کلاس همان الگوی رسمی Laravel (override متد
 * protected `buildMailMessage`) را دنبال می‌کند و متن را از
 * `lang/{locale}/auth.php` می‌خواند — با همان استدلال «ساختار انگلیسی
 * آینده باقی بماند» که در docblock App\Notifications\VerifyEmailNotification
 * توضیح داده شده (فعال‌سازی نسخه انگلیسی فقط با تغییر Locale ممکن است).
 *
 * این کلاس هم برای مسیر وب و هم API استفاده می‌شود (یک نقطه واحد): چون
 * `Illuminate\Auth\Passwords\CanResetPassword::sendPasswordResetNotification()`
 * (override شده در App\Models\User) توسط `Password::sendResetLink()`
 * فراخوانی می‌شود که خودش از هر دو
 * App\Http\Livewire\Auth\ForgotPassword (وب) و
 * App\Http\Controllers\Api\AuthController::forgotPassword() (API) به
 * یک شکل استفاده می‌شود — برخلاف Email Verification که وب/API دو
 * پیام‌رسان جدا با URL متفاوت دارند، اینجا هر دو مسیر از همان لینک/فرم
 * Reset مشترک (`ResetPassword` Livewire Component، Route نام‌گذاری‌شده
 * `password.reset`) استفاده می‌کنند، پس نیازی به دو کلاس جدا نیست.
 */
class ResetPasswordNotification extends ResetPassword
{
    protected function buildMailMessage($url): MailMessage
    {
        return (new MailMessage)
            ->subject(__('auth.reset_password_mail_subject'))
            ->greeting(__('auth.reset_password_mail_greeting'))
            ->line(__('auth.reset_password_mail_line1'))
            ->action(__('auth.reset_password_mail_action'), $url)
            ->line(__('auth.reset_password_mail_line2', [
                'count' => config('auth.passwords.'.config('auth.defaults.passwords', 'users').'.expire', 60),
            ]))
            ->line(__('auth.reset_password_mail_line3'))
            ->salutation(__('auth.reset_password_mail_salutation'));
    }
}
