<?php

namespace Tests\Feature\Advertisement;

use App\Http\Livewire\Advertisements\Create;
use App\Models\Profile;
use App\Models\User;
use App\Policies\AdvertisementPolicy;
use App\Services\AdvertisementService;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Nnjeim\World\Models\City as WorldCity;
use Nnjeim\World\Models\Country as WorldCountry;
use Tests\TestCase;

/**
 * Kolehchi registration redesign Slice 5 — final account activation /
 * feature gating for advertisement creation (all three types share one
 * `create` ability, see AdvertisementPolicy::create() and this class's own
 * mount()). Every user here uses requiresOnboarding() to explicitly opt out
 * of UserFactory's grandfathered-by-default state — see that factory's
 * docblock for why a bare User::factory()->create() would hide this gate
 * entirely.
 */
class AdvertisementCreateOnboardingGateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $canada = WorldCountry::create([
            'iso2' => 'CA', 'name' => 'Canada', 'status' => 1,
            'phone_code' => '1', 'iso3' => 'CAN', 'region' => 'Americas', 'subregion' => 'Northern America',
        ]);
        WorldCity::create(['country_id' => $canada->id, 'state_id' => 0, 'name' => 'Vancouver', 'country_code' => 'CA']);
    }

    private function newOnboardingUser(array $overrides = []): User
    {
        $user = User::factory()->requiresOnboarding()->create($overrides);
        $user->assignRole('user');

        return $user;
    }

    private function fullyOnboardedUser(): User
    {
        $user = $this->newOnboardingUser(['phone' => '+16045551234']);
        Profile::factory()->create(['user_id' => $user->id, 'country_code' => 'CA']);
        $user->telegram_user_id = 900000 + $user->id;
        $user->telegram_activated_at = now();
        $user->save();

        return $user->fresh();
    }

    // -----------------------------------------------------------------
    // Mount()-time redirect UX, one per missing onboarding step.
    // -----------------------------------------------------------------

    public function test_unverified_new_user_is_redirected_away_from_ad_create(): void
    {
        $user = $this->newOnboardingUser(['email_verified_at' => null]);

        Livewire::actingAs($user)
            ->test(Create::class)
            ->assertRedirect(route('verification.notice'));
    }

    public function test_verified_but_profile_incomplete_user_is_redirected_to_profile_complete(): void
    {
        $user = $this->newOnboardingUser();

        Livewire::actingAs($user)
            ->test(Create::class)
            ->assertRedirect(route('profile.complete'));
    }

    public function test_profile_complete_but_telegram_unlinked_user_is_redirected_to_telegram_link(): void
    {
        $user = $this->newOnboardingUser(['phone' => '+16045551234']);
        Profile::factory()->create(['user_id' => $user->id, 'country_code' => 'CA']);

        Livewire::actingAs($user)
            ->test(Create::class)
            ->assertRedirect(route('profile.telegram'));
    }

    public function test_telegram_linked_but_not_activated_user_is_redirected_to_activation(): void
    {
        $user = $this->newOnboardingUser(['phone' => '+16045551234']);
        Profile::factory()->create(['user_id' => $user->id, 'country_code' => 'CA']);
        $user->telegram_user_id = 900123;
        $user->save();

        Livewire::actingAs($user->fresh())
            ->test(Create::class)
            ->assertRedirect(route('profile.telegram.activate'));
    }

    public function test_fully_activated_user_can_open_the_create_form(): void
    {
        Livewire::actingAs($this->fullyOnboardedUser())
            ->test(Create::class)
            ->assertOk();
    }

    // -----------------------------------------------------------------
    // Server-side authoritative gate — cannot be bypassed by skipping mount().
    // -----------------------------------------------------------------

    public function test_incomplete_non_grandfathered_user_is_rejected_by_the_policy_directly(): void
    {
        $user = $this->newOnboardingUser();

        $this->assertFalse((new AdvertisementPolicy)->create($user));
    }

    public function test_incomplete_non_grandfathered_user_cannot_create_via_the_service_even_bypassing_the_ui(): void
    {
        $user = $this->newOnboardingUser();

        $this->expectException(AuthorizationException::class);

        app(AdvertisementService::class)->create($user, [
            'type' => \App\Models\Advertisement::TYPE_CARGO,
            'origin_country' => 'CA',
            'origin_city' => 'Vancouver',
            'destination_country' => 'CA',
            'destination_city' => 'Vancouver',
        ]);
    }

    public function test_fully_activated_non_grandfathered_user_can_create_via_the_service(): void
    {
        $user = $this->fullyOnboardedUser();

        $advertisement = app(AdvertisementService::class)->create($user, [
            'type' => \App\Models\Advertisement::TYPE_CARGO,
            'origin_country' => 'CA',
            'origin_city' => 'Vancouver',
            'destination_country' => 'CA',
            'destination_city' => 'Vancouver',
            'title' => 'Test ad',
        ]);

        $this->assertSame($user->id, $advertisement->user_id);
    }

    // -----------------------------------------------------------------
    // Backward compatibility — pre-existing (grandfathered) users.
    // -----------------------------------------------------------------

    public function test_grandfathered_pre_existing_user_can_still_create_ads_without_any_new_onboarding_data(): void
    {
        $user = User::factory()->create(); // default: grandfathered, no phone/profile/telegram
        $user->assignRole('user');

        Livewire::actingAs($user)
            ->test(Create::class)
            ->assertOk();

        $this->assertTrue((new AdvertisementPolicy)->create($user));
    }
}
