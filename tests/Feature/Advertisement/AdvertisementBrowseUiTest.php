<?php

namespace Tests\Feature\Advertisement;

use App\Http\Livewire\Advertisements\Browse;
use App\Models\Advertisement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 2 Slice 5 — پوشش صفحه عمومی فهرست آگهی‌ها. این Component هیچ منطق
 * فیلتر/دیدپذیری خودش ندارد (رجوع به docblock Browse) — این تست تمرکزش
 * روی سیم‌کشی UI (دسترسی مهمان، رندر فیلترها، Pagination، عدم افشای فیلد
 * خصوصی) است، نه تکرار پوشش کامل AdvertisementQueryServiceTest (Slice 3).
 */
class AdvertisementBrowseUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_view_browse_page(): void
    {
        $response = $this->get('/advertisements');

        $response->assertOk();
        $response->assertSeeText('آگهی‌ها');
    }

    public function test_only_publicly_visible_advertisements_are_listed(): void
    {
        $visible = Advertisement::factory()->published()->create(['title' => 'Visible Ad', 'expires_at' => null]);
        $stale = Advertisement::factory()->published()->create(['title' => 'Stale Ad', 'expires_at' => now()->subDay()]);
        $pending = Advertisement::factory()->create(['title' => 'Pending Ad', 'status' => Advertisement::STATUS_PENDING_REVIEW]);
        $rejected = Advertisement::factory()->create(['title' => 'Rejected Ad', 'status' => Advertisement::STATUS_REJECTED]);
        $suspended = Advertisement::factory()->create(['title' => 'Suspended Ad', 'status' => Advertisement::STATUS_SUSPENDED]);
        $archived = Advertisement::factory()->create(['title' => 'Archived Ad', 'status' => Advertisement::STATUS_ARCHIVED]);

        Livewire::test(Browse::class)
            ->assertSee('Visible Ad')
            ->assertDontSee('Stale Ad')
            ->assertDontSee('Pending Ad')
            ->assertDontSee('Rejected Ad')
            ->assertDontSee('Suspended Ad')
            ->assertDontSee('Archived Ad');
    }

    public function test_shows_no_results_message_when_nothing_matches(): void
    {
        Livewire::test(Browse::class)
            ->assertSee(__('advertisements.no_results'));
    }

    public function test_filters_by_type(): void
    {
        Advertisement::factory()->published()->cargo()->create(['title' => 'Cargo Ad']);
        Advertisement::factory()->published()->traveler()->create(['title' => 'Traveler Ad']);

        Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_TRAVELER)
            ->assertSee('Traveler Ad')
            ->assertDontSee('Cargo Ad');
    }

    public function test_filters_by_origin_and_destination_city(): void
    {
        Advertisement::factory()->published()->create([
            'title' => 'Vancouver Ad', 'origin_city' => 'Vancouver', 'destination_city' => 'Tehran',
        ]);
        Advertisement::factory()->published()->create([
            'title' => 'Toronto Ad', 'origin_city' => 'Toronto', 'destination_city' => 'Tehran',
        ]);

        Livewire::test(Browse::class)
            ->set('originCity', 'Vancouver')
            ->assertSee('Vancouver Ad')
            ->assertDontSee('Toronto Ad');
    }

    public function test_multi_country_filter_has_no_canada_only_assumption(): void
    {
        Advertisement::factory()->published()->create([
            'title' => 'Australia Ad', 'origin_country' => 'AU', 'origin_city' => 'Sydney',
        ]);
        Advertisement::factory()->published()->create([
            'title' => 'Canada Ad', 'origin_country' => 'CA', 'origin_city' => 'Vancouver',
        ]);

        Livewire::test(Browse::class)
            ->set('originCountry', 'AU')
            ->assertSee('Australia Ad')
            ->assertDontSee('Canada Ad');
    }

    public function test_filters_by_keyword(): void
    {
        Advertisement::factory()->published()->create(['title' => 'Vancouver to Tehran cargo run']);
        Advertisement::factory()->published()->create(['title' => 'Unrelated ad', 'description' => 'Unrelated too']);

        Livewire::test(Browse::class)
            ->set('keyword', 'Tehran')
            ->assertSee('Vancouver to Tehran cargo run')
            ->assertDontSee('Unrelated ad');
    }

    public function test_pagination_shows_twelve_per_page(): void
    {
        for ($i = 1; $i <= 13; $i++) {
            Advertisement::factory()->published()->create(['title' => "Ad number {$i}", 'published_at' => now()->subMinutes($i)]);
        }

        $component = Livewire::test(Browse::class);

        // جدیدترین (Ad number 1) در صفحه اول است؛ قدیمی‌ترین (Ad number 13) در صفحه دوم.
        $component->assertSee('Ad number 1')->assertDontSee('Ad number 13');

        $component->call('gotoPage', 2)->assertSee('Ad number 13');
    }

    public function test_response_does_not_leak_private_or_moderation_fields(): void
    {
        $owner = User::factory()->create(['email' => 'owner-browse@example.com']);
        $owner->phone = '+15559876543';
        $owner->save();

        Advertisement::factory()->for($owner)->published()->create([
            'title' => 'Ad With Owner',
            'rejection_reason' => 'should never leak in browse page',
        ]);

        $response = $this->get('/advertisements');

        $response->assertOk();
        $response->assertDontSeeText('should never leak in browse page');
        $response->assertDontSeeText('owner-browse@example.com');
        $response->assertDontSeeText('5559876543');
    }
}
