<?php

/**
 * Phase 15C — رابط کاربری ثبت نظر توسط شرکت‌کننده. متن‌های قابل‌مشاهده کاربر
 * برای ثبت نظر درباره یک تعامل تکمیل‌شده از طریق
 * App\Services\ReviewService::submit()، فراخوانی‌شده از
 * App\Http\Livewire\Interactions\MyInteractions::submitReview(). هر کلید یا
 * به یک وضعیت رابط کاربری (برچسب/دکمه/پیام موفقیت) یا به یک مقدار
 * App\Exceptions\Review\ReviewException::$reason مربوط است — هرگز پیام خام
 * Exception، و هرگز هیچ جزئیات تلفن/تلگرام/مدرک هویتی.
 */
return [
    'open_button' => 'ثبت نظر',
    'rating_label' => 'امتیاز',
    'rating_placeholder' => 'یک امتیاز انتخاب کنید',
    'body_label' => 'توضیحات (اختیاری)',
    'body_placeholder' => 'تجربه خود را شرح دهید (اختیاری، حداکثر ۲۰۰۰ نویسه)...',
    'submit_button' => 'ثبت نظر',
    'cancel_button' => 'انصراف',

    'your_review_label' => 'نظر شما',
    'review_about_you_label' => 'نظر درباره شما',
    'rating_summary' => ':rating از ۵',
    'submitted_at_label' => 'تاریخ ثبت',

    'submit_success' => 'با تشکر، نظر شما ثبت شد.',
    'not_authorized' => 'شما اجازه ثبت نظر برای این تعامل را ندارید.',
    'interaction_not_found' => 'این تعامل دیگر در دسترس نیست.',
    'interaction_not_completed' => 'ثبت نظر فقط پس از تکمیل تعامل امکان‌پذیر است.',
    'duplicate_review' => 'شما قبلاً برای این تعامل نظر ثبت کرده‌اید.',
    'rating_invalid' => 'لطفاً امتیازی بین ۱ تا ۵ انتخاب کنید.',
    'body_invalid' => 'لطفاً توضیحات را به حداکثر ۲۰۰۰ نویسه کاهش دهید.',
];
