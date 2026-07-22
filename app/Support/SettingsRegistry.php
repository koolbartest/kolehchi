<?php

namespace App\Support;

/**
 * Whitelist صریح کلیدهای Settings قابل‌ویرایش در Phase 1 + نقش‌های مجاز
 * برای هر کلید. رفع اشکال گزارش‌شده در بازبینی Revision 1: قبلاً هر
 * Admin می‌توانست هر کلید دلخواهی را (از جمله کلیدهای رزروشده برای فازهای
 * بعد مثل registration_fee_cad) از طریق API ایجاد یا تغییر دهد.
 *
 * کلیدهایی مثل registration_fee_cad، free_active_listings_per_month،
 * listing_default_expiry_days و telegram_publish_enabled در Phase 1 فقط
 * Seed می‌شوند (برای استفاده در فازهای بعد) اما از طریق UI/API این فاز
 * قابل تغییر نیستند — عمداً در فهرست زیر نیستند.
 */
final class SettingsRegistry
{
    /**
     * key => فهرست نقش‌هایی که اجازه تغییر آن کلید را دارند.
     */
    public const EDITABLE_KEYS = [
        'support_email' => ['owner', 'super_admin', 'admin'],
        'support_telegram_username' => ['owner', 'super_admin', 'admin'],
        // حساس: طبق ماتریس نقش‌ها فقط Owner/Super Admin به تنظیمات کلان دسترسی دارند.
        'maintenance_mode' => ['owner', 'super_admin'],
        // Phase 2 Slice 11C-A — سه قید مستقل و پیش‌فرض خاموش
        // App\Services\AdvertisementEligibilityService؛ رجوع به docblock
        // آن کلاس. هر سه فقط Owner/Super Admin (هم‌ردیف maintenance_mode)
        // چون تغییرشان مستقیماً رفتار ساخت آگهی در هر سه کانال (وب/API/
        // تلگرام) را تحت تأثیر قرار می‌دهد.
        'advertisement_channel_membership_required' => ['owner', 'super_admin'],
        'advertisement_monthly_limit_enabled' => ['owner', 'super_admin'],
        'advertisement_registered_traveler_required' => ['owner', 'super_admin'],
    ];

    /**
     * کلیدهای «حساس» که علاوه بر Authorization به Re-authentication
     * (Password Confirmation) هم نیاز دارند.
     */
    public const SENSITIVE_KEYS = ['maintenance_mode'];

    public static function isKeyEditable(string $key): bool
    {
        return array_key_exists($key, self::EDITABLE_KEYS);
    }

    public static function allowedRoles(string $key): array
    {
        return self::EDITABLE_KEYS[$key] ?? [];
    }

    public static function canEdit(string $key, array $actorRoles): bool
    {
        if (! self::isKeyEditable($key)) {
            return false;
        }

        return count(array_intersect($actorRoles, self::allowedRoles($key))) > 0;
    }

    public static function isSensitive(string $key): bool
    {
        return in_array($key, self::SENSITIVE_KEYS, true);
    }

    /**
     * قواعد Validation اختصاصی هر کلید (رفع اشکال Revision 3 مورد ۲: قبلاً
     * API Endpoint هر مقداری را با فقط `required` می‌پذیرفت، مستقل از نوع
     * واقعی کلید). این قواعد هم در SettingController (API) و هم در
     * SettingsManager (Livewire وب) استفاده می‌شوند تا دو منبع validation
     * غیرهم‌راستا نداشته باشیم.
     *
     * فرمت Telegram Username طبق قواعد رسمی تلگرام: با حرف شروع شود،
     * فقط حروف/عدد/زیرخط، طول ۵ تا ۳۲ کاراکتر.
     */
    public static function rules(string $key): array
    {
        return match ($key) {
            'support_email' => ['required', 'email', 'max:255'],
            'support_telegram_username' => [
                'nullable',
                'string',
                'regex:/^[A-Za-z][A-Za-z0-9_]{4,31}$/',
            ],
            'maintenance_mode' => ['required', 'boolean'],
            'advertisement_channel_membership_required' => ['required', 'boolean'],
            'advertisement_monthly_limit_enabled' => ['required', 'boolean'],
            'advertisement_registered_traveler_required' => ['required', 'boolean'],
            default => ['required'],
        };
    }
}
