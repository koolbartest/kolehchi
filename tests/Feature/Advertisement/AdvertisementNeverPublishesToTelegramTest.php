<?php

namespace Tests\Feature\Advertisement;

use App\Jobs\PublishAdvertisementToTelegramJob;
use App\Models\Advertisement;
use App\Models\Setting;
use App\Models\User;
use App\Services\AdvertisementService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * PERMANENT KOLEHCHI POLICY — website advertisements must NEVER be
 * published, mirrored, syndicated, or reposted to Telegram, under any
 * circumstance. Telegram is inbound-only: acquisition, account linking,
 * account activation, and personal notifications back to the website —
 * never outbound ad broadcasting. See
 * App\Services\Telegram\AdvertisementPublisher's docblock for the full
 * architecture note.
 *
 * This file is the single, explicit, easy-to-find regression test for that
 * policy itself — separate from AdvertisementServiceTest's much larger
 * "never dispatches" test set (which exists per call site/scenario, mostly
 * predating this permanent-disable and now reframed around it). Every test
 * here forces the legacy `telegram_publish_enabled` Setting to true first:
 * that Setting is no longer read by any production code path (removed
 * from database/seeders/SettingsSeeder.php, was never in
 * SettingsRegistry::EDITABLE_KEYS to begin with), so a leftover
 * `true` row in an existing database — or any future attempt to make it
 * admin-editable again — must have zero effect. Re-enabling ad
 * publication requires an actual code change to AdvertisementPublisher,
 * never a settings/data change.
 */
class AdvertisementNeverPublishesToTelegramTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Setting::set('telegram_publish_enabled', true);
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
        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    private function baseData(string $type): array
    {
        return [
            'type' => $type,
            'origin_country' => 'CA',
            'origin_city' => 'Vancouver',
            'destination_country' => 'IR',
            'destination_city' => 'Tehran',
            'travel_date' => now()->addDays(10)->toDateString(),
            'title' => 'Test ad',
            'description' => 'Test description',
            'price' => 50,
            'currency' => 'CAD',
            'meta_json' => [],
        ];
    }

    /**
     * The one test this file exists for: creating (auto-published cargo),
     * approving (traveler), and restoring (previously-suspended) an
     * advertisement — every production path that could ever reach
     * AdvertisementPublisher::publishIfEnabled() — collectively never
     * dispatch PublishAdvertisementToTelegramJob, even a single time,
     * even with the legacy setting forced on.
     */
    public function test_publishing_or_approving_a_website_advertisement_never_dispatches_a_telegram_publish_job(): void
    {
        Queue::fake();

        $owner = $this->makeUser();
        $admin = $this->makeAdmin();

        // create() — cargo/companion start published immediately.
        $this->service()->create($owner, $this->baseData(Advertisement::TYPE_CARGO));
        $this->service()->create($owner, $this->baseData(Advertisement::TYPE_COMPANION));

        // create() + approve() — traveler starts pending_review, approve()
        // is the second production path to publishIfEnabled().
        $traveler = $this->service()->create($owner, $this->baseData(Advertisement::TYPE_TRAVELER));
        $this->service()->approve($admin, $traveler);

        // suspend() + restore() — the third production path.
        $cargo = $this->service()->create($owner, $this->baseData(Advertisement::TYPE_CARGO));
        $cargo = $this->service()->suspend($admin, $cargo, 'Reported');
        $this->service()->restore($admin, $cargo);

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
    }

    /**
     * Confirms the legacy setting really is inert, not merely defaulted:
     * an existing database could still carry a `true` row from before this
     * permanent disable — this proves that value changes nothing.
     */
    public function test_legacy_setting_value_of_true_has_no_effect_on_the_publisher(): void
    {
        $this->assertTrue((bool) Setting::value('telegram_publish_enabled', false));

        Queue::fake();

        $this->service()->create($this->makeUser(), $this->baseData(Advertisement::TYPE_CARGO));

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
    }
}
