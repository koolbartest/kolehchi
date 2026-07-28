<?php

/**
 * Phase 14C — متن‌های قابل‌مشاهده کاربر برای صفحه یکپارچه «تعاملات من»
 * (App\Http\Livewire\Interactions\MyInteractions). هر کلید یا به یک وضعیت
 * رابط کاربری (دکمه/برچسب وضعیت/برچسب زمان) یا به یک مقدار
 * App\Exceptions\Interaction\InteractionException::$reason که
 * App\Services\InteractionService (Phase 14B) پرتاب می‌کند مربوط است —
 * هرگز پیام خام Exception، و هرگز هیچ جزئیات تلفن/تلگرام (مدل Interaction
 * اصلاً چنین ستونی ندارد).
 */
return [
    'page_title' => 'تعاملات من',
    'empty' => 'هنوز هیچ تعاملی ندارید.',
    'advertisement_unavailable' => 'این آگهی دیگر در دسترس نیست.',
    'unknown_user' => 'کاربر ناشناس',

    'role_owner' => 'شما صاحب آگهی هستید',
    'role_requester' => 'شما درخواست‌دهنده هستید',
    'counterparty_label' => 'طرف مقابل: :name',

    'status_active' => 'فعال',
    'status_completed' => 'تکمیل‌شده',
    'status_disputed' => 'دارای اختلاف',
    'status_cancelled' => 'لغوشده',

    'created_at_label' => 'شروع',
    'own_confirmed_at_label' => 'تأیید شما در تاریخ',
    'other_confirmed_at_label' => 'تأیید طرف مقابل در تاریخ',
    'completed_at_label' => 'تکمیل در تاریخ',
    'disputed_at_label' => 'اختلاف در تاریخ',
    'cancelled_at_label' => 'لغو در تاریخ',
    'dispute_reason_label' => 'دلیل اختلاف',

    'confirm_button' => 'تأیید',
    'cancel_button' => 'لغو',
    'dispute_open_button' => 'باز کردن اختلاف',
    'dispute_submit_button' => 'ثبت اختلاف',
    'dispute_form_cancel_button' => 'بستن',
    'dispute_reason_input_label' => 'دلیل اختلاف',
    'dispute_reason_placeholder' => 'مشکل پیش‌آمده را شرح دهید (۱۰ تا ۱۰۰۰ نویسه)...',

    'confirm_success' => 'تأیید شما ثبت شد.',
    'cancel_success' => 'تعامل لغو شد.',
    'dispute_success' => 'اختلاف ثبت شد.',

    'not_authorized' => 'شما اجازه انجام این عملیات را برای این تعامل ندارید.',
    'not_active' => 'این تعامل دیگر قابل تغییر نیست.',
    'confirmation_exists' => 'چون یکی از طرفین قبلاً تأیید کرده، این تعامل دیگر قابل لغو نیست.',
    'dispute_requires_prior_confirmation' => 'اختلاف فقط پس از تأیید یکی از طرفین قابل ثبت است.',
    'dispute_reason_invalid' => 'لطفاً دلیلی بین ۱۰ تا ۱۰۰۰ نویسه برای اختلاف وارد کنید.',
];
