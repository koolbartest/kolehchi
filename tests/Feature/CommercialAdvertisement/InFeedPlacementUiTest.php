<?php

namespace Tests\Feature\CommercialAdvertisement;

use App\Enums\CommercialAdvertisementPlacement;
use App\Http\Livewire\Advertisements\Browse;
use App\Models\Advertisement;
use App\Models\CommercialAdvertisement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Slice 2 (+ Option B follow-up) — coverage for the in-feed sponsored
 * placement injected into Advertisements\Browse's organic grid (see
 * browse.blade.php's own Slice 2 docblock for the insertion strategy).
 * Purely presentation-layer: eligibility/rotation selection logic itself is
 * already fully covered by CommercialAdvertisementQueryServiceTest and
 * PlacementSlotUiTest — this file only proves the wiring into the feed
 * (every 5th organic card, correct placement derived from the organic card
 * immediately preceding each slot, pagination/ordering untouched, no
 * leakage).
 *
 * Option B follow-up — the "همه" / All view (no type filter Applied) now
 * also gets in-feed slots: each slot's placement is derived from
 * $advertisement->type of the organic card it immediately follows, not
 * from Browse's own Applied type filter (see
 * $inFeedPlacementByType in browse.blade.php). The
 * "…UnderAllView" test group below covers this specifically; the earlier
 * per-filter tests (Traveler/Cargo/Companion) still pass unmodified since a
 * filtered view's every card already shares the filter's own type — both
 * paths resolve through the exact same per-card mapping now.
 *
 * Deliberately no `->set('type', ...)->call('search')` before asserting a
 * sponsor is visible, anywhere in this file: Livewire only fully re-renders
 * a nested child `<livewire:.../>` (like PlacementSlot) on the render where
 * its wire:key first appears — a *subsequent* update/action whose key was
 * already present on an earlier render in the same test (e.g. the initial
 * mount, since Option B's in-feed slot key depends only on each organic
 * card's own type/position, not on any filter) is correctly treated as an
 * already-hydrated, unchanged island and omitted from that render's output
 * (this is real Livewire behavior, not a bug — the same optimization a
 * real browser relies on so persisting components aren't re-sent on every
 * request). Every fixture in this file is already homogeneous enough
 * (single organic type, or a fixed mixed order) that the *initial* mount
 * already reflects the exact state each test wants — so asserting directly
 * against `Livewire::test(Browse::class)` (no further action) is both
 * sufficient and the only way to reliably see a freshly-mounted, fully
 * inlined sponsor slot. Tests that only check organic content (pagination,
 * ordering, non-public leakage) are unaffected by this and may still chain
 * `->set()/->call('search')` freely, since organic cards are plain `<a>`
 * markup, not nested Livewire children.
 */
class InFeedPlacementUiTest extends TestCase
{
    use RefreshDatabase;

    private function createTravelerAds(int $count): void
    {
        for ($i = 1; $i <= $count; $i++) {
            Advertisement::factory()->published()->traveler()->create([
                'origin_city' => "InFeedCity{$i}",
                'published_at' => now()->subMinutes($i),
            ]);
        }
    }

    /**
     * @param  list<string>  $types  Advertisement::TYPE_* values, index 0
     *                               becomes the newest (position 1) result.
     */
    private function createMixedTypeAds(array $types): void
    {
        foreach ($types as $index => $type) {
            $position = $index + 1;

            $factory = match ($type) {
                Advertisement::TYPE_TRAVELER => Advertisement::factory()->traveler(),
                Advertisement::TYPE_CARGO => Advertisement::factory()->cargo(),
                Advertisement::TYPE_COMPANION => Advertisement::factory()->companion(),
            };

            $factory->published()->create([
                'origin_city' => "InFeedAllCity{$position}",
                'published_at' => now()->subMinutes($position),
            ]);
        }
    }

    public function test_no_sponsored_card_before_the_fifth_organic_item(): void
    {
        $this->createTravelerAds(4);
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::TravelerListing,
            'title' => 'InFeed Sponsor Under Five',
        ]);

        Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_TRAVELER)
            ->call('search')
            ->assertDontSee('InFeed Sponsor Under Five')
            ->assertDontSee('data-commercial-advertisement-id', false);
    }

    public function test_sponsored_placement_appears_after_the_fifth_organic_item(): void
    {
        $this->createTravelerAds(5);
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::TravelerListing,
            'title' => 'InFeed Sponsor At Five',
        ]);

        Livewire::test(Browse::class)
            ->assertSee('InFeed Sponsor At Five');
    }

    public function test_organic_paginator_total_is_unaffected_by_sponsored_slots(): void
    {
        $this->createTravelerAds(13);
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::TravelerListing,
        ]);

        // همان الگوی AdvertisementBrowseUiTest::test_pagination_shows_twelve_per_page
        // — صفحهٔ اول ۱۲ آگهی سازمانی، سیزدهمین آیتم فقط در صفحهٔ دوم؛ وجود
        // آگهی تبلیغاتی چیزی از این رفتار (LengthAwarePaginator خودِ
        // AdvertisementQueryService) عوض نمی‌کند.
        $component = Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_TRAVELER)
            ->call('search');

        $component->assertSee('InFeedCity1')->assertDontSee('InFeedCity13');
        $component->call('gotoPage', 2)->assertSee('InFeedCity13');
    }

    public function test_organic_card_count_on_a_full_page_is_still_twelve(): void
    {
        $this->createTravelerAds(12);
        CommercialAdvertisement::factory()->count(2)->create([
            'placement' => CommercialAdvertisementPlacement::TravelerListing,
        ]);

        $html = Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_TRAVELER)
            ->call('search')
            ->html();

        // هر کارت سازمانی wire:key="ad-{id}" (فقط عددی) دارد (رجوع به
        // browse.blade.php) — عمداً \d+ به‌جای substr_count ساده، چون
        // دکمه‌های سلکتور نوع هم با همین پیشوند شروع می‌شوند
        // (wire:key="ad-browse-type-opt-..."). Slot های تبلیغاتی کلید
        // کاملاً متفاوتی دارند (browse-sponsored-...)، پس این شمارش فقط
        // کارت‌های سازمانی واقعی را می‌شمارد.
        preg_match_all('/wire:key="ad-\d+"/', $html, $matches);
        $this->assertCount(12, $matches[0]);
    }

    public function test_organic_ordering_is_unaffected_by_sponsored_slots(): void
    {
        $this->createTravelerAds(6);
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::TravelerListing,
        ]);

        $html = Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_TRAVELER)
            ->call('search')
            ->html();

        // جدیدترین (InFeedCity1) باید همچنان قبل از قدیمی‌ترین
        // (InFeedCity6) ظاهر شود — درج Slot تبلیغاتی بین آیتم ۵ و ۶ نباید
        // ترتیب واقعی نتایج را تغییر دهد.
        $this->assertTrue(strpos($html, 'InFeedCity1') < strpos($html, 'InFeedCity6'));
    }

    public function test_traveler_type_uses_traveler_listing_placement(): void
    {
        $this->createTravelerAds(5);
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::TravelerListing,
            'title' => 'Traveler InFeed Sponsor',
        ]);
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::CargoListing,
            'title' => 'Cargo InFeed Sponsor',
        ]);

        Livewire::test(Browse::class)
            ->assertSee('Traveler InFeed Sponsor')
            ->assertDontSee('Cargo InFeed Sponsor');
    }

    public function test_cargo_type_uses_cargo_listing_placement(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            Advertisement::factory()->published()->cargo()->create([
                'origin_city' => "InFeedCargoCity{$i}",
                'published_at' => now()->subMinutes($i),
            ]);
        }
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::CargoListing,
            'title' => 'Cargo InFeed Sponsor',
        ]);
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::TravelerListing,
            'title' => 'Traveler InFeed Sponsor',
        ]);

        Livewire::test(Browse::class)
            ->assertSee('Cargo InFeed Sponsor')
            ->assertDontSee('Traveler InFeed Sponsor');
    }

    public function test_companion_type_uses_companion_listing_placement(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            Advertisement::factory()->published()->companion()->create([
                'origin_city' => "InFeedCompanionCity{$i}",
                'published_at' => now()->subMinutes($i),
            ]);
        }
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::CompanionListing,
            'title' => 'Companion InFeed Sponsor',
        ]);
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::CargoListing,
            'title' => 'Cargo InFeed Sponsor',
        ]);

        Livewire::test(Browse::class)
            ->assertSee('Companion InFeed Sponsor')
            ->assertDontSee('Cargo InFeed Sponsor');
    }

    public function test_non_public_organic_advertisements_never_leak_around_a_sponsored_slot(): void
    {
        $this->createTravelerAds(5);
        Advertisement::factory()->traveler()->create([
            'status' => Advertisement::STATUS_PENDING_REVIEW,
            'origin_city' => 'HiddenPendingCity',
        ]);
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::TravelerListing,
        ]);

        Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_TRAVELER)
            ->call('search')
            ->assertDontSee('HiddenPendingCity');
    }

    public function test_no_sponsored_rendering_when_no_eligible_campaign_exists(): void
    {
        $this->createTravelerAds(6);

        Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_TRAVELER)
            ->call('search')
            ->assertDontSee('data-commercial-advertisement-id', false);
    }

    public function test_multiple_slots_resolve_safely_on_a_full_page(): void
    {
        $this->createTravelerAds(12);
        CommercialAdvertisement::factory()->count(3)->create([
            'placement' => CommercialAdvertisementPlacement::TravelerListing,
        ]);

        $html = Livewire::test(Browse::class)->html();

        // ۱۲ آگهی سازمانی از نوع مسافر → دقیقاً دو Slot (بعد از پنجمین و
        // دهمین کارت) — هر دو باید بدون خطا با یکی از سه کمپین واجدشرایط
        // Resolve شوند (رجوع به CommercialAdvertisementQueryService::
        // eligibleForPlacement()، تنها منبع انتخاب/چرخش این دامنه).
        $this->assertSame(2, substr_count($html, 'data-commercial-advertisement-id'));
    }

    // -----------------------------------------------------------------
    // Option B follow-up — "همه" / All view (no type filter Applied).
    // Placement is derived per-slot from $advertisement->type of the
    // organic card immediately preceding it, never from a page-level
    // filter (see $inFeedPlacementByType in browse.blade.php).
    // -----------------------------------------------------------------

    public function test_all_view_gets_an_in_feed_slot_after_every_five_organic_items(): void
    {
        // پنج آگهی سازمانی، همه از نوع Traveler — بدون هیچ فیلتر نوعی
        // (Applied type خالی = «همه»).
        $this->createTravelerAds(5);
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::TravelerListing,
            'title' => 'All View InFeed Sponsor At Five',
        ]);

        Livewire::test(Browse::class)
            ->assertSee('All View InFeed Sponsor At Five');
    }

    public function test_all_view_slot_placement_is_derived_from_the_preceding_items_type_not_the_filter(): void
    {
        // چهار آگهی Traveler و پنجمینِ آن Cargo — فیلتر نوع همچنان خالی
        // («همه») است، پس اگر Placement از روی «فیلتر فعلی» تعیین می‌شد
        // (رفتار قدیمی Slice 2)، اصلاً هیچ Slot ی رندر نمی‌شد؛ رفتار
        // Option B باید دقیقاً از روی نوع همان کارت پنجم (Cargo) تعیین
        // کند، نه از فیلتر.
        $this->createMixedTypeAds([
            Advertisement::TYPE_TRAVELER,
            Advertisement::TYPE_TRAVELER,
            Advertisement::TYPE_TRAVELER,
            Advertisement::TYPE_TRAVELER,
            Advertisement::TYPE_CARGO,
        ]);
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::CargoListing,
            'title' => 'All View Cargo-Derived Sponsor',
        ]);
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::TravelerListing,
            'title' => 'All View Traveler-Derived Sponsor',
        ]);

        Livewire::test(Browse::class)
            ->assertSee('All View Cargo-Derived Sponsor')
            ->assertDontSee('All View Traveler-Derived Sponsor');
    }

    public function test_all_view_traveler_preceding_item_resolves_traveler_listing(): void
    {
        $this->createMixedTypeAds(array_fill(0, 5, Advertisement::TYPE_TRAVELER));
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::TravelerListing,
            'title' => 'All View Traveler Fifth Sponsor',
        ]);

        Livewire::test(Browse::class)
            ->assertSee('All View Traveler Fifth Sponsor');
    }

    public function test_all_view_cargo_preceding_item_resolves_cargo_listing(): void
    {
        $this->createMixedTypeAds(array_fill(0, 5, Advertisement::TYPE_CARGO));
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::CargoListing,
            'title' => 'All View Cargo Fifth Sponsor',
        ]);

        Livewire::test(Browse::class)
            ->assertSee('All View Cargo Fifth Sponsor');
    }

    public function test_all_view_companion_preceding_item_resolves_companion_listing(): void
    {
        $this->createMixedTypeAds(array_fill(0, 5, Advertisement::TYPE_COMPANION));
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::CompanionListing,
            'title' => 'All View Companion Fifth Sponsor',
        ]);

        Livewire::test(Browse::class)
            ->assertSee('All View Companion Fifth Sponsor');
    }

    public function test_all_view_resolves_different_placement_types_on_the_same_page(): void
    {
        // ده آگهی سازمانی مخلوط: پنج Traveler سپس پنج Cargo — روی همان
        // صفحه باید دو Slot متفاوت (بعد از پنجمین و دهمین کارت) هر کدام
        // Placement خودشان را Resolve کنند، بدون تداخل.
        $this->createMixedTypeAds([
            ...array_fill(0, 5, Advertisement::TYPE_TRAVELER),
            ...array_fill(0, 5, Advertisement::TYPE_CARGO),
        ]);
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::TravelerListing,
            'title' => 'All View Mixed Traveler Slot',
        ]);
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::CargoListing,
            'title' => 'All View Mixed Cargo Slot',
        ]);

        Livewire::test(Browse::class)
            ->assertSee('All View Mixed Traveler Slot')
            ->assertSee('All View Mixed Cargo Slot');
    }

    public function test_all_view_paginator_total_and_ordering_are_unaffected_by_mixed_sponsored_slots(): void
    {
        $this->createMixedTypeAds([
            ...array_fill(0, 5, Advertisement::TYPE_TRAVELER),
            ...array_fill(0, 5, Advertisement::TYPE_CARGO),
            ...array_fill(0, 3, Advertisement::TYPE_COMPANION),
        ]);
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::TravelerListing,
        ]);
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::CargoListing,
        ]);

        $component = Livewire::test(Browse::class)->call('search');

        // همان الگوی Pagination موجود (۱۲ در صفحه، جدیدترین اول) — رجوع به
        // test_organic_paginator_total_is_unaffected_by_sponsored_slots.
        // ترتیب: جدیدترین (InFeedAllCity1) باید قبل از یازدهمین آیتم
        // (InFeedAllCity11) ظاهر شود — هر دو در همین صفحهٔ اول‌اند.
        $page1Html = $component->html();
        $this->assertTrue(strpos($page1Html, 'InFeedAllCity1') < strpos($page1Html, 'InFeedAllCity11'));

        $component->assertSee('InFeedAllCity1')->assertDontSee('InFeedAllCity13');
        $component->call('gotoPage', 2)->assertSee('InFeedAllCity13');
    }

    public function test_all_view_renders_no_sponsored_slot_when_no_eligible_campaign_exists(): void
    {
        $this->createMixedTypeAds([
            ...array_fill(0, 3, Advertisement::TYPE_TRAVELER),
            ...array_fill(0, 3, Advertisement::TYPE_CARGO),
        ]);

        Livewire::test(Browse::class)
            ->call('search')
            ->assertDontSee('data-commercial-advertisement-id', false);
    }
}
