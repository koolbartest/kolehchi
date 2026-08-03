<?php

namespace Tests\Feature\Telegram;

use App\Models\TelegramDestination;
use Database\Seeders\TelegramDestinationsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 17E-B — coverage for TelegramDestination::resolveDefault()/
 * resolveChatId() (the seeded-row vs config-fallback resolution every
 * caller in this project now goes through) and for
 * TelegramDestinationsSeeder's own idempotency. Whether
 * PublishAdvertisementToTelegramJob/ChannelMembershipChecker actually call
 * through this resolution correctly is covered separately in their own
 * test files — these tests only cover the resolution logic itself in
 * isolation.
 */
class TelegramDestinationTest extends TestCase
{
    use RefreshDatabase;

    // -----------------------------------------------------------------
    // resolveDefault()
    // -----------------------------------------------------------------

    public function test_resolve_default_returns_null_when_no_row_exists(): void
    {
        $this->assertNull(TelegramDestination::resolveDefault());
    }

    public function test_resolve_default_returns_the_is_default_row(): void
    {
        $destination = TelegramDestination::create([
            'code' => 'default',
            'label' => 'Default',
            'chat_id_group' => '-1001',
            'chat_id_channel' => '-1002',
            'is_default' => true,
        ]);

        $this->assertTrue(TelegramDestination::resolveDefault()->is($destination));
    }

    public function test_resolve_default_ignores_a_non_default_row(): void
    {
        TelegramDestination::create([
            'code' => 'other',
            'label' => 'Other',
            'chat_id_group' => '-2001',
            'chat_id_channel' => '-2002',
            'is_default' => false,
        ]);

        $this->assertNull(TelegramDestination::resolveDefault());
    }

    // -----------------------------------------------------------------
    // resolveChatId() — DB value used when present
    // -----------------------------------------------------------------

    public function test_resolve_chat_id_uses_the_default_rows_group_value(): void
    {
        config(['koolbar.telegram.chat_id_group' => '-9999']);
        TelegramDestination::create([
            'code' => 'default',
            'label' => 'Default',
            'chat_id_group' => '-1001',
            'chat_id_channel' => '-1002',
            'is_default' => true,
        ]);

        // The DB value wins even though config holds a different value —
        // proves this is not merely "config still decides".
        $this->assertSame('-1001', TelegramDestination::resolveChatId('group'));
    }

    public function test_resolve_chat_id_uses_the_default_rows_channel_value(): void
    {
        config(['koolbar.telegram.chat_id_channel' => '-9999']);
        TelegramDestination::create([
            'code' => 'default',
            'label' => 'Default',
            'chat_id_group' => '-1001',
            'chat_id_channel' => '-1002',
            'is_default' => true,
        ]);

        $this->assertSame('-1002', TelegramDestination::resolveChatId('channel'));
    }

    // -----------------------------------------------------------------
    // resolveChatId() — config fallback when no row exists at all
    // -----------------------------------------------------------------

    public function test_resolve_chat_id_falls_back_to_config_when_no_default_row_exists(): void
    {
        config([
            'koolbar.telegram.chat_id_group' => '-5001',
            'koolbar.telegram.chat_id_channel' => '-5002',
        ]);

        $this->assertSame('-5001', TelegramDestination::resolveChatId('group'));
        $this->assertSame('-5002', TelegramDestination::resolveChatId('channel'));
    }

    public function test_resolve_chat_id_returns_null_when_neither_source_has_a_value(): void
    {
        config([
            'koolbar.telegram.chat_id_group' => null,
            'koolbar.telegram.chat_id_channel' => null,
        ]);

        $this->assertNull(TelegramDestination::resolveChatId('group'));
        $this->assertNull(TelegramDestination::resolveChatId('channel'));
    }

    // -----------------------------------------------------------------
    // resolveChatId() — per-field fallback when the row exists but one
    // column is null
    // -----------------------------------------------------------------

    public function test_resolve_chat_id_falls_back_to_config_per_field_when_the_row_is_missing_one_value(): void
    {
        config([
            'koolbar.telegram.chat_id_group' => '-5001',
            'koolbar.telegram.chat_id_channel' => '-5002',
        ]);
        TelegramDestination::create([
            'code' => 'default',
            'label' => 'Default',
            'chat_id_group' => '-1001',
            'chat_id_channel' => null,
            'is_default' => true,
        ]);

        $this->assertSame('-1001', TelegramDestination::resolveChatId('group'));
        // Row exists but its own channel value is null — falls back to
        // config for this field only, independent of the group field.
        $this->assertSame('-5002', TelegramDestination::resolveChatId('channel'));
    }

    public function test_resolve_chat_id_returns_an_unrecognized_destination_as_null(): void
    {
        config(['koolbar.telegram.chat_id_group' => '-5001']);

        $this->assertNull(TelegramDestination::resolveChatId('not-a-real-destination'));
    }

    // -----------------------------------------------------------------
    // TelegramDestinationsSeeder
    // -----------------------------------------------------------------

    public function test_seeder_creates_exactly_one_default_row_from_config(): void
    {
        config([
            'koolbar.telegram.chat_id_group' => '-7001',
            'koolbar.telegram.chat_id_channel' => '-7002',
        ]);

        (new TelegramDestinationsSeeder)->run();

        $this->assertSame(1, TelegramDestination::query()->count());
        $destination = TelegramDestination::query()->where('code', 'default')->first();
        $this->assertNotNull($destination);
        $this->assertTrue($destination->is_default);
        $this->assertSame('-7001', $destination->chat_id_group);
        $this->assertSame('-7002', $destination->chat_id_channel);
    }

    public function test_seeder_is_idempotent_and_never_overwrites_an_existing_row(): void
    {
        config([
            'koolbar.telegram.chat_id_group' => '-7001',
            'koolbar.telegram.chat_id_channel' => '-7002',
        ]);
        (new TelegramDestinationsSeeder)->run();

        // Simulates an operator having since changed the row directly
        // (e.g. via a future admin UI) — re-seeding must never reset it.
        $destination = TelegramDestination::query()->where('code', 'default')->first();
        $destination->forceFill(['chat_id_group' => '-8001'])->save();

        config(['koolbar.telegram.chat_id_group' => '-9999']);
        (new TelegramDestinationsSeeder)->run();

        $this->assertSame(1, TelegramDestination::query()->count());
        $this->assertSame('-8001', $destination->fresh()->chat_id_group);
    }
}
