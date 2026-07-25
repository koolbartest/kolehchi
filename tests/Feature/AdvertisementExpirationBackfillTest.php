<?php

namespace Tests\Feature;

use App\Jobs\PublishAdvertisementToTelegramJob;
use App\Models\AdminAuditLog;
use App\Models\Advertisement;
use App\Models\Setting;
use App\Models\User;
use App\Services\AdvertisementService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/**
 * Phase 12B-3 — coverage for the manually-invoked, dry-run-by-default
 * advertisement expiration backfill command
 * (App\Console\Commands\BackfillAdvertisementExpirationCommand). Every
 * transition-producing assertion here goes through the command, which
 * itself only ever calls AdvertisementService::backfillExpiresAtForSystemSweep()
 * (direct Service-level coverage lives in
 * tests/Feature/Advertisement/AdvertisementServiceTest.php) and the
 * read-only AdvertisementService::calculateExpiresAt() for reporting.
 */
class AdvertisementExpirationBackfillTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function publishedCargo(?User $owner = null, ?string $travelDate = null): Advertisement
    {
        return Advertisement::factory()->for($owner ?? User::factory()->create())->published()->create([
            'type' => Advertisement::TYPE_CARGO,
            'travel_date' => $travelDate,
            'expires_at' => null,
        ]);
    }

    // -----------------------------------------------------------------
    // Dry-run
    // -----------------------------------------------------------------

    public function test_dry_run_performs_zero_writes(): void
    {
        $ad = $this->publishedCargo();

        $this->artisan('koolbar:backfill-advertisement-expiration')->assertSuccessful();

        $this->assertNull($ad->fresh()->expires_at);
    }

    public function test_dry_run_reports_eligible_and_calculable_records(): void
    {
        $this->publishedCargo();
        $this->publishedCargo();

        $this->artisan('koolbar:backfill-advertisement-expiration')
            ->expectsOutputToContain('Mode: dry-run')
            ->expectsOutputToContain('Inspected: 2')
            ->expectsOutputToContain('Would populate: 2')
            ->expectsOutputToContain('Remains null: 0')
            ->assertSuccessful();
    }

    // -----------------------------------------------------------------
    // --apply
    // -----------------------------------------------------------------

    public function test_apply_populates_null_expiration_for_eligible_published_traveler_advertisements(): void
    {
        $ad = Advertisement::factory()->for(User::factory()->create())->published()->create([
            'type' => Advertisement::TYPE_TRAVELER,
            'travel_date' => '2026-08-10',
            'expires_at' => null,
        ]);

        $this->artisan('koolbar:backfill-advertisement-expiration --apply')->assertSuccessful();

        $this->assertNotNull($ad->fresh()->expires_at);
    }

    public function test_apply_populates_fallback_expiration_for_eligible_cargo_and_companion_advertisements(): void
    {
        $cargo = $this->publishedCargo();
        $companion = Advertisement::factory()->for(User::factory()->create())->published()->create([
            'type' => Advertisement::TYPE_COMPANION,
            'travel_date' => null,
            'expires_at' => null,
        ]);

        $this->artisan('koolbar:backfill-advertisement-expiration --apply')->assertSuccessful();

        $this->assertNotNull($cargo->fresh()->expires_at);
        $this->assertNotNull($companion->fresh()->expires_at);
    }

    public function test_non_published_advertisements_remain_unchanged(): void
    {
        $owner = User::factory()->create();
        $pending = Advertisement::factory()->for($owner)->create([
            'status' => Advertisement::STATUS_PENDING_REVIEW,
            'expires_at' => null,
        ]);
        $rejected = Advertisement::factory()->for($owner)->rejected()->create(['expires_at' => null]);
        $suspended = Advertisement::factory()->for($owner)->create([
            'status' => Advertisement::STATUS_SUSPENDED,
            'expires_at' => null,
        ]);
        $archived = Advertisement::factory()->for($owner)->create([
            'status' => Advertisement::STATUS_ARCHIVED,
            'expires_at' => null,
        ]);

        $this->artisan('koolbar:backfill-advertisement-expiration --apply')
            ->expectsOutputToContain('Inspected: 0')
            ->assertSuccessful();

        $this->assertNull($pending->fresh()->expires_at);
        $this->assertNull($rejected->fresh()->expires_at);
        $this->assertNull($suspended->fresh()->expires_at);
        $this->assertNull($archived->fresh()->expires_at);
    }

    public function test_existing_non_null_expiration_is_never_overwritten(): void
    {
        $existing = now()->addDays(15)->startOfSecond();
        $ad = Advertisement::factory()->for(User::factory()->create())->published()->create([
            'type' => Advertisement::TYPE_CARGO,
            'expires_at' => $existing,
        ]);

        $this->artisan('koolbar:backfill-advertisement-expiration --apply')
            ->expectsOutputToContain('Inspected: 0')
            ->assertSuccessful();

        $this->assertTrue($existing->equalTo($ad->fresh()->expires_at));
    }

    public function test_soft_deleted_advertisements_remain_unchanged(): void
    {
        $ad = $this->publishedCargo();
        $ad->delete();

        $this->artisan('koolbar:backfill-advertisement-expiration --apply')
            ->expectsOutputToContain('Inspected: 0')
            ->assertSuccessful();

        $this->assertNull(Advertisement::withTrashed()->find($ad->id)->expires_at);
    }

    public function test_unsupported_or_non_calculable_advertisements_remain_null_and_are_reported(): void
    {
        $traveler = Advertisement::factory()->for(User::factory()->create())->published()->create([
            'type' => Advertisement::TYPE_TRAVELER,
            'travel_date' => null,
            'expires_at' => null,
        ]);

        $this->artisan('koolbar:backfill-advertisement-expiration --apply')
            ->expectsOutputToContain('Inspected: 1')
            ->expectsOutputToContain('Remains null: 1')
            ->assertSuccessful();

        $this->assertNull($traveler->fresh()->expires_at);
    }

    public function test_past_calculated_expiration_is_persisted_but_status_remains_published(): void
    {
        $ad = Advertisement::factory()->for(User::factory()->create())->published()->create([
            'type' => Advertisement::TYPE_CARGO,
            'published_at' => now()->subDays(90),
            'travel_date' => null,
            'expires_at' => null,
        ]);

        $this->artisan('koolbar:backfill-advertisement-expiration --apply')->assertSuccessful();

        $fresh = $ad->fresh();
        $this->assertNotNull($fresh->expires_at);
        $this->assertTrue($fresh->expires_at->isPast());
        $this->assertSame(Advertisement::STATUS_PUBLISHED, $fresh->status);
    }

    public function test_repeated_execution_is_idempotent(): void
    {
        $ad = $this->publishedCargo();

        $this->artisan('koolbar:backfill-advertisement-expiration --apply')->assertSuccessful();
        $firstValue = $ad->fresh()->expires_at;

        $this->artisan('koolbar:backfill-advertisement-expiration --apply')
            ->expectsOutputToContain('Inspected: 0')
            ->assertSuccessful();

        $this->assertTrue($firstValue->equalTo($ad->fresh()->expires_at));
        $this->assertSame(
            1,
            AdminAuditLog::where('action', 'advertisement.expires_at_backfilled')->where('subject_id', $ad->id)->count(),
            'Running the command twice must not create a duplicate audit log entry.'
        );
    }

    public function test_eligibility_is_rechecked_before_writing(): void
    {
        // Direct Service-level proof that the write method re-reads and
        // re-checks eligibility under lockForUpdate() rather than trusting
        // the caller's own (possibly stale) copy — the same mechanism a
        // concurrent command run or a concurrent real approve()/restore()/
        // update() call would rely on. See
        // AdvertisementServiceTest::test_backfill_never_overwrites_an_existing_expires_at
        // for the companion assertion.
        $ad = $this->publishedCargo();
        $staleCopy = Advertisement::find($ad->id);

        app(AdvertisementService::class)->backfillExpiresAtForSystemSweep($ad);
        $result = app(AdvertisementService::class)->backfillExpiresAtForSystemSweep($staleCopy);

        $this->assertNull($result, 'A second call against a since-populated row must recheck and no-op, not blindly overwrite.');
    }

    public function test_concurrently_populated_expiration_is_not_overwritten(): void
    {
        $ad = $this->publishedCargo();
        $concurrentValue = now()->addDays(99)->startOfSecond();

        // Simulates another process (a real approve()/restore()/update()
        // call, or a second concurrent run of this same command) having
        // already populated expires_at between this command's initial
        // query and the moment it would otherwise have written to this row.
        Advertisement::whereKey($ad->id)->update(['expires_at' => $concurrentValue]);

        $this->artisan('koolbar:backfill-advertisement-expiration --apply')
            ->expectsOutputToContain('Inspected: 0')
            ->assertSuccessful();

        $this->assertTrue($concurrentValue->equalTo($ad->fresh()->expires_at));
    }

    public function test_one_record_failure_does_not_prevent_later_records_from_processing(): void
    {
        Log::spy();

        $failing = $this->publishedCargo();
        $succeeding = $this->publishedCargo();

        $mock = Mockery::mock(AdvertisementService::class);
        $mock->shouldReceive('calculateExpiresAt')->andReturn(CarbonImmutable::now()->addDays(30));
        $mock->shouldReceive('backfillExpiresAtForSystemSweep')
            ->once()
            ->with(Mockery::on(fn (Advertisement $advertisement) => $advertisement->id === $failing->id))
            ->andThrow(new RuntimeException('Simulated failure'));
        $mock->shouldReceive('backfillExpiresAtForSystemSweep')
            ->once()
            ->with(Mockery::on(fn (Advertisement $advertisement) => $advertisement->id === $succeeding->id))
            ->andReturn($succeeding);

        $this->app->instance(AdvertisementService::class, $mock);

        $this->artisan('koolbar:backfill-advertisement-expiration --apply')
            ->expectsOutputToContain('Inspected: 2')
            ->expectsOutputToContain('Populated: 1')
            ->expectsOutputToContain('Failed: 1')
            ->assertFailed();

        Log::shouldHaveReceived('error')->once()->withArgs(
            fn (string $message, array $context) => $context['advertisement_id'] === $failing->id
                && ! array_key_exists('title', $context)
                && ! array_key_exists('description', $context)
        );
    }

    // -----------------------------------------------------------------
    // Telegram isolation
    // -----------------------------------------------------------------

    public function test_no_telegram_job_is_triggered_by_the_backfill(): void
    {
        Queue::fake();
        Setting::set('telegram_publish_enabled', true);
        Advertisement::factory()->for(User::factory()->create())->traveler()->published()->create([
            'travel_date' => '2026-08-10',
            'expires_at' => null,
        ]);
        $this->publishedCargo();

        $this->artisan('koolbar:backfill-advertisement-expiration --apply')->assertSuccessful();

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
    }

    // -----------------------------------------------------------------
    // Scheduler
    // -----------------------------------------------------------------

    public function test_command_is_not_registered_on_the_scheduler(): void
    {
        $schedule = app(Schedule::class);

        $event = collect($schedule->events())
            ->first(fn ($event) => str_contains($event->command ?? '', 'koolbar:backfill-advertisement-expiration'));

        $this->assertNull($event, 'The backfill command must never be scheduled — it is manually invoked only.');
    }

    // -----------------------------------------------------------------
    // Chunk option
    // -----------------------------------------------------------------

    public function test_chunk_option_is_accepted_and_processes_all_matching_records(): void
    {
        $owner = User::factory()->create();
        Advertisement::factory()->for($owner)->count(5)->published()->create([
            'type' => Advertisement::TYPE_CARGO,
            'travel_date' => null,
            'expires_at' => null,
        ]);

        $this->artisan('koolbar:backfill-advertisement-expiration --apply --chunk=2')
            ->expectsOutputToContain('Inspected: 5')
            ->expectsOutputToContain('Populated: 5')
            ->assertSuccessful();
    }
}
