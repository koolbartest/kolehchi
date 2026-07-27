<?php

namespace Tests\Feature;

use App\Enums\ContactRequestStatus;
use App\Jobs\PublishAdvertisementToTelegramJob;
use App\Models\AdminAuditLog;
use App\Models\ContactRequest;
use App\Models\User;
use App\Services\ContactRequestService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/**
 * Phase 13E — coverage for the Contact Request expiration sweep
 * (App\Console\Commands\ExpireContactRequestsCommand). Mirrors
 * tests/Feature/AdvertisementExpiryTest.php's structure/conventions for the
 * sibling sweep, including per-record failure isolation.
 *
 * Every transition-producing assertion here goes through the command, which
 * itself only ever calls
 * App\Services\ContactRequestService::expireDueForSystemSweep() — direct
 * Service-level double-invocation safety is also exercised here (mirroring
 * AdvertisementServiceTest's equivalent) since no separate
 * ContactRequestService-only test class split exists for this domain.
 */
class ContactRequestExpiryTest extends TestCase
{
    use RefreshDatabase;

    private function pendingContactRequest(?User $owner = null, ?User $requester = null, array $overrides = []): ContactRequest
    {
        return ContactRequest::factory()
            ->for($owner ?? User::factory()->create(), 'owner')
            ->for($requester ?? User::factory()->create(), 'requester')
            ->create($overrides + ['status' => ContactRequestStatus::Pending, 'expires_at' => now()->addDays(7)]);
    }

    // -----------------------------------------------------------------
    // Core transition rules
    // -----------------------------------------------------------------

    public function test_due_pending_contact_request_expires(): void
    {
        $due = $this->pendingContactRequest(null, null, ['expires_at' => now()->subDays(2)]);

        $this->artisan('koolbar:expire-contact-requests')->assertSuccessful();

        $fresh = $due->fresh();
        $this->assertSame(ContactRequestStatus::Expired, $fresh->status);
        $this->assertNotNull($fresh->expired_at);
    }

    public function test_future_pending_contact_request_is_untouched(): void
    {
        $future = $this->pendingContactRequest(null, null, ['expires_at' => now()->addDays(5)]);

        $this->artisan('koolbar:expire-contact-requests')->assertSuccessful();

        $this->assertSame(ContactRequestStatus::Pending, $future->fresh()->status);
        $this->assertNull($future->fresh()->expired_at);
    }

    /**
     * accepted/declined/cancelled/already-expired requests are all excluded
     * purely by scopeDueForExpiration()'s own `status = pending` filter —
     * never even scanned, regardless of expires_at — so no separate guard
     * code exists (or is needed) in the Service or the command for any of
     * them.
     */
    public function test_accepted_declined_cancelled_and_already_expired_requests_are_never_touched(): void
    {
        $owner = User::factory()->create();
        $requester = User::factory()->create();
        $pastExpiry = now()->subDays(5);

        $accepted = ContactRequest::factory()->for($owner, 'owner')->for($requester, 'requester')
            ->accepted()->create(['expires_at' => $pastExpiry]);
        $declined = ContactRequest::factory()->for($owner, 'owner')->for($requester, 'requester')
            ->declined()->create(['expires_at' => $pastExpiry]);
        $cancelled = ContactRequest::factory()->for($owner, 'owner')->for($requester, 'requester')
            ->cancelled()->create(['expires_at' => $pastExpiry]);
        $alreadyExpired = ContactRequest::factory()->for($owner, 'owner')->for($requester, 'requester')
            ->expired()->create();

        $this->artisan('koolbar:expire-contact-requests')
            ->expectsOutputToContain('Scanned: 0')
            ->assertSuccessful();

        $this->assertSame(ContactRequestStatus::Accepted, $accepted->fresh()->status);
        $this->assertSame(ContactRequestStatus::Declined, $declined->fresh()->status);
        $this->assertSame(ContactRequestStatus::Cancelled, $cancelled->fresh()->status);
        $this->assertSame(ContactRequestStatus::Expired, $alreadyExpired->fresh()->status);
    }

    // -----------------------------------------------------------------
    // Boundary time
    // -----------------------------------------------------------------

