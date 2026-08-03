<?php

namespace Database\Seeders;

use App\Models\TelegramDestination;
use Illuminate\Database\Seeder;

/**
 * Phase 17E-B — seeds exactly one `is_default` TelegramDestination row,
 * copied from the current `koolbar.telegram.chat_id_*` config values at
 * seed time, so the database starts out byte-identical to the pre-existing
 * env configuration. Idempotent via firstOrCreate (mirrors
 * database/seeders/SettingsSeeder's exact convention) — safe to run
 * repeatedly; an existing row is never overwritten by a later run, so a
 * value changed directly on the row afterward (e.g. by a future admin UI)
 * is never silently reset by re-seeding.
 */
class TelegramDestinationsSeeder extends Seeder
{
    public function run(): void
    {
        TelegramDestination::firstOrCreate(
            ['code' => 'default'],
            [
                'label' => 'Default',
                'chat_id_group' => config('koolbar.telegram.chat_id_group'),
                'chat_id_channel' => config('koolbar.telegram.chat_id_channel'),
                'is_default' => true,
            ]
        );
    }
}
