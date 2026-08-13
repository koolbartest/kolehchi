<?php

/**
 * Phase 13B — متن‌های قابل‌مشاهده کاربر برای ثبت درخواست تماس. Phase 13C-2
 * صفحات صندوق ورودی/خروجی (دریافتی/ارسالی) و اکشن‌های چرخه حیات
 * accept/decline/cancel را اضافه می‌کند. Phase 13D جریان نمایش اطلاعات
 * تماس مجاز برای یک درخواست پذیرفته‌شده را اضافه می‌کند. هر کلید یا به یک
 * وضعیت رابط کاربری (دکمه/موفقیت/در انتظار/برچسب وضعیت) یا به یک مقدار
 * ContactRequestException::$reason که App\Services\ContactRequestService
 * (Phase 13A/13C-1) پرتاب می‌کند مربوط است — هرگز پیام خام Exception، و
 * هرگز هیچ جزئیات تلفن/تلگرام. استثنا همین دو کلید است:
 * 'contact_phone_label'/'contact_telegram_label' فقط برچسب‌اند — مقدار
 * واقعی تلفن/تلگرام همیشه جداگانه توسط View از خروجی
 * ContactRequestService::releasedContact() درج می‌شود، نه این‌که خودش در
 * فایل ترجمه ذخیره شده باشد.
 */
return [
    'request_button' => 'درخواست تماس',
    'login_to_request' => 'برای درخواست تماس وارد شوید',
    'success' => 'درخواست تماس شما ارسال شد.',
    'already_pending' => 'شما یک درخواست تماس در انتظار برای این آگهی دارید.',
    'not_authorized' => 'شما اجازه انجام این عملیات را برای این درخواست تماس ندارید.',
    'advertisement_not_found' => 'این آگهی دیگر در دسترس نیست.',
    'advertisement_not_available' => 'این آگهی دیگر در دسترس نیست.',
    'duplicate_pending_request' => 'شما یک درخواست تماس در انتظار برای این آگهی دارید.',
    'not_pending' => 'این درخواست تماس دیگر قابل تغییر نیست.',
    'expired' => 'این درخواست تماس منقضی شده و دیگر قابل تغییر نیست.',
    'blocked' => 'این عملیات بین شما و این کاربر در دسترس نیست.',

    'received_title' => 'درخواست‌های تماس دریافتی',
    'sent_title' => 'درخواست‌های تماس ارسالی',
    'received_empty' => 'هنوز هیچ درخواست تماسی دریافت نکرده‌اید.',
    'sent_empty' => 'هنوز هیچ درخواست تماسی ارسال نکرده‌اید.',
    'advertisement_unavailable' => 'این آگهی دیگر در دسترس نیست.',
    'unknown_user' => 'کاربر ناشناس',
    'requested_by' => 'درخواست‌دهنده: :name',
    'request_sent_to' => 'ارسال‌شده به: :name',

    'status_pending' => 'در انتظار',
    'status_accepted' => 'پذیرفته‌شده',
    'status_declined' => 'ردشده',
    'status_cancelled' => 'لغوشده',
    'status_expired' => 'منقضی‌شده',

    'accept_button' => 'پذیرفتن',
    'decline_button' => 'رد کردن',
    'cancel_button' => 'لغو',
    'accept_success' => 'درخواست تماس پذیرفته شد.',
    'decline_success' => 'درخواست تماس رد شد.',
    'cancel_success' => 'درخواست تماس لغو شد.',

    'reveal_button' => 'نمایش اطلاعات تماس',
    'contact_details_title' => 'اطلاعات تماس',
    'contact_phone_label' => 'تلفن',
    'contact_telegram_label' => 'تلگرام',
    'contact_email_label' => 'ایمیل',
    'no_contact_method_available' => 'صاحب آگهی هیچ روش تماسی را برای این درخواست در دسترس قرار نداده است.',
];
