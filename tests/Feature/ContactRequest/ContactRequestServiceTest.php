<?php

namespace Tests\Feature\ContactRequest;

use App\Enums\ContactRequestStatus;
use App\Exceptions\ContactRequest\ContactRequestException;
use App\Jobs\PublishAdvertisementToTelegramJob;
use App\Models\AdminAuditLog;
use App\Models\Advertisement;
use App\Models\ContactRequest;
use App\Models\Interaction;
use App\Models\Profile;
use App\Models\User;
use App\Services\ContactRequestService;
use App\Services\InteractionService;
use App\Services\UserBlockService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/**
 * Phase 13A — Contact Request domain foundation:
 * ContactRequestService::request() (creation). Phase 13C-1 adds the
 * lifecycle transitions accept()/decline()/cancel() (see that section
 * below). Still no contact-detail release, no Interaction, no Controller/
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

    // ===================================================================
    // Phase 13C-1 — lifecycle transitions: accept / decline / cancel
    // ===================================================================

    private function pendingContactRequest(?User $owner = null, ?User $requester = null, array $overrides = []): ContactRequest
    {
        return ContactRequest::factory()
            ->for($owner ?? $this->activeUser(), 'owner')
            ->for($requester ?? $this->activeUser(), 'requester')
            ->create($overrides + ['status' => ContactRequestStatus::Pending, 'expires_at' => now()->addDays(7)]);
    }

    // -------------------------------------------------------------
    // Happy path
    // -------------------------------------------------------------

    public function test_owner_can_accept_a_pending_request(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester);

        $result = $this->service()->accept($owner, $contactRequest);

        $this->assertSame(ContactRequestStatus::Accepted, $result->status);
        $this->assertNotNull($result->accepted_at);
        $this->assertDatabaseHas('contact_requests', [
            'id' => $contactRequest->id,
            'status' => 'accepted',
        ]);
    }

    public function test_owner_can_decline_a_pending_request(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester);

        $result = $this->service()->decline($owner, $contactRequest);

        $this->assertSame(ContactRequestStatus::Declined, $result->status);
        $this->assertNotNull($result->declined_at);
        $this->assertDatabaseHas('contact_requests', [
            'id' => $contactRequest->id,
            'status' => 'declined',
        ]);
    }

    public function test_requester_can_cancel_a_pending_request(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester);

        $result = $this->service()->cancel($requester, $contactRequest);

        $this->assertSame(ContactRequestStatus::Cancelled, $result->status);
        $this->assertNotNull($result->cancelled_at);
        $this->assertDatabaseHas('contact_requests', [
            'id' => $contactRequest->id,
            'status' => 'cancelled',
        ]);
    }

    // -------------------------------------------------------------
    // Wrong actor for the ability (authorization)
    // -------------------------------------------------------------

    public function test_requester_cannot_accept_their_own_request(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester);

        $this->expectException(AuthorizationException::class);
        $this->service()->accept($requester, $contactRequest);
    }

    public function test_requester_cannot_decline_their_own_request(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester);

        $this->expectException(AuthorizationException::class);
        $this->service()->decline($requester, $contactRequest);
    }

    public function test_owner_cannot_cancel_a_request_on_their_own_advertisement(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester);

        $this->expectException(AuthorizationException::class);
        $this->service()->cancel($owner, $contactRequest);
    }

    public function test_unrelated_user_cannot_accept(): void
    {
        $contactRequest = $this->pendingContactRequest();
        $unrelated = $this->activeUser();

        $this->expectException(AuthorizationException::class);
        $this->service()->accept($unrelated, $contactRequest);
    }

    public function test_unrelated_user_cannot_decline(): void
    {
        $contactRequest = $this->pendingContactRequest();
        $unrelated = $this->activeUser();

        $this->expectException(AuthorizationException::class);
        $this->service()->decline($unrelated, $contactRequest);
    }

    public function test_unrelated_user_cannot_cancel(): void
    {
        $contactRequest = $this->pendingContactRequest();
        $unrelated = $this->activeUser();

        $this->expectException(AuthorizationException::class);
        $this->service()->cancel($unrelated, $contactRequest);
    }

    // -------------------------------------------------------------
    // Already-transitioned requests cannot transition again
    // -------------------------------------------------------------

    public function test_already_accepted_request_cannot_be_accepted_again(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = ContactRequest::factory()->for($owner, 'owner')->for($requester, 'requester')->accepted()->create();

        try {
            $this->service()->accept($owner, $contactRequest);
            $this->fail('Expected ContactRequestException was not thrown.');
        } catch (ContactRequestException $e) {
            $this->assertSame('not_pending', $e->reason);
        }
    }

    public function test_already_declined_request_cannot_be_declined_again(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = ContactRequest::factory()->for($owner, 'owner')->for($requester, 'requester')->declined()->create();

        try {
            $this->service()->decline($owner, $contactRequest);
            $this->fail('Expected ContactRequestException was not thrown.');
        } catch (ContactRequestException $e) {
            $this->assertSame('not_pending', $e->reason);
        }
    }

    public function test_already_cancelled_request_cannot_be_cancelled_again(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = ContactRequest::factory()->for($owner, 'owner')->for($requester, 'requester')->cancelled()->create();

        try {
            $this->service()->cancel($requester, $contactRequest);
            $this->fail('Expected ContactRequestException was not thrown.');
        } catch (ContactRequestException $e) {
            $this->assertSame('not_pending', $e->reason);
        }
    }

    public function test_declined_request_cannot_be_accepted(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = ContactRequest::factory()->for($owner, 'owner')->for($requester, 'requester')->declined()->create();

        try {
            $this->service()->accept($owner, $contactRequest);
            $this->fail('Expected ContactRequestException was not thrown.');
        } catch (ContactRequestException $e) {
            $this->assertSame('not_pending', $e->reason);
        }
    }

    public function test_cancelled_request_cannot_be_accepted_or_declined(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = ContactRequest::factory()->for($owner, 'owner')->for($requester, 'requester')->cancelled()->create();

        try {
            $this->service()->accept($owner, $contactRequest);
            $this->fail('Expected ContactRequestException was not thrown.');
        } catch (ContactRequestException $e) {
            $this->assertSame('not_pending', $e->reason);
        }

        try {
            $this->service()->decline($owner, $contactRequest);
            $this->fail('Expected ContactRequestException was not thrown.');
        } catch (ContactRequestException $e) {
            $this->assertSame('not_pending', $e->reason);
        }
    }

    // -------------------------------------------------------------
    // Time-expired (still `pending`, but past expires_at) requests
    // -------------------------------------------------------------

    public function test_time_expired_pending_request_cannot_be_accepted(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester, ['expires_at' => now()->subDay()]);

        try {
            $this->service()->accept($owner, $contactRequest);
            $this->fail('Expected ContactRequestException was not thrown.');
        } catch (ContactRequestException $e) {
            $this->assertSame('expired', $e->reason);
        }
    }

    public function test_time_expired_pending_request_cannot_be_declined(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester, ['expires_at' => now()->subDay()]);

        try {
            $this->service()->decline($owner, $contactRequest);
            $this->fail('Expected ContactRequestException was not thrown.');
        } catch (ContactRequestException $e) {
            $this->assertSame('expired', $e->reason);
        }
    }

    public function test_time_expired_pending_request_cannot_be_cancelled(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester, ['expires_at' => now()->subDay()]);

        try {
            $this->service()->cancel($requester, $contactRequest);
            $this->fail('Expected ContactRequestException was not thrown.');
        } catch (ContactRequestException $e) {
            $this->assertSame('expired', $e->reason);
        }
    }

    public function test_time_expired_request_is_not_mutated_by_a_rejected_transition_attempt(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester, ['expires_at' => now()->subDay()]);

        try {
            $this->service()->accept($owner, $contactRequest);
        } catch (ContactRequestException) {
            // expected
        }

        $this->assertDatabaseHas('contact_requests', [
            'id' => $contactRequest->id,
            'status' => 'pending',
            'accepted_at' => null,
        ]);
    }

    // -------------------------------------------------------------
    // Repeated / failed transitions never alter lifecycle timestamps
    // -------------------------------------------------------------

    public function test_repeated_accept_attempt_does_not_change_the_original_accepted_at(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester);

        $accepted = $this->service()->accept($owner, $contactRequest);
        $originalAcceptedAt = $accepted->accepted_at;

        try {
            $this->service()->accept($owner, $accepted);
        } catch (ContactRequestException) {
            // expected
        }

        $this->assertTrue($originalAcceptedAt->equalTo($accepted->fresh()->accepted_at));
    }

    // -------------------------------------------------------------
    // Concurrency / stale-model safety: the winning transition cannot be
    // overwritten by a second attempt on the same row (see
    // transitionPending()'s lockForUpdate()-then-recheck design).
    // -------------------------------------------------------------

    public function test_second_transition_attempt_on_an_already_transitioned_row_cannot_overwrite_the_winner(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester);

        // The requester "loses the race" and cancels first.
        $cancelled = $this->service()->cancel($requester, $contactRequest);

        // The owner's stale in-memory copy still reads status=pending; the
        // Service must re-read the row itself rather than trusting it.
        try {
            $this->service()->accept($owner, $contactRequest);
            $this->fail('Expected ContactRequestException was not thrown.');
        } catch (ContactRequestException $e) {
            $this->assertSame('not_pending', $e->reason);
        }

        $this->assertSame(ContactRequestStatus::Cancelled, $cancelled->fresh()->status);
        $this->assertNull($cancelled->fresh()->accepted_at);
    }

    // -------------------------------------------------------------
    // Actor eligibility (guardActorIsActive)
    // -------------------------------------------------------------

    public function test_suspended_owner_cannot_accept(): void
    {
        $owner = User::factory()->suspended()->create();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester);

        $this->expectException(AuthorizationException::class);
        $this->service()->accept($owner, $contactRequest);
    }

    public function test_banned_requester_cannot_cancel(): void
    {
        $owner = $this->activeUser();
        $requester = User::factory()->banned()->create();
        $contactRequest = $this->pendingContactRequest($owner, $requester);

        $this->expectException(AuthorizationException::class);
        $this->service()->cancel($requester, $contactRequest);
    }

    // -------------------------------------------------------------
    // Privacy / no contact-detail exposure
    // -------------------------------------------------------------

    public function test_accept_does_not_expose_phone_or_telegram_information(): void
    {
        $owner = User::factory()->create();
        $owner->phone = '+16045550199';
        $owner->telegram_username = 'owner_telegram';
        $owner->save();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester);

        $result = $this->service()->accept($owner, $contactRequest);

        $columns = array_keys($result->getAttributes());
        $this->assertNotContains('phone', $columns);
        $this->assertNotContains('telegram_username', $columns);
    }

    public function test_audit_logs_for_lifecycle_transitions_never_contain_phone_information(): void
    {
        $owner = User::factory()->create();
        $owner->phone = '+16045550199';
        $owner->save();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester);

        $this->service()->accept($owner, $contactRequest);

        $log = AdminAuditLog::where('action', 'contact_request.accepted')->firstOrFail();

        $this->assertStringNotContainsString('+16045550199', json_encode($log->after_json));
    }

    // -------------------------------------------------------------
    // Telegram isolation
    // -------------------------------------------------------------

    public function test_no_telegram_job_or_event_is_triggered_by_accept(): void
    {
        Queue::fake();
        Http::fake();
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester);

        $this->service()->accept($owner, $contactRequest);

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
        Http::assertNothingSent();
    }

    public function test_no_telegram_job_or_event_is_triggered_by_decline(): void
    {
        Queue::fake();
        Http::fake();
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester);

        $this->service()->decline($owner, $contactRequest);

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
        Http::assertNothingSent();
    }

    public function test_no_telegram_job_or_event_is_triggered_by_cancel(): void
    {
        Queue::fake();
        Http::fake();
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester);

        $this->service()->cancel($requester, $contactRequest);

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
        Http::assertNothingSent();
    }

    // -------------------------------------------------------------
    // Audit log content
    // -------------------------------------------------------------

    public function test_audit_log_is_written_for_each_lifecycle_transition(): void
    {
        $owner1 = $this->activeUser();
        $requester1 = $this->activeUser();
        $accept = $this->pendingContactRequest($owner1, $requester1);
        $this->service()->accept($owner1, $accept);

        $owner2 = $this->activeUser();
        $requester2 = $this->activeUser();
        $decline = $this->pendingContactRequest($owner2, $requester2);
        $this->service()->decline($owner2, $decline);

        $owner3 = $this->activeUser();
        $requester3 = $this->activeUser();
        $cancel = $this->pendingContactRequest($owner3, $requester3);
        $this->service()->cancel($requester3, $cancel);

        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'contact_request.accepted',
            'subject_id' => $accept->id,
            'actor_user_id' => $owner1->id,
        ]);
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'contact_request.declined',
            'subject_id' => $decline->id,
            'actor_user_id' => $owner2->id,
        ]);
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'contact_request.cancelled',
            'subject_id' => $cancel->id,
            'actor_user_id' => $requester3->id,
        ]);
    }

    // ===================================================================
    // Phase 13D — released contact details after acceptance
    // ===================================================================

    private function acceptedContactRequest(?User $owner = null, ?User $requester = null): ContactRequest
    {
        return ContactRequest::factory()
            ->for($owner ?? $this->activeUser(), 'owner')
            ->for($requester ?? $this->activeUser(), 'requester')
            ->accepted()
            ->create();
    }

    // -------------------------------------------------------------
    // Disclosure follows the owner's Profile privacy preference
    // -------------------------------------------------------------

    public function test_requester_sees_both_phone_and_email_when_owner_enables_both(): void
    {
        $owner = $this->activeUser();
        $owner->email = 'owner@example.test';
        $owner->phone = '+16045550100';
        $owner->save();
        Profile::factory()->for($owner)->create([
            'show_phone' => true,
            'show_email' => true,
        ]);
        $requester = $this->activeUser();
        $contactRequest = $this->acceptedContactRequest($owner, $requester);

        $result = $this->service()->releasedContact($requester, $contactRequest);

        $this->assertSame('+16045550100', $result['phone']);
        $this->assertSame('owner@example.test', $result['email']);
    }

    public function test_show_phone_true_and_show_email_false_discloses_only_phone(): void
    {
        $owner = $this->activeUser();
        $owner->email = 'owner@example.test';
        $owner->phone = '+16045550100';
        $owner->save();
        Profile::factory()->for($owner)->create([
            'show_phone' => true,
            'show_email' => false,
        ]);
        $requester = $this->activeUser();
        $contactRequest = $this->acceptedContactRequest($owner, $requester);

        $result = $this->service()->releasedContact($requester, $contactRequest);

        $this->assertSame('+16045550100', $result['phone']);
        $this->assertNull($result['email']);
    }

    public function test_show_email_true_and_show_phone_false_discloses_only_email(): void
    {
        $owner = $this->activeUser();
        $owner->email = 'owner@example.test';
        $owner->phone = '+16045550100';
        $owner->save();
        Profile::factory()->for($owner)->create([
            'show_phone' => false,
            'show_email' => true,
        ]);
        $requester = $this->activeUser();
        $contactRequest = $this->acceptedContactRequest($owner, $requester);

        $result = $this->service()->releasedContact($requester, $contactRequest);

        $this->assertNull($result['phone']);
        $this->assertSame('owner@example.test', $result['email']);
    }

    public function test_show_phone_false_hides_phone(): void
    {
        $owner = $this->activeUser();
        $owner->phone = '+16045550100';
        $owner->save();
        Profile::factory()->for($owner)->create([
            'show_phone' => false,
            'show_email' => false,
        ]);
        $requester = $this->activeUser();
        $contactRequest = $this->acceptedContactRequest($owner, $requester);

        $result = $this->service()->releasedContact($requester, $contactRequest);

        $this->assertNull($result['phone']);
        $this->assertNull($result['email']);
    }

    public function test_show_email_false_hides_email(): void
    {
        $owner = $this->activeUser();
        $owner->email = 'owner@example.test';
        $owner->save();
        Profile::factory()->for($owner)->create([
            'show_phone' => false,
            'show_email' => false,
        ]);
        $requester = $this->activeUser();
        $contactRequest = $this->acceptedContactRequest($owner, $requester);

        $result = $this->service()->releasedContact($requester, $contactRequest);

        $this->assertNull($result['phone']);
        $this->assertNull($result['email']);
    }

    /**
     * قرارداد محصول تازه: contact_preference دیگر هیچ نقشی در این Gate
     * ندارد — حتی اگر ستون قدیمی contact_preference مقداری بگذارد که با
     * show_phone/show_email در تضاد باشد، فقط همان دو Flag تصمیم می‌گیرند.
     */
    public function test_contact_preference_column_is_no_longer_consulted(): void
    {
        $owner = $this->activeUser();
        $owner->phone = '+16045550100';
        $owner->save();
        Profile::factory()->for($owner)->create([
            'show_phone' => true,
            'show_email' => false,
            'contact_preference' => Profile::CONTACT_TELEGRAM,
        ]);
        $requester = $this->activeUser();
        $contactRequest = $this->acceptedContactRequest($owner, $requester);

        $result = $this->service()->releasedContact($requester, $contactRequest);

        $this->assertSame('+16045550100', $result['phone']);
    }

    /**
     * قرارداد محصول تازه: Telegram دیگر هیچ‌گاه به‌عنوان اطلاعات تماس
     * افشا نمی‌شود — حتی اگر ستون قدیمی show_telegram=true باشد (داده
     * قدیمی/Dormant).
     */
    public function test_telegram_username_is_never_disclosed_even_when_legacy_show_telegram_is_true(): void
    {
        $owner = $this->activeUser();
        $owner->telegram_username = 'owner_handle';
        $owner->save();
        Profile::factory()->for($owner)->create([
            'show_phone' => false,
            'show_email' => false,
            'show_telegram' => true,
            'contact_preference' => Profile::CONTACT_TELEGRAM,
        ]);
        $requester = $this->activeUser();
        $contactRequest = $this->acceptedContactRequest($owner, $requester);

        $result = $this->service()->releasedContact($requester, $contactRequest);

        $this->assertArrayNotHasKey('telegram_username', $result);
    }

    public function test_owner_without_a_profile_discloses_nothing(): void
    {
        $owner = $this->activeUser();
        $owner->phone = '+16045550100';
        $owner->save();
        // Deliberately no Profile row created for $owner.
        $requester = $this->activeUser();
        $contactRequest = $this->acceptedContactRequest($owner, $requester);

        $result = $this->service()->releasedContact($requester, $contactRequest);

        $this->assertNull($result['phone']);
        $this->assertNull($result['email']);
    }

    public function test_owner_with_no_phone_linked_discloses_nothing_even_if_allowed(): void
    {
        $owner = $this->activeUser();
        Profile::factory()->for($owner)->create([
            'show_phone' => true,
            'show_email' => true,
        ]);
        $requester = $this->activeUser();
        $contactRequest = $this->acceptedContactRequest($owner, $requester);

        $result = $this->service()->releasedContact($requester, $contactRequest);

        $this->assertNull($result['phone']);
    }

    public function test_released_contact_never_contains_unexpected_fields(): void
    {
        $owner = $this->activeUser();
        Profile::factory()->for($owner)->create(['show_phone' => true, 'show_email' => true]);
        $requester = $this->activeUser();
        $contactRequest = $this->acceptedContactRequest($owner, $requester);

        $result = $this->service()->releasedContact($requester, $contactRequest);

        $this->assertSame(['phone', 'email'], array_keys($result));
    }

    /**
     * آدرس اطلاعات خصوصی حساب/پروفایل است — هرگز از طریق افشای درخواست
     * تماس منتشر نمی‌شود، حتی وقتی هر دو Toggle دیگر روشن‌اند.
     */
    public function test_address_is_never_disclosed_through_released_contact(): void
    {
        $owner = $this->activeUser();
        Profile::factory()->for($owner)->create([
            'show_phone' => true,
            'show_email' => true,
            'address' => '123 Private Street, Apt 5',
        ]);
        $requester = $this->activeUser();
        $contactRequest = $this->acceptedContactRequest($owner, $requester);

        $result = $this->service()->releasedContact($requester, $contactRequest);

        $this->assertArrayNotHasKey('address', $result);
        $this->assertSame(['phone', 'email'], array_keys($result));
    }

    // -------------------------------------------------------------
    // Authorization boundaries
    // -------------------------------------------------------------

    public function test_owner_cannot_view_their_own_contact_release_via_this_method(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->acceptedContactRequest($owner, $requester);

        $this->expectException(AuthorizationException::class);
        $this->service()->releasedContact($owner, $contactRequest);
    }

    public function test_unrelated_user_cannot_view_released_contact(): void
    {
        $contactRequest = $this->acceptedContactRequest();
        $unrelated = $this->activeUser();

        $this->expectException(AuthorizationException::class);
        $this->service()->releasedContact($unrelated, $contactRequest);
    }

    public function test_pending_request_cannot_release_contact(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester);

        $this->expectException(AuthorizationException::class);
        $this->service()->releasedContact($requester, $contactRequest);
    }

    public function test_declined_request_cannot_release_contact(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = ContactRequest::factory()->for($owner, 'owner')->for($requester, 'requester')->declined()->create();

        $this->expectException(AuthorizationException::class);
        $this->service()->releasedContact($requester, $contactRequest);
    }

    public function test_cancelled_request_cannot_release_contact(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = ContactRequest::factory()->for($owner, 'owner')->for($requester, 'requester')->cancelled()->create();

        $this->expectException(AuthorizationException::class);
        $this->service()->releasedContact($requester, $contactRequest);
    }

    public function test_expired_request_cannot_release_contact(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = ContactRequest::factory()->for($owner, 'owner')->for($requester, 'requester')->expired()->create();

        $this->expectException(AuthorizationException::class);
        $this->service()->releasedContact($requester, $contactRequest);
    }

    public function test_suspended_requester_cannot_view_released_contact(): void
    {
        $owner = $this->activeUser();
        $requester = User::factory()->suspended()->create();
        $contactRequest = $this->acceptedContactRequest($owner, $requester);

        $this->expectException(AuthorizationException::class);
        $this->service()->releasedContact($requester, $contactRequest);
    }

    // -------------------------------------------------------------
    // Telegram isolation
    // -------------------------------------------------------------

    public function test_no_telegram_job_or_event_is_triggered_by_viewing_released_contact(): void
    {
        Queue::fake();
        Http::fake();
        $owner = $this->activeUser();
        Profile::factory()->for($owner)->create(['show_phone' => true, 'show_email' => true]);
        $requester = $this->activeUser();
        $contactRequest = $this->acceptedContactRequest($owner, $requester);

        $this->service()->releasedContact($requester, $contactRequest);

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
        Http::assertNothingSent();
    }

    // ===================================================================
    // Phase 14A — automatic Interaction creation on acceptance
    // ===================================================================

    public function test_accepting_a_request_creates_exactly_one_interaction(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester);

        $accepted = $this->service()->accept($owner, $contactRequest);

        $this->assertSame(
            1,
            Interaction::where('contact_request_id', $accepted->id)->count()
        );
    }

    /**
     * Proves the atomicity guarantee documented on
     * ContactRequestService::accept(): if Interaction creation fails for
     * any reason, the entire transaction rolls back, so the ContactRequest
     * reverts to and remains `pending` — never left "accepted with no
     * Interaction."
     */
    public function test_interaction_creation_failure_rolls_back_the_contact_request_acceptance(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester);

        $mock = Mockery::mock(InteractionService::class);
        $mock->shouldReceive('createFromAcceptedContactRequest')
            ->once()
            ->andThrow(new RuntimeException('Simulated Interaction creation failure'));
        $this->app->instance(InteractionService::class, $mock);

        try {
            $this->service()->accept($owner, $contactRequest);
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException) {
            // expected
        }

        $fresh = $contactRequest->fresh();
        $this->assertSame(ContactRequestStatus::Pending, $fresh->status);
        $this->assertNull($fresh->accepted_at);
        $this->assertSame(0, AdminAuditLog::where('action', 'contact_request.accepted')->count());
        $this->assertSame(0, Interaction::count());
    }

    // ===================================================================
    // Phase 15B-A — blocking integration
    // ===================================================================

    private function blockService(): UserBlockService
    {
        return app(UserBlockService::class);
    }

    // -------------------------------------------------------------
    // request() — bidirectional prevention
    // -------------------------------------------------------------

    public function test_requester_cannot_create_a_request_when_they_blocked_the_owner(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $advertisement = $this->publishedAdvertisement($owner);
        $this->blockService()->block($requester, $owner);

        try {
            $this->service()->request($requester, $advertisement);
            $this->fail('Expected ContactRequestException was not thrown.');
        } catch (ContactRequestException $e) {
            $this->assertSame('blocked', $e->reason);
        }

        $this->assertSame(0, ContactRequest::count());
    }

    public function test_requester_cannot_create_a_request_when_the_owner_blocked_them(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $advertisement = $this->publishedAdvertisement($owner);
        $this->blockService()->block($owner, $requester);

        try {
            $this->service()->request($requester, $advertisement);
            $this->fail('Expected ContactRequestException was not thrown.');
        } catch (ContactRequestException $e) {
            $this->assertSame('blocked', $e->reason);
        }

        $this->assertSame(0, ContactRequest::count());
    }

    public function test_unrelated_block_does_not_prevent_a_new_request(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $unrelated = $this->activeUser();
        $advertisement = $this->publishedAdvertisement($owner);
        $this->blockService()->block($requester, $unrelated);

        $contactRequest = $this->service()->request($requester, $advertisement);

        $this->assertSame(ContactRequestStatus::Pending, $contactRequest->status);
    }

    public function test_unblocking_restores_the_ability_to_create_a_new_request(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $advertisement = $this->publishedAdvertisement($owner);
        $this->blockService()->block($owner, $requester);
        $this->blockService()->unblock($owner, $requester);

        $contactRequest = $this->service()->request($requester, $advertisement);

        $this->assertSame(ContactRequestStatus::Pending, $contactRequest->status);
    }

    // -------------------------------------------------------------
    // accept() — cannot accept a pending request created before a block
    // -------------------------------------------------------------

    public function test_owner_cannot_accept_a_pending_request_after_blocking_the_requester(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester);
        $this->blockService()->block($owner, $requester);

        try {
            $this->service()->accept($owner, $contactRequest->fresh());
            $this->fail('Expected ContactRequestException was not thrown.');
        } catch (ContactRequestException $e) {
            $this->assertSame('blocked', $e->reason);
        }
    }

    public function test_owner_cannot_accept_a_pending_request_after_the_requester_blocked_them(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester);
        $this->blockService()->block($requester, $owner);

        $this->expectException(ContactRequestException::class);
        $this->service()->accept($owner, $contactRequest->fresh());
    }

    /**
     * App\Services\UserBlockService::block() already cancels this exact
     * pending request the instant the block is created (see
     * tests/Feature/UserBlock/UserBlockServiceTest.php) — so by the time
     * accept() is attempted, the row is already `cancelled`, not `pending`.
     * guardNotBlocked() still runs first inside accept() regardless (see
     * this class's own docblock) and throws 'blocked' before the
     * transaction's own 'not_pending' check is ever reached — this test
     * documents that the two users being blocked is what accept() reports,
     * even though the row itself is independently no longer pending either.
     */
    public function test_pending_request_already_cancelled_by_a_block_cannot_be_accepted(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester);
        $this->blockService()->block($owner, $requester);

        $this->assertSame(ContactRequestStatus::Cancelled, $contactRequest->fresh()->status);

        try {
            $this->service()->accept($owner, $contactRequest->fresh());
            $this->fail('Expected ContactRequestException was not thrown.');
        } catch (ContactRequestException $e) {
            $this->assertSame('blocked', $e->reason);
        }
    }

    // -------------------------------------------------------------
    // Accepted requests / Interactions are historically intact
    // -------------------------------------------------------------

    public function test_accepting_before_a_block_leaves_the_acceptance_intact(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester);
        $accepted = $this->service()->accept($owner, $contactRequest);

        $this->blockService()->block($owner, $requester);

        $this->assertSame(ContactRequestStatus::Accepted, $accepted->fresh()->status);
    }

    // -------------------------------------------------------------
    // releasedContact() — re-checked at access time
    // -------------------------------------------------------------

    public function test_released_contact_is_denied_once_the_owner_blocks_the_requester(): void
    {
        $owner = $this->activeUser();
        Profile::factory()->for($owner)->create(['show_phone' => true, 'show_email' => true]);
        $requester = $this->activeUser();
        $contactRequest = $this->acceptedContactRequest($owner, $requester);
        $this->blockService()->block($owner, $requester);

        try {
            $this->service()->releasedContact($requester, $contactRequest);
            $this->fail('Expected ContactRequestException was not thrown.');
        } catch (ContactRequestException $e) {
            $this->assertSame('blocked', $e->reason);
        }
    }

    public function test_released_contact_is_denied_once_the_requester_blocks_the_owner(): void
    {
        $owner = $this->activeUser();
        Profile::factory()->for($owner)->create(['show_phone' => true, 'show_email' => true]);
        $requester = $this->activeUser();
        $contactRequest = $this->acceptedContactRequest($owner, $requester);
        $this->blockService()->block($requester, $owner);

        $this->expectException(ContactRequestException::class);
        $this->service()->releasedContact($requester, $contactRequest);
    }

    /**
     * Unblocking must not proactively re-expose anything — it simply makes
     * the next live releasedContact() call succeed normally again, exactly
     * as if no block had ever existed, honouring the owner's Profile
     * preference the same way every other releasedContact() test does.
     */
    public function test_released_contact_works_again_after_unblocking(): void
    {
        $owner = $this->activeUser();
        $owner->phone = '+16045550100';
        $owner->save();
        Profile::factory()->for($owner)->create(['show_phone' => true, 'show_email' => true]);
        $requester = $this->activeUser();
        $contactRequest = $this->acceptedContactRequest($owner, $requester);
        $this->blockService()->block($owner, $requester);
        $this->blockService()->unblock($owner, $requester);

        $result = $this->service()->releasedContact($requester, $contactRequest);

        $this->assertNotNull($result['phone']);
    }
}
