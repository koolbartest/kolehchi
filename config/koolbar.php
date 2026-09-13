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

    /*
    |--------------------------------------------------------------------------
    | Koolbar Telegram → Kolehchi Import Bridge
    |--------------------------------------------------------------------------
    |
    | Secret مستقل برای ارتباط Server-to-Server بین Koolbar Vancouver Bot
    | و Kolehchi.
    |
    | اولویت با فایل خصوصی زیر است:
    |
    | storage/app/private/koolbar_import_bridge_secret
    |
    | اگر فایل وجود نداشته باشد، برای سازگاری قبلی از
    | KOOLBAR_IMPORT_BRIDGE_SECRET در Environment استفاده می‌شود.
    |
    | Secret هرگز نباید داخل Repository یا Public Web Root قرار بگیرد.
    |
    */
    'import_bridge' => [
        'secret' => (static function (): string {
            $secretFile = storage_path('app/private/koolbar_import_bridge_secret');

            if (is_file($secretFile) && is_readable($secretFile)) {
                return trim((string) file_get_contents($secretFile));
            }

            return trim((string) env('KOOLBAR_IMPORT_BRIDGE_SECRET', ''));
        })(),
    ],

    // Phase 12B-1: fallback listing duration (days) used by
    // AdvertisementService::calculateExpiresAt() for cargo/companion
    // advertisements with no travel_date to derive an expiration from.
    // Deliberately a plain code constant, not env()-backed (no new .env
    // variable) and not yet the DB-backed Setting `listing_default_expiry_days`
    // (already seeded for a later phase — see database/seeders/SettingsSeeder.php
    // and app/Support/SettingsRegistry.php) — this Slice is calculation-only
    // and not wired to any call site yet, so it does not need to be
    // admin-editable. Whether Slice 12B-2 should switch this to the existing
    // Setting instead of this config key is an open question for that Slice,
    // not decided here.
    'advertisements' => [
        'default_listing_duration_days' => 30,
    ],

    // Phase 13A: pending Contact Request lifetime (days), used by
    // App\Services\ContactRequestService::request() to compute expires_at.
    // Deliberately a plain code constant, not env()-backed (no new .env
    // variable), matching the exact pattern already established for
    // advertisements.default_listing_duration_days above.
    'contact_requests' => [
        'expiration_days' => 7,
    ],

    // Kolehchi registration redesign Slice 1: approved starting allowlist —
    // server-side, case-insensitive (App\Rules\AllowedEmailDomain). Not
    // admin-editable yet, unlike the reserved-username list; revisit if that
    // changes.
    'registration' => [
        'allowed_email_domains' => [
            'gmail.com',
            'yahoo.com',
            'icloud.com',
            'hotmail.com',
            'outlook.com',
        ],
    ],

    // Kolehchi traveler-review — server-side allowlist enforced by both
    // App\Http\Livewire\TravelerVerifications\Show (Livewire-level
    // validation, fast feedback) and independently re-checked inside
    // App\Services\TravelerVerificationDocumentService::upload() (never
    // trusts the caller's own validation alone, same convention as every
    // other Service in this app). max_size_kb deliberately generous enough
    // for a phone-camera photo or scanned PDF of an ID/passport/ticket,
    // while still bounding worst-case private-disk usage per document.
    'traveler_documents' => [
        'allowed_extensions' => ['pdf', 'jpg', 'jpeg', 'png'],
        'allowed_mime_types' => ['application/pdf', 'image/jpeg', 'image/png'],
        'max_size_kb' => 8192,
    ],
];