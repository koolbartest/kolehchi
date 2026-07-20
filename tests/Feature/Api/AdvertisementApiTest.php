<?php

namespace Tests\Feature\Api;

use App\Models\Advertisement;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 2 Slice 3 — پوشش پایه فقط‌خواندنی /api/v1/advertisements. تمرکز
 * روی همان الزامات صریح این Slice: فقط آگهی قابل‌مشاهده برای عموم،
 * Pagination، ساختار پایدار JSON، ۴۰۴ برای غیرقابل‌مشاهده، و عدم افشای
 * فیلد خصوصی/داخلی.
 */
class AdvertisementApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    // -----------------------------------------------------------------
    // فهرست: دید عمومی
    // -----------------------------------------------------------------

    public function test_index_only_returns_publicly_visible_advertisements(): void
    {
        $visible = Advertisement::factory()->published()->create(['expires_at' => null]);
        Advertisement::factory()->published()->create(['expires_at' => now()->subDay()]); // stale
        Advertisement::factory()->create(['status' => Advertisement::STATUS_PENDING_REVIEW]);
        Advertisement::factory()->create(['status' => Advertisement::STATUS_REJECTED]);
        Advertisement::factory()->create(['status' => Advertisement::STATUS_SUSPENDED]);
        Advertisement::factory()->create(['status' => Advertisement::STATUS_ARCHIVED]);
        Advertisement::factory()->expired()->create();

        $response = $this->getJson('/api/v1/advertisements');

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $visible->id);
    }

    public function test_index_is_accessible_without_authentication(): void
    {
        Advertisement::factory()->published()->create();

        $response = $this->getJson('/api/v1/advertisements');

        $response->assertStatus(200);
    }

    // -----------------------------------------------------------------
    // Pagination
    // -----------------------------------------------------------------

    public function test_index_returns_paginated_results_with_stable_meta(): void
    {
        Advertisement::factory()->published()->count(3)->create();

        $response = $this->getJson('/api/v1/advertisements?per_page=2');

        $response->assertStatus(200);
        $response->assertJsonCount(2, 'data');
        $response->assertJsonPath('meta.current_page', 1);
        $response->assertJsonPath('meta.last_page', 2);
        $response->assertJsonPath('meta.total', 3);
        $response->assertJsonPath('meta.per_page', 2);
    }

    public function test_index_per_page_is_clamped_to_a_safe_maximum(): void
    {
        Advertisement::factory()->published()->count(3)->create();

        $response = $this->getJson('/api/v1/advertisements?per_page=999999');

        $response->assertStatus(200);
        $response->assertJsonPath('meta.per_page', 100);
    }

    // -----------------------------------------------------------------
    // فیلترها
    // -----------------------------------------------------------------

    public function test_index_filters_by_type(): void
    {
        Advertisement::factory()->published()->cargo()->create();
        $traveler = Advertisement::factory()->published()->traveler()->create();

        $response = $this->getJson('/api/v1/advertisements?type=traveler');

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $traveler->id);
    }

    public function test_index_rejects_invalid_type(): void
    {
        $response = $this->getJson('/api/v1/advertisements?type=not_a_real_type');

        $response->assertStatus(422);
    }

    public function test_index_filters_by_origin_and_destination(): void
    {
        $match = Advertisement::factory()->published()->create([
            'origin_country' => 'CA', 'origin_city' => 'Vancouver',
            'destination_country' => 'IR', 'destination_city' => 'Tehran',
        ]);
        Advertisement::factory()->published()->create([
            'origin_country' => 'CA', 'origin_city' => 'Toronto',
            'destination_country' => 'IR', 'destination_city' => 'Tehran',
        ]);

        $response = $this->getJson('/api/v1/advertisements?'.http_build_query([
            'origin_country' => 'CA',
            'origin_city' => 'Vancouver',
            'destination_country' => 'IR',
            'destination_city' => 'Tehran',
        ]));

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $match->id);
    }

    public function test_index_multi_country_filter_has_no_canada_only_assumption(): void
    {
        $australia = Advertisement::factory()->published()->create([
            'origin_country' => 'AU', 'origin_city' => 'Sydney',
            'destination_country' => 'AU', 'destination_city' => 'Melbourne',
        ]);
        Advertisement::factory()->published()->create(['origin_country' => 'CA']);

        $response = $this->getJson('/api/v1/advertisements?origin_country=AU&destination_country=AU');

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $australia->id);
    }

    public function test_index_filters_by_owner(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('user');
        $ownedAd = Advertisement::factory()->for($owner)->published()->create();
        Advertisement::factory()->published()->create();

        $response = $this->getJson('/api/v1/advertisements?user_id='.$owner->id);

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $ownedAd->id);
    }

    public function test_index_filters_by_travel_date_range(): void
    {
        $inRange = Advertisement::factory()->published()->create(['travel_date' => now()->addDays(5)->toDateString()]);
        Advertisement::factory()->published()->create(['travel_date' => now()->addDays(60)->toDateString()]);

        $response = $this->getJson('/api/v1/advertisements?'.http_build_query([
            'travel_date_from' => now()->toDateString(),
            'travel_date_to' => now()->addDays(10)->toDateString(),
        ]));

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $inRange->id);
    }

    public function test_index_filters_by_published_date_range(): void
    {
        $inRange = Advertisement::factory()->published()->create(['published_at' => now()->subDays(2)]);
        Advertisement::factory()->published()->create(['published_at' => now()->subDays(40)]);

        $response = $this->getJson('/api/v1/advertisements?'.http_build_query([
            'published_from' => now()->subDays(5)->toDateString(),
            'published_to' => now()->toDateString(),
        ]));

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $inRange->id);
    }

    public function test_index_keyword_search_matches_title_or_description(): void
    {
        $match = Advertisement::factory()->published()->create(['title' => 'Vancouver to Tehran cargo run']);
        Advertisement::factory()->published()->create(['title' => 'Unrelated', 'description' => 'Unrelated too']);

        $response = $this->getJson('/api/v1/advertisements?keyword=Tehran');

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $match->id);
    }

    public function test_index_combined_filters(): void
    {
        $match = Advertisement::factory()->published()->cargo()->create([
            'origin_city' => 'Vancouver',
            'title' => 'Cargo to Tehran',
        ]);
        Advertisement::factory()->published()->traveler()->create([
            'origin_city' => 'Vancouver',
            'title' => 'Traveler to Tehran',
        ]);

        $response = $this->getJson('/api/v1/advertisements?type=cargo&origin_city=Vancouver&keyword=Tehran');

        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.id', $match->id);
    }

    // -----------------------------------------------------------------
    // ساختار پاسخ ایمن — بدون افشای فیلد خصوصی/داخلی
    // -----------------------------------------------------------------

    public function test_index_response_exposes_only_safe_public_fields(): void
    {
        $owner = User::factory()->create(['name' => 'Jane Owner', 'email' => 'jane-owner@example.com']);
        $owner->assignRole('user');
        $owner->phone = '+15551234567';
        $owner->save();

        Advertisement::factory()->for($owner)->published()->create([
            'rejection_reason' => 'should never leak',
        ]);

        $response = $this->getJson('/api/v1/advertisements');

        $response->assertStatus(200);
        $item = $response->json('data.0');

        $this->assertSame(
            ['id', 'type', 'status', 'origin', 'destination', 'travel_date', 'title', 'description', 'price', 'currency', 'meta', 'views_count', 'published_at', 'expires_at', 'created_at', 'owner'],
            array_keys($item)
        );
        $this->assertSame(['country', 'city'], array_keys($item['origin']));
        $this->assertSame(['country', 'city'], array_keys($item['destination']));
        $this->assertSame(['id', 'name'], array_keys($item['owner']));
        $this->assertSame('Jane Owner', $item['owner']['name']);

        $raw = $response->getContent();
        $this->assertStringNotContainsString('rejection_reason', $raw);
        $this->assertStringNotContainsString('approved_by', $raw);
        $this->assertStringNotContainsString('approved_at', $raw);
        $this->assertStringNotContainsString('jane-owner@example.com', $raw);
        $this->assertStringNotContainsString('5551234567', $raw);
        $this->assertStringNotContainsString('should never leak', $raw);
    }

    // -----------------------------------------------------------------
    // جزئیات
    // -----------------------------------------------------------------

    public function test_show_returns_publicly_visible_advertisement(): void
    {
        $advertisement = Advertisement::factory()->published()->create();

        $response = $this->getJson("/api/v1/advertisements/{$advertisement->id}");

        $response->assertStatus(200);
        $response->assertJsonPath('data.id', $advertisement->id);
    }

    public function test_show_returns_404_for_nonexistent_advertisement(): void
    {
        $response = $this->getJson('/api/v1/advertisements/999999');

        $response->assertStatus(404);
    }

    public function test_show_returns_404_for_pending_review_advertisement(): void
    {
        $advertisement = Advertisement::factory()->create(['status' => Advertisement::STATUS_PENDING_REVIEW]);

        $this->getJson("/api/v1/advertisements/{$advertisement->id}")->assertStatus(404);
    }

    public function test_show_returns_404_for_rejected_advertisement(): void
    {
        $advertisement = Advertisement::factory()->create(['status' => Advertisement::STATUS_REJECTED]);

        $this->getJson("/api/v1/advertisements/{$advertisement->id}")->assertStatus(404);
    }

    public function test_show_returns_404_for_suspended_advertisement(): void
    {
        $advertisement = Advertisement::factory()->create(['status' => Advertisement::STATUS_SUSPENDED]);

        $this->getJson("/api/v1/advertisements/{$advertisement->id}")->assertStatus(404);
    }

    public function test_show_returns_404_for_archived_advertisement(): void
    {
        $advertisement = Advertisement::factory()->create(['status' => Advertisement::STATUS_ARCHIVED]);

        $this->getJson("/api/v1/advertisements/{$advertisement->id}")->assertStatus(404);
    }

    public function test_show_returns_404_for_formally_expired_advertisement(): void
    {
        $advertisement = Advertisement::factory()->expired()->create();

        $this->getJson("/api/v1/advertisements/{$advertisement->id}")->assertStatus(404);
    }

    public function test_show_returns_404_for_published_advertisement_past_its_expiry(): void
    {
        $advertisement = Advertisement::factory()->published()->create(['expires_at' => now()->subDay()]);

        $this->getJson("/api/v1/advertisements/{$advertisement->id}")->assertStatus(404);
    }

    public function test_show_returns_404_for_soft_deleted_advertisement(): void
    {
        $advertisement = Advertisement::factory()->published()->create();
        $advertisement->delete();

        $this->getJson("/api/v1/advertisements/{$advertisement->id}")->assertStatus(404);
    }
}
