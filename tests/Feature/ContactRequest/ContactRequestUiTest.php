<?php

namespace Tests\Feature\ContactRequest;

use App\Enums\ContactRequestStatus;
use App\Http\Livewire\Advertisements\Show as AdvertisementShow;
use App\Jobs\PublishAdvertisementToTelegramJob;
use App\Models\Advertisement;
use App\Models\ContactRequest;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 13B — user-facing Contact Request creation from the public
 * advertisement detail page. Every test here exercises
 * App\Http\Livewire\Advertisements\Show::requestContact(), the only place
 * ContactRequestService::request() (Phase 13A) is ever called from the
 * Website. No business rule is re-asserted here beyond confirming the UI
 * correctly delegates to, and correctly reacts to, that Service — the
 * exhaustive rule-level coverage (eligibility, duplicate prevention,
 * concurrency, privacy) already lives in
 * tests/Feature/ContactRequest/ContactRequestServiceTest.php.
 */
class ContactRequestUiTest extends TestCase
{
    use RefreshDatabase;

    private function verifiedUser(): User
    {
        return User::factory()->create();
    }

    private function publishedAdvertisement(?User $owner = null): Advertisement
    {
        return Advertisement::factory()->for($owner ?? User::factory()->create())->published()->create();
    }

    // -----------------------------------------------------------------
    // Happy path
    // -----------------------------------------------------------------

    public function test_eligible_authenticated_verified_user_can_request_contact(): void
    {
        $requester = $this->verifiedUser();
        $advertisement = $this->publishedAdvertisement();

        Livewire::actingAs($requester)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->call('requestContact')
            ->assertHasNoErrors()
            ->assertSet('contactRequestSubmitted', true)
            ->assertSet('hasPendingRequest', true)
            ->assertSee(__('contact_requests.success'));
    }

    public function test_a_pending_contact_request_is_created_through_the_service(): void
    {
        $requester = $this->verifiedUser();
        $advertisement = $this->publishedAdvertisement();

        Livewire::actingAs($requester)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->call('requestContact');

        $this->assertDatabaseHas('contact_requests', [
            'advertisement_id' => $advertisement->id,
            'requester_id' => $requester->id,
            'owner_id' => $advertisement->user_id,
            'status' => 'pending',
        ]);
    }

    // -----------------------------------------------------------------
    // Guest / unverified
    // -----------------------------------------------------------------

    public function test_guest_calling_request_contact_is_redirected_to_login(): void
    {
        $advertisement = $this->publishedAdvertisement();

        Livewire::test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->call('requestContact')
            ->assertRedirect(route('login'));

        $this->assertSame(0, ContactRequest::count());
    }

    public function test_guest_sees_a_login_prompt_instead_of_the_request_button(): void
    {
        $advertisement = $this->publishedAdvertisement();

        $response = $this->get(route('advertisements.show', $advertisement));

        $response->assertOk();
        $response->assertSeeText(__('contact_requests.login_to_request'));
        $response->assertDontSee('wire:click="requestContact"', false);
    }

    public function test_unverified_user_calling_request_contact_is_redirected_to_verification_notice(): void
    {
        $requester = User::factory()->unverified()->create();
        $advertisement = $this->publishedAdvertisement();

        Livewire::actingAs($requester)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->call('requestContact')
            ->assertRedirect(route('verification.notice'));

        $this->assertSame(0, ContactRequest::count());
    }

    // -----------------------------------------------------------------
    // Self-request / eligibility (server-side authoritative)
    // -----------------------------------------------------------------

    public function test_owner_cannot_request_contact_for_their_own_advertisement(): void
    {
        $owner = $this->verifiedUser();
        $advertisement = $this->publishedAdvertisement($owner);

        Livewire::actingAs($owner)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->call('requestContact')
            ->assertHasErrors(['contact_request']);

        $this->assertSame(0, ContactRequest::count());
    }

    public function test_owner_never_sees_the_request_button(): void
    {
        $owner = $this->verifiedUser();
        $advertisement = $this->publishedAdvertisement($owner);

        Livewire::actingAs($owner)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->assertDontSee('wire:click="requestContact"', false);
    }

    public function test_non_published_advertisement_is_rejected_even_if_state_changed_after_page_load(): void
    {
        $requester = $this->verifiedUser();
        $advertisement = $this->publishedAdvertisement();

        $component = Livewire::actingAs($requester)->test(AdvertisementShow::class, ['advertisement' => $advertisement]);

        // Simulates a race: the advertisement is suspended by a moderator
        // between this user loading the page and clicking the button.
        $advertisement->forceFill(['status' => Advertisement::STATUS_SUSPENDED])->save();

        $component->call('requestContact')->assertHasErrors(['contact_request']);

        $this->assertSame(0, ContactRequest::count());
    }

    public function test_expired_advertisement_is_rejected_even_if_state_changed_after_page_load(): void
    {
        $requester = $this->verifiedUser();
        $advertisement = $this->publishedAdvertisement();

        $component = Livewire::actingAs($requester)->test(AdvertisementShow::class, ['advertisement' => $advertisement]);

        $advertisement->forceFill(['expires_at' => now()->subDay()])->save();

        $component->call('requestContact')->assertHasErrors(['contact_request']);

        $this->assertSame(0, ContactRequest::count());
    }

