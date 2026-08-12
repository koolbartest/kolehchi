<?php

namespace Tests\Feature\Landing;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sprint 21A — production landing page (`/`). Covers the page's own
 * content (hero, value cards, how-it-works, trust section, footer).
 *
 * The recent-listings preview section ("جدیدترین آگهی‌ها") that previously
 * reused AdvertisementQueryService::publicQuery() was removed per explicit
 * feedback — the Hero's own "مشاهده آگهی‌ها" CTA already routes to the same
 * public browse page, making that lower preview redundant and the page
 * unnecessarily long. AdvertisementQueryService and the /advertisements
 * browse page are untouched; only this Landing page's own use of that
 * service was dropped, along with the two tests that covered it
 * (test_recent_listings_preview_shows_a_published_advertisement,
 * test_recent_listings_preview_never_shows_a_non_public_advertisement).
 */
class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_renders_all_sections(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertSee(__('landing.hero_heading'));
        $response->assertSee(__('landing.value_heading'));
        $response->assertSee(__('advertisements.type_cargo'));
        $response->assertSee(__('advertisements.type_traveler'));
        $response->assertSee(__('advertisements.type_companion'));
        $response->assertSee(__('landing.how_it_works_heading'));
        $response->assertSee(__('landing.trust_heading'));
        $response->assertSee(__('landing.privacy_title'));
        $response->assertSee(__('landing.terms_title'));
    }

    public function test_guest_sees_register_and_browse_ctas(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertSee(__('landing.cta_register'));
        $response->assertSee(__('landing.cta_browse'));
        $response->assertDontSee(__('landing.cta_post_ad'));
        $response->assertDontSee(__('landing.cta_dashboard'));
    }

    public function test_authenticated_user_sees_post_ad_and_dashboard_ctas(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('home'));

        $response->assertOk();
        $response->assertSee(__('landing.cta_post_ad'));
        $response->assertSee(__('landing.cta_dashboard'));
        $response->assertDontSee(__('landing.cta_register'));
    }

    public function test_home_banner_sponsor_placement_is_unchanged(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertDontSee('data-commercial-advertisement-id', false);
    }

    public function test_privacy_and_terms_placeholder_pages_are_reachable(): void
    {
        $this->get(route('privacy'))
            ->assertOk()
            ->assertSee(__('landing.privacy_title'))
            ->assertSee(__('landing.privacy_placeholder_body'));

        $this->get(route('terms'))
            ->assertOk()
            ->assertSee(__('landing.terms_title'))
            ->assertSee(__('landing.terms_placeholder_body'));
    }
}
