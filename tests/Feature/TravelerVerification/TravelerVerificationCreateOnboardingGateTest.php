<?php

namespace Tests\Feature\TravelerVerification;

use App\Http\Livewire\TravelerVerifications\Create;
use App\Models\Profile;
use App\Models\User;
use App\Policies\TravelerVerificationPolicy;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Kolehchi registration redesign Slice 5 — final account activation /
 * feature gating for Registered Traveler applications
 * (TravelerVerificationPolicy::create(), same User::canManageListings()/
 * isActiveForPlatform() gate as advertisement creation — see
 * Tests\Feature\Advertisement\AdvertisementCreateOnboardingGateTest for the
 * mirrored Advertisement coverage). Every user here uses
 * requiresOnboarding() to explicitly opt out of UserFactory's
 * grandfathered-by-default state.
 */
class TravelerVerificationCreateOnboardingGateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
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
        $user->telegram_user_id = 910000 + $user->id;
        $user->telegram_activated_at = now();
        $user->save();

        return $user->fresh();
    }

    // -----------------------------------------------------------------
    // Mount()-time redirect UX, one per missing onboarding step.
    // -----------------------------------------------------------------

    public function test_unverified_new_user_is_redirected_away_from_traveler_verification_create(): void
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
        $user->telegram_user_id = 910123;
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
    // Server-side authoritative gate.
    // -----------------------------------------------------------------

    public function test_incomplete_non_grandfathered_user_is_rejected_by_the_policy_directly(): void
    {
        $user = $this->newOnboardingUser();

        $this->assertFalse((new TravelerVerificationPolicy)->create($user));
    }

    public function test_fully_activated_non_grandfathered_user_is_authorized_by_the_policy(): void
    {
        $this->assertTrue((new TravelerVerificationPolicy)->create($this->fullyOnboardedUser()));
    }

    // -----------------------------------------------------------------
    // Backward compatibility — pre-existing (grandfathered) users.
    // -----------------------------------------------------------------

    public function test_grandfathered_pre_existing_user_can_still_open_the_create_form(): void
    {
        $user = User::factory()->create(); // default: grandfathered
        $user->assignRole('user');

        Livewire::actingAs($user)
            ->test(Create::class)
            ->assertOk();

        $this->assertTrue((new TravelerVerificationPolicy)->create($user));
    }
}
