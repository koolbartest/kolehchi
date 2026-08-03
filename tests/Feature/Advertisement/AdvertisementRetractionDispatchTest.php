<?php

namespace Tests\Feature\Advertisement;

use App\Jobs\PublishAdvertisementToTelegramJob;
use App\Jobs\RetractAdvertisementTelegramPublicationsJob;
use App\Models\Advertisement;
use App\Models\User;
use App\Services\AdvertisementService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Phase 16F-A — coverage confirming AdvertisementService dispatches (or
 * correctly does not dispatch)
 * App\Jobs\RetractAdvertisementTelegramPublicationsJob at each of its five
 * covered deactivation call sites (cancelByOwner(), reject(), suspend(),
 * archive(), expireDueForSystemSweep()) and nowhere else. The job's own
 * execution behavior (actual Telegram deletion, idempotency, sensitive-data
 * handling) is covered separately in
 * tests/Feature/Jobs/RetractAdvertisementTelegramPublicationsJobTest.php —
 * every test here uses Queue::fake() so the job body itself never runs.
 */
class AdvertisementRetractionDispatchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function service(): AdvertisementService
    {
        return app(AdvertisementService::class);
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

    private function publishedAdvertisement(User $owner, array $overrides = []): Advertisement
    {
        return Advertisement::factory()->for($owner)->published()->create($overrides);
    }

    private function assertRetractionDispatchedFor(Advertisement $advertisement): void
    {
        Queue::assertPushed(fn (RetractAdvertisementTelegramPublicationsJob $job) => $job->advertisementId === $advertisement->id);
    }

    // -----------------------------------------------------------------
    // 1. Owner cancellation
    // -----------------------------------------------------------------

    public function test_owner_cancellation_of_a_published_advertisement_dispatches_retraction(): void
    {
        $owner = $this->makeUser();
        $advertisement = $this->publishedAdvertisement($owner);
        Queue::fake();

        $this->service()->cancelByOwner($owner, $advertisement);

        Queue::assertPushed(RetractAdvertisementTelegramPublicationsJob::class, 1);
        $this->assertRetractionDispatchedFor($advertisement);
    }

    // -----------------------------------------------------------------
    // 2. Staff rejection — reachable from pending_review, but only
    // meaningful for retraction when the ad was *previously* published
    // (a published traveler ad reverted to pending_review by a material
    // edit — see Advertisement::booted()).
    // -----------------------------------------------------------------

    public function test_rejecting_a_previously_published_advertisement_dispatches_retraction(): void
    {
        $owner = $this->makeUser();
        $admin = $this->makeAdmin();
        $advertisement = $this->publishedAdvertisement($owner, ['type' => Advertisement::TYPE_TRAVELER]);
        // Simulates the auto-revert Advertisement::booted() performs when a
        // published traveler ad's material fields are edited.
        $advertisement->forceFill(['status' => Advertisement::STATUS_PENDING_REVIEW])->save();
        Queue::fake();

        $this->service()->reject($admin, $advertisement, 'Not eligible');

        $this->assertRetractionDispatchedFor($advertisement);
    }

    public function test_rejecting_a_never_published_advertisement_still_dispatches_the_job_which_will_no_op(): void
    {
        $owner = $this->makeUser();
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->for($owner)->create([
            'type' => Advertisement::TYPE_TRAVELER,
            'status' => Advertisement::STATUS_PENDING_REVIEW,
        ]);
        Queue::fake();

        $this->service()->reject($admin, $advertisement, 'Not eligible');

        // Dispatch is unconditional (see RetractAdvertisementTelegramPublicationsJob's
        // own docblock) — the job's own query is what safely no-ops when
        // there is nothing to retract; this only confirms the dispatch
        // wiring itself does not skip a never-published advertisement in a
        // way that would be inconsistent with the previously-published case
        // above.
        $this->assertRetractionDispatchedFor($advertisement);
    }

    // -----------------------------------------------------------------
    // 2. Staff hide (suspend)
    // -----------------------------------------------------------------

    public function test_suspending_a_published_advertisement_dispatches_retraction(): void
    {
        $owner = $this->makeUser();
        $admin = $this->makeAdmin();
        $advertisement = $this->publishedAdvertisement($owner);
        Queue::fake();

        $this->service()->suspend($admin, $advertisement, 'Under review');

        $this->assertRetractionDispatchedFor($advertisement);
    }

    // -----------------------------------------------------------------
    // 2. Staff archive
    // -----------------------------------------------------------------

    public function test_archiving_a_published_advertisement_dispatches_retraction(): void
    {
        $owner = $this->makeUser();
        $admin = $this->makeAdmin();
        $advertisement = $this->publishedAdvertisement($owner);
        Queue::fake();

        $this->service()->archive($admin, $advertisement);

        $this->assertRetractionDispatchedFor($advertisement);
    }

    // -----------------------------------------------------------------
    // 3. Automatic expiry
    // -----------------------------------------------------------------

    public function test_automatic_expiry_dispatches_retraction(): void
    {
        $owner = $this->makeUser();
        $advertisement = $this->publishedAdvertisement($owner, [
            'expires_at' => now()->subDay(),
        ]);
        Queue::fake();

        $this->service()->expireDueForSystemSweep($advertisement);

        $this->assertRetractionDispatchedFor($advertisement);
    }

    public function test_a_sweep_that_finds_nothing_eligible_dispatches_no_retraction(): void
    {
        $owner = $this->makeUser();
        // Not due for expiration (no expires_at in the past).
        $advertisement = $this->publishedAdvertisement($owner);
        Queue::fake();

        $result = $this->service()->expireDueForSystemSweep($advertisement);

        $this->assertNull($result);
        Queue::assertNotPushed(RetractAdvertisementTelegramPublicationsJob::class);
    }

    // -----------------------------------------------------------------
    // 4. Active edit does not retract
    // -----------------------------------------------------------------

    public function test_editing_a_published_cargo_advertisement_that_stays_published_does_not_dispatch_retraction(): void
    {
        $owner = $this->makeUser();
        $advertisement = $this->publishedAdvertisement($owner, ['type' => Advertisement::TYPE_CARGO]);
        Queue::fake();

        $this->service()->update($owner, $advertisement, ['title' => 'Updated title']);

        $this->assertTrue($advertisement->fresh()->isPublished());
        Queue::assertNotPushed(RetractAdvertisementTelegramPublicationsJob::class);
    }

    /**
     * Phase 17C-2 — previously this asserted the opposite (no retraction),
     * a deliberate Phase 16F-A scope boundary at the time. Phase 17C-2
     * closes that gap: see AdvertisementService::update()'s docblock.
     */
    public function test_editing_a_published_traveler_advertisement_that_reverts_to_pending_review_dispatches_retraction(): void
    {
        $owner = $this->makeUser();
        $advertisement = $this->publishedAdvertisement($owner, ['type' => Advertisement::TYPE_TRAVELER]);
        Queue::fake();

        $this->service()->update($owner, $advertisement, ['title' => 'Updated title']);

        // Confirms the material-edit reversion actually happened (the
        // scenario this test is guarding), then confirms it now also
        // triggers a retraction of every previously-sent Telegram
        // publication for this advertisement.
        $this->assertSame(Advertisement::STATUS_PENDING_REVIEW, $advertisement->fresh()->status);
        $this->assertRetractionDispatchedFor($advertisement);
    }

    public function test_editing_a_published_traveler_advertisement_that_reverts_to_pending_review_does_not_dispatch_a_publish_job(): void
    {
        $owner = $this->makeUser();
        $advertisement = $this->publishedAdvertisement($owner, ['type' => Advertisement::TYPE_TRAVELER]);
        Queue::fake();

        $this->service()->update($owner, $advertisement, ['title' => 'Updated title']);

        // No republish until a moderator re-approves — approve() already
        // dispatches its own fresh publish job unconditionally; update()
        // must never do so itself.
        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
    }

    // -----------------------------------------------------------------
    // Fail-open: the domain transition succeeds regardless of Telegram
    // -----------------------------------------------------------------

    public function test_owner_cancellation_succeeds_even_though_the_retraction_is_only_queued_not_sent_synchronously(): void
    {
        $owner = $this->makeUser();
        $advertisement = $this->publishedAdvertisement($owner);
        Queue::fake();
        Http::fake(function () {
            throw new ConnectionException('Telegram is unreachable');
        });

        $result = $this->service()->cancelByOwner($owner, $advertisement);

        $this->assertSame(Advertisement::STATUS_ARCHIVED, $result->status);
        Http::assertNothingSent();
    }

    public function test_automatic_expiry_succeeds_even_though_the_retraction_is_only_queued_not_sent_synchronously(): void
    {
        $owner = $this->makeUser();
        $advertisement = $this->publishedAdvertisement($owner, ['expires_at' => now()->subDay()]);
        Queue::fake();
        Http::fake(function () {
            throw new ConnectionException('Telegram is unreachable');
        });

        $result = $this->service()->expireDueForSystemSweep($advertisement);

        $this->assertSame(Advertisement::STATUS_EXPIRED, $result->status);
        Http::assertNothingSent();
    }
}
