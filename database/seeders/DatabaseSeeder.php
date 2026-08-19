<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Phase 1 seed: نقش‌ها/مجوزها + تنظیمات پایه.
 * Owner از طریق DatabaseSeeder ساخته نمی‌شود (طبق سند منبع: «Seed کردن Owner
 * اولیه از Environment Variable یا command امن، نه اطلاعات Hard-coded»)؛
 * از دستور `php artisan koolbar:seed-owner` استفاده کنید (رجوع به README.md).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            SettingsSeeder::class,
            TelegramDestinationsSeeder::class,
            ReservedUsernameSeeder::class,
        ]);
    }
}
