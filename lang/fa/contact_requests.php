<?php

/**
 * Phase 13B — متن‌های قابل‌مشاهده کاربر برای ثبت درخواست تماس. هر کلید یا
 * به یک وضعیت رابط کاربری (دکمه/موفقیت/در انتظار) یا به یک مقدار
 * ContactRequestException::$reason که App\Services\ContactRequestService::request()
 * (Phase 13A) پرتاب می‌کند مربوط است — هرگز پیام خام Exception، و هرگز هیچ
 * جزئیات تلفن/تلگرام.
 */
return [
    'request_button' => 'درخواست تماس',
    'login_to_request' => 'برای درخواست تماس وارد شوید',
    'success' => 'درخواست تماس شما ارسال شد.',
    'already_pending' => 'شما یک درخواست تماس در انتظار برای این آگهی دارید.',
    'not_authorized' => 'شما نمی‌توانید برای این آگهی درخواست تماس ثبت کنید.',
    'advertisement_not_found' => 'این آگهی دیگر در دسترس نیست.',
    'advertisement_not_available' => 'این آگهی دیگر در دسترس نیست.',
    'duplicate_pending_request' => 'شما یک درخواست تماس در انتظار برای این آگهی دارید.',
];
