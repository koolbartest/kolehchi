<?php

namespace Tests\Feature\CommercialAdvertisement;

use App\Enums\CommercialAdvertisementPlacement;
use App\Enums\CommercialAdvertisementStatus;
use App\Models\Advertisement;
use App\Models\CommercialAdvertisement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Slice 3 — coverage for the one-and-only SearchBanner sponsor placement
 * directly below the Browse/Search filter panel
 * (resources/views/livewire/advertisements/browse.blade.php:177-180). This
 * slot was already wired in Phase 18E (App\Http\Livewire\
 * CommercialAdvertisements\PlacementSlot, placement="search_banner") and
 * left untouched by Slices 1/2 of today's Commercial Advertisements MVP
 * work — this file adds the eligibility-window/organic-safety/coexistence
 * coverage those earlier slices didn't specifically exercise for this exact
 * placement on this exact page. Eligibility/rotation selection itself is
 * already fully covered by CommercialAdvertisementQueryServiceTest; this
 * file only proves the page-level wiring and guarantees (position relative
 * to the filter panel, no organic/pagination impact, coexistence with
 * Slice 2's in-feed slots).
 *
 * Uses a plain HTTP GET (like PlacementSlotUiTest's own existing
 * "browse page shows an eligible search banner sponsor" test) rather than
 * the Livewire::test() component-testing harness — a real GET is always a
 * fresh initial mount, so every nested `<livewire:.../>` child (including
 * this banner and, where present, an in-feed slot) is guaranteed to render
 * its full HTML rather than being treated as an already-hydrated,
 * persisting island (see InFeedPlacementUiTest's own docblock for the full
 * explanation of that Livewire behavior — irrelevant here only because a
 * fresh GET never re-renders an existing mount).
 */
class SearchBannerPlacementUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_eligible_search_banner_renders_below_the_filter_panel(): void
    {
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::SearchBanner,
            'title' => 'Search Banner Below Filters',
        ]);

        $html = $this->get(route('advertisements.index'))->assertOk()->getContent();

        // «پاک‌کردن فیلترها» آخرین متن قابل‌مشاهدهٔ داخل خودِ پنل فیلتر است
        // (رجوع به browse.blade.php، بلافاصله قبل از بستن .ad-browse-filters)
        // — اگر بنر تبلیغاتی زودتر از آن ظاهر شود، یعنی بالای پنل فیلتر
        // رندر شده، نه زیر آن.
        $this->assertTrue(
            strpos($html, __('advertisements.filter_reset')) < strpos($html, 'Search Banner Below Filters'),
            'Sponsored search banner must render after (below) the filter panel, not before it.'
        );
    }

    public function test_paused_campaign_does_not_render(): void
    {
        CommercialAdvertisement::factory()->paused()->create([
            'placement' => CommercialAdvertisementPlacement::SearchBanner,
            'title' => 'Paused Search Banner',
        ]);

        $this->get(route('advertisements.index'))
            ->assertOk()
            ->assertDontSee('Paused Search Banner');
    }

    public function test_future_scheduled_campaign_does_not_render(): void
    {
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::SearchBanner,
            'title' => 'Future Search Banner',
            'starts_at' => now()->addDays(5),
            'ends_at' => now()->addDays(35),
        ]);

        $this->get(route('advertisements.index'))
            ->assertOk()
            ->assertDontSee('Future Search Banner');
    }

    public function test_expired_status_campaign_does_not_render(): void
    {
        CommercialAdvertisement::factory()->expired()->create([
            'placement' => CommercialAdvertisementPlacement::SearchBanner,
            'title' => 'Expired Search Banner',
        ]);

        $this->get(route('advertisements.index'))
            ->assertOk()
            ->assertDontSee('Expired Search Banner');
    }

    public function test_active_campaign_past_its_ends_at_window_does_not_render(): void
    {
        // status هنوز Active است اما ends_at گذشته — رجوع به
        // CommercialAdvertisementQueryService::eligibleForPlacement(): هر
        // سه شرط (تطابق Placement، status=active، پنجرهٔ زمانی) باید
        // همزمان برقرار باشند؛ این ردیف فقط دوتای اول را دارد.
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::SearchBanner,
            'title' => 'Window Ended Search Banner',
            'status' => CommercialAdvertisementStatus::Active,
            'starts_at' => now()->subDays(40),
            'ends_at' => now()->subDays(1),
        ]);

        $this->get(route('advertisements.index'))
            ->assertOk()
            ->assertDontSee('Window Ended Search Banner');
    }

    public function test_no_eligible_campaign_renders_no_sponsored_banner(): void
    {
        $this->get(route('advertisements.index'))
            ->assertOk()
            ->assertDontSee('data-commercial-advertisement-id', false);
    }

    public function test_organic_results_and_pagination_are_unaffected_by_the_search_banner(): void
    {
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::SearchBanner,
        ]);

        for ($i = 1; $i <= 13; $i++) {
            Advertisement::factory()->published()->create([
                'origin_city' => "SearchBannerPaginationCity{$i}",
                'published_at' => now()->subMinutes($i),
            ]);
        }

        // همان الگوی AdvertisementBrowseUiTest::test_pagination_shows_twelve_per_page
        // — وجود بنر تبلیغاتی چیزی از این رفتار (LengthAwarePaginator خودِ
        // AdvertisementQueryService) عوض نمی‌کند.
        $this->get(route('advertisements.index'))
            ->assertOk()
            ->assertSeeText('SearchBannerPaginationCity1')
            ->assertDontSeeText('SearchBannerPaginationCity13');
    }

    public function test_existing_in_feed_sponsored_slot_still_renders_alongside_the_search_banner(): void
    {
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::SearchBanner,
            'title' => 'Coexisting Search Banner Sponsor',
        ]);
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::TravelerListing,
            'title' => 'Coexisting In-Feed Sponsor',
        ]);

        for ($i = 1; $i <= 5; $i++) {
            Advertisement::factory()->published()->traveler()->create([
                'origin_city' => "CoexistCity{$i}",
                'published_at' => now()->subMinutes($i),
            ]);
        }

        $this->get(route('advertisements.index'))
            ->assertOk()
            ->assertSeeText('Coexisting Search Banner Sponsor')
            ->assertSeeText('Coexisting In-Feed Sponsor');
    }
}
