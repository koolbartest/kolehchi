<?php

namespace Tests\Feature\Jobs;

use App\Jobs\PublishAdvertisementToTelegramJob;
use App\Models\Advertisement;
use App\Models\Setting;
use App\Models\TelegramDestination;
use App\Models\User;
use App\Services\Telegram\AdvertisementPublisher;
use App\Services\Telegram\TelegramClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Phase 2 Slice 11E-1 — coverage for PublishAdvertisementToTelegramJob's
 * own execution behavior (per-destination fail-open, message content, no
 * sensitive information, Telegram API failure handling). This class is
 * retained-but-unreachable legacy code (PERMANENT KOLEHCHI POLICY — see
 * App\Services\Telegram\AdvertisementPublisher's docblock): nothing in
 * production ever dispatches it anymore, but its own execution logic is
 * still exercised directly here in case it is ever needed again. The
 * dispatch-level permanent-disable itself is covered below and, more
 * centrally, in
 * tests/Feature/Advertisement/AdvertisementNeverPublishesToTelegramTest.php.
 */
class PublishAdvertisementToTelegramJobTest extends TestCase
{
    use RefreshDatabase;

    private function publishedAdvertisement(array $overrides = []): Advertisement
    {
        return Advertisement::factory()->published()->create($overrides);
    }

    private function job(int $advertisementId, string $destination): PublishAdvertisementToTelegramJob
    {
        return new PublishAdvertisementToTelegramJob($advertisementId, $destination, 'published');
    }

    // -----------------------------------------------------------------
    // Missing destination config — fail open, per destination only
    // -----------------------------------------------------------------

    public function test_missing_group_chat_id_skips_the_group_destination_without_throwing(): void
    {
        Http::fake();
        config(['koolbar.telegram.chat_id_group' => null]);
        $advertisement = $this->publishedAdvertisement();

        $this->job($advertisement->id, 'group')->handle(app(TelegramClient::class));

        Http::assertNothingSent();
    }

    public function test_missing_channel_chat_id_does_not_prevent_the_group_destination_from_sending(): void
    {
        Http::fake();
        config([
            'koolbar.telegram.chat_id_group' => '-1001',
            'koolbar.telegram.chat_id_channel' => null,
        ]);
        $advertisement = $this->publishedAdvertisement();

        $this->job($advertisement->id, 'group')->handle(app(TelegramClient::class));
        $this->job($advertisement->id, 'channel')->handle(app(TelegramClient::class));

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['chat_id'] === -1001);
    }

    // -----------------------------------------------------------------
    // Phase 17E-B — resolves via the seeded TelegramDestination default
    // row when present, falling back to config exactly as before when it
    // is not (proving the rest of this file's config-only tests above
    // still exercise the unchanged fallback path with zero test changes).
    // -----------------------------------------------------------------

    public function test_uses_the_seeded_default_destinations_chat_id_over_config(): void
    {
        Http::fake();
        config(['koolbar.telegram.chat_id_group' => '-9999']);
        TelegramDestination::create([
            'code' => 'default',
            'label' => 'Default',
            'chat_id_group' => '-1001',
            'chat_id_channel' => null,
            'is_default' => true,
        ]);
        $advertisement = $this->publishedAdvertisement();

        $this->job($advertisement->id, 'group')->handle(app(TelegramClient::class));

        Http::assertSent(fn ($request) => $request['chat_id'] === -1001);
    }

    public function test_falls_back_to_config_for_a_destination_missing_on_the_default_row(): void
    {
        Http::fake();
        config(['koolbar.telegram.chat_id_channel' => '-2002']);
        TelegramDestination::create([
            'code' => 'default',
            'label' => 'Default',
            'chat_id_group' => '-1001',
            'chat_id_channel' => null,
            'is_default' => true,
        ]);
        $advertisement = $this->publishedAdvertisement();

        $this->job($advertisement->id, 'channel')->handle(app(TelegramClient::class));

        Http::assertSent(fn ($request) => $request['chat_id'] === -2002);
    }

    // -----------------------------------------------------------------
    // Advertisement missing or no longer published by execution time
    // -----------------------------------------------------------------

    public function test_deleted_advertisement_sends_nothing(): void
    {
        Http::fake();
        config(['koolbar.telegram.chat_id_group' => '-1001']);
        $advertisement = $this->publishedAdvertisement();
        $id = $advertisement->id;
        $advertisement->forceDelete();

        $this->job($id, 'group')->handle(app(TelegramClient::class));

        Http::assertNothingSent();
    }

    public function test_advertisement_no_longer_published_sends_nothing(): void
    {
        Http::fake();
        config(['koolbar.telegram.chat_id_group' => '-1001']);
        $advertisement = $this->publishedAdvertisement(['status' => Advertisement::STATUS_SUSPENDED]);

        $this->job($advertisement->id, 'group')->handle(app(TelegramClient::class));

        Http::assertNothingSent();
    }

    // -----------------------------------------------------------------
    // Successful broadcast — content and no sensitive information
    // -----------------------------------------------------------------

    public function test_successful_broadcast_sends_to_the_configured_chat_id_with_no_owner_information(): void
    {
        Http::fake();
        config(['koolbar.telegram.chat_id_group' => '-1001']);
        $owner = User::factory()->create(['email' => 'owner-secret@example.com']);
        $advertisement = $this->publishedAdvertisement(['user_id' => $owner->id, 'title' => 'Cargo to Tehran']);

        $this->job($advertisement->id, 'group')->handle(app(TelegramClient::class));

        Http::assertSent(function ($request) use ($advertisement, $owner) {
            return $request['chat_id'] === -1001
                && str_contains($request['text'], (string) $advertisement->id)
                && str_contains($request['text'], 'Cargo to Tehran')
                && ! str_contains($request['text'], $owner->email);
        });
    }

    // -----------------------------------------------------------------
    // Telegram API rejection (ok:false) — logged, not retried, no throw
    // -----------------------------------------------------------------

    public function test_telegram_rejection_is_logged_and_does_not_throw(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false], 200)]);
        config(['koolbar.telegram.chat_id_group' => '-1001']);
        Log::shouldReceive('warning')
            ->once()
            ->withArgs(fn ($message) => str_contains($message, 'not accepted'));
        $advertisement = $this->publishedAdvertisement();

        $this->job($advertisement->id, 'group')->handle(app(TelegramClient::class));

        $this->assertTrue(true);
    }

    // -----------------------------------------------------------------
    // Telegram connection failure — left to propagate for queue retry
    // -----------------------------------------------------------------

    public function test_telegram_connection_failure_propagates_for_the_queue_to_retry(): void
    {
        Http::fake(function () {
            throw new ConnectionException('Connection timed out');
        });
        config(['koolbar.telegram.chat_id_group' => '-1001']);
        $advertisement = $this->publishedAdvertisement();

        $this->expectException(ConnectionException::class);
        $this->job($advertisement->id, 'group')->handle(app(TelegramClient::class));
    }

    // -----------------------------------------------------------------
    // PERMANENT KOLEHCHI POLICY — AdvertisementPublisher dispatch level.
    // publishIfEnabled() is now an unconditional no-op (see its own
    // docblock); the legacy `telegram_publish_enabled` Setting is no
    // longer read at all, so forcing it true here proves a leftover
    // `true` row in an existing database has no effect.
    // -----------------------------------------------------------------

    public function test_publisher_never_dispatches_anything_even_with_the_legacy_setting_forced_on(): void
    {
        Queue::fake();
        Setting::set('telegram_publish_enabled', true);
        $advertisement = $this->publishedAdvertisement();
        $publisher = app(AdvertisementPublisher::class);

        $publisher->publishIfEnabled($advertisement, 'published');
        $publisher->publishIfEnabled($advertisement, 'published');

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
    }

    public function test_publisher_does_nothing_when_the_setting_is_disabled(): void
    {
        Queue::fake();
        $advertisement = $this->publishedAdvertisement();

        app(AdvertisementPublisher::class)->publishIfEnabled($advertisement, 'published');

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
    }
}
