<?php

namespace Tests\Feature\Advertisement;

use App\Models\Advertisement;
use App\Models\User;
use App\Services\AdvertisementQueryService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 2 Slice 3 — پوشش AdvertisementQueryService: تک نقطه مرکزی
 * جست‌وجو/فیلتر که وب، پنل ادمین، تلگرام و API عمومی همه باید از آن عبور
 * کنند (رجوع به docblock خود کلاس).
 */
class AdvertisementQueryServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function service(): AdvertisementQueryService
    {
        return app(AdvertisementQueryService::class);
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

    // -----------------------------------------------------------------
    // publicQuery(): همیشه فقط publiclyVisible
    // -----------------------------------------------------------------

    public function test_public_query_only_returns_publicly_visible_ads(): void
    {
        $visible = Advertisement::factory()->published()->create(['expires_at' => null]);
        Advertisement::factory()->published()->create(['expires_at' => now()->subDay()]);
        Advertisement::factory()->create(['status' => Advertisement::STATUS_PENDING_REVIEW]);
        Advertisement::factory()->create(['status' => Advertisement::STATUS_REJECTED]);
        Advertisement::factory()->create(['status' => Advertisement::STATUS_SUSPENDED]);
        Advertisement::factory()->create(['status' => Advertisement::STATUS_ARCHIVED]);
        Advertisement::factory()->expired()->create();

        $result = $this->service()->publicQuery()->get();

        $this->assertCount(1, $result);
        $this->assertTrue($result->first()->is($visible));
    }

    public function test_public_query_ignores_status_filter_attempt(): void
    {
        Advertisement::factory()->create(['status' => Advertisement::STATUS_PENDING_REVIEW]);

        $result = $this->service()->publicQuery(['status' => Advertisement::STATUS_PENDING_REVIEW])->get();

        $this->assertCount(0, $result);
    }

    public function test_public_query_filters_by_type(): void
    {
        Advertisement::factory()->published()->cargo()->create();
        $traveler = Advertisement::factory()->published()->traveler()->create();

        $result = $this->service()->publicQuery(['type' => Advertisement::TYPE_TRAVELER])->get();

        $this->assertCount(1, $result);
        $this->assertTrue($result->first()->is($traveler));
    }

    public function test_public_query_filters_by_origin_and_destination(): void
    {
        $match = Advertisement::factory()->published()->create([
            'origin_country' => 'CA', 'origin_city' => 'Vancouver',
            'destination_country' => 'IR', 'destination_city' => 'Tehran',
        ]);
        Advertisement::factory()->published()->create([
            'origin_country' => 'CA', 'origin_city' => 'Toronto',
            'destination_country' => 'IR', 'destination_city' => 'Tehran',
        ]);

        $result = $this->service()->publicQuery([
            'origin_country' => 'CA',
            'origin_city' => 'Vancouver',
            'destination_country' => 'IR',
            'destination_city' => 'Tehran',
        ])->get();

        $this->assertCount(1, $result);
        $this->assertTrue($result->first()->is($match));
    }

    public function test_public_query_multi_country_behavior_has_no_canada_only_assumption(): void
    {
        $australia = Advertisement::factory()->published()->create([
            'origin_country' => 'AU', 'origin_city' => 'Sydney',
            'destination_country' => 'AU', 'destination_city' => 'Melbourne',
        ]);
        Advertisement::factory()->published()->create([
            'origin_country' => 'CA', 'origin_city' => 'Vancouver',
        ]);

        $result = $this->service()->publicQuery(['origin_country' => 'AU'])->get();

        $this->assertCount(1, $result);
        $this->assertTrue($result->first()->is($australia));
    }

    public function test_public_query_filters_by_owner(): void
    {
        $owner = $this->makeUser();
        $ownedAd = Advertisement::factory()->for($owner)->published()->create();
        Advertisement::factory()->published()->create();

        $result = $this->service()->publicQuery(['user_id' => $owner->id])->get();

        $this->assertCount(1, $result);
        $this->assertTrue($result->first()->is($ownedAd));
    }

    public function test_public_query_owner_filter_never_exposes_non_public_ads_of_that_owner(): void
    {
        $owner = $this->makeUser();
        Advertisement::factory()->for($owner)->create(['status' => Advertisement::STATUS_PENDING_REVIEW]);

        $result = $this->service()->publicQuery(['user_id' => $owner->id])->get();

        $this->assertCount(0, $result);
    }

    public function test_public_query_filters_by_published_date_range(): void
    {
        $inRange = Advertisement::factory()->published()->create(['published_at' => now()->subDays(5)]);
        Advertisement::factory()->published()->create(['published_at' => now()->subDays(40)]);

        $result = $this->service()->publicQuery([
            'published_from' => now()->subDays(10)->toDateString(),
            'published_to' => now()->toDateString(),
        ])->get();

        $this->assertCount(1, $result);
        $this->assertTrue($result->first()->is($inRange));
    }

    public function test_public_query_filters_by_travel_date_range(): void
    {
        $inRange = Advertisement::factory()->published()->create(['travel_date' => now()->addDays(5)->toDateString()]);
        Advertisement::factory()->published()->create(['travel_date' => now()->addDays(60)->toDateString()]);

        $result = $this->service()->publicQuery([
            'travel_date_from' => now()->toDateString(),
            'travel_date_to' => now()->addDays(10)->toDateString(),
        ])->get();

        $this->assertCount(1, $result);
        $this->assertTrue($result->first()->is($inRange));
    }

    public function test_public_query_keyword_search_matches_title_or_description(): void
    {
        $titleMatch = Advertisement::factory()->published()->create(['title' => 'Vancouver to Tehran cargo run', 'description' => 'nothing special']);
        $descriptionMatch = Advertisement::factory()->published()->create(['title' => 'Ordinary title', 'description' => 'Looking for someone flying to Tehran soon']);
        Advertisement::factory()->published()->create(['title' => 'Unrelated', 'description' => 'Unrelated too']);

        $result = $this->service()->publicQuery(['keyword' => 'Tehran'])->get();

        $this->assertCount(2, $result);
        $this->assertTrue($result->contains(fn ($ad) => $ad->is($titleMatch)));
        $this->assertTrue($result->contains(fn ($ad) => $ad->is($descriptionMatch)));
    }

    public function test_public_query_combined_filters(): void
    {
        $match = Advertisement::factory()->published()->cargo()->create([
            'origin_city' => 'Vancouver',
            'destination_city' => 'Tehran',
            'title' => 'Cargo to Tehran',
        ]);
        Advertisement::factory()->published()->traveler()->create([
            'origin_city' => 'Vancouver',
            'destination_city' => 'Tehran',
            'title' => 'Traveler to Tehran',
        ]);
        Advertisement::factory()->published()->cargo()->create([
            'origin_city' => 'Toronto',
            'destination_city' => 'Tehran',
            'title' => 'Cargo to Tehran too',
        ]);

        $result = $this->service()->publicQuery([
            'type' => Advertisement::TYPE_CARGO,
            'origin_city' => 'Vancouver',
            'keyword' => 'Tehran',
        ])->get();

        $this->assertCount(1, $result);
        $this->assertTrue($result->first()->is($match));
    }

    // -----------------------------------------------------------------
    // query($actor, $filters): مسیر داخلی/مدیریتی
    // -----------------------------------------------------------------

    public function test_internal_query_with_null_actor_behaves_like_public_query(): void
    {
        Advertisement::factory()->published()->create();
        Advertisement::factory()->create(['status' => Advertisement::STATUS_PENDING_REVIEW]);

        $result = $this->service()->query(null)->get();

        $this->assertCount(1, $result);
    }

    public function test_internal_query_for_admin_returns_all_statuses(): void
    {
        Advertisement::factory()->published()->create();
        Advertisement::factory()->create(['status' => Advertisement::STATUS_PENDING_REVIEW]);
        Advertisement::factory()->create(['status' => Advertisement::STATUS_SUSPENDED]);

        $result = $this->service()->query($this->makeAdmin())->get();

        $this->assertCount(3, $result);
    }

    public function test_internal_query_for_admin_can_filter_by_explicit_status(): void
    {
        Advertisement::factory()->published()->create();
        $pending = Advertisement::factory()->create(['status' => Advertisement::STATUS_PENDING_REVIEW]);

        $result = $this->service()->query($this->makeAdmin(), ['status' => Advertisement::STATUS_PENDING_REVIEW])->get();

        $this->assertCount(1, $result);
        $this->assertTrue($result->first()->is($pending));
    }

    public function test_internal_query_active_filter_matches_publicly_visible_ads(): void
    {
        $active = Advertisement::factory()->published()->create(['expires_at' => null]);
        Advertisement::factory()->published()->create(['expires_at' => now()->subDay()]);
        Advertisement::factory()->create(['status' => Advertisement::STATUS_PENDING_REVIEW]);

        $result = $this->service()->query($this->makeAdmin(), ['active' => true])->get();

        $this->assertCount(1, $result);
        $this->assertTrue($result->first()->is($active));
    }

    public function test_internal_query_expired_filter_matches_effectively_expired_ads(): void
    {
        $formallyExpired = Advertisement::factory()->expired()->create();
        $staleButPublished = Advertisement::factory()->published()->create(['expires_at' => now()->subDay()]);
        Advertisement::factory()->published()->create(['expires_at' => null]);

        $result = $this->service()->query($this->makeAdmin(), ['expired' => true])->get();

        $this->assertCount(2, $result);
        $this->assertTrue($result->contains(fn ($ad) => $ad->is($formallyExpired)));
        $this->assertTrue($result->contains(fn ($ad) => $ad->is($staleButPublished)));
    }

    public function test_internal_query_for_moderator_without_permission_is_restricted_to_own_ads(): void
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $ownAd = Advertisement::factory()->for($moderator)->create(['status' => Advertisement::STATUS_PENDING_REVIEW]);
        Advertisement::factory()->create(['status' => Advertisement::STATUS_PENDING_REVIEW]);

        $result = $this->service()->query($moderator)->get();

        $this->assertCount(1, $result);
        $this->assertTrue($result->first()->is($ownAd));
    }

    public function test_internal_query_for_moderator_with_permission_returns_all_statuses(): void
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('manage-advertisements');
        Advertisement::factory()->create(['status' => Advertisement::STATUS_PENDING_REVIEW]);
        Advertisement::factory()->create(['status' => Advertisement::STATUS_SUSPENDED]);

        $result = $this->service()->query($moderator)->get();

        $this->assertCount(2, $result);
    }

    public function test_internal_query_for_regular_user_sees_only_own_ads_of_any_status(): void
    {
        $user = $this->makeUser();
        $ownPending = Advertisement::factory()->for($user)->create(['status' => Advertisement::STATUS_PENDING_REVIEW]);
        $ownPublished = Advertisement::factory()->for($user)->published()->create();
        Advertisement::factory()->published()->create();

        $result = $this->service()->query($user)->get();

        $this->assertCount(2, $result);
        $this->assertTrue($result->contains(fn ($ad) => $ad->is($ownPending)));
        $this->assertTrue($result->contains(fn ($ad) => $ad->is($ownPublished)));
    }

    public function test_internal_query_for_regular_user_ignores_user_id_filter_for_other_owners(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();
        $ownAd = Advertisement::factory()->for($user)->published()->create();
        Advertisement::factory()->for($other)->create(['status' => Advertisement::STATUS_PENDING_REVIEW]);

        $result = $this->service()->query($user, ['user_id' => $other->id])->get();

        $this->assertCount(1, $result);
        $this->assertTrue($result->first()->is($ownAd));
    }
}
