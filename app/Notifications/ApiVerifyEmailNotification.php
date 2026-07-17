<?php

namespace App\Notifications;

use Illuminate\Support\Facades\URL;

/**
 * رفع اشکال Revision 3 مورد ۵: پیام‌رسان پیش‌فرض Laravel (VerifyEmail) لینکی
 * می‌سازد که به Route وب `verification.verify` اشاره می‌کند — Routeای که
 * زیرمجموعه Middleware Group `auth` (Session وب) است. کاربری که فقط از
 * طریق API ثبت‌نام کرده (بدون Session وب) با کلیک روی آن لینک یا به صفحه
 * Login هدایت می‌شود یا خطا می‌گیرد؛ هرگز نمی‌تواند ایمیل خودش را تأیید کند.
 *
 * این کلاس دقیقاً همان الگوی مستندشده رسمی Laravel برای Customize کردن
 * VerificationUrl را دنبال می‌کند (override متد protected `verificationUrl`)
 * و فقط نام Route را به `api.verification.verify` تغییر می‌دهد — Routeای
 * که در routes/api.php ثبت شده و **فقط** به Middleware `signed` (نه
 * `auth:sanctum`) نیاز دارد؛ صحت لینک با امضای Laravel (مبتنی بر APP_KEY،
 * غیرقابل جعل) و تطبیق id/hash داخل خود Controller (نه با Session) تأیید
 * می‌شود. این دقیقاً همان سطح امنیتی لینک پیش‌فرض وب را حفظ می‌کند، بدون
 * وابستگی به وجود Session.
 *
 * رفع اشکال Revision 4 مورد ۱۲: این کلاس اکنون از
 * App\Notifications\VerifyEmailNotification (نسخه فارسی‌شده Phase 1، نه
 * VerifyEmail خام Laravel) Extend می‌شود تا متن ایمیل مسیر API هم دقیقاً
 * همان محتوای فارسی مسیر وب را داشته باشد — بدون تکرار کد، فقط
 * verificationUrl() (که مقصد لینک متفاوت API را می‌سازد) بازنویسی می‌شود.
 */
class ApiVerifyEmailNotification extends VerifyEmailNotification
{
    protected function verificationUrl($notifiable): string
    {
        $expireMinutes = (int) config('auth.verification.expire', 60);

        return URL::temporarySignedRoute(
            'api.verification.verify',
            now()->addMinutes($expireMinutes),
            [
                'id' => $notifiable->getKey(),
                'hash' => sha1($notifiable->getEmailForVerification()),
            ]
        );
    }
}