    public function test_suspended_requester_is_rejected(): void
    {
        $requester = User::factory()->suspended()->create();
        $advertisement = $this->publishedAdvertisement();

        Livewire::actingAs($requester)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->call('requestContact')
            ->assertHasErrors(['contact_request']);

        $this->assertSame(0, ContactRequest::count());
    }

    public function test_banned_requester_is_rejected(): void
    {
        $requester = User::factory()->banned()->create();
        $advertisement = $this->publishedAdvertisement();

        Livewire::actingAs($requester)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->call('requestContact')
            ->assertHasErrors(['contact_request']);

        $this->assertSame(0, ContactRequest::count());
    }

    // -----------------------------------------------------------------
    // Duplicate / double submission
    // -----------------------------------------------------------------

    public function test_duplicate_pending_request_is_not_created_and_shows_pending_state(): void
    {
        $requester = $this->verifiedUser();
        $advertisement = $this->publishedAdvertisement();
        ContactRequest::factory()->for($advertisement)->for($requester, 'requester')->for($advertisement->user, 'owner')->create([
            'status' => ContactRequestStatus::Pending,
        ]);

        Livewire::actingAs($requester)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->assertSet('hasPendingRequest', true)
            ->assertSee(__('contact_requests.already_pending'))
            ->call('requestContact');

        $this->assertSame(1, ContactRequest::where('advertisement_id', $advertisement->id)->where('requester_id', $requester->id)->count());
    }

    public function test_double_submission_creates_only_one_pending_request(): void
    {
        $requester = $this->verifiedUser();
        $advertisement = $this->publishedAdvertisement();

        $component = Livewire::actingAs($requester)->test(AdvertisementShow::class, ['advertisement' => $advertisement]);
        $component->call('requestContact');
        $component->call('requestContact');

        $this->assertSame(
            1,
            ContactRequest::where('advertisement_id', $advertisement->id)->where('requester_id', $requester->id)->count()
        );
    }

    // -----------------------------------------------------------------
    // Rate limiting (server-side, not just button disabling)
    // -----------------------------------------------------------------

    public function test_rate_limit_is_enforced_server_side(): void
    {
        $requester = $this->verifiedUser();
        $advertisements = Advertisement::factory()->count(6)->published()->create();

        foreach ($advertisements->take(5) as $advertisement) {
            Livewire::actingAs($requester)
                ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
                ->call('requestContact')
                ->assertHasNoErrors();
        }

        Livewire::actingAs($requester)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisements->last()])
            ->call('requestContact')
            ->assertHasErrors(['rate_limit']);

        $this->assertSame(5, ContactRequest::where('requester_id', $requester->id)->count());
    }

    // -----------------------------------------------------------------
    // Privacy
    // -----------------------------------------------------------------

    public function test_no_phone_or_telegram_details_are_displayed_or_returned(): void
    {
        $owner = User::factory()->create();
        $owner->phone = '+16045550199';
        $owner->telegram_username = 'owner_telegram_handle';
        $owner->save();
        $advertisement = $this->publishedAdvertisement($owner);
        $requester = $this->verifiedUser();

        $result = Livewire::actingAs($requester)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->call('requestContact');

        $result->assertDontSee('+16045550199');
        $result->assertDontSeeText('owner_telegram_handle');
    }

    // -----------------------------------------------------------------
    // Telegram isolation
    // -----------------------------------------------------------------

    public function test_no_telegram_job_is_triggered_by_requesting_contact(): void
    {
        Queue::fake();
        $requester = $this->verifiedUser();
        $advertisement = $this->publishedAdvertisement();

        Livewire::actingAs($requester)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->call('requestContact');

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
    }

    // -----------------------------------------------------------------
    // Maintenance mode: read-only page stays viewable; only the write
    // action (requestContact) is blocked.
    // -----------------------------------------------------------------

    public function test_advertisement_detail_page_remains_viewable_during_maintenance_mode(): void
    {
        Setting::set('maintenance_mode', true);
        $advertisement = $this->publishedAdvertisement();

        $response = $this->get(route('advertisements.show', $advertisement));

        $response->assertOk();
        $response->assertSeeText($advertisement->title);
    }

    public function test_request_contact_is_blocked_during_maintenance_mode(): void
    {
        $requester = $this->verifiedUser();
        $advertisement = $this->publishedAdvertisement();
        Setting::set('maintenance_mode', true);

        Livewire::actingAs($requester)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->call('requestContact')
            ->assertStatus(503);

        $this->assertSame(0, ContactRequest::count());
    }

    public function test_eligible_user_can_submit_normally_after_maintenance_mode_is_disabled(): void
    {
        $requester = $this->verifiedUser();
        $advertisement = $this->publishedAdvertisement();

        Setting::set('maintenance_mode', true);
        $blocked = Livewire::actingAs($requester)->test(AdvertisementShow::class, ['advertisement' => $advertisement]);

        try {
            $blocked->call('requestContact');
        } catch (\Throwable) {
            // Livewire's test harness may surface the 503 abort as either
            // an assertable response status or a thrown HTTP exception
            // depending on context; either way, nothing must be created.
        }

        $this->assertSame(0, ContactRequest::count());

        Setting::set('maintenance_mode', false);

        Livewire::actingAs($requester)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->call('requestContact')
            ->assertHasNoErrors()
            ->assertSet('contactRequestSubmitted', true);

        $this->assertSame(1, ContactRequest::count());
    }
}
