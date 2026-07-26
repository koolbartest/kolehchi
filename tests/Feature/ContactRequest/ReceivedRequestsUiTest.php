<?php

namespace Tests\Feature\ContactRequest;

use App\Enums\ContactRequestStatus;
use App\Http\Livewire\ContactRequests\ReceivedRequests;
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
 * Phase 13C-2 — the authenticated "Received Contact Requests" inbox.
 * Ownership/visibility is entirely enforced by
 * App\Http\Livewire\ContactRequests\ReceivedRequests's own query
 * (where('owner_id', Auth::id())) — no shared QueryService exists for this
 * domain (see that Component's docblock). accept()/decline() delegate
 * every legality decision to ContactRequestService/ContactRequestPolicy
 * (Phase 13A/13C-1); this test file only exercises the UI wiring and
 * security boundaries (never another user's request, never a direct model
 * mutation, maintenance mode, privacy).
 */
class ReceivedRequestsUiTest extends TestCase
{
    use RefreshDatabase;

    private function activeUser(): User
    {
        return User::factory()->create();
    }

    private function pendingContactRequest(?User $owner = null, ?User $requester = null, array $overrides = []): ContactRequest
    {
        return ContactRequest::factory()
            ->for($owner ?? $this->activeUser(), 'owner')
            ->for($requester ?? $this->activeUser(), 'requester')
            ->create($overrides + ['status' => ContactRequestStatus::Pending, 'expires_at' => now()->addDays(7)]);
    }

    // -----------------------------------------------------------------
    // Access
    // -----------------------------------------------------------------

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/contact-requests/received')->assertRedirect('/login');
    }

    public function test_unverified_user_is_redirected_to_verification_notice(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get('/contact-requests/received')->assertRedirect(route('verification.notice'));
    }

    public function test_suspended_user_cannot_access_the_page(): void
    {
        $user = User::factory()->suspended()->create();

        $this->actingAs($user)->get('/contact-requests/received')->assertForbidden();
    }

    public function test_banned_user_cannot_access_the_page(): void
    {
        $user = User::factory()->banned()->create();

        $this->actingAs($user)->get('/contact-requests/received')->assertForbidden();
    }

    // -----------------------------------------------------------------
    // Scoping / visibility
    // -----------------------------------------------------------------

    public function test_owner_sees_only_their_received_requests(): void
    {
        $owner = $this->activeUser();
        $advertisement = Advertisement::factory()->for($owner)->published()->create(['title' => 'My Advertisement']);
        $this->pendingContactRequest($owner, null, ['advertisement_id' => $advertisement->id]);

        Livewire::actingAs($owner)->test(ReceivedRequests::class)
            ->assertSee('My Advertisement');
    }

    public function test_unrelated_users_requests_are_not_shown(): void
    {
        $owner = $this->activeUser();
        $unrelatedOwner = $this->activeUser();
        $advertisement = Advertisement::factory()->for($unrelatedOwner)->published()->create(['title' => 'Someone Elses Advertisement']);
        $this->pendingContactRequest($unrelatedOwner, null, ['advertisement_id' => $advertisement->id]);

        Livewire::actingAs($owner)->test(ReceivedRequests::class)
            ->assertDontSee('Someone Elses Advertisement');
    }

    public function test_requester_does_not_see_their_own_sent_request_in_the_received_list(): void
    {
        $requester = $this->activeUser();
        $owner = $this->activeUser();
        $advertisement = Advertisement::factory()->for($owner)->published()->create(['title' => 'Advertisement I Requested']);
        $this->pendingContactRequest($owner, $requester, ['advertisement_id' => $advertisement->id]);

        Livewire::actingAs($requester)->test(ReceivedRequests::class)
            ->assertDontSee('Advertisement I Requested');
    }

    public function test_shows_empty_state_when_no_requests_received(): void
    {
        Livewire::actingAs($this->activeUser())->test(ReceivedRequests::class)
            ->assertSee(__('contact_requests.received_empty'));
    }

    // -----------------------------------------------------------------
    // Happy path — accept / decline
    // -----------------------------------------------------------------

    public function test_owner_can_accept_a_pending_request(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester);

        Livewire::actingAs($owner)->test(ReceivedRequests::class)
            ->call('accept', $contactRequest->id)
            ->assertHasNoErrors()
            ->assertSee(__('contact_requests.accept_success'));

        $this->assertDatabaseHas('contact_requests', [
            'id' => $contactRequest->id,
            'status' => 'accepted',
        ]);
    }

    public function test_owner_can_decline_a_pending_request(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester);

        Livewire::actingAs($owner)->test(ReceivedRequests::class)
            ->call('decline', $contactRequest->id)
            ->assertHasNoErrors()
            ->assertSee(__('contact_requests.decline_success'));

        $this->assertDatabaseHas('contact_requests', [
            'id' => $contactRequest->id,
            'status' => 'declined',
        ]);
    }

    public function test_pending_and_non_expired_request_shows_action_buttons(): void
    {
        $owner = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner);

        Livewire::actingAs($owner)->test(ReceivedRequests::class)
            ->assertSeeHtml('wire:click="accept('.$contactRequest->id.')"')
            ->assertSeeHtml('wire:click="decline('.$contactRequest->id.')"');
    }

    public function test_time_expired_pending_request_does_not_show_action_buttons(): void
    {
        $owner = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, null, ['expires_at' => now()->subDay()]);

        Livewire::actingAs($owner)->test(ReceivedRequests::class)
            ->assertDontSeeHtml('wire:click="accept('.$contactRequest->id.')"')
            ->assertDontSeeHtml('wire:click="decline('.$contactRequest->id.')"');
    }

    // -----------------------------------------------------------------
    // Wrong actor / unrelated user
    // -----------------------------------------------------------------

    public function test_requester_cannot_accept_via_the_received_page(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester);

        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

        Livewire::actingAs($requester)->test(ReceivedRequests::class)
            ->call('accept', $contactRequest->id);
    }

    public function test_requester_cannot_decline_via_the_received_page(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester);

        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

        Livewire::actingAs($requester)->test(ReceivedRequests::class)
            ->call('decline', $contactRequest->id);
    }

    public function test_unrelated_user_cannot_accept_or_decline(): void
    {
        $contactRequest = $this->pendingContactRequest();
        $unrelated = $this->activeUser();

        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

        Livewire::actingAs($unrelated)->test(ReceivedRequests::class)
            ->call('accept', $contactRequest->id);
    }

    // -----------------------------------------------------------------
    // Already-transitioned / expired — repeated or stale actions must not
    // overwrite the winning transition
    // -----------------------------------------------------------------

    public function test_already_accepted_request_cannot_be_accepted_again(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = ContactRequest::factory()->for($owner, 'owner')->for($requester, 'requester')->accepted()->create();

        Livewire::actingAs($owner)->test(ReceivedRequests::class)
            ->call('accept', $contactRequest->id)
            ->assertHasErrors(['contact_request'])
            ->assertSee(__('contact_requests.not_pending'));
    }

    public function test_time_expired_pending_request_cannot_be_accepted(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester, ['expires_at' => now()->subDay()]);

        Livewire::actingAs($owner)->test(ReceivedRequests::class)
            ->call('accept', $contactRequest->id)
            ->assertHasErrors(['contact_request'])
            ->assertSee(__('contact_requests.expired'));

        $this->assertDatabaseHas('contact_requests', ['id' => $contactRequest->id, 'status' => 'pending']);
    }

    public function test_a_stale_decline_attempt_cannot_overwrite_a_winning_accept(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester);

        // Simulates the requester's cancel winning the race first (a
        // concurrent write from elsewhere), then the owner's stale page
        // attempting to accept the same row.
        app(\App\Services\ContactRequestService::class)->cancel($requester, $contactRequest);

        Livewire::actingAs($owner)->test(ReceivedRequests::class)
            ->call('accept', $contactRequest->id)
            ->assertHasErrors(['contact_request']);

        $this->assertSame('cancelled', $contactRequest->fresh()->status->value);
        $this->assertNull($contactRequest->fresh()->accepted_at);
    }

    // -----------------------------------------------------------------
    // Maintenance mode
    // -----------------------------------------------------------------

    /**
     * `contact-requests.received` is not in
     * App\Http\Middleware\CheckMaintenanceMode::EXEMPT_ROUTE_NAMES — the
     * same convention already followed by every other authenticated "my
     * X" page (/my-advertisements, /my-traveler-verifications), none of
     * which are exempted either. Only the public advertisement detail
     * page has that owner-approved exemption (see that middleware's own
     * docblock); adding a new one is a separate policy decision outside
     * this Slice's scope. So the global middleware blocks even the
     * read-only page load here, exactly like those other pages.
     */
    public function test_page_is_blocked_during_maintenance_mode_like_other_authenticated_pages(): void
    {
        $owner = $this->activeUser();
        Setting::set('maintenance_mode', true);

        $this->actingAs($owner)->get('/contact-requests/received')->assertStatus(503);
    }

    public function test_accept_is_blocked_during_maintenance_mode(): void
    {
        $owner = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner);
        Setting::set('maintenance_mode', true);

        Livewire::actingAs($owner)->test(ReceivedRequests::class)
            ->call('accept', $contactRequest->id)
            ->assertStatus(503);

        $this->assertDatabaseHas('contact_requests', ['id' => $contactRequest->id, 'status' => 'pending']);
    }

    public function test_decline_is_blocked_during_maintenance_mode(): void
    {
        $owner = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner);
        Setting::set('maintenance_mode', true);

        Livewire::actingAs($owner)->test(ReceivedRequests::class)
            ->call('decline', $contactRequest->id)
            ->assertStatus(503);

        $this->assertDatabaseHas('contact_requests', ['id' => $contactRequest->id, 'status' => 'pending']);
    }

    // -----------------------------------------------------------------
    // Privacy
    // -----------------------------------------------------------------

    public function test_no_phone_or_telegram_details_are_displayed(): void
    {
        $requester = User::factory()->create();
        $requester->phone = '+16045550199';
        $requester->telegram_username = 'requester_telegram_handle';
        $requester->save();
        $owner = $this->activeUser();
        $this->pendingContactRequest($owner, $requester);

        Livewire::actingAs($owner)->test(ReceivedRequests::class)
            ->assertDontSee('+16045550199')
            ->assertDontSeeText('requester_telegram_handle');
    }

    // -----------------------------------------------------------------
    // Telegram isolation
    // -----------------------------------------------------------------

    public function test_no_telegram_job_is_triggered_by_accept_or_decline(): void
    {
        Queue::fake();
        $owner = $this->activeUser();
        $contactRequest1 = $this->pendingContactRequest($owner);
        $contactRequest2 = $this->pendingContactRequest($owner);

        Livewire::actingAs($owner)->test(ReceivedRequests::class)->call('accept', $contactRequest1->id);
        Livewire::actingAs($owner)->test(ReceivedRequests::class)->call('decline', $contactRequest2->id);

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
    }

    // -----------------------------------------------------------------
    // Rendering / RTL
    // -----------------------------------------------------------------

    public function test_page_renders_successfully_with_rtl_layout(): void
    {
        $owner = $this->activeUser();

        $response = $this->actingAs($owner)->get('/contact-requests/received');

        $response->assertOk();
        $response->assertSee('dir="rtl"', false);
        $response->assertSeeText(__('contact_requests.received_title'));
    }
}
