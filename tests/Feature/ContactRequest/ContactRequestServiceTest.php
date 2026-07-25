<?php

namespace Tests\Feature\ContactRequest;

use App\Enums\ContactRequestStatus;
use App\Exceptions\ContactRequest\ContactRequestException;
use App\Jobs\PublishAdvertisementToTelegramJob;
use App\Models\AdminAuditLog;
use App\Models\Advertisement;
use App\Models\ContactRequest;
use App\Models\User;
use App\Services\ContactRequestService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Phase 13A — Contact Request domain foundation. Only
 * ContactRequestService::request() (creation) exists so far; no accept/
 * decline/cancel/expire, no contact-detail release, no Controller/
 * Livewire/API/Telegram surface. These tests call the Service directly,
 * the same style used throughout AdvertisementServiceTest/
 * TravelerVerificationServiceTest for this project's other domains.
 */
class ContactRequestServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): ContactRequestService
    {
        return app(ContactRequestService::class);
    }

    private function activeUser(): User
    {
        return User::factory()->create();
    }

    private function publishedAdvertisement(?User $owner = null, array $overrides = []): Advertisement
    {
        return Advertisement::factory()->for($owner ?? User::factory()->create())->published()->create($overrides);
    }

    // -----------------------------------------------------------------
    // Happy path
    // -----------------------------------------------------------------

    public function test_eligible_user_can_create_a_pending_request(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $advertisement = $this->publishedAdvertisement($owner);

        $contactRequest = $this->service()->request($requester, $advertisement);

        $this->assertInstanceOf(ContactRequest::class, $contactRequest);
        $this->assertSame(ContactRequestStatus::Pending, $contactRequest->status);
        $this->assertSame($advertisement->id, $contactRequest->advertisement_id);
        $this->assertSame($requester->id, $contactRequest->requester_id);
        $this->assertDatabaseHas('contact_requests', [
            'id' => $contactRequest->id,
            'advertisement_id' => $advertisement->id,
            'requester_id' => $requester->id,
            'owner_id' => $owner->id,
            'status' => 'pending',
        ]);
    }

    public function test_owner_id_is_derived_from_the_advertisement_not_caller_input(): void
    {
        $realOwner = $this->activeUser();
        $requester = $this->activeUser();
        $someoneElse = $this->activeUser();
        $advertisement = $this->publishedAdvertisement($realOwner);

        // The Service signature only accepts (requester, advertisement) —
        // there is no parameter through which a caller could ever pass an
        // owner_id at all. This test documents that guarantee by asserting
        // the persisted owner_id always matches the advertisement's real
        // owner, never anything else.
        $contactRequest = $this->service()->request($requester, $advertisement);

        $this->assertSame($realOwner->id, $contactRequest->owner_id);
        $this->assertNotSame($someoneElse->id, $contactRequest->owner_id);
    }

    // -----------------------------------------------------------------
    // Expiration calculation
    // -----------------------------------------------------------------

    public function test_expires_at_is_set_to_the_configured_duration(): void
    {
        Config::set('koolbar.contact_requests.expiration_days', 7);
        $advertisement = $this->publishedAdvertisement();
        $requester = $this->activeUser();

        $before = now();
        $contactRequest = $this->service()->request($requester, $advertisement);

        $this->assertNotNull($contactRequest->expires_at);
        $this->assertTrue($contactRequest->expires_at->isSameDay($before->copy()->addDays(7)));
    }

    public function test_changing_the_configured_duration_affects_new_requests(): void
    {
        $advertisement1 = $this->publishedAdvertisement();
        $advertisement2 = $this->publishedAdvertisement();
        $requester = $this->activeUser();

        Config::set('koolbar.contact_requests.expiration_days', 3);
        $short = $this->service()->request($requester, $advertisement1);

        Config::set('koolbar.contact_requests.expiration_days', 14);
        $long = $this->service()->request($requester, $advertisement2);

        $this->assertTrue($short->expires_at->isSameDay(now()->addDays(3)));
        $this->assertTrue($long->expires_at->isSameDay(now()->addDays(14)));
        $this->assertFalse($short->expires_at->equalTo($long->expires_at));
    }

    // -----------------------------------------------------------------
    // Self-request
    // -----------------------------------------------------------------

    public function test_user_cannot_request_contact_for_their_own_advertisement(): void
    {
        $owner = $this->activeUser();
        $advertisement = $this->publishedAdvertisement($owner);

        $this->expectException(AuthorizationException::class);
        $this->service()->request($owner, $advertisement);
    }

    // -----------------------------------------------------------------
    // Duplicate prevention (application-level, not a DB unique constraint)
    // -----------------------------------------------------------------

    public function test_duplicate_pending_request_is_rejected(): void
    {
        $advertisement = $this->publishedAdvertisement();
        $requester = $this->activeUser();

        $this->service()->request($requester, $advertisement);

        $this->expectException(ContactRequestException::class);
        $this->service()->request($requester, $advertisement);
    }

    public function test_duplicate_pending_request_does_not_create_a_second_row(): void
    {
        $advertisement = $this->publishedAdvertisement();
        $requester = $this->activeUser();

        $this->service()->request($requester, $advertisement);

        try {
            $this->service()->request($requester, $advertisement);
            $this->fail('Expected ContactRequestException was not thrown.');
        } catch (ContactRequestException) {
            // expected
        }

        $this->assertSame(
            1,
            ContactRequest::where('advertisement_id', $advertisement->id)->where('requester_id', $requester->id)->count()
        );
    }

    /**
     * Proves the migration's explicit "no unique constraint" decision is
     * actually safe: a historical declined (or cancelled) request must
     * never block a brand-new one for the same (advertisement, requester)
     * pair — only a currently-*pending* one does.
     */
    public function test_a_declined_historical_request_does_not_block_a_new_request(): void
    {
        $advertisement = $this->publishedAdvertisement();
        $requester = $this->activeUser();
        ContactRequest::factory()->for($advertisement)->for($requester, 'requester')->for($advertisement->user, 'owner')->declined()->create();

        $contactRequest = $this->service()->request($requester, $advertisement);

        $this->assertSame(ContactRequestStatus::Pending, $contactRequest->status);
        $this->assertSame(2, ContactRequest::where('advertisement_id', $advertisement->id)->where('requester_id', $requester->id)->count());
    }

    public function test_a_cancelled_historical_request_does_not_block_a_new_request(): void
    {
        $advertisement = $this->publishedAdvertisement();
        $requester = $this->activeUser();
        ContactRequest::factory()->for($advertisement)->for($requester, 'requester')->for($advertisement->user, 'owner')->cancelled()->create();

        $contactRequest = $this->service()->request($requester, $advertisement);

        $this->assertSame(ContactRequestStatus::Pending, $contactRequest->status);
    }

    /**
     * A real second OS process racing the first cannot be exercised inside
     * one synchronous PHPUnit run against sqlite :memory: (no true
     * row-level locking). This instead proves the exact mechanism that
     * makes concurrent processes safe: a second request() call for the
     * same (advertisement, requester) pair — which is exactly what the
     * loser of a real race would issue once it acquires the Advertisement
     * lock in turn — is safely rejected rather than creating a duplicate.
     */
    public function test_concurrent_or_repeated_requests_for_the_same_pair_are_rejected_not_duplicated(): void
    {
        $advertisement = $this->publishedAdvertisement();
        $requester = $this->activeUser();

        $this->service()->request($requester, $advertisement);

        $rejectedCount = 0;

        for ($i = 0; $i < 3; $i++) {
            try {
                $this->service()->request($requester, $advertisement);
            } catch (ContactRequestException) {
                $rejectedCount++;
            }
        }

        $this->assertSame(3, $rejectedCount);
        $this->assertSame(1, ContactRequest::where('advertisement_id', $advertisement->id)->where('requester_id', $requester->id)->count());
    }

    // -----------------------------------------------------------------
    // Advertisement eligibility
    // -----------------------------------------------------------------

    public function test_non_published_advertisement_is_rejected(): void
    {
        $requester = $this->activeUser();

        foreach ([
            Advertisement::STATUS_PENDING_REVIEW,
            Advertisement::STATUS_REJECTED,
            Advertisement::STATUS_SUSPENDED,
            Advertisement::STATUS_ARCHIVED,
        ] as $status) {
            $advertisement = Advertisement::factory()->for(User::factory()->create())->create(['status' => $status]);

            try {
                $this->service()->request($requester, $advertisement);
                $this->fail("Expected ContactRequestException for status {$status}.");
            } catch (ContactRequestException $e) {
                $this->assertSame('advertisement_not_available', $e->reason);
            }
        }

        $this->assertSame(0, ContactRequest::count());
    }

    public function test_expired_advertisement_is_rejected(): void
    {
        $advertisement = $this->publishedAdvertisement(null, ['expires_at' => now()->subDay()]);
        $requester = $this->activeUser();

        $this->expectException(ContactRequestException::class);
        $this->service()->request($requester, $advertisement);
    }

    public function test_soft_deleted_advertisement_is_rejected(): void
    {
        $advertisement = $this->publishedAdvertisement();
        $requester = $this->activeUser();
        $advertisement->delete();

        try {
            $this->service()->request($requester, $advertisement);
            $this->fail('Expected ContactRequestException was not thrown.');
        } catch (ContactRequestException $e) {
            $this->assertSame('advertisement_not_found', $e->reason);
        }

        $this->assertSame(0, ContactRequest::count());
    }

    // -----------------------------------------------------------------
    // Requester eligibility
    // -----------------------------------------------------------------

    public function test_suspended_requester_is_rejected(): void
    {
        $advertisement = $this->publishedAdvertisement();
        $requester = User::factory()->suspended()->create();

        $this->expectException(AuthorizationException::class);
        $this->service()->request($requester, $advertisement);
    }

    public function test_banned_requester_is_rejected(): void
    {
        $advertisement = $this->publishedAdvertisement();
        $requester = User::factory()->banned()->create();

        $this->expectException(AuthorizationException::class);
        $this->service()->request($requester, $advertisement);
    }

    // -----------------------------------------------------------------
    // Privacy / no contact-detail exposure
    // -----------------------------------------------------------------

    public function test_no_phone_or_telegram_information_is_persisted_or_returned(): void
    {
        $owner = User::factory()->create();
        $owner->phone = '+16045550199';
        $owner->telegram_username = 'owner_telegram';
        $owner->save();
        $advertisement = $this->publishedAdvertisement($owner);
        $requester = $this->activeUser();

        $contactRequest = $this->service()->request($requester, $advertisement);

        $columns = array_keys($contactRequest->getAttributes());
        $this->assertNotContains('phone', $columns);
        $this->assertNotContains('phone_encrypted', $columns);
        $this->assertNotContains('telegram_username', $columns);
        $this->assertNotContains('contact_phone', $columns);
    }

    public function test_audit_log_never_contains_phone_or_telegram_information(): void
    {
        $owner = User::factory()->create();
        $owner->phone = '+16045550199';
        $owner->save();
        $advertisement = $this->publishedAdvertisement($owner);
        $requester = $this->activeUser();

        $this->service()->request($requester, $advertisement);

        $log = AdminAuditLog::where('action', 'contact_request.created')->firstOrFail();

        $this->assertStringNotContainsString('+16045550199', json_encode($log->after_json));
    }

    // -----------------------------------------------------------------
    // Telegram isolation
    // -----------------------------------------------------------------

    public function test_no_telegram_job_or_event_is_triggered(): void
    {
        Queue::fake();
        Http::fake();
        $advertisement = $this->publishedAdvertisement();
        $requester = $this->activeUser();

        $this->service()->request($requester, $advertisement);

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
        Http::assertNothingSent();
    }

    // -----------------------------------------------------------------
    // Audit log
    // -----------------------------------------------------------------

    public function test_audit_log_is_written_for_a_created_request(): void
    {
        $advertisement = $this->publishedAdvertisement();
        $requester = $this->activeUser();

        $contactRequest = $this->service()->request($requester, $advertisement);

        $log = AdminAuditLog::where('action', 'contact_request.created')
            ->where('subject_id', $contactRequest->id)
            ->firstOrFail();

        $this->assertSame($requester->id, $log->actor_user_id);
        $this->assertSame(ContactRequest::class, $log->subject_type);
    }
}
