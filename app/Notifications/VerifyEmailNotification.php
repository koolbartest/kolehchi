<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * رفع اشکال Revision 4 مورد ۱۲: قالب پیش‌فرض `Illuminate\Auth\Notifications\VerifyEmail`
 * همیشه انگلیسی است (متن‌های آن با `Illuminate\Support\Facades\Lang::get()`
 * روی رشته‌های ثابت انگلیسی ساخته می‌شوند، نه از فایل‌های ترجمه پروژه).
 * این کلاس همان ساختار رسمی Laravel برای Customize کردن محتوای ایمیل را
 * دنبال می‌کند (override متد protected `buildMailMessage`) اما متن را از
 * `lang/{locale}/auth.php` می‌خواند.
 *
 * «ساختار انگلیسی آینده باقی بماند»: چون این کلاس مستقیماً از `__()`
 * استفاده می‌کند (نه رشته فارسی Hard-code‌شده)، و `lang/en/auth.php` هم
 * از قبل معادل کامل همین کلیدها را دارد (رجوع به Revision 4 مورد ۱)،
 * فعال‌سازی نسخه انگلیسی در آینده فقط با تغییر Locale فعال برنامه ممکن
 * است — بدون هیچ تغییر کد.
 *
 * این کلاس مسیر ارسال WEB است (از طریق User::sendEmailVerificationNotification()
 * — رجوع به همان متد در App\Models\User). مسیر API (که به Session وب
 * نیاز ندارد) از App\Notifications\ApiVerifyEmailNotification استفاده
 * می‌کند که برای جلوگیری از تکرار متن ایمیل، از همین کلاس Extend شده و
 * فقط verificationUrl() را بازنویسی می‌کند.
 */
class VerifyEmailNotification extends VerifyEmail
{
    protected function buildMailMessage($url): MailMessage
    {
        return (new MailMessage)
            ->subject(__('auth.verify_email_mail_subject'))
            ->greeting(__('auth.verify_email_mail_greeting'))
            ->line(__('auth.verify_email_mail_line1'))
            ->action(__('auth.verify_email_mail_action'), $url)
            ->line(__('auth.verify_email_mail_line2'))
            ->salutation(__('auth.verify_email_mail_salutation'));
    }
}
