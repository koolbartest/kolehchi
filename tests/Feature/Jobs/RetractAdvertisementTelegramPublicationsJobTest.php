<?php

namespace Tests\Feature\Jobs;

use App\Jobs\RetractAdvertisementTelegramPublicationsJob;
use App\Models\Advertisement;
use App\Models\AdvertisementTelegramPublication;
use App\Models\User;
use App\Services\Telegram\TelegramClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Phase 16F-A — coverage for RetractAdvertisementTelegramPublicationsJob's
 * own execution behavior (deletion mechanics, idempotency across retries,
 * already-missing-message handling, multiple publication rows, no
 * sensitive information, Telegram API failure handling). Whether
 * AdvertisementService actually dispatches this job (or correctly does
 * not) for each of the five covered deactivation paths is covered
 * separately in
 * tests/Feature/Advertisement/AdvertisementRetractionDispatchTest.php.
 */
class RetractAdvertisementTelegramPublicationsJobTest extends TestCase
{
    use RefreshDatabase;

    private function advertisement(array $overrides = []): Advertisement
    {
        return Advertisement::factory()->published()->create($overrides);
    }

    private function publication(Advertisement $advertisement, array $overrides = []): AdvertisementTelegramPublication
    {
        return AdvertisementTelegramPublication::create($overrides + [
            'advertisement_id' => $advertisement->id,
            'destination' => 'group',
            'event' => 'published',
            'chat_id' => -1001,
            'telegram_message_id' => 555,
            'status' => AdvertisementTelegramPublication::STATUS_SENT,
        ]);
    }

    private function job(int $advertisementId): RetractAdvertisementTelegramPublicationsJob
    {
        return new RetractAdvertisementTelegramPublicationsJob($advertisementId);
    }

    // -----------------------------------------------------------------
    // 5. Unpublished / never-published Advertisement — no Telegram call
    // -----------------------------------------------------------------

    public function test_advertisement_with_no_publication_records_causes_no_telegram_call(): void
    {
        Http::fake();
        $advertisement = $this->advertisement();

        $this->job($advertisement->id)->handle(app(TelegramClient::class));

        Http::assertNothingSent();
    }

    public function test_a_nonexistent_advertisement_id_causes_no_telegram_call_and_no_failure(): void
    {
        Http::fake();

        $this->job(999999)->handle(app(TelegramClient::class));

        Http::assertNothingSent();
        $this->assertTrue(true);
    }

    // -----------------------------------------------------------------
    // 6. Successful deletion marks the publication retracted
    // -----------------------------------------------------------------

