<?php

namespace Tests\Feature\Jobs;

use App\Jobs\NotifyAdvertisementOwnerJob;
use App\Jobs\NotifyTravelerVerificationApplicantJob;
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
 * Phase 16C — coverage for NotifyTravelerVerificationApplicantJob's own
 * execution behavior (fail-open, uniqueness at dispatch level, message
 * content, no sensitive information) and for
 * TravelerVerificationService::approve()/reject() correctly dispatching it
 * only after a successful moderation transition. Mirrors
 * tests/Feature/Jobs/NotifyAdvertisementOwnerJobTest.php's exact structure
 * and conventions (Phase 16B).
 */
class NotifyTravelerVerificationApplicantJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function travelerVerificationService(): TravelerVerificationService
    {
        return app(TravelerVerificationService::class);
    }

    private function advertisementService(): AdvertisementService
    {
        return app(AdvertisementService::class);
    }

    private function makeModerator(): User
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('approve-traveler-verifications');

        return $moderator;
    }

    private function makeAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    private function linkedApplicant(int $telegramUserId = 555000222): User
    {
        $applicant = User::factory()->create();
        $applicant->assignRole('user');
        $applicant->telegram_user_id = $telegramUserId;
        $applicant->save();

        return $applicant;
    }

    private function baseData(): array
    {
        return [
            'origin_country' => 'CA',
            'origin_city' => 'Vancouver',
            'destination_country' => 'IR',
            'destination_city' => 'Tehran',
            'flight_date' => now()->addDays(14)->toDateString(),
            'contact_phone' => '+16045550100',
            'notes' => 'Test notes',
        ];
    }

    private function pendingVerification(array $overrides = []): TravelerVerification
    {
        return TravelerVerification::factory()->create($overrides);
    }

    private function approvedVerification(array $overrides = []): TravelerVerification
    {
        return TravelerVerification::factory()->approved()->create($overrides);
    }

    private function rejectedVerification(array $overrides = []): TravelerVerification
    {
        return TravelerVerification::factory()->rejected()->create($overrides);
    }

    private function job(int $verificationId, string $event): NotifyTravelerVerificationApplicantJob
    {
        return new NotifyTravelerVerificationApplicantJob($verificationId, $event);
    }

    // -----------------------------------------------------------------
    // Approved notification — content and delivery
    // -----------------------------------------------------------------

    public function test_approved_applicant_receives_the_correct_notification(): void
    {
        Http::fake();
        $applicant = $this->linkedApplicant();
        $verification = $this->approvedVerification([
            'user_id' => $applicant->id,
            'origin_city' => 'Vancouver',
            'destination_city' => 'Tehran',
        ]);

        $this->job($verification->id, 'approved')->handle(app(TelegramClient::class));

        Http::assertSent(function ($request) use ($applicant) {
            return $request['chat_id'] === $applicant->telegram_user_id
                && str_contains($request['text'], 'Vancouver')
                && str_contains($request['text'], 'Tehran')
                && str_contains(
                    $request['text'],
                    __('telegram.notify_verification_approved', ['origin' => 'Vancouver', 'destination' => 'Tehran'])
                );
        });
    }

    // -----------------------------------------------------------------
    // Rejected notification — content and the applicant-visible reason
    // -----------------------------------------------------------------

    public function test_rejected_applicant_receives_the_correct_notification_and_reason(): void
    {
        Http::fake();
        $applicant = $this->linkedApplicant();
        $verification = $this->rejectedVerification([
            'user_id' => $applicant->id,
            'origin_city' => 'Vancouver',
            'destination_city' => 'Tehran',
            'rejection_reason' => 'Flight date is in the past.',
        ]);

        $this->job($verification->id, 'rejected')->handle(app(TelegramClient::class));

        Http::assertSent(function ($request) use ($applicant) {
            return $request['chat_id'] === $applicant->telegram_user_id
                && str_contains($request['text'], 'Flight date is in the past.');
        });
    }

    public function test_rejected_applicant_without_a_reason_sees_the_safe_fallback_text(): void
    {
        Http::fake();
        $applicant = $this->linkedApplicant();
        $verification = $this->rejectedVerification(['user_id' => $applicant->id, 'rejection_reason' => null]);

        $this->job($verification->id, 'rejected')->handle(app(TelegramClient::class));

        Http::assertSent(fn ($request) => str_contains($request['text'], __('telegram.notify_verification_rejected_no_reason')));
    }

    // -----------------------------------------------------------------
    // Unlinked applicant — no failure, nothing sent
    // -----------------------------------------------------------------

    public function test_an_unlinked_applicant_causes_no_send_and_no_exception(): void
    {
        Http::fake();
        $applicant = User::factory()->create();
        $verification = $this->approvedVerification(['user_id' => $applicant->id]);

        $this->job($verification->id, 'approved')->handle(app(TelegramClient::class));

        Http::assertNothingSent();
    }

    public function test_a_deleted_verification_causes_no_send_and_no_exception(): void
    {
        Http::fake();
        $applicant = $this->linkedApplicant();
        $verification = $this->approvedVerification(['user_id' => $applicant->id]);
        $id = $verification->id;
        $verification->forceDelete();

        $this->job($id, 'approved')->handle(app(TelegramClient::class));

        Http::assertNothingSent();
    }

    public function test_a_status_that_no_longer_matches_the_event_causes_no_send(): void
    {
        Http::fake();
        $applicant = $this->linkedApplicant();
        // Currently cancelled, not approved — a stale/late "approved" job
        // must not fire a notification describing a state that no longer holds.
        $verification = TravelerVerification::factory()->cancelled()->create(['user_id' => $applicant->id]);

        $this->job($verification->id, 'approved')->handle(app(TelegramClient::class));

        Http::assertNothingSent();
    }

    // -----------------------------------------------------------------
    // Telegram API rejection (ok:false) — logged, not thrown
    // -----------------------------------------------------------------

    public function test_telegram_rejection_is_logged_and_does_not_throw(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false], 200)]);
        $applicant = $this->linkedApplicant();
        $verification = $this->approvedVerification(['user_id' => $applicant->id]);
        Log::shouldReceive('warning')
            ->once()
            ->withArgs(fn ($message) => str_contains($message, 'not accepted'));

        $this->job($verification->id, 'approved')->handle(app(TelegramClient::class));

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
        $applicant = $this->linkedApplicant();
        $verification = $this->approvedVerification(['user_id' => $applicant->id]);

        $this->expectException(ConnectionException::class);
        $this->job($verification->id, 'approved')->handle(app(TelegramClient::class));
    }

    // -----------------------------------------------------------------
    // No sensitive information in the message
    // -----------------------------------------------------------------

    public function test_the_notification_never_contains_reviewer_identity_or_sensitive_applicant_data(): void
    {
        Http::fake();
        $moderator = $this->makeModerator();
        $moderator->update(['name' => 'Moderator Secret Name']);
        $applicant = $this->linkedApplicant();
        $applicant->phone = '+16045550199';
        $applicant->telegram_username = 'applicant_telegram_handle';
        $applicant->email = 'applicant-secret@example.com';
        $applicant->save();
        $verification = $this->approvedVerification([
            'user_id' => $applicant->id,
            'reviewed_by' => $moderator->id,
            'contact_phone' => '+16045559999',
            'notes' => 'Internal note that must never leak.',
        ]);

        $this->job($verification->id, 'approved')->handle(app(TelegramClient::class));

        Http::assertSent(function ($request) use ($verification) {
            $text = $request['text'];

            return ! str_contains($text, 'Moderator Secret Name')
                && ! str_contains($text, '+16045550199')
                && ! str_contains($text, 'applicant_telegram_handle')
                && ! str_contains($text, 'applicant-secret@example.com')
                && ! str_contains($text, '+16045559999')
                && ! str_contains($text, 'Internal note that must never leak.')
                && ! str_contains($text, (string) $verification->id);
        });
    }

    // -----------------------------------------------------------------
    // Service wiring — dispatched only after a successful moderation
    // -----------------------------------------------------------------

    public function test_approve_dispatches_exactly_one_approved_notification(): void
    {
        $applicant = $this->linkedApplicant();
        $verification = $this->travelerVerificationService()->register($applicant, $this->baseData());
        $moderator = $this->makeModerator();

        Queue::fake();

        $this->travelerVerificationService()->approve($moderator, $verification);

        Queue::assertPushed(NotifyTravelerVerificationApplicantJob::class, 1);
        Queue::assertPushed(fn (NotifyTravelerVerificationApplicantJob $job) => $job->travelerVerificationId === $verification->id
            && $job->event === 'approved');
    }

    public function test_reject_dispatches_exactly_one_rejected_notification(): void
    {
        $applicant = $this->linkedApplicant();
        $verification = $this->travelerVerificationService()->register($applicant, $this->baseData());
        $moderator = $this->makeModerator();

        Queue::fake();

        $this->travelerVerificationService()->reject($moderator, $verification, 'Not eligible.');

        Queue::assertPushed(NotifyTravelerVerificationApplicantJob::class, 1);
        Queue::assertPushed(fn (NotifyTravelerVerificationApplicantJob $job) => $job->travelerVerificationId === $verification->id
            && $job->event === 'rejected');
    }

    public function test_a_failed_approve_attempt_dispatches_no_notification(): void
    {
        $applicant = $this->linkedApplicant();
        $verification = $this->approvedVerification(['user_id' => $applicant->id]);
        $moderator = $this->makeModerator();

        Queue::fake();

        try {
            $this->travelerVerificationService()->approve($moderator, $verification);
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException) {
            // expected — verification is already approved, not pending
        }

        Queue::assertNotPushed(NotifyTravelerVerificationApplicantJob::class);
    }

    public function test_a_failed_reject_attempt_dispatches_no_notification(): void
    {
        $applicant = $this->linkedApplicant();
        $verification = $this->approvedVerification(['user_id' => $applicant->id]);
        $moderator = $this->makeModerator();

        Queue::fake();

        try {
            $this->travelerVerificationService()->reject($moderator, $verification, 'Too late.');
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException) {
            // expected — verification is already approved, not pending
        }

        Queue::assertNotPushed(NotifyTravelerVerificationApplicantJob::class);
    }

    // -----------------------------------------------------------------
    // Fail-open: moderation succeeds regardless of Telegram
    // -----------------------------------------------------------------

    public function test_approve_succeeds_even_though_the_notification_is_only_queued_not_sent_synchronously(): void
    {
        $applicant = $this->linkedApplicant();
        $verification = $this->travelerVerificationService()->register($applicant, $this->baseData());
        $moderator = $this->makeModerator();

        Queue::fake();
        Http::fake(function () {
            throw new ConnectionException('Telegram is unreachable');
        });

        $approved = $this->travelerVerificationService()->approve($moderator, $verification);

        $this->assertTrue($approved->isApproved());
        Http::assertNothingSent();
    }

    // -----------------------------------------------------------------
    // Duplicate dispatch — uniqueness prevents a double send
    // -----------------------------------------------------------------

    public function test_dispatching_the_same_verification_and_event_twice_only_queues_one_job(): void
    {
        Queue::fake();
        $verification = $this->approvedVerification();

        NotifyTravelerVerificationApplicantJob::dispatch($verification->id, 'approved');
        NotifyTravelerVerificationApplicantJob::dispatch($verification->id, 'approved');

        Queue::assertPushed(NotifyTravelerVerificationApplicantJob::class, 1);
    }

    public function test_a_different_event_for_the_same_verification_still_queues_its_own_job(): void
    {
        Queue::fake();
        $verification = $this->approvedVerification();

        NotifyTravelerVerificationApplicantJob::dispatch($verification->id, 'approved');
        NotifyTravelerVerificationApplicantJob::dispatch($verification->id, 'rejected');

        Queue::assertPushed(NotifyTravelerVerificationApplicantJob::class, 2);
    }

    // -----------------------------------------------------------------
    // Advertisement moderation notifications (Phase 16B) remain unaffected
    // -----------------------------------------------------------------

    public function test_advertisement_approve_still_dispatches_only_its_own_notification_job(): void
    {
        $owner = $this->linkedApplicant();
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
        Queue::assertNotPushed(NotifyTravelerVerificationApplicantJob::class);
    }
}
