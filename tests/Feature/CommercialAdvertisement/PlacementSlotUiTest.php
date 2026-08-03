<?php

namespace Tests\Feature\CommercialAdvertisement;

use App\Enums\CommercialAdvertisementPlacement;
use App\Enums\CommercialAdvertisementType;
use App\Http\Livewire\CommercialAdvertisements\PlacementSlot;
use App\Models\Advertisement;
use App\Models\CommercialAdvertisement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 18E — coverage for the public Commercial Advertisement (sponsor
 * placement) rendering surface: the PlacementSlot component itself, and
 * its embedding into welcome.blade.php (home_banner), Advertisements\Browse
 * (search_banner), and Advertisements\Show (the listing-type-matched
 * slot). Placement/status/window eligibility filtering and the
 * weighted-random selection algorithm are already fully covered by
 * CommercialAdvertisementQueryServiceTest (Phase 18B) — this file focuses
 * on rendering and wiring, not re-covering that selection logic.
 */
class PlacementSlotUiTest extends TestCase
{
    use RefreshDatabase;

    // -----------------------------------------------------------------
    // PlacementSlot component in isolation
    // -----------------------------------------------------------------

    public function test_renders_nothing_when_no_ad_is_eligible_for_the_placement(): void
    {
        Livewire::test(PlacementSlot::class, ['placement' => 'home_banner'])
            ->assertDontSee('data-commercial-advertisement-id', false);
    }

    public function test_renders_a_text_ads_title_and_body(): void
    {
        CommercialAdvertisement::factory()->text()->create([
            'placement' => CommercialAdvertisementPlacement::HomeBanner,
            'title' => 'Eligible Text Sponsor',
            'body' => 'Sponsor body copy.',
            'link_url' => 'https://sponsor.example.com',
        ]);

        Livewire::test(PlacementSlot::class, ['placement' => 'home_banner'])
            ->assertSee('Eligible Text Sponsor')
            ->assertSee('Sponsor body copy.')
            ->assertSee('https://sponsor.example.com', false);
    }

    public function test_renders_a_banner_ads_image(): void
    {
        CommercialAdvertisement::factory()->banner()->create([
            'placement' => CommercialAdvertisementPlacement::HomeBanner,
            'title' => 'Eligible Banner Sponsor',
            'image_path' => 'https://cdn.example.com/banner.jpg',
        ]);

        Livewire::test(PlacementSlot::class, ['placement' => 'home_banner'])
            ->assertSee('https://cdn.example.com/banner.jpg', false);
    }

    public function test_ignores_an_eligible_ad_for_a_different_placement(): void
    {
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::SearchBanner,
            'title' => 'Search Banner Sponsor',
        ]);

        Livewire::test(PlacementSlot::class, ['placement' => 'home_banner'])
            ->assertDontSee('Search Banner Sponsor');
    }

    // -----------------------------------------------------------------
    // welcome.blade.php — home_banner
    // -----------------------------------------------------------------

    public function test_home_page_shows_an_eligible_home_banner_sponsor(): void
    {
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::HomeBanner,
            'title' => 'Home Page Sponsor',
        ]);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Home Page Sponsor');
    }

    public function test_home_page_shows_nothing_when_no_home_banner_sponsor_is_eligible(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('data-commercial-advertisement-id', false);
    }

    // -----------------------------------------------------------------
    // Advertisements\Browse — search_banner
    // -----------------------------------------------------------------

    public function test_browse_page_shows_an_eligible_search_banner_sponsor(): void
    {
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::SearchBanner,
            'title' => 'Search Page Sponsor',
        ]);

        $this->get(route('advertisements.index'))
            ->assertOk()
            ->assertSee('Search Page Sponsor');
    }

    // -----------------------------------------------------------------
    // Advertisements\Show — listing-type-matched slot
    // -----------------------------------------------------------------

    public function test_cargo_listing_page_shows_the_cargo_listing_sponsor(): void
    {
        $advertisement = Advertisement::factory()->cargo()->published()->create();
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::CargoListing,
            'title' => 'Cargo Listing Sponsor',
        ]);

        $this->get(route('advertisements.show', $advertisement))
            ->assertOk()
            ->assertSee('Cargo Listing Sponsor');
    }

    public function test_cargo_listing_page_does_not_show_a_traveler_listing_sponsor(): void
    {
        $advertisement = Advertisement::factory()->cargo()->published()->create();
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::TravelerListing,
            'title' => 'Traveler Listing Sponsor',
        ]);

        $this->get(route('advertisements.show', $advertisement))
            ->assertOk()
            ->assertDontSee('Traveler Listing Sponsor');
    }

    public function test_traveler_listing_page_shows_the_traveler_listing_sponsor(): void
    {
        $advertisement = Advertisement::factory()->traveler()->published()->create();
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::TravelerListing,
            'title' => 'Traveler Listing Sponsor',
        ]);

        $this->get(route('advertisements.show', $advertisement))
            ->assertOk()
            ->assertSee('Traveler Listing Sponsor');
    }

    public function test_companion_listing_page_shows_the_companion_listing_sponsor(): void
    {
        $advertisement = Advertisement::factory()->companion()->published()->create();
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::CompanionListing,
            'title' => 'Companion Listing Sponsor',
        ]);

        $this->get(route('advertisements.show', $advertisement))
            ->assertOk()
            ->assertSee('Companion Listing Sponsor');
    }
}
