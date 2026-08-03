<?php

namespace Tests\Feature;

use App\Enums\CommercialAdvertisementStatus;
use App\Models\AdminAuditLog;
use App\Models\CommercialAdvertisement;
use App\Services\CommercialAdvertisementService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/**
 * Phase 18F — coverage for the Commercial Advertisement (sponsor
 * placement) expiration sweep
 * (App\Console\Commands\ExpireCommercialAdvertisementsCommand). Mirrors
 * AdvertisementExpiryTest's structure/conventions for the sibling sweep,
 * adapted for this domain's simpler three-state lifecycle (active/paused/
 * expired, no nullable `ends_at` the way Advertisement's `expires_at` is
 * nullable — this domain's window is always required, see the Phase 18A
 * migration).
 *
 * Every transition-producing assertion here goes through the command,
 * which itself only ever calls CommercialAdvertisementService::
 * expireDueForSystemSweep() — see
 * tests/Feature/CommercialAdvertisement/CommercialAdvertisementServiceTest.php
 * for direct coverage of that Service method in isolation.
 */
class CommercialAdvertisementExpiryTest extends TestCase
{
    use RefreshDatabase;

    // -----------------------------------------------------------------
    // Core transition rules
    // -----------------------------------------------------------------

    public function test_due_active_placement_expires(): void
    {
        $due = CommercialAdvertisement::factory()->create([
            'status' => CommercialAdvertisementStatus::Active,
            'ends_at' => now()->subDays(2),
        ]);

        $this->artisan('koolbar:expire-commercial-advertisements')->assertSuccessful();

        $this->assertSame(CommercialAdvertisementStatus::Expired, $due->fresh()->status);
    }

    public function test_future_active_placement_is_untouched(): void
    {
        $future = CommercialAdvertisement::factory()->create([
            'status' => CommercialAdvertisementStatus::Active,
            'ends_at' => now()->addDays(5),
        ]);

        $this->artisan('koolbar:expire-commercial-advertisements')->assertSuccessful();

        $this->assertSame(CommercialAdvertisementStatus::Active, $future->fresh()->status);
    }

    public function test_already_expired_placement_remains_unchanged(): void
    {
        $alreadyExpired = CommercialAdvertisement::factory()->expired()->create();

        $this->artisan('koolbar:expire-commercial-advertisements')->assertSuccessful();

        $this->assertSame(CommercialAdvertisementStatus::Expired, $alreadyExpired->fresh()->status);
    }

    /**
     * Excluded purely by the command's own `status = active` filter —
     * never even scanned, regardless of ends_at — mirrors
     * AdvertisementExpiryTest's identical precedent for
     * pending_review/rejected/suspended/archived Advertisement rows.
     */
    public function test_paused_placement_is_never_touched_even_if_past_due(): void
    {
        $paused = CommercialAdvertisement::factory()->paused()->create([
            'ends_at' => now()->subDays(5),
        ]);

        $this->artisan('koolbar:expire-commercial-advertisements')
            ->expectsOutputToContain('Scanned: 0')
            ->assertSuccessful();

        $this->assertSame(CommercialAdvertisementStatus::Paused, $paused->fresh()->status);
    }

    public function test_deleted_placement_is_never_touched(): void
    {
        $deleted = CommercialAdvertisement::factory()->create([
            'status' => CommercialAdvertisementStatus::Active,
            'ends_at' => now()->subDays(2),
        ]);
        $deleted->delete();

        $this->artisan('koolbar:expire-commercial-advertisements')
            ->expectsOutputToContain('Scanned: 0')
            ->assertSuccessful();

        $this->assertSame(CommercialAdvertisementStatus::Active, CommercialAdvertisement::withTrashed()->find($deleted->id)->status);
    }

    // -----------------------------------------------------------------
    // Idempotency and duplicate/concurrent execution
    // -----------------------------------------------------------------

    public function test_command_is_idempotent_when_run_twice(): void
    {
        $due = CommercialAdvertisement::factory()->create([
            'status' => CommercialAdvertisementStatus::Active,
            'ends_at' => now()->subDays(2),
        ]);

        $this->artisan('koolbar:expire-commercial-advertisements')->assertSuccessful();
        $this->artisan('koolbar:expire-commercial-advertisements')->assertSuccessful();

        $this->assertSame(CommercialAdvertisementStatus::Expired, $due->fresh()->status);
        $this->assertSame(
            1,
            AdminAuditLog::where('action', 'commercial_advertisement.auto_expired')->where('subject_id', $due->id)->count(),
            'Running the command twice must not create a duplicate audit log entry.'
        );
    }

    /**
     * A real second OS process racing the first cannot be exercised inside
     * one synchronous PHPUnit run. This instead proves the exact guard
     * that makes concurrent processes safe:
     * CommercialAdvertisementService::expireDueForSystemSweep() re-reads
     * the row under lockForUpdate() and re-checks eligibility immediately
     * before writing, rather than trusting the caller's in-memory copy —
     * so a second invocation for the same row (exactly what the loser of a
     * real race would do once it acquires the lock) is a safe no-op.
     */
    public function test_concurrent_command_execution_is_protected_by_the_service_lock_and_recheck(): void
    {
        $due = CommercialAdvertisement::factory()->create([
            'status' => CommercialAdvertisementStatus::Active,
            'ends_at' => now()->subDays(2),
        ]);

        $first = app(CommercialAdvertisementService::class)->expireDueForSystemSweep($due);
        $second = app(CommercialAdvertisementService::class)->expireDueForSystemSweep($due->fresh());

        $this->assertNotNull($first);
        $this->assertNull($second);
        $this->assertSame(
            1,
            AdminAuditLog::where('action', 'commercial_advertisement.auto_expired')->where('subject_id', $due->id)->count()
        );
    }

