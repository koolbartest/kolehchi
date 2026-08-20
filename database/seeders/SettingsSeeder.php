<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

/**
 * کلیدهای اولیه طبق DATA_MODEL_V1.md بخش 17. مقادیر فقط Default هستند و
 * از پنل Admin (SettingsManager) قابل تغییرند؛ هیچ مقدار تجاری Hard-code
 * در کد اپلیکیشن استفاده نمی‌شود.
 */
class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            'registration_fee_cad' => ['value' => 20, 'group' => 'verification', 'public' => false],
            'free_active_listings_per_month' => ['value' => 2, 'group' => 'listings', 'public' => false],
            'listing_default_expiry_days' => ['value' => 30, 'group' => 'listings', 'public' => false],
            'support_email' => ['value' => 'support@koolbarvancouver.com', 'group' => 'general', 'public' => true],
            'support_telegram_username' => ['value' => 'koolbarvancouver_support', 'group' => 'general', 'public' => true],
            // PERMANENT KOLEHCHI POLICY — website ads must never be
            // published to Telegram, under any circumstance (see
            // App\Services\Telegram\AdvertisementPublisher's docblock).
            // 'telegram_publish_enabled' deliberately no longer seeded: it
            // was never admin-editable (absent from
            // SettingsRegistry::EDITABLE_KEYS) and nothing in production
            // code reads it anymore — re-enabling ad publication now
            // requires an actual code change, not a settings row. A
            // leftover `telegram_publish_enabled` row in an existing
            // database is inert legacy data; it is intentionally not
            // deleted here (no destructive migration for a row nothing
            // reads).
            'maintenance_mode' => ['value' => false, 'group' => 'general', 'public' => true],
            // Phase 2 Slice 11C-A — پیش‌فرض خاموش طبق تصمیم Rollout؛ رجوع
            // به App\Services\AdvertisementEligibilityService.
            'advertisement_channel_membership_required' => ['value' => false, 'group' => 'listings', 'public' => false],
            'advertisement_monthly_limit_enabled' => ['value' => false, 'group' => 'listings', 'public' => false],
            'advertisement_registered_traveler_required' => ['value' => false, 'group' => 'listings', 'public' => false],
        ];

        foreach ($defaults as $key => $meta) {
            Setting::firstOrCreate(
                ['key' => $key],
                ['value_json' => $meta['value'], 'group' => $meta['group'], 'is_public' => $meta['public']]
            );
        }
    }
}
