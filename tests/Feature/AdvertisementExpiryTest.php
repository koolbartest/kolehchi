<?php

namespace Tests\Feature;

use App\Models\AdminAuditLog;
use App\Models\Advertisement;
use App\Models\User;
use App\Services\AdvertisementService;
use Database\Seeders\RoleSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/**
 * Phase 12A — coverage for the Advertisement expiration sweep
 * (App\Console\Commands\ExpireAdvertisementsCommand). Mirrors
 * TravelerVerificationExpiryTest's structure/conventions for the sibling
 * sweep, with one addition: per-record failure isolation (Phase 12A's own
 * requirement, not present in the traveler-verification sweep).
 *
 * Every transition-producing assertion here goes through the command, which
 * itself only ever calls AdvertisementService::expireDueForSystemSweep() —
 * see tests/Feature/Advertisement/AdvertisementServiceTest.php for direct
 * coverage of that Service method in isolation (including the audit log
 * shape and the same-row double-invocation safety that also protects
 * concurrent sweep runs).
 */
class AdvertisementExpiryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    // -----------------------------------------------------------------
    // Core transition rules
    // -----------------------------------------------------------------

    public function test_due_published_advertisement_expires(): void
    {
        $owner = User::factory()->create();
        $due = Advertisement::factory()->for($owner)->published()->create([
            'expires_at' => now()->subDays(2),
        ]);

        $this->artisan('koolbar:expire-advertisements')->assertSuccessful();

        $this->assertSame(Advertisement::STATUS_EXPIRED, $due->fresh()->status);
    }

    public function test_future_published_advertisement_is_untouched(): void
    {
        $owner = User::factory()->create();
        $future = Advertisement::factory()->for($owner)->published()->create([
            'expires_at' => now()->addDays(5),
        ]);

        $this->artisan('koolbar:expire-advertisements')->assertSuccessful();

        $this->assertSame(Advertisement::STATUS_PUBLISHED, $future->fresh()->status);
    }

    public function test_published_advertisement_with_null_expires_at_is_untouched(): void
    {
        $owner = User::factory()->create();
        $noExpiry = Advertisement::factory()->for($owner)->published()->create([
            'expires_at' => null,
        ]);

        $this->artisan('koolbar:expire-advertisements')->assertSuccessful();

        $this->assertSame(Advertisement::STATUS_PUBLISHED, $noExpiry->fresh()->status);
    }

    public function test_already_expired_advertisement_remains_unchanged(): void
    {
        $owner = User::factory()->create();
        $alreadyExpired = Advertisement::factory()->for($owner)->expired()->create();

        $this->artisan('koolbar:expire-advertisements')->assertSuccessful();

        $this->assertSame(Advertisement::STATUS_EXPIRED, $alreadyExpired->fresh()->status);
    }

    /**
     * pending_review/rejected/suspended/archived are all excluded purely by
     * scopeDueForExpiration()'s own `status = published` filter — never
     * even scanned, regardless of expires_at — so no separate guard code
     * exists (or is needed) in the Service or the command for any of them.
     */
    public function test_pending_rejected_suspended_and_archived_advertisements_are_never_touched(): void
    {
        $owner = User::factory()->create();
        $pastExpiry = now()->subDays(5);

        $pending = Advertisement::factory()->for($owner)->create([
            'status' => Advertisement::STATUS_PENDING_REVIEW,
            'expires_at' => $pastExpiry,
        ]);
        $rejected = Advertisement::factory()->for($owner)->rejected()->create([
            'expires_at' => $pastExpiry,
        ]);
        $suspended = Advertisement::factory()->for($owner)->create([
            'status' => Advertisement::STATUS_SUSPENDED,
            'expires_at' => $pastExpiry,
        ]);
        $archived = Advertisement::factory()->for($owner)->create([
            'status' => Advertisement::STATUS_ARCHIVED,
            'expires_at' => $pastExpiry,
        ]);

        $this->artisan('koolbar:expire-advertisements')
            ->expectsOutputToContain('Scanned: 0')
            ->assertSuccessful();

        $this->assertSame(Advertisement::STATUS_PENDING_REVIEW, $pending->fresh()->status);
        $this->assertSame(Advertisement::STATUS_REJECTED, $rejected->fresh()->status);
        $this->assertSame(Advertisement::STATUS_SUSPENDED, $suspended->fresh()->status);
        $this->assertSame(Advertisement::STATUS_ARCHIVED, $archived->fresh()->status);
    }

    public function test_deleted_advertisement_is_never_touched(): void
    {
        $owner = User::factory()->create();
        $deleted = Advertisement::factory()->for($owner)->published()->create([
            'expires_at' => now()->subDays(2),
        ]);
        $deleted->delete();

        $this->artisan('koolbar:expire-advertisements')
            ->expectsOutputToContain('Scanned: 0')
            ->assertSuccessful();

        $this->assertSame(Advertisement::STATUS_PUBLISHED, Advertisement::withTrashed()->find($deleted->id)->status);
    }

    // -----------------------------------------------------------------
    // Idempotency and duplicate/concurrent execution
    // -----------------------------------------------------------------

    public function test_command_is_idempotent_when_run_twice(): void
    {
        $owner = User::factory()->create();
        $due = Advertisement::factory()->for($owner)->published()->create([
            'expires_at' => now()->subDays(2),
        ]);

        $this->artisan('koolbar:expire-advertisements')->assertSuccessful();
        $this->artisan('koolbar:expire-advertisements')->assertSuccessful();

        $this->assertSame(Advertisement::STATUS_EXPIRED, $due->fresh()->status);
        $this->assertSame(
            1,
            AdminAuditLog::where('action', 'advertisement.auto_expired')->where('subject_id', $due->id)->count(),
            'Running the command twice must not create a duplicate audit log entry.'
        );
    }

    /**
     * A real second OS process racing the first cannot be exercised inside
     * one synchronous PHPUnit run (and the test suite's sqlite :memory:
     * connection does not enforce row-level locking the way MySQL does in
     * production). This instead proves the exact guard that makes
     * concurrent processes safe: AdvertisementService::
     * expireDueForSystemSweep() re-reads the row under lockForUpdate() and
     * re-checks eligibility immediately before writing, rather than trusting
     * the caller's in-memory copy — so a second invocation for the same row
     * (which is exactly what the loser of a real race would do once it
     * acquires the lock) is a safe no-op. See
     * AdvertisementServiceTest::test_expire_due_for_system_sweep_a_second_time_on_the_same_advertisement_is_a_safe_no_op
     * for the direct Service-level assertion this relies on.
     */
    public function test_concurrent_command_execution_is_protected_by_the_service_lock_and_recheck(): void
    {
        $owner = User::factory()->create();
        $due = Advertisement::factory()->for($owner)->published()->create([
            'expires_at' => now()->subDays(2),
        ]);

        $first = app(AdvertisementService::class)->expireDueForSystemSweep($due);
        $second = app(AdvertisementService::class)->expireDueForSystemSweep($due->fresh());

        $this->assertNotNull($first);
        $this->assertNull($second);
        $this->assertSame(
            1,
            AdminAuditLog::where('action', 'advertisement.auto_expired')->where('subject_id', $due->id)->count()
        );
    }

    // -----------------------------------------------------------------
    // Per-record failure isolation
    // -----------------------------------------------------------------

    public function test_one_failed_record_does_not_prevent_later_records_from_processing(): void
    {
        Log::spy();

        $owner = User::factory()->create();
        $failing = Advertisement::factory()->for($owner)->published()->create(['expires_at' => now()->subDays(3)]);
        $succeeding = Advertisement::factory()->for($owner)->published()->create(['expires_at' => now()->subDays(2)]);

        $mock = Mockery::mock(AdvertisementService::class);
        $mock->shouldReceive('expireDueForSystemSweep')
            ->once()
            ->with(Mockery::on(fn (Advertisement $advertisement) => $advertisement->id === $failing->id))
            ->andThrow(new RuntimeException('Simulated failure'));
        $mock->shouldReceive('expireDueForSystemSweep')
            ->once()
            ->with(Mockery::on(fn (Advertisement $advertisement) => $advertisement->id === $succeeding->id))
            ->andReturn($succeeding);

        $this->app->instance(AdvertisementService::class, $mock);

        $this->artisan('koolbar:expire-advertisements')
            ->expectsOutputToContain('Scanned: 2')
            ->expectsOutputToContain('Expired: 1')
            ->expectsOutputToContain('Skipped: 0')
            ->expectsOutputToContain('Failed: 1')
            ->assertFailed();

        Log::shouldHaveReceived('error')->once()->withArgs(
            fn (string $message, array $context) => $context['advertisement_id'] === $failing->id
                && ! array_key_exists('title', $context)
                && ! array_key_exists('description', $context)
                && ! array_key_exists('user', $context)
        );
    }

    public function test_command_succeeds_when_no_record_fails(): void
    {
        $owner = User::factory()->create();
        Advertisement::factory()->for($owner)->published()->create(['expires_at' => now()->subDay()]);

        $this->artisan('koolbar:expire-advertisements')->assertSuccessful();
    }

    // -----------------------------------------------------------------
    // Output reporting
    // -----------------------------------------------------------------

    public function test_command_reports_scanned_expired_skipped_and_failed_counts(): void
    {
        $owner = User::factory()->create();
        Advertisement::factory()->for($owner)->published()->create(['expires_at' => now()->subDays(2)]);
        Advertisement::factory()->for($owner)->published()->create(['expires_at' => now()->subDays(3)]);
        Advertisement::factory()->for($owner)->published()->create(['expires_at' => now()->addDays(5)]); // not due

        $this->artisan('koolbar:expire-advertisements')
            ->expectsOutputToContain('Scanned: 2')
            ->expectsOutputToContain('Expired: 2')
            ->expectsOutputToContain('Skipped: 0')
            ->expectsOutputToContain('Failed: 0')
            ->assertSuccessful();
    }

    public function test_command_reports_no_op_when_nothing_is_due(): void
    {
        $owner = User::factory()->create();
        Advertisement::factory()->for($owner)->published()->create(['expires_at' => now()->addDays(5)]);

        $this->artisan('koolbar:expire-advertisements')
            ->expectsOutputToContain('Scanned: 0')
            ->assertSuccessful();
    }

    // -----------------------------------------------------------------
    // Audit log
    // -----------------------------------------------------------------

    public function test_audit_log_is_written_with_null_actor_and_correct_status_transition(): void
    {
        $owner = User::factory()->create();
        $due = Advertisement::factory()->for($owner)->published()->create([
            'expires_at' => now()->subDays(2),
        ]);

        $this->artisan('koolbar:expire-advertisements')->assertSuccessful();

        $log = AdminAuditLog::where('action', 'advertisement.auto_expired')
            ->where('subject_id', $due->id)
            ->firstOrFail();

        $this->assertNull($log->actor_user_id);
        $this->assertSame(Advertisement::class, $log->subject_type);
        $this->assertSame(Advertisement::STATUS_PUBLISHED, $log->before_json['status']);
        $this->assertSame(Advertisement::STATUS_EXPIRED, $log->after_json['status']);
    }

    public function test_no_audit_log_is_written_for_advertisements_that_are_not_expired(): void
    {
        $owner = User::factory()->create();
        Advertisement::factory()->for($owner)->published()->create(['expires_at' => now()->addDays(5)]);
        Advertisement::factory()->for($owner)->create(['status' => Advertisement::STATUS_PENDING_REVIEW]);

        $this->artisan('koolbar:expire-advertisements')->assertSuccessful();

        $this->assertSame(0, AdminAuditLog::where('action', 'advertisement.auto_expired')->count());
    }

    // -----------------------------------------------------------------
    // Scheduler registration
    // -----------------------------------------------------------------

    public function test_command_is_registered_on_the_scheduler_to_run_daily_without_overlapping(): void
    {
        $schedule = app(Schedule::class);

        $event = collect($schedule->events())
            ->first(fn ($event) => str_contains($event->command ?? '', 'koolbar:expire-advertisements'));

        $this->assertNotNull($event, 'Expected koolbar:expire-advertisements to be registered on the scheduler.');
        $this->assertSame('0 0 * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping, 'Expected the scheduled event to guard against overlapping runs.');
    }
}