    // -----------------------------------------------------------------
    // Per-record failure isolation
    // -----------------------------------------------------------------

    public function test_one_failed_record_does_not_prevent_later_records_from_processing(): void
    {
        Log::spy();

        $failing = CommercialAdvertisement::factory()->create(['status' => CommercialAdvertisementStatus::Active, 'ends_at' => now()->subDays(3)]);
        $succeeding = CommercialAdvertisement::factory()->create(['status' => CommercialAdvertisementStatus::Active, 'ends_at' => now()->subDays(2)]);

        $mock = Mockery::mock(CommercialAdvertisementService::class);
        $mock->shouldReceive('expireDueForSystemSweep')
            ->once()
            ->with(Mockery::on(fn (CommercialAdvertisement $ad) => $ad->id === $failing->id))
            ->andThrow(new RuntimeException('Simulated failure'));
        $mock->shouldReceive('expireDueForSystemSweep')
            ->once()
            ->with(Mockery::on(fn (CommercialAdvertisement $ad) => $ad->id === $succeeding->id))
            ->andReturn($succeeding);

        $this->app->instance(CommercialAdvertisementService::class, $mock);

        $this->artisan('koolbar:expire-commercial-advertisements')
            ->expectsOutputToContain('Scanned: 2')
            ->expectsOutputToContain('Expired: 1')
            ->expectsOutputToContain('Skipped: 0')
            ->expectsOutputToContain('Failed: 1')
            ->assertFailed();

        Log::shouldHaveReceived('error')->once()->withArgs(
            fn (string $message, array $context) => $context['commercial_advertisement_id'] === $failing->id
                && ! array_key_exists('title', $context)
                && ! array_key_exists('body', $context)
                && ! array_key_exists('link_url', $context)
        );
    }

    public function test_command_succeeds_when_no_record_fails(): void
    {
        CommercialAdvertisement::factory()->create(['status' => CommercialAdvertisementStatus::Active, 'ends_at' => now()->subDay()]);

        $this->artisan('koolbar:expire-commercial-advertisements')->assertSuccessful();
    }

    // -----------------------------------------------------------------
    // Output reporting
    // -----------------------------------------------------------------

    public function test_command_reports_scanned_expired_skipped_and_failed_counts(): void
    {
        CommercialAdvertisement::factory()->create(['status' => CommercialAdvertisementStatus::Active, 'ends_at' => now()->subDays(2)]);
        CommercialAdvertisement::factory()->create(['status' => CommercialAdvertisementStatus::Active, 'ends_at' => now()->subDays(3)]);
        CommercialAdvertisement::factory()->create(['status' => CommercialAdvertisementStatus::Active, 'ends_at' => now()->addDays(5)]); // not due

        $this->artisan('koolbar:expire-commercial-advertisements')
            ->expectsOutputToContain('Scanned: 2')
            ->expectsOutputToContain('Expired: 2')
            ->expectsOutputToContain('Skipped: 0')
            ->expectsOutputToContain('Failed: 0')
            ->assertSuccessful();
    }

    public function test_command_reports_no_op_when_nothing_is_due(): void
    {
        CommercialAdvertisement::factory()->create(['status' => CommercialAdvertisementStatus::Active, 'ends_at' => now()->addDays(5)]);

        $this->artisan('koolbar:expire-commercial-advertisements')
            ->expectsOutputToContain('Scanned: 0')
            ->assertSuccessful();
    }

    // -----------------------------------------------------------------
    // Audit log
    // -----------------------------------------------------------------

    public function test_audit_log_is_written_with_null_actor_and_correct_status_transition(): void
    {
        $due = CommercialAdvertisement::factory()->create([
            'status' => CommercialAdvertisementStatus::Active,
            'ends_at' => now()->subDays(2),
        ]);

        $this->artisan('koolbar:expire-commercial-advertisements')->assertSuccessful();

        $log = AdminAuditLog::where('action', 'commercial_advertisement.auto_expired')
            ->where('subject_id', $due->id)
            ->firstOrFail();

        $this->assertNull($log->actor_user_id);
        $this->assertSame(CommercialAdvertisement::class, $log->subject_type);
        $this->assertSame('active', $log->before_json['status']);
        $this->assertSame('expired', $log->after_json['status']);
    }

    public function test_no_audit_log_is_written_for_placements_that_are_not_expired(): void
    {
        CommercialAdvertisement::factory()->create(['status' => CommercialAdvertisementStatus::Active, 'ends_at' => now()->addDays(5)]);
        CommercialAdvertisement::factory()->paused()->create();

        $this->artisan('koolbar:expire-commercial-advertisements')->assertSuccessful();

        $this->assertSame(0, AdminAuditLog::where('action', 'commercial_advertisement.auto_expired')->count());
    }

    // -----------------------------------------------------------------
    // Scheduler registration
    // -----------------------------------------------------------------

    public function test_command_is_registered_on_the_scheduler_to_run_daily_without_overlapping(): void
    {
        $schedule = app(Schedule::class);

        $event = collect($schedule->events())
            ->first(fn ($event) => str_contains($event->command ?? '', 'koolbar:expire-commercial-advertisements'));

        $this->assertNotNull($event, 'Expected koolbar:expire-commercial-advertisements to be registered on the scheduler.');
        $this->assertSame('0 0 * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping, 'Expected the scheduled event to guard against overlapping runs.');
    }
}