    public function test_pending_request_one_second_past_expiration_becomes_expired(): void
    {
        $justPast = $this->pendingContactRequest(null, null, ['expires_at' => now()->subSecond()]);

        $this->artisan('koolbar:expire-contact-requests')->assertSuccessful();

        $this->assertSame(ContactRequestStatus::Expired, $justPast->fresh()->status);
    }

    public function test_pending_request_one_minute_before_expiration_remains_pending(): void
    {
        $notYet = $this->pendingContactRequest(null, null, ['expires_at' => now()->addMinute()]);

        $this->artisan('koolbar:expire-contact-requests')->assertSuccessful();

        $this->assertSame(ContactRequestStatus::Pending, $notYet->fresh()->status);
    }

    // -----------------------------------------------------------------
    // Idempotency and duplicate/concurrent execution
    // -----------------------------------------------------------------

    public function test_command_is_idempotent_when_run_twice(): void
    {
        $due = $this->pendingContactRequest(null, null, ['expires_at' => now()->subDays(2)]);

        $this->artisan('koolbar:expire-contact-requests')->assertSuccessful();
        $this->artisan('koolbar:expire-contact-requests')->assertSuccessful();

        $this->assertSame(ContactRequestStatus::Expired, $due->fresh()->status);
        $this->assertSame(
            1,
            AdminAuditLog::where('action', 'contact_request.auto_expired')->where('subject_id', $due->id)->count(),
            'Running the command twice must not create a duplicate audit log entry.'
        );
    }

    /**
     * A real second OS process racing the first cannot be exercised inside
     * one synchronous PHPUnit run. This instead proves the exact guard that
     * makes concurrent processes safe:
     * ContactRequestService::expireDueForSystemSweep() re-reads the row
     * under lockForUpdate() and re-checks eligibility immediately before
     * writing, rather than trusting the caller's in-memory copy — so a
     * second invocation for the same row (exactly what the loser of a real
     * race would do once it acquires the lock) is a safe no-op.
     */
    public function test_concurrent_command_execution_is_protected_by_the_service_lock_and_recheck(): void
    {
        $due = $this->pendingContactRequest(null, null, ['expires_at' => now()->subDays(2)]);

        $first = app(ContactRequestService::class)->expireDueForSystemSweep($due);
        $second = app(ContactRequestService::class)->expireDueForSystemSweep($due->fresh());

        $this->assertNotNull($first);
        $this->assertNull($second);
        $this->assertSame(
            1,
            AdminAuditLog::where('action', 'contact_request.auto_expired')->where('subject_id', $due->id)->count()
        );
    }

    // -----------------------------------------------------------------
    // Per-record failure isolation
    // -----------------------------------------------------------------

    public function test_one_failed_record_does_not_prevent_later_records_from_processing(): void
    {
        Log::spy();

        $failing = $this->pendingContactRequest(null, null, ['expires_at' => now()->subDays(3)]);
        $succeeding = $this->pendingContactRequest(null, null, ['expires_at' => now()->subDays(2)]);

        $mock = Mockery::mock(ContactRequestService::class);
        $mock->shouldReceive('expireDueForSystemSweep')
            ->once()
            ->with(Mockery::on(fn (ContactRequest $contactRequest) => $contactRequest->id === $failing->id))
            ->andThrow(new RuntimeException('Simulated failure'));
        $mock->shouldReceive('expireDueForSystemSweep')
            ->once()
            ->with(Mockery::on(fn (ContactRequest $contactRequest) => $contactRequest->id === $succeeding->id))
            ->andReturn($succeeding);

        $this->app->instance(ContactRequestService::class, $mock);

        $this->artisan('koolbar:expire-contact-requests')
            ->expectsOutputToContain('Scanned: 2')
            ->expectsOutputToContain('Expired: 1')
            ->expectsOutputToContain('Skipped: 0')
            ->expectsOutputToContain('Failed: 1')
            ->assertFailed();

        Log::shouldHaveReceived('error')->once()->withArgs(
            fn (string $message, array $context) => $context['contact_request_id'] === $failing->id
                && ! array_key_exists('phone', $context)
                && ! array_key_exists('telegram_username', $context)
        );
    }

    public function test_command_succeeds_when_no_record_fails(): void
    {
        $this->pendingContactRequest(null, null, ['expires_at' => now()->subDay()]);

        $this->artisan('koolbar:expire-contact-requests')->assertSuccessful();
    }

