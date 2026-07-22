<?php

namespace Tests\Feature;

use App\Http\Livewire\TravelerVerifications\Directory;
use App\Models\AdminAuditLog;
use App\Models\Advertisement;
use App\Models\TravelerVerification;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 2 Slice 10E — coverage for the Registered Traveler expiration
 * sweep (App\Console\Commands\ExpireTravelerVerificationsCommand). Mirrors
 * SuspensionExpiryTest's structure/conventions for the equivalent
 * suspension sweep.
 */
class TravelerVerificationExpiryTest extends TestCase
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

    public function test_approved_due_verification_becomes_expired(): void
    {
        $due = TravelerVerification::factory()->approved()->create([
            'flight_date' => today()->subDays(2)->toDateString(),
        ]);

        $this->artisan('koolbar:expire-traveler-verifications')->assertSuccessful();

        $this->assertSame(TravelerVerification::STATUS_EXPIRED, $due->fresh()->status);
    }

    public function test_approved_active_verification_remains_approved(): void
    {
        $active = TravelerVerification::factory()->approved()->create([
            'flight_date' => now()->addDays(5)->toDateString(),
        ]);

        $this->artisan('koolbar:expire-traveler-verifications')->assertSuccessful();

        $this->assertSame(TravelerVerification::STATUS_APPROVED, $active->fresh()->status);
    }

    public function test_approved_verification_on_its_grace_day_remains_approved(): void
    {
        $graceDay = TravelerVerification::factory()->approved()->create([
            'flight_date' => today()->subDay()->toDateString(),
        ]);

        $this->artisan('koolbar:expire-traveler-verifications')->assertSuccessful();

        $this->assertSame(TravelerVerification::STATUS_APPROVED, $graceDay->fresh()->status);
    }

    public function test_pending_verification_remains_unchanged(): void
    {
        $pending = TravelerVerification::factory()->create([
            'flight_date' => today()->subDays(5)->toDateString(),
        ]);

        $this->artisan('koolbar:expire-traveler-verifications')->assertSuccessful();

        $this->assertSame(TravelerVerification::STATUS_PENDING, $pending->fresh()->status);
    }

    public function test_rejected_verification_remains_unchanged(): void
    {
        $rejected = TravelerVerification::factory()->rejected()->create([
            'flight_date' => today()->subDays(5)->toDateString(),
        ]);

        $this->artisan('koolbar:expire-traveler-verifications')->assertSuccessful();

        $this->assertSame(TravelerVerification::STATUS_REJECTED, $rejected->fresh()->status);
    }

    public function test_cancelled_verification_remains_unchanged(): void
    {
        $cancelled = TravelerVerification::factory()->cancelled()->create([
            'flight_date' => today()->subDays(5)->toDateString(),
        ]);

        $this->artisan('koolbar:expire-traveler-verifications')->assertSuccessful();

        $this->assertSame(TravelerVerification::STATUS_CANCELLED, $cancelled->fresh()->status);
    }

    public function test_already_expired_verification_remains_unchanged(): void
    {
        $alreadyExpired = TravelerVerification::factory()->expired()->create();
        $originalReviewedAt = $alreadyExpired->reviewed_at;

        $this->artisan('koolbar:expire-traveler-verifications')->assertSuccessful();

        $fresh = $alreadyExpired->fresh();
        $this->assertSame(TravelerVerification::STATUS_EXPIRED, $fresh->status);
        $this->assertTrue($originalReviewedAt->equalTo($fresh->reviewed_at));
    }

    public function test_advertisement_records_are_never_touched(): void
    {
        $advertisement = Advertisement::factory()->create();
        $originalUpdatedAt = $advertisement->updated_at;

        TravelerVerification::factory()->approved()->forAdvertisement($advertisement)->create([
            'flight_date' => today()->subDays(5)->toDateString(),
        ]);

        $this->artisan('koolbar:expire-traveler-verifications')->assertSuccessful();

        $this->assertTrue($originalUpdatedAt->equalTo($advertisement->fresh()->updated_at));
    }

    // -----------------------------------------------------------------
    // reviewed_by / reviewed_at are left untouched by the automated sweep
    // -----------------------------------------------------------------

    public function test_reviewed_by_and_reviewed_at_are_preserved_on_auto_expiration(): void
    {
        $reviewer = User::factory()->create();
        $due = TravelerVerification::factory()->approved()->create([
            'flight_date' => today()->subDays(2)->toDateString(),
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now()->subDays(20),
        ]);
        $originalReviewedAt = $due->reviewed_at;

        $this->artisan('koolbar:expire-traveler-verifications')->assertSuccessful();

        $fresh = $due->fresh();
        $this->assertSame($reviewer->id, $fresh->reviewed_by);
        $this->assertTrue($originalReviewedAt->equalTo($fresh->reviewed_at));
    }

    // -----------------------------------------------------------------
    // Idempotency
    // -----------------------------------------------------------------

    public function test_command_is_idempotent_when_run_twice(): void
    {
        $due = TravelerVerification::factory()->approved()->create([
            'flight_date' => today()->subDays(2)->toDateString(),
        ]);

        $this->artisan('koolbar:expire-traveler-verifications')->assertSuccessful();
        $this->artisan('koolbar:expire-traveler-verifications')->assertSuccessful();

        $this->assertSame(TravelerVerification::STATUS_EXPIRED, $due->fresh()->status);
        $this->assertSame(
            1,
            AdminAuditLog::where('action', 'traveler_verification.auto_expired')
                ->where('subject_id', $due->id)
                ->count(),
            'Running the command twice must not create a duplicate audit log entry.'
        );
    }

    public function test_command_reports_no_op_when_nothing_is_due(): void
    {
        TravelerVerification::factory()->approved()->create([
            'flight_date' => now()->addDays(5)->toDateString(),
        ]);

        $this->artisan('koolbar:expire-traveler-verifications')->assertSuccessful();
    }

    // -----------------------------------------------------------------
    // Output reporting
    // -----------------------------------------------------------------

    public function test_command_reports_scanned_and_expired_counts(): void
    {
        TravelerVerification::factory()->approved()->create(['flight_date' => today()->subDays(2)->toDateString()]);
        TravelerVerification::factory()->approved()->create(['flight_date' => today()->subDays(3)->toDateString()]);
        TravelerVerification::factory()->approved()->create(['flight_date' => now()->addDays(5)->toDateString()]); // not due

        $this->artisan('koolbar:expire-traveler-verifications')
            ->expectsOutputToContain('Scanned: 2')
            ->expectsOutputToContain('Expired: 2')
            ->expectsOutputToContain('Skipped: 0')
            ->assertSuccessful();
    }

    // -----------------------------------------------------------------
    // Audit log
    // -----------------------------------------------------------------

    public function test_audit_log_is_written_with_null_actor_and_correct_status_transition(): void
    {
        $due = TravelerVerification::factory()->approved()->create([
            'flight_date' => today()->subDays(2)->toDateString(),
        ]);

        $this->artisan('koolbar:expire-traveler-verifications')->assertSuccessful();

        $log = AdminAuditLog::where('action', 'traveler_verification.auto_expired')
            ->where('subject_id', $due->id)
            ->firstOrFail();

        $this->assertNull($log->actor_user_id);
        $this->assertSame(TravelerVerification::class, $log->subject_type);
        $this->assertSame(TravelerVerification::STATUS_APPROVED, $log->before_json['status']);
        $this->assertSame(TravelerVerification::STATUS_EXPIRED, $log->after_json['status']);
    }

    public function test_no_audit_log_is_written_for_verifications_that_are_not_expired(): void
    {
        TravelerVerification::factory()->approved()->create(['flight_date' => now()->addDays(5)->toDateString()]);
        TravelerVerification::factory()->create(); // pending

        $this->artisan('koolbar:expire-traveler-verifications')->assertSuccessful();

        $this->assertSame(0, AdminAuditLog::where('action', 'traveler_verification.auto_expired')->count());
    }

    // -----------------------------------------------------------------
    // Integration with the public directory (Slice 10D)
    // -----------------------------------------------------------------

    public function test_expired_verification_no_longer_appears_in_the_public_directory(): void
    {
        // Starts on its flight date (still within the active window), then
        // time travels 3 days forward so it becomes due for expiration -
        // a record can never be both currently public *and* due at the same
        // moment (the two windows are mutually exclusive by design), so
        // this has to move through time rather than being created already
        // overdue.
        $verification = TravelerVerification::factory()->approved()->create([
            'origin_city' => 'Soon To Expire City',
            'flight_date' => now()->toDateString(),
        ]);

        Livewire::test(Directory::class)->assertSee('Soon To Expire City');

        $this->travelTo(now()->addDays(3));

        $this->artisan('koolbar:expire-traveler-verifications')->assertSuccessful();

        Livewire::test(Directory::class)->assertDontSee('Soon To Expire City');
        $this->assertSame(TravelerVerification::STATUS_EXPIRED, $verification->fresh()->status);

        $this->travelBack();
    }

    // -----------------------------------------------------------------
    // Scheduler registration
    // -----------------------------------------------------------------

    public function test_command_is_registered_on_the_scheduler_to_run_daily(): void
    {
        $schedule = app(Schedule::class);

        $event = collect($schedule->events())
            ->first(fn ($event) => str_contains($event->command ?? '', 'koolbar:expire-traveler-verifications'));

        $this->assertNotNull($event, 'Expected koolbar:expire-traveler-verifications to be registered on the scheduler.');
        $this->assertSame('0 0 * * *', $event->expression);
    }
}
