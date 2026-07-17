<?php

/**
 * تنظیمات اختصاصی Koolbar Vancouver که به Environment Variable نیاز دارند
 * و نباید مستقیم در کد Hard-code شوند.
 */
return [
    'owner_email' => env('OWNER_EMAIL'),
    'owner_name' => env('OWNER_NAME'),

    // پیش‌فرض false: رجوع به App\Support\PasswordPolicy برای توضیح کامل دلیل.
    'password_check_uncompromised' => env('PASSWORD_CHECK_UNCOMPROMISED', false),

    // فقط برای Phase 7 آماده‌سازی شده؛ در Phase 1 استفاده نمی‌شود.
    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'chat_id_group' => env('TELEGRAM_CHAT_ID_GROUP'),
        'chat_id_channel' => env('TELEGRAM_CHAT_ID_CHANNEL'),
    ],
];
