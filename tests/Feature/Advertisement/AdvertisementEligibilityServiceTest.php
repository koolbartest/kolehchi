<?php

namespace Tests\Feature\Advertisement;

use App\Exceptions\Advertisement\AdvertisementEligibilityException;
use App\Models\Advertisement;
use App\Models\Setting;
use App\Models\TravelerVerification;
use App\Models\User;
use App\Services\AdvertisementEligibilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Phase 2 Slice 11C-A — each of the three central preconditions is
 * independently gated behind its own Setting (default false/unseeded, so
 * Setting::value() falls back to false and the rule is skipped entirely).
 */
class AdvertisementEligibilityServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): AdvertisementEligibilityService
    {
        return app(AdvertisementEligibilityService::class);
    }

    // -----------------------------------------------------------------
    // Zero-regression default: no Setting rows exist at all.
    // -----------------------------------------------------------------

    public function test_no_rule_blocks_anything_when_no_settings_exist(): void
    {
        $user = User::factory()->create();

        $this->service()->ensureEligible($user, Advertisement::TYPE_TRAVELER);

        $this->addToAssertionCount(1);
    }

    // -----------------------------------------------------------------
    // Channel membership
    // -----------------------------------------------------------------

    public function test_membership_rule_is_skipped_when_setting_is_off(): void
    {
        Setting::set('advertisement_channel_membership_required', false);

        $user = User::factory()->create(); // no telegram_user_id at all

        $this->service()->ensureEligible($user, Advertisement::TYPE_CARGO);

        $this->addToAssertionCount(1);
    }

    public function test_membership_rule_blocks_unlinked_user_when_enabled(): void
    {
        Setting::set('advertisement_channel_membership_required', true);

        $user = User::factory()->create();

        $this->expectException(AdvertisementEligibilityException::class);
        $this->service()->ensureEligible($user, Advertisement::TYPE_CARGO);
    }

    public function test_membership_rule_blocks_linked_non_member_when_enabled(): void
    {
        Setting::set('advertisement_channel_membership_required', true);
        config(['koolbar.telegram.chat_id_channel' => '-100123']);
        Http::fake(['*' => Http::response(['ok' => false])]);

        $user = User::factory()->create();
        $user->telegram_user_id = 555;
        $user->save();

        $this->expectException(AdvertisementEligibilityException::class);
        $this->service()->ensureEligible($user, Advertisement::TYPE_CARGO);
    }

    public function test_membership_rule_allows_linked_member_when_enabled(): void
    {
        Setting::set('advertisement_channel_membership_required', true);
        config(['koolbar.telegram.chat_id_channel' => '-100123']);
        Http::fake(['*' => Http::response(['ok' => true, 'result' => ['status' => 'member']])]);

        $user = User::factory()->create();
        $user->telegram_user_id = 555;
        $user->save();

        $this->service()->ensureEligible($user, Advertisement::TYPE_CARGO);

        $this->addToAssertionCount(1);
    }

    // -----------------------------------------------------------------
    // Monthly quota — a creation-rate quota, not a concurrent-active cap.
    // -----------------------------------------------------------------

    public function test_monthly_quota_is_skipped_when_setting_is_off(): void
    {
        Setting::set('advertisement_monthly_limit_enabled', false);
        Setting::set('free_active_listings_per_month', 1);

        $user = User::factory()->create();
        Advertisement::factory()->for($user)->create();

        $this->service()->ensureEligible($user, Advertisement::TYPE_CARGO);

        $this->addToAssertionCount(1);
    }

    public function test_monthly_quota_blocks_once_limit_is_reached(): void
    {
        Setting::set('advertisement_monthly_limit_enabled', true);
        Setting::set('free_active_listings_per_month', 1);

        $user = User::factory()->create();
        Advertisement::factory()->for($user)->create(['created_at' => now()]);

        $this->expectException(AdvertisementEligibilityException::class);
        $this->service()->ensureEligible($user, Advertisement::TYPE_CARGO);
    }

    public function test_monthly_quota_allows_creation_when_under_limit(): void
    {
        Setting::set('advertisement_monthly_limit_enabled', true);
        Setting::set('free_active_listings_per_month', 2);

        $user = User::factory()->create();
        Advertisement::factory()->for($user)->create(['created_at' => now()]);

        $this->service()->ensureEligible($user, Advertisement::TYPE_CARGO);

        $this->addToAssertionCount(1);
    }

    public function test_monthly_quota_ignores_advertisements_created_in_a_previous_month(): void
    {
        Setting::set('advertisement_monthly_limit_enabled', true);
        Setting::set('free_active_listings_per_month', 1);

        $user = User::factory()->create();
        Advertisement::factory()->for($user)->create(['created_at' => now()->subMonthsNoOverflow(2)]);

        $this->service()->ensureEligible($user, Advertisement::TYPE_CARGO);

        $this->addToAssertionCount(1);
    }

    /**
     * Product decision: status transitions never refund quota — counting
     * is purely by created_at, regardless of current status.
     */
    public function test_monthly_quota_counts_regardless_of_current_status(): void
    {
        Setting::set('advertisement_monthly_limit_enabled', true);
        Setting::set('free_active_listings_per_month', 1);

        $user = User::factory()->create();
        Advertisement::factory()->for($user)->rejected()->create(['created_at' => now()]);

        $this->expectException(AdvertisementEligibilityException::class);
        $this->service()->ensureEligible($user, Advertisement::TYPE_CARGO);
    }

    /**
     * Product decision: deleting (soft-deleting) an advertisement must not
     * refund quota.
     */
    public function test_monthly_quota_counts_soft_deleted_advertisements(): void
    {
        Setting::set('advertisement_monthly_limit_enabled', true);
        Setting::set('free_active_listings_per_month', 1);

        $user = User::factory()->create();
        $advertisement = Advertisement::factory()->for($user)->create(['created_at' => now()]);
        $advertisement->delete();

        $this->expectException(AdvertisementEligibilityException::class);
        $this->service()->ensureEligible($user, Advertisement::TYPE_CARGO);
    }

    public function test_monthly_quota_is_not_enforced_when_limit_value_is_missing_or_zero(): void
    {
        Setting::set('advertisement_monthly_limit_enabled', true);
        // free_active_listings_per_month intentionally not set.

        $user = User::factory()->create();
        Advertisement::factory()->for($user)->create(['created_at' => now()]);

        $this->service()->ensureEligible($user, Advertisement::TYPE_CARGO);

        $this->addToAssertionCount(1);
    }

    // -----------------------------------------------------------------
    // Registered Traveler requirement (type=traveler only)
    // -----------------------------------------------------------------

    public function test_registered_traveler_rule_is_skipped_when_setting_is_off(): void
    {
        Setting::set('advertisement_registered_traveler_required', false);

        $user = User::factory()->create();

        $this->service()->ensureEligible($user, Advertisement::TYPE_TRAVELER);

        $this->addToAssertionCount(1);
    }

    public function test_registered_traveler_rule_blocks_traveler_ad_without_approved_verification(): void
    {
        Setting::set('advertisement_registered_traveler_required', true);

        $user = User::factory()->create();

        $this->expectException(AdvertisementEligibilityException::class);
        $this->service()->ensureEligible($user, Advertisement::TYPE_TRAVELER);
    }

    public function test_registered_traveler_rule_allows_traveler_ad_with_approved_active_verification(): void
    {
        Setting::set('advertisement_registered_traveler_required', true);

        $user = User::factory()->create();
        TravelerVerification::factory()->for($user)->approved()->create(['flight_date' => now()->addDays(5)]);

        $this->service()->ensureEligible($user, Advertisement::TYPE_TRAVELER);

        $this->addToAssertionCount(1);
    }

    public function test_registered_traveler_rule_blocks_when_verification_is_past_its_grace_period(): void
    {
        Setting::set('advertisement_registered_traveler_required', true);

        $user = User::factory()->create();
        TravelerVerification::factory()->for($user)->approved()->create(['flight_date' => now()->subDays(5)]);

        $this->expectException(AdvertisementEligibilityException::class);
        $this->service()->ensureEligible($user, Advertisement::TYPE_TRAVELER);
    }

    public function test_registered_traveler_rule_never_applies_to_non_traveler_types(): void
    {
        Setting::set('advertisement_registered_traveler_required', true);

        $user = User::factory()->create();

        $this->service()->ensureEligible($user, Advertisement::TYPE_CARGO);
        $this->service()->ensureEligible($user, Advertisement::TYPE_COMPANION);

        $this->addToAssertionCount(1);
    }
}
