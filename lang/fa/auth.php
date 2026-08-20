<?php

return [
    // ثبت‌نام
    'register_title' => 'ثبت‌نام',
    'name' => 'نام',
    'username' => 'نام کاربری',
    'email' => 'ایمیل',
    'phone' => 'شماره تلفن',
    'password' => 'رمز عبور',
    'password_confirmation' => 'تکرار رمز عبور',
    'submit_register' => 'ثبت‌نام',
    'have_account' => 'حساب دارید؟',
    'login_link' => 'ورود',
    'email_domain_not_allowed' => 'در حال حاضر ثبت‌نام فقط با ایمیل gmail.com، yahoo.com، icloud.com، hotmail.com یا outlook.com امکان‌پذیر است.',
    'username_reserved' => 'این نام کاربری رزرو شده و قابل استفاده نیست.',
    'username_taken' => 'این نام کاربری قبلاً استفاده شده است.',
    'username_format_invalid' => 'نام کاربری فقط می‌تواند شامل حروف انگلیسی، عدد و _ باشد.',

    // ورود
    'login_title' => 'ورود',
    'remember_me' => 'مرا به‌خاطر بسپار',
    'submit_login' => 'ورود',
    'forgot_password' => 'فراموشی رمز عبور',
    'no_account' => 'حساب ندارید؟',
    'register_link' => 'ثبت‌نام',
    'invalid_credentials' => 'ایمیل یا رمز عبور نادرست است.',
    'too_many_attempts' => 'تعداد تلاش‌های ورود بیش از حد مجاز است. لطفاً :seconds ثانیه دیگر تلاش کنید.',
    'too_many_attempts_generic' => 'تعداد تلاش بیش از حد مجاز است.',
    'too_many_attempts_wait' => 'تعداد تلاش بیش از حد مجاز است؛ لطفاً :seconds ثانیه دیگر دوباره تلاش کنید.',
    'account_not_active' => 'حساب شما فعال نیست.',

    // فراموشی رمز عبور
    'forgot_password_title' => 'بازیابی رمز عبور',
    'send_reset_link' => 'ارسال لینک بازیابی',
    'reset_link_sent' => 'اگر ایمیل واردشده در سیستم موجود باشد، لینک بازیابی برای آن ارسال شد.',

    // تنظیم رمز جدید
    'reset_password_title' => 'تنظیم رمز عبور جدید',
    'new_password' => 'رمز عبور جدید',
    'submit_new_password' => 'ثبت رمز جدید',
    'invalid_reset_token' => 'لینک بازیابی نامعتبر یا منقضی‌شده است.',
    'invalid_verification_link' => 'لینک تأیید ایمیل نامعتبر است.',
    'unauthenticated' => 'برای این عملیات باید وارد شوید.',
    'confirm_loading' => 'در حال تأیید...',

    // تأیید ایمیل
    'verify_email_title' => 'تأیید ایمیل',
    'verify_email_body' => 'پیش از دسترسی کامل، لطفاً ایمیل خود را تأیید کنید. لینک تأیید به آدرس ایمیل شما ارسال شده است.',
    'resend_verification' => 'ارسال مجدد لینک تأیید',
    'verification_link_sent' => 'لینک تأیید جدید ارسال شد.',
    'logout' => 'خروج از حساب',

    // Password Confirmation (Re-authentication)
    'confirm_password_title' => 'تأیید رمز عبور',
    'confirm_password_body' => 'برای ادامه این عملیات حساس، لطفاً رمز عبور فعلی خود را دوباره وارد کنید.',
    'confirm' => 'تأیید',
    'password_incorrect' => 'رمز عبور واردشده نادرست است.',

    // وضعیت حساب / دسترسی
    'account_suspended_or_banned' => 'حساب شما به‌دلیل تعلیق یا مسدودیت اجازه انجام این عملیات را ندارد.',
    'admin_access_denied' => 'دسترسی به پنل مدیریت مجاز نیست.',
    // متن ایمیل تأیید حساب (Notification) — رفع اشکال Revision 4 مورد ۱۲:
    // قبلاً این ایمیل از قالب پیش‌فرض انگلیسی Laravel استفاده می‌کرد. ساختار
    // این کلیدها عمداً موازی و هم‌نام با پیام‌های استاندارد Laravel است تا
    // معادل انگلیسی (لغزفایل lang/en/auth.php) بدون تغییر کد PHP در آینده
    // به‌سادگی قابل فعال‌سازی باشد (فقط با تغییر Locale فعال برنامه).
    'verify_email_mail_subject' => 'تأیید آدرس ایمیل',
    'verify_email_mail_greeting' => 'سلام!',
    'verify_email_mail_line1' => 'لطفاً برای تأیید آدرس ایمیل خود روی دکمه زیر کلیک کنید.',
    'verify_email_mail_action' => 'تأیید آدرس ایمیل',
    'verify_email_mail_line2' => 'اگر شما این حساب را نساخته‌اید، نیازی به هیچ اقدامی نیست.',
    'verify_email_mail_salutation' => 'با احترام،',

    // متن ایمیل بازیابی رمز عبور (Notification).
    'reset_password_mail_subject' => 'اعلان بازیابی رمز عبور',
    'reset_password_mail_greeting' => 'سلام!',
    'reset_password_mail_line1' => 'این ایمیل به این دلیل برای شما ارسال شده که درخواست بازیابی رمز عبور برای حساب شما ثبت شده است.',
    'reset_password_mail_action' => 'بازیابی رمز عبور',
    'reset_password_mail_line2' => 'این لینک بازیابی رمز عبور تا :count دقیقه دیگر منقضی می‌شود.',
    'reset_password_mail_line3' => 'اگر شما درخواست بازیابی رمز عبور نداده‌اید، نیازی به هیچ اقدامی نیست.',
    'reset_password_mail_salutation' => 'با احترام،',
];
