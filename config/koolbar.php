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

    // Phase 2 Slice 11A: bot_token/bot_username/webhook_secret اکنون واقعاً
    // مصرف می‌شوند (App\Services\Telegram\TelegramClient،
    // VerifyTelegramWebhookSecret، TelegramSetWebhookCommand). chat_id_group/
    // chat_id_channel هنوز مصرف‌کننده‌ای ندارند — برای انتشار خودکار آگهی
    // در Slice 11E رزرو شده‌اند.
    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'bot_username' => env('TELEGRAM_BOT_USERNAME'),
        'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
        'chat_id_group' => env('TELEGRAM_CHAT_ID_GROUP'),
        'chat_id_channel' => env('TELEGRAM_CHAT_ID_CHANNEL'),
    ],
];
