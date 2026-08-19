<?php

namespace Tests\Unit;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Kolehchi registration redesign Slice 5 — direct unit coverage of the two
 * new authoritative gate methods on User: isActiveForPlatform() and
 * nextOnboardingStep(). Every test here uses requiresOnboarding() to
 * explicitly opt out of UserFactory's grandfathered-by-default state (see
 * that factory's own docblock) — a bare User::factory()->create() would
 * hide the exact behavior this file exists to prove.
 */
class UserOnboardingGateTest extends TestCase
{
    use RefreshDatabase;

    private function fullyOnboardedUser(array $overrides = []): User
    {
        $user = User::factory()->requiresOnboarding()->create(array_merge(['phone' => '+16045551234'], $overrides));
        Profile::factory()->create(['user_id' => $user->id, 'country_code' => 'CA']);
        $user->telegram_user_id = 555000 + $user->id;
        $user->telegram_activated_at = now();
        $user->save();

        return $user->fresh();
    }

    // -----------------------------------------------------------------
    // isActiveForPlatform() — non-grandfathered, each missing condition.
    // -----------------------------------------------------------------

    public function test_fully_onboarded_non_grandfathered_user_is_active_for_platform(): void
    {
        $this->assertTrue($this->fullyOnboardedUser()->isActiveForPlatform());
    }

    public function test_unverified_email_blocks_platform_activity_even_if_otherwise_complete(): void
    {
        $user = $this->fullyOnboardedUser(['email_verified_at' => null]);

        $this->assertFalse($user->isActiveForPlatform());
    }

    public function test_incomplete_profile_blocks_platform_activity(): void
    {
        $user = User::factory()->requiresOnboarding()->create();

        $this->assertFalse($user->isActiveForPlatform());
    }

    public function test_unlinked_telegram_blocks_platform_activity(): void
    {
        $user = User::factory()->requiresOnboarding()->create(['phone' => '+16045551234']);
        Profile::factory()->create(['user_id' => $user->id, 'country_code' => 'CA']);

        $this->assertFalse($user->isActiveForPlatform());
    }

    public function test_unactivated_telegram_blocks_platform_activity(): void
    {
        $user = User::factory()->requiresOnboarding()->create(['phone' => '+16045551234']);
        Profile::factory()->create(['user_id' => $user->id, 'country_code' => 'CA']);
        $user->telegram_user_id = 700001;
        $user->save();

        $this->assertFalse($user->fresh()->isActiveForPlatform());
    }

    public function test_suspended_fully_onboarded_user_is_not_active_for_platform(): void
    {
        $user = $this->fullyOnboardedUser();
        $user->status = User::STATUS_SUSPENDED;
        $user->suspended_until = now()->addDays(3);
        $user->save();

        $this->assertFalse($user->fresh()->isActiveForPlatform());
    }

    // -----------------------------------------------------------------
    // isActiveForPlatform() — grandfathered users.
    // -----------------------------------------------------------------

    public function test_grandfathered_user_with_no_onboarding_data_is_active_for_platform(): void
    {
        $user = User::factory()->create(); // default: grandfathered, no phone/profile/telegram

        $this->assertTrue($user->isActiveForPlatform());
    }

    public function test_grandfathering_does_not_exempt_unverified_email(): void
    {
        $user = User::factory()->unverified()->create(); // still grandfathered by default

        $this->assertFalse($user->isActiveForPlatform());
    }

    public function test_grandfathering_does_not_exempt_suspension(): void
    {
        $user = User::factory()->suspended()->create();

        $this->assertFalse($user->isActiveForPlatform());
    }

    // -----------------------------------------------------------------
    // nextOnboardingStep() — one test per missing condition, in order.
    // -----------------------------------------------------------------

    public function test_next_onboarding_step_is_verification_notice_when_email_unverified(): void
    {
        $user = User::factory()->requiresOnboarding()->unverified()->create();

        $this->assertSame('verification.notice', $user->nextOnboardingStep());
    }

    public function test_next_onboarding_step_is_profile_complete_when_profile_incomplete(): void
    {
        $user = User::factory()->requiresOnboarding()->create();

        $this->assertSame('profile.complete', $user->nextOnboardingStep());
    }

    public function test_next_onboarding_step_is_profile_telegram_when_unlinked(): void
    {
        $user = User::factory()->requiresOnboarding()->create(['phone' => '+16045551234']);
        Profile::factory()->create(['user_id' => $user->id, 'country_code' => 'CA']);

        $this->assertSame('profile.telegram', $user->fresh()->nextOnboardingStep());
    }

    public function test_next_onboarding_step_is_profile_telegram_activate_when_linked_but_not_activated(): void
    {
        $user = User::factory()->requiresOnboarding()->create(['phone' => '+16045551234']);
        Profile::factory()->create(['user_id' => $user->id, 'country_code' => 'CA']);
        $user->telegram_user_id = 700002;
        $user->save();

        $this->assertSame('profile.telegram.activate', $user->fresh()->nextOnboardingStep());
    }

    public function test_next_onboarding_step_is_null_when_fully_onboarded(): void
    {
        $this->assertNull($this->fullyOnboardedUser()->nextOnboardingStep());
    }

    public function test_next_onboarding_step_is_null_for_a_grandfathered_verified_user(): void
    {
        $user = User::factory()->create(); // default: grandfathered + verified

        $this->assertNull($user->nextOnboardingStep());
    }

    public function test_next_onboarding_step_ignores_suspension(): void
    {
        $user = $this->fullyOnboardedUser();
        $user->status = User::STATUS_SUSPENDED;
        $user->save();

        // Suspension is EnsureAccountActive's concern (a 403), not onboarding's.
        $this->assertNull($user->fresh()->nextOnboardingStep());
    }
}
