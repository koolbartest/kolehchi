<?php

namespace Tests\Feature\Interaction;

use App\Enums\ContactRequestStatus;
use App\Enums\InteractionStatus;
use App\Jobs\PublishAdvertisementToTelegramJob;
use App\Models\AdminAuditLog;
use App\Models\ContactRequest;
use App\Models\Interaction;
use App\Models\User;
use App\Services\InteractionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Phase 14A — coverage for
 * App\Services\InteractionService::createFromAcceptedContactRequest(),
 * the sole write path for Interaction creation. Integration coverage for
 * how ContactRequestService::accept() actually triggers this (including
 * the atomic-rollback-on-failure guarantee) lives in
 * tests/Feature/ContactRequest/ContactRequestServiceTest.php, not here —
 * this file only exercises the method in isolation.
 */
class InteractionServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): InteractionService
    {
        return app(InteractionService::class);
    }

    private function acceptedContactRequest(?User $owner = null, ?User $requester = null): ContactRequest
    {
        return ContactRequest::factory()
            ->for($owner ?? User::factory()->create(), 'owner')
            ->for($requester ?? User::factory()->create(), 'requester')
            ->accepted()
            ->create();
    }

    // -----------------------------------------------------------------
    // Creation
    // -----------------------------------------------------------------

    public function test_creates_exactly_one_interaction_for_an_accepted_request(): void
    {
        $owner = User::factory()->create();
        $requester = User::factory()->create();
        $contactRequest = $this->acceptedContactRequest($owner, $requester);

        $interaction = $this->service()->createFromAcceptedContactRequest($owner, $contactRequest);

        $this->assertInstanceOf(Interaction::class, $interaction);
        $this->assertSame(InteractionStatus::Active, $interaction->status);
        $this->assertSame(1, Interaction::where('contact_request_id', $contactRequest->id)->count());
    }

    public function test_interaction_snapshots_owner_and_requester_from_the_contact_request(): void
    {
        $owner = User::factory()->create();
        $requester = User::factory()->create();
        $contactRequest = $this->acceptedContactRequest($owner, $requester);

        $interaction = $this->service()->createFromAcceptedContactRequest($owner, $contactRequest);

        $this->assertSame($owner->id, $interaction->owner_id);
        $this->assertSame($requester->id, $interaction->requester_id);
    }

    // -----------------------------------------------------------------
    // Idempotency / duplicate-call safety
    // -----------------------------------------------------------------

    public function test_repeated_calls_for_the_same_contact_request_do_not_create_duplicates(): void
    {
        $owner = User::factory()->create();
        $contactRequest = $this->acceptedContactRequest($owner);

        $first = $this->service()->createFromAcceptedContactRequest($owner, $contactRequest);
        $second = $this->service()->createFromAcceptedContactRequest($owner, $contactRequest->fresh());

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Interaction::where('contact_request_id', $contactRequest->id)->count());
    }

    public function test_repeated_calls_do_not_write_a_duplicate_audit_log_entry(): void
    {
        $owner = User::factory()->create();
        $contactRequest = $this->acceptedContactRequest($owner);

        $this->service()->createFromAcceptedContactRequest($owner, $contactRequest);
        $this->service()->createFromAcceptedContactRequest($owner, $contactRequest->fresh());

        $this->assertSame(
            1,
            AdminAuditLog::where('action', 'interaction.created')->where('subject_id', Interaction::first()->id)->count()
        );
    }

    // -----------------------------------------------------------------
    // Audit log
    // -----------------------------------------------------------------

    public function test_audit_log_is_written_for_a_created_interaction(): void
    {
        $owner = User::factory()->create();
        $contactRequest = $this->acceptedContactRequest($owner);

        $interaction = $this->service()->createFromAcceptedContactRequest($owner, $contactRequest);

        $log = AdminAuditLog::where('action', 'interaction.created')
            ->where('subject_id', $interaction->id)
            ->firstOrFail();

        $this->assertSame($owner->id, $log->actor_user_id);
        $this->assertSame(Interaction::class, $log->subject_type);
    }

    // -----------------------------------------------------------------
    // Privacy
    // -----------------------------------------------------------------

    public function test_no_phone_or_telegram_information_is_persisted_or_returned(): void
    {
        $owner = User::factory()->create();
        $owner->phone = '+16045550199';
        $owner->telegram_username = 'owner_telegram';
        $owner->save();
        $contactRequest = $this->acceptedContactRequest($owner);

        $interaction = $this->service()->createFromAcceptedContactRequest($owner, $contactRequest);

        $columns = array_keys($interaction->getAttributes());
        $this->assertNotContains('phone', $columns);
        $this->assertNotContains('phone_encrypted', $columns);
        $this->assertNotContains('telegram_username', $columns);
    }

    public function test_audit_log_never_contains_phone_or_telegram_information(): void
    {
        $owner = User::factory()->create();
        $owner->phone = '+16045550199';
        $owner->save();
        $contactRequest = $this->acceptedContactRequest($owner);

        $this->service()->createFromAcceptedContactRequest($owner, $contactRequest);

        $log = AdminAuditLog::where('action', 'interaction.created')->firstOrFail();
        $this->assertStringNotContainsString('+16045550199', json_encode($log->after_json));
    }

    // -----------------------------------------------------------------
    // Telegram isolation
    // -----------------------------------------------------------------

    public function test_no_telegram_job_or_event_is_triggered(): void
    {
        Queue::fake();
        Http::fake();
        $owner = User::factory()->create();
        $contactRequest = $this->acceptedContactRequest($owner);

        $this->service()->createFromAcceptedContactRequest($owner, $contactRequest);

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
        Http::assertNothingSent();
    }
}
