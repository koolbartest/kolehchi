<?php

namespace Tests\Feature\Jobs;

use App\Jobs\NotifyAdvertisementOwnerJob;
use App\Models\Advertisement;
use App\Models\TravelerVerification;
use App\Models\User;
use App\Services\AdvertisementService;
use App\Services\Telegram\TelegramClient;
use App\Services\TravelerVerificationService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

/**
 * Phase 16B — coverage for NotifyAdvertisementOwnerJob's own execution
 * behavior (fail-open, uniqueness at dispatch level, message content, no
 * sensitive information) and for AdvertisementService::approve()/reject()
 * correctly dispatching it only after a successful moderation transition.
 * Mirrors tests/Feature/Jobs/PublishAdvertisementToTelegramJobTest.php's
 * exact structure and conventions.
 */
class NotifyAdvertisementOwnerJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function advertisementService(): AdvertisementService
    {
        return app(AdvertisementService::class);
    }

    private function travelerVerificationService(): TravelerVerificationService
    {
        return app(TravelerVerificationService::class);
    }

    private function makeUser(): User
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
    }

    private function makeAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    private function linkedOwner(int $telegramUserId = 555000111): User
    {
        $owner = $this->makeUser();
        $owner->telegram_user_id = $telegramUserId;
        $owner->save();

        return $owner;
    }

    private function publishedAdvertisement(array $overrides = []): Advertisement
    {
        return Advertisement::factory()->published()->create($overrides);
    }

    private function rejectedAdvertisement(array $overrides = []): Advertisement
    {
        return Advertisement::factory()->create($overrides + [
            'status' => Advertisement::STATUS_REJECTED,
        ]);
    }

    private function job(int $advertisementId, string $event): NotifyAdvertisementOwnerJob
    {
        return new NotifyAdvertisementOwnerJob($advertisementId, $event);
    }

    // -----------------------------------------------------------------
    // Approved notification — content and delivery
    // -----------------------------------------------------------------

    public function test_approved_owner_receives_the_correct_notification(): void
    {
        Http::fake();
        $owner = $this->linkedOwner();
        $advertisement = $this->publishedAdvertisement(['user_id' => $owner->id, 'title' => 'Cargo to Tehran']);

        $this->job($advertisement->id, 'approved')->handle(app(TelegramClient::class));

        Http::assertSent(function ($request) use ($owner) {
            return $request['chat_id'] === $owner->telegram_user_id
                && str_contains($request['text'], 'Cargo to Tehran')
                && str_contains($request['text'], __('telegram.notify_ad_approved', ['title' => 'Cargo to Tehran']));
        });
    }

    // -----------------------------------------------------------------
    // Rejected notification — content and the public rejection reason
    // -----------------------------------------------------------------

    public function test_rejected_owner_receives_the_correct_notification_and_reason(): void
    {
        Http::fake();
        $owner = $this->linkedOwner();
        $advertisement = $this->rejectedAdvertisement([
            'user_id' => $owner->id,
            'title' => 'Companion to Vancouver',
            'rejection_reason' => 'Missing travel dates.',
        ]);

        $this->job($advertisement->id, 'rejected')->handle(app(TelegramClient::class));

        Http::assertSent(function ($request) use ($owner) {
            return $request['chat_id'] === $owner->telegram_user_id
                && str_contains($request['text'], 'Companion to Vancouver')
                && str_contains($request['text'], 'Missing travel dates.');
        });
    }

    public function test_rejected_owner_without_a_reason_sees_the_safe_fallback_text(): void
    {
        Http::fake();
        $owner = $this->linkedOwner();
        $advertisement = $this->rejectedAdvertisement(['user_id' => $owner->id, 'rejection_reason' => null]);

        $this->job($advertisement->id, 'rejected')->handle(app(TelegramClient::class));

        Http::assertSent(fn ($request) => str_contains($request['text'], __('telegram.notify_ad_rejected_no_reason')));
    }

    // -----------------------------------------------------------------
    // Unlinked owner — no failure, nothing sent
    // -----------------------------------------------------------------

    public function test_an_unlinked_owner_causes_no_send_and_no_exception(): void
    {
        Http::fake();
        $owner = $this->makeUser();
        $advertisement = $this->publishedAdvertisement(['user_id' => $owner->id]);

        $this->job($advertisement->id, 'approved')->handle(app(TelegramClient::class));

        Http::assertNothingSent();
    }

    public function test_a_deleted_advertisement_causes_no_send_and_no_exception(): void
    {
        Http::fake();
        $owner = $this->linkedOwner();
        $advertisement = $this->publishedAdvertisement(['user_id' => $owner->id]);
        $id = $advertisement->id;
        $advertisement->forceDelete();

        $this->job($id, 'approved')->handle(app(TelegramClient::class));

        Http::assertNothingSent();
    }

    public function test_a_status_that_no_longer_matches_the_event_causes_no_send(): void
    {
        Http::fake();
        $owner = $this->linkedOwner();
        // Currently suspended, not published — a stale/late "approved" job
        // must not fire a notification describing a state that no longer holds.
        $advertisement = $this->publishedAdvertisement(['user_id' => $owner->id, 'status' => Advertisement::STATUS_SUSPENDED]);

        $this->job($advertisement->id, 'approved')->handle(app(TelegramClient::class));

        Http::assertNothingSent();
    }

    // -----------------------------------------------------------------
    // Telegram API rejection (ok:false) — logged, not thrown
    // -----------------------------------------------------------------

    public function test_telegram_rejection_is_logged_and_does_not_throw(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false], 200)]);
        $owner = $this->linkedOwner();
        $advertisement = $this->publishedAdvertisement(['user_id' => $owner->id]);
        Log::shouldReceive('warning')
            ->once()
            ->withArgs(fn ($message) => str_contains($message, 'not accepted'));

        $this->job($advertisement->id, 'approved')->handle(app(TelegramClient::class));

        $this->assertTrue(true);
    }

    // -----------------------------------------------------------------
    // Telegram connection failure — fail open, left to propagate for retry
    // -----------------------------------------------------------------

    public function test_telegram_connection_failure_propagates_for_the_queue_to_retry(): void
    {
        Http::fake(function () {
            throw new ConnectionException('Connection timed out');
        });
        $owner = $this->linkedOwner();
        $advertisement = $this->publishedAdvertisement(['user_id' => $owner->id]);

        $this->expectException(ConnectionException::class);
        $this->job($advertisement->id, 'approved')->handle(app(TelegramClient::class));
    }

    // -----------------------------------------------------------------
    // No sensitive information in the message
    // -----------------------------------------------------------------

    public function test_the_notification_never_contains_moderator_identity_or_sensitive_owner_data(): void
    {
        Http::fake();
        $moderator = $this->makeAdmin();
        $moderator->update(['name' => 'Moderator Secret Name']);
        $owner = $this->linkedOwner();
        $owner->phone = '+16045550199';
        $owner->telegram_username = 'owner_telegram_handle';
        $owner->email = 'owner-secret@example.com';
        $owner->save();
        $advertisement = $this->publishedAdvertisement(['user_id' => $owner->id, 'approved_by' => $moderator->id]);

        $this->job($advertisement->id, 'approved')->handle(app(TelegramClient::class));

        Http::assertSent(function ($request) use ($advertisement) {
            $text = $request['text'];

            return ! str_contains($text, 'Moderator Secret Name')
                && ! str_contains($text, '+16045550199')
                && ! str_contains($text, 'owner_telegram_handle')
                && ! str_contains($text, 'owner-secret@example.com')
                && ! str_contains($text, (string) $advertisement->id);
        });
    }

    // -----------------------------------------------------------------
    // Service wiring — dispatched only after a successful moderation
    // -----------------------------------------------------------------

    public function test_approve_dispatches_exactly_one_approved_notification(): void
    {
        $owner = $this->linkedOwner();
        $advertisement = $this->advertisementService()->create($owner, [
            'type' => Advertisement::TYPE_TRAVELER,
            'origin_country' => 'CA',
            'destination_country' => 'IR',
            'title' => 'Traveler ad',
        ]);
        $admin = $this->makeAdmin();

        Queue::fake();

        $this->advertisementService()->approve($admin, $advertisement);

        Queue::assertPushed(NotifyAdvertisementOwnerJob::class, 1);
        Queue::assertPushed(fn (NotifyAdvertisementOwnerJob $job) => $job->advertisementId === $advertisement->id
            && $job->event === 'approved');
    }

    public function test_reject_dispatches_exactly_one_rejected_notification(): void
    {
        $owner = $this->linkedOwner();
        $advertisement = $this->advertisementService()->create($owner, [
            'type' => Advertisement::TYPE_TRAVELER,
            'origin_country' => 'CA',
            'destination_country' => 'IR',
            'title' => 'Traveler ad',
        ]);
        $admin = $this->makeAdmin();

        Queue::fake();

        $this->advertisementService()->reject($admin, $advertisement, 'Not eligible.');

        Queue::assertPushed(NotifyAdvertisementOwnerJob::class, 1);
        Queue::assertPushed(fn (NotifyAdvertisementOwnerJob $job) => $job->advertisementId === $advertisement->id
            && $job->event === 'rejected');
    }

    public function test_a_failed_approve_attempt_dispatches_no_notification(): void
    {
        $owner = $this->linkedOwner();
        $advertisement = $this->publishedAdvertisement(['user_id' => $owner->id]);
        $admin = $this->makeAdmin();

        Queue::fake();

        try {
            $this->advertisementService()->approve($admin, $advertisement);
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException) {
            // expected — advertisement is already published, not pending_review
        }

        Queue::assertNotPushed(NotifyAdvertisementOwnerJob::class);
    }

    public function test_a_failed_reject_attempt_dispatches_no_notification(): void
    {
        $owner = $this->linkedOwner();
        $advertisement = $this->publishedAdvertisement(['user_id' => $owner->id]);
        $admin = $this->makeAdmin();

        Queue::fake();

        try {
            $this->advertisementService()->reject($admin, $advertisement, 'Too late.');
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException) {
            // expected — advertisement is already published, not pending_review
        }

        Queue::assertNotPushed(NotifyAdvertisementOwnerJob::class);
    }

    // -----------------------------------------------------------------
    // Fail-open: moderation succeeds regardless of Telegram
    // -----------------------------------------------------------------

    public function test_approve_succeeds_even_though_the_notification_is_only_queued_not_sent_synchronously(): void
    {
        $owner = $this->linkedOwner();
        $advertisement = $this->advertisementService()->create($owner, [
            'type' => Advertisement::TYPE_TRAVELER,
            'origin_country' => 'CA',
            'destination_country' => 'IR',
            'title' => 'Traveler ad',
        ]);
        $admin = $this->makeAdmin();

        Queue::fake();
        Http::fake(function () {
            throw new ConnectionException('Telegram is unreachable');
        });

        $approved = $this->advertisementService()->approve($admin, $advertisement);

        $this->assertTrue($approved->isPublished());
        Http::assertNothingSent();
    }

    // -----------------------------------------------------------------
    // Duplicate dispatch — uniqueness prevents a double send
    // -----------------------------------------------------------------

    public function test_dispatching_the_same_advertisement_and_event_twice_only_queues_one_job(): void
    {
        Queue::fake();
        $advertisement = $this->publishedAdvertisement();

        NotifyAdvertisementOwnerJob::dispatch($advertisement->id, 'approved');
        NotifyAdvertisementOwnerJob::dispatch($advertisement->id, 'approved');

        Queue::assertPushed(NotifyAdvertisementOwnerJob::class, 1);
    }

    public function test_a_different_event_for_the_same_advertisement_still_queues_its_own_job(): void
    {
        Queue::fake();
        $advertisement = $this->publishedAdvertisement();

        NotifyAdvertisementOwnerJob::dispatch($advertisement->id, 'approved');
        NotifyAdvertisementOwnerJob::dispatch($advertisement->id, 'rejected');

        Queue::assertPushed(NotifyAdvertisementOwnerJob::class, 2);
    }

    // -----------------------------------------------------------------
    // Traveler Verification is explicitly not touched by this Phase
    // -----------------------------------------------------------------

    public function test_traveler_verification_approve_does_not_dispatch_an_advertisement_owner_notification(): void
    {
        $applicant = $this->linkedOwner();
        $verification = $this->travelerVerificationService()->register($applicant, [
            'origin_country' => 'CA',
            'origin_city' => 'Vancouver',
            'destination_country' => 'IR',
            'destination_city' => 'Tehran',
            'flight_date' => now()->addDays(14)->toDateString(),
        ]);
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('approve-traveler-verifications');

        Queue::fake();

        $this->travelerVerificationService()->approve($moderator, $verification);

        Queue::assertNotPushed(NotifyAdvertisementOwnerJob::class);
    }

    public function test_traveler_verification_reject_does_not_dispatch_an_advertisement_owner_notification(): void
    {
        $applicant = $this->linkedOwner();
        $verification = $this->travelerVerificationService()->register($applicant, [
            'origin_country' => 'CA',
            'origin_city' => 'Vancouver',
            'destination_country' => 'IR',
            'destination_city' => 'Tehran',
            'flight_date' => now()->addDays(14)->toDateString(),
        ]);
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('approve-traveler-verifications');

        Queue::fake();

        $this->travelerVerificationService()->reject($moderator, $verification, 'Not eligible.');

        Queue::assertNotPushed(NotifyAdvertisementOwnerJob::class);
    }
}