    // -----------------------------------------------------------------
    // Output reporting
    // -----------------------------------------------------------------

    public function test_command_reports_scanned_expired_skipped_and_failed_counts(): void
    {
        $this->pendingContactRequest(null, null, ['expires_at' => now()->subDays(2)]);
        $this->pendingContactRequest(null, null, ['expires_at' => now()->subDays(3)]);
        $this->pendingContactRequest(null, null, ['expires_at' => now()->addDays(5)]); // not due

        $this->artisan('koolbar:expire-contact-requests')
            ->expectsOutputToContain('Scanned: 2')
            ->expectsOutputToContain('Expired: 2')
            ->expectsOutputToContain('Skipped: 0')
            ->expectsOutputToContain('Failed: 0')
            ->assertSuccessful();
    }

    public function test_command_reports_no_op_when_nothing_is_due(): void
    {
        $this->pendingContactRequest(null, null, ['expires_at' => now()->addDays(5)]);

        $this->artisan('koolbar:expire-contact-requests')
            ->expectsOutputToContain('Scanned: 0')
            ->assertSuccessful();
    }

    // -----------------------------------------------------------------
    // Audit log
    // -----------------------------------------------------------------

    public function test_audit_log_is_written_with_null_actor_and_correct_status_transition(): void
    {
        $due = $this->pendingContactRequest(null, null, ['expires_at' => now()->subDays(2)]);

        $this->artisan('koolbar:expire-contact-requests')->assertSuccessful();

        $log = AdminAuditLog::where('action', 'contact_request.auto_expired')
            ->where('subject_id', $due->id)
            ->firstOrFail();

        $this->assertNull($log->actor_user_id);
        $this->assertSame(ContactRequest::class, $log->subject_type);
        $this->assertSame('pending', $log->before_json['status']);
        $this->assertSame('expired', $log->after_json['status']);
    }

    public function test_no_audit_log_is_written_for_contact_requests_that_are_not_expired(): void
    {
        $this->pendingContactRequest(null, null, ['expires_at' => now()->addDays(5)]);

        $this->artisan('koolbar:expire-contact-requests')->assertSuccessful();

        $this->assertSame(0, AdminAuditLog::where('action', 'contact_request.auto_expired')->count());
    }

    // -----------------------------------------------------------------
    // Privacy
    // -----------------------------------------------------------------

    public function test_no_phone_or_telegram_information_is_exposed_during_the_sweep(): void
    {
        $owner = User::factory()->create();
        $owner->phone = '+16045550199';
        $owner->telegram_username = 'owner_telegram_handle';
        $owner->save();
        $due = $this->pendingContactRequest($owner, null, ['expires_at' => now()->subDays(2)]);

        $this->artisan('koolbar:expire-contact-requests')->assertSuccessful();

        $this->assertSame(ContactRequestStatus::Expired, $due->fresh()->status);

        $log = AdminAuditLog::where('action', 'contact_request.auto_expired')->where('subject_id', $due->id)->firstOrFail();
        $this->assertStringNotContainsString('+16045550199', json_encode($log->after_json));
        $this->assertStringNotContainsString('owner_telegram_handle', json_encode($log->after_json));
    }

    // -----------------------------------------------------------------
    // Telegram isolation
    // -----------------------------------------------------------------

    public function test_no_telegram_job_or_event_is_triggered_by_the_sweep(): void
    {
        Queue::fake();
        Http::fake();
        $this->pendingContactRequest(null, null, ['expires_at' => now()->subDays(2)]);

        $this->artisan('koolbar:expire-contact-requests')->assertSuccessful();

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
        Http::assertNothingSent();
    }

    // -----------------------------------------------------------------
    // Scheduler registration
    // -----------------------------------------------------------------

    public function test_command_is_registered_on_the_scheduler_to_run_daily_without_overlapping(): void
    {
        $schedule = app(Schedule::class);

        $event = collect($schedule->events())
            ->first(fn ($event) => str_contains($event->command ?? '', 'koolbar:expire-contact-requests'));

        $this->assertNotNull($event, 'Expected koolbar:expire-contact-requests to be registered on the scheduler.');
        $this->assertSame('0 0 * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping, 'Expected the scheduled event to guard against overlapping runs.');
    }
}
