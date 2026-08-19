<?php

namespace Tests\Feature\ContactRequest;

use App\Http\Livewire\Advertisements\Show as AdvertisementShow;
use App\Http\Livewire\ContactRequests\SentRequests;
use App\Models\Advertisement;
use App\Models\ContactRequest;
use App\Models\Profile;
use App\Models\User;
use App\Policies\ContactRequestPolicy;
use App\Services\ContactRequestService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Kolehchi registration redesign Slice 5 — final account activation /
 * feature gating for contact requests: submission
 * (ContactRequestPolicy::create()) and disclosure
 * (ContactRequestPolicy::viewContactDetails()). Mirrors
 * Tests\Feature\Advertisement\AdvertisementCreateOnboardingGateTest's shape.
 * Tests\Feature\ContactRequest\ContactRequestUiTest already covers the
 * guest/unverified-email redirect cases (unchanged by this slice, still
 * green) — this file adds the three new profile/Telegram-link/Telegram-OTP
 * states plus the disclosure-bypass proof.
 */
class ContactRequestOnboardingGateTest extends TestCase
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
        $user = $this->newOnboardingUser(['phone' => '+1604555'.random_int(1000, 9999)]);
        Profile::factory()->create(['user_id' => $user->id, 'country_code' => 'CA']);
        $user->telegram_user_id = 920000 + $user->id;
        $user->telegram_activated_at = now();
        $user->save();

        return $user->fresh();
    }

    private function publishedAdvertisement(?User $owner = null): Advertisement
    {
        return Advertisement::factory()->for($owner ?? User::factory()->create())->published()->create();
    }

    // -----------------------------------------------------------------
    // requestContact() — mount is a page load, so the redirect happens on
    // the action call itself (requestContact()), not on mount().
    // -----------------------------------------------------------------

    public function test_profile_incomplete_user_requesting_contact_is_redirected_to_profile_complete(): void
    {
        $requester = $this->newOnboardingUser();
        $advertisement = $this->publishedAdvertisement();

        Livewire::actingAs($requester)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->call('requestContact')
            ->assertRedirect(route('profile.complete'));

        $this->assertSame(0, ContactRequest::count());
    }

    public function test_telegram_unlinked_user_requesting_contact_is_redirected_to_telegram_link(): void
    {
        $requester = $this->newOnboardingUser(['phone' => '+16045551234']);
        Profile::factory()->create(['user_id' => $requester->id, 'country_code' => 'CA']);
        $advertisement = $this->publishedAdvertisement();

        Livewire::actingAs($requester)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->call('requestContact')
            ->assertRedirect(route('profile.telegram'));

        $this->assertSame(0, ContactRequest::count());
    }

    public function test_telegram_not_activated_user_requesting_contact_is_redirected_to_activation(): void
    {
        $requester = $this->newOnboardingUser(['phone' => '+16045551234']);
        Profile::factory()->create(['user_id' => $requester->id, 'country_code' => 'CA']);
        $requester->telegram_user_id = 930123;
        $requester->save();
        $advertisement = $this->publishedAdvertisement();

        Livewire::actingAs($requester->fresh())
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->call('requestContact')
            ->assertRedirect(route('profile.telegram.activate'));

        $this->assertSame(0, ContactRequest::count());
    }

    public function test_fully_activated_non_grandfathered_user_can_request_contact(): void
    {
        $requester = $this->fullyOnboardedUser();
        $advertisement = $this->publishedAdvertisement();

        Livewire::actingAs($requester)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->call('requestContact')
            ->assertHasNoErrors();

        $this->assertSame(1, ContactRequest::count());
    }

    public function test_grandfathered_pre_existing_user_can_still_request_contact(): void
    {
        $requester = User::factory()->create(); // default: grandfathered
        $requester->assignRole('user');
        $advertisement = $this->publishedAdvertisement();

        Livewire::actingAs($requester)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->call('requestContact')
            ->assertHasNoErrors();

        $this->assertSame(1, ContactRequest::count());
    }

    // -----------------------------------------------------------------
    // Server-side authoritative gate for creation.
    // -----------------------------------------------------------------

    public function test_incomplete_non_grandfathered_user_is_rejected_by_the_policy_directly(): void
    {
        $requester = $this->newOnboardingUser();
        $advertisement = $this->publishedAdvertisement();

        $this->assertFalse((new ContactRequestPolicy)->create($requester, $advertisement));
    }

    // -----------------------------------------------------------------
    // Protected contact disclosure cannot bypass gating.
    // -----------------------------------------------------------------

    /**
     * There is no code path in this project that ever un-completes a
     * user's onboarding after the fact — so this scenario (an accepted
     * request whose requester later becomes onboarding-incomplete) can only
     * be constructed directly: request+accept while fully onboarded, then
     * strip the onboarding state and confirm disclosure is still blocked
     * server-side, not just by the UI never offering the button.
     */
    public function test_disclosure_is_blocked_if_requester_becomes_onboarding_incomplete_after_acceptance(): void
    {
        $service = app(ContactRequestService::class);
        $requester = $this->fullyOnboardedUser();
        $owner = $this->fullyOnboardedUser();
        $advertisement = $this->publishedAdvertisement($owner);

        $contactRequest = $service->request($requester, $advertisement);
        $contactRequest = $service->accept($owner, $contactRequest);

        // Simulate the requester becoming onboarding-incomplete after the
        // fact (e.g. an admin clearing a compromised Telegram link) —
        // there is no real product flow that does this today; this proves
        // the gate itself, not a realistic sequence of events.
        $requester->onboarding_grandfathered_at = null;
        $requester->telegram_activated_at = null;
        $requester->save();

        $this->assertFalse((new ContactRequestPolicy)->viewContactDetails($requester->fresh(), $contactRequest));

        Livewire::actingAs($requester->fresh())
            ->test(SentRequests::class)
            ->call('reveal', $contactRequest->id)
            ->assertRedirect(route('profile.telegram.activate'));
    }

    public function test_disclosure_succeeds_for_a_fully_onboarded_requester(): void
    {
        $service = app(ContactRequestService::class);
        $requester = $this->fullyOnboardedUser();
        $owner = $this->fullyOnboardedUser();
        $advertisement = $this->publishedAdvertisement($owner);

        $contactRequest = $service->request($requester, $advertisement);
        $contactRequest = $service->accept($owner, $contactRequest);

        $this->assertTrue((new ContactRequestPolicy)->viewContactDetails($requester->fresh(), $contactRequest));

        Livewire::actingAs($requester->fresh())
            ->test(SentRequests::class)
            ->call('reveal', $contactRequest->id)
            ->assertHasNoErrors();
    }
}