    public function test_successful_deletion_marks_the_publication_retracted(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => true], 200)]);
        $advertisement = $this->advertisement();
        $publication = $this->publication($advertisement);

        $this->job($advertisement->id)->handle(app(TelegramClient::class));

        $fresh = $publication->fresh();
        $this->assertSame(AdvertisementTelegramPublication::STATUS_RETRACTED, $fresh->status);
        $this->assertNotNull($fresh->retracted_at);
        Http::assertSent(fn ($request) => $request['chat_id'] === -1001 && $request['message_id'] === 555);
    }

    // -----------------------------------------------------------------
    // 9. Already-missing Telegram message handled idempotently/safely
    // -----------------------------------------------------------------

    public function test_an_already_missing_message_is_marked_retracted_without_throwing(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Bad Request: message to delete not found'], 200)]);
        Log::shouldReceive('warning')
            ->once()
            ->withArgs(fn ($message) => str_contains($message, 'not accepted'));
        $advertisement = $this->advertisement();
        $publication = $this->publication($advertisement);

        $this->job($advertisement->id)->handle(app(TelegramClient::class));

        $this->assertSame(AdvertisementTelegramPublication::STATUS_RETRACTED, $publication->fresh()->status);
    }

    // -----------------------------------------------------------------
    // 8. Retry is idempotent — an already-retracted row is never re-processed
    // -----------------------------------------------------------------

    public function test_retrying_the_job_does_not_re_delete_an_already_retracted_publication(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => true], 200)]);
        $advertisement = $this->advertisement();
        $publication = $this->publication($advertisement);
        $this->job($advertisement->id)->handle(app(TelegramClient::class));

        Http::fake(); // reset the recorder to prove nothing further is ever sent
        $this->job($advertisement->id)->handle(app(TelegramClient::class));

        Http::assertNothingSent();
        $this->assertSame(AdvertisementTelegramPublication::STATUS_RETRACTED, $publication->fresh()->status);
    }

    // -----------------------------------------------------------------
    // 10. Multiple publication records for one Advertisement are each processed
    // -----------------------------------------------------------------

    public function test_multiple_publication_records_are_each_retracted(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => true], 200)]);
        $advertisement = $this->advertisement();
        $group = $this->publication($advertisement, ['destination' => 'group', 'chat_id' => -1001, 'telegram_message_id' => 111]);
        $channel = $this->publication($advertisement, ['destination' => 'channel', 'chat_id' => -1002, 'telegram_message_id' => 222]);

        $this->job($advertisement->id)->handle(app(TelegramClient::class));

        $this->assertSame(AdvertisementTelegramPublication::STATUS_RETRACTED, $group->fresh()->status);
        $this->assertSame(AdvertisementTelegramPublication::STATUS_RETRACTED, $channel->fresh()->status);
        Http::assertSentCount(2);
    }

    public function test_a_publication_belonging_to_a_different_advertisement_is_left_untouched(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => true], 200)]);
        $advertisement = $this->advertisement();
        $other = $this->advertisement();
        $mine = $this->publication($advertisement);
        $theirs = $this->publication($other);

        $this->job($advertisement->id)->handle(app(TelegramClient::class));

        $this->assertSame(AdvertisementTelegramPublication::STATUS_RETRACTED, $mine->fresh()->status);
        $this->assertSame(AdvertisementTelegramPublication::STATUS_SENT, $theirs->fresh()->status);
    }

    // -----------------------------------------------------------------
    // Telegram connection failure — left to propagate for queue retry
    // -----------------------------------------------------------------

    public function test_telegram_connection_failure_propagates_for_the_queue_to_retry(): void
    {
        Http::fake(function () {
            throw new ConnectionException('Connection timed out');
        });
        $advertisement = $this->advertisement();
        $this->publication($advertisement);

        $this->expectException(ConnectionException::class);
        $this->job($advertisement->id)->handle(app(TelegramClient::class));
    }

    public function test_a_connection_failure_leaves_the_row_still_sent_for_the_retry(): void
    {
        Http::fake(function () {
            throw new ConnectionException('Connection timed out');
        });
        $advertisement = $this->advertisement();
        $publication = $this->publication($advertisement);

        try {
            $this->job($advertisement->id)->handle(app(TelegramClient::class));
        } catch (ConnectionException) {
            // expected — asserted separately above
        }

        $this->assertSame(AdvertisementTelegramPublication::STATUS_SENT, $publication->fresh()->status);
    }

    // -----------------------------------------------------------------
    // 11. No sensitive information is sent to Telegram or logged
    // -----------------------------------------------------------------

    public function test_the_delete_request_contains_only_chat_and_message_identifiers(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => true], 200)]);
        $owner = User::factory()->create(['email' => 'owner-secret@example.com']);
        $advertisement = $this->advertisement(['user_id' => $owner->id, 'title' => 'Cargo to Tehran']);
        $this->publication($advertisement);

        $this->job($advertisement->id)->handle(app(TelegramClient::class));

        Http::assertSent(function ($request) use ($owner) {
            $encoded = json_encode($request->data());

            return $request['chat_id'] === -1001
                && $request['message_id'] === 555
                && ! str_contains($encoded, 'Cargo to Tehran')
                && ! str_contains($encoded, $owner->email);
        });
    }

    public function test_failed_hook_logs_without_sensitive_information(): void
    {
        Log::shouldReceive('warning')
            ->once()
            ->withArgs(function ($message, $context) {
                return str_contains($message, 'failed after all retry attempts')
                    && array_key_exists('advertisement_id', $context)
                    && ! array_key_exists('chat_id', $context)
                    && ! array_key_exists('telegram_message_id', $context);
            });

        $this->job(123)->failed(new ConnectionException('boom'));
    }
}
