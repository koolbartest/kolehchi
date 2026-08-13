<?php

namespace Tests\Feature\ContactRequest;

use App\Enums\ContactRequestStatus;
use App\Http\Livewire\ContactRequests\SentRequests;
use App\Jobs\PublishAdvertisementToTelegramJob;
use App\Models\Advertisement;
use App\Models\ContactRequest;
use App\Models\Profile;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 13C-2 — the authenticated "Sent Contact Requests" outbox. Mirrors
 * tests/Feature/ContactRequest/ReceivedRequestsUiTest.php exactly, scoped
 * to requester_id instead of owner_id, and exercising cancel() instead of
 * accept()/decline() (see App\Http\Livewire\ContactRequests\SentRequests's
 * docblock for the full design rationale).
 */
class SentRequestsUiTest extends TestCase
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
        $this->get('/contact-requests/sent')->assertRedirect('/login');
    }

    public function test_unverified_user_is_redirected_to_verification_notice(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get('/contact-requests/sent')->assertRedirect(route('verification.notice'));
    }

    public function test_suspended_user_cannot_access_the_page(): void
    {
        $user = User::factory()->suspended()->create();

        $this->actingAs($user)->get('/contact-requests/sent')->assertForbidden();
    }

    public function test_banned_user_cannot_access_the_page(): void
    {
        $user = User::factory()->banned()->create();

        $this->actingAs($user)->get('/contact-requests/sent')->assertForbidden();
    }

    // -----------------------------------------------------------------
    // Scoping / visibility
    // -----------------------------------------------------------------

    public function test_requester_sees_only_their_sent_requests(): void
    {
        $requester = $this->activeUser();
        $advertisement = Advertisement::factory()->for($this->activeUser())->published()->create(['title' => 'Advertisement I Contacted']);
        $this->pendingContactRequest(null, $requester, ['advertisement_id' => $advertisement->id]);

        Livewire::actingAs($requester)->test(SentRequests::class)
            ->assertSee('Advertisement I Contacted');
    }

    public function test_unrelated_users_requests_are_not_shown(): void
    {
        $requester = $this->activeUser();
        $unrelatedRequester = $this->activeUser();
        $advertisement = Advertisement::factory()->for($this->activeUser())->published()->create(['title' => 'Someone Elses Sent Request']);
        $this->pendingContactRequest(null, $unrelatedRequester, ['advertisement_id' => $advertisement->id]);

        Livewire::actingAs($requester)->test(SentRequests::class)
            ->assertDontSee('Someone Elses Sent Request');
    }

    public function test_owner_does_not_see_a_request_they_received_in_the_sent_list(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $advertisement = Advertisement::factory()->for($owner)->published()->create(['title' => 'Advertisement I Own']);
        $this->pendingContactRequest($owner, $requester, ['advertisement_id' => $advertisement->id]);

        Livewire::actingAs($owner)->test(SentRequests::class)
            ->assertDontSee('Advertisement I Own');
    }

    public function test_shows_empty_state_when_no_requests_sent(): void
    {
        Livewire::actingAs($this->activeUser())->test(SentRequests::class)
            ->assertSee(__('contact_requests.sent_empty'));
    }

    // -----------------------------------------------------------------
    // Happy path — cancel
    // -----------------------------------------------------------------

    public function test_requester_can_cancel_a_pending_request(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester);

        Livewire::actingAs($requester)->test(SentRequests::class)
            ->call('cancel', $contactRequest->id)
            ->assertHasNoErrors()
            ->assertSee(__('contact_requests.cancel_success'));

        $this->assertDatabaseHas('contact_requests', [
            'id' => $contactRequest->id,
            'status' => 'cancelled',
        ]);
    }

    public function test_pending_and_non_expired_request_shows_cancel_button(): void
    {
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest(null, $requester);

        Livewire::actingAs($requester)->test(SentRequests::class)
            ->assertSeeHtml('wire:click="cancel('.$contactRequest->id.')"');
    }

    public function test_time_expired_pending_request_does_not_show_cancel_button(): void
    {
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest(null, $requester, ['expires_at' => now()->subDay()]);

        Livewire::actingAs($requester)->test(SentRequests::class)
            ->assertDontSeeHtml('wire:click="cancel('.$contactRequest->id.')"');
    }

    // -----------------------------------------------------------------
    // Wrong actor / unrelated user
    // -----------------------------------------------------------------

    public function test_owner_cannot_cancel_the_requesters_request(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester);

        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

        Livewire::actingAs($owner)->test(SentRequests::class)
            ->call('cancel', $contactRequest->id);
    }

    public function test_unrelated_user_cannot_cancel(): void
    {
        $contactRequest = $this->pendingContactRequest();
        $unrelated = $this->activeUser();

        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

        Livewire::actingAs($unrelated)->test(SentRequests::class)
            ->call('cancel', $contactRequest->id);
    }

    // -----------------------------------------------------------------
    // Already-transitioned / expired — repeated or stale actions must not
    // overwrite the winning transition
    // -----------------------------------------------------------------

    public function test_already_cancelled_request_cannot_be_cancelled_again(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = ContactRequest::factory()->for($owner, 'owner')->for($requester, 'requester')->cancelled()->create();

        Livewire::actingAs($requester)->test(SentRequests::class)
            ->call('cancel', $contactRequest->id)
            ->assertHasErrors(['contact_request'])
            ->assertSee(__('contact_requests.not_pending'));
    }

    public function test_time_expired_pending_request_cannot_be_cancelled(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester, ['expires_at' => now()->subDay()]);

        Livewire::actingAs($requester)->test(SentRequests::class)
            ->call('cancel', $contactRequest->id)
            ->assertHasErrors(['contact_request'])
            ->assertSee(__('contact_requests.expired'));

        $this->assertDatabaseHas('contact_requests', ['id' => $contactRequest->id, 'status' => 'pending']);
    }

    public function test_a_stale_cancel_attempt_cannot_overwrite_a_winning_accept(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest($owner, $requester);

        // Simulates the owner's accept winning the race first, then the
        // requester's stale page attempting to cancel the same row.
        app(\App\Services\ContactRequestService::class)->accept($owner, $contactRequest);

        Livewire::actingAs($requester)->test(SentRequests::class)
            ->call('cancel', $contactRequest->id)
            ->assertHasErrors(['contact_request']);

        $this->assertSame('accepted', $contactRequest->fresh()->status->value);
        $this->assertNull($contactRequest->fresh()->cancelled_at);
    }

    // -----------------------------------------------------------------
    // Maintenance mode
    // -----------------------------------------------------------------

    /**
     * See ReceivedRequestsUiTest's identical test for the full rationale:
     * `contact-requests.sent` is not in CheckMaintenanceMode's exemption
     * list, matching every other authenticated "my X" page's convention.
     */
    public function test_page_is_blocked_during_maintenance_mode_like_other_authenticated_pages(): void
    {
        $requester = $this->activeUser();
        Setting::set('maintenance_mode', true);

        $this->actingAs($requester)->get('/contact-requests/sent')->assertStatus(503);
    }

    public function test_cancel_is_blocked_during_maintenance_mode(): void
    {
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest(null, $requester);
        Setting::set('maintenance_mode', true);

        Livewire::actingAs($requester)->test(SentRequests::class)
            ->call('cancel', $contactRequest->id)
            ->assertStatus(503);

        $this->assertDatabaseHas('contact_requests', ['id' => $contactRequest->id, 'status' => 'pending']);
    }

    // -----------------------------------------------------------------
    // Privacy
    // -----------------------------------------------------------------

    public function test_no_phone_or_telegram_details_are_displayed(): void
    {
        $owner = User::factory()->create();
        $owner->phone = '+16045550199';
        $owner->telegram_username = 'owner_telegram_handle';
        $owner->save();
        $requester = $this->activeUser();
        $this->pendingContactRequest($owner, $requester);

        Livewire::actingAs($requester)->test(SentRequests::class)
            ->assertDontSee('+16045550199')
            ->assertDontSeeText('owner_telegram_handle');
    }

    // -----------------------------------------------------------------
    // Telegram isolation
    // -----------------------------------------------------------------

    public function test_no_telegram_job_is_triggered_by_cancel(): void
    {
        Queue::fake();
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest(null, $requester);

        Livewire::actingAs($requester)->test(SentRequests::class)->call('cancel', $contactRequest->id);

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
    }

    // -----------------------------------------------------------------
    // Rendering / RTL
    // -----------------------------------------------------------------

    public function test_page_renders_successfully_with_rtl_layout(): void
    {
        $requester = $this->activeUser();

        $response = $this->actingAs($requester)->get('/contact-requests/sent');

        $response->assertOk();
        $response->assertSee('dir="rtl"', false);
        $response->assertSeeText(__('contact_requests.sent_title'));
    }

    // ===================================================================
    // Phase 13D — released contact details after acceptance
    // ===================================================================

    private function acceptedContactRequest(?User $owner = null, ?User $requester = null): ContactRequest
    {
        return ContactRequest::factory()
            ->for($owner ?? $this->activeUser(), 'owner')
            ->for($requester ?? $this->activeUser(), 'requester')
            ->accepted()
            ->create();
    }

    public function test_reveal_button_shown_for_accepted_request(): void
    {
        $requester = $this->activeUser();
        $contactRequest = $this->acceptedContactRequest(null, $requester);

        Livewire::actingAs($requester)->test(SentRequests::class)
            ->assertSeeHtml('wire:click="reveal('.$contactRequest->id.')"');
    }

    public function test_reveal_button_not_shown_for_pending_request(): void
    {
        $requester = $this->activeUser();
        $contactRequest = $this->pendingContactRequest(null, $requester);

        Livewire::actingAs($requester)->test(SentRequests::class)
            ->assertDontSeeHtml('wire:click="reveal('.$contactRequest->id.')"');
    }

    public function test_reveal_button_not_shown_for_declined_request(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = ContactRequest::factory()->for($owner, 'owner')->for($requester, 'requester')->declined()->create();

        Livewire::actingAs($requester)->test(SentRequests::class)
            ->assertDontSeeHtml('wire:click="reveal('.$contactRequest->id.')"');
    }

    public function test_contact_details_are_not_shown_until_revealed(): void
    {
        $owner = User::factory()->create(['email' => 'owner@example.test']);
        $owner->phone = '+16045550100';
        $owner->save();
        Profile::factory()->for($owner)->create([
            'show_phone' => true,
            'show_email' => true,
        ]);
        $requester = $this->activeUser();
        $this->acceptedContactRequest($owner, $requester);

        Livewire::actingAs($requester)->test(SentRequests::class)
            ->assertDontSee('+16045550100')
            ->assertDontSeeText('owner@example.test');
    }

    public function test_requester_can_reveal_contact_details_for_an_accepted_request(): void
    {
        $owner = User::factory()->create(['email' => 'owner@example.test']);
        $owner->phone = '+16045550100';
        $owner->save();
        Profile::factory()->for($owner)->create([
            'show_phone' => true,
            'show_email' => true,
        ]);
        $requester = $this->activeUser();
        $contactRequest = $this->acceptedContactRequest($owner, $requester);

        Livewire::actingAs($requester)->test(SentRequests::class)
            ->call('reveal', $contactRequest->id)
            ->assertHasNoErrors()
            ->assertSee('+16045550100')
            ->assertSeeText('owner@example.test');
    }

    public function test_no_contact_method_shown_when_owner_has_not_enabled_any_method(): void
    {
        $owner = User::factory()->create(['email' => 'owner@example.test']);
        $owner->phone = '+16045550100';
        $owner->save();
        Profile::factory()->for($owner)->create([
            'show_phone' => false,
            'show_email' => false,
        ]);
        $requester = $this->activeUser();
        $contactRequest = $this->acceptedContactRequest($owner, $requester);

        Livewire::actingAs($requester)->test(SentRequests::class)
            ->call('reveal', $contactRequest->id)
            ->assertHasNoErrors()
            ->assertSee(__('contact_requests.no_contact_method_available'))
            ->assertDontSee('+16045550100')
            ->assertDontSeeText('owner@example.test');
    }

    /**
     * قرارداد محصول تازه: Telegram دیگر هیچ‌گاه به‌عنوان اطلاعات تماس
     * افشا نمی‌شود — حتی اگر ستون قدیمی show_telegram=true باشد.
     */
    public function test_telegram_username_is_never_shown_even_when_legacy_show_telegram_is_true(): void
    {
        $owner = User::factory()->create();
        $owner->telegram_username = 'owner_handle';
        $owner->save();
        Profile::factory()->for($owner)->create([
            'show_phone' => false,
            'show_email' => false,
            'show_telegram' => true,
            'contact_preference' => Profile::CONTACT_TELEGRAM,
        ]);
        $requester = $this->activeUser();
        $contactRequest = $this->acceptedContactRequest($owner, $requester);

        Livewire::actingAs($requester)->test(SentRequests::class)
            ->call('reveal', $contactRequest->id)
            ->assertHasNoErrors()
            ->assertDontSeeText('owner_handle');
    }

    public function test_owner_cannot_reveal_via_the_sent_page(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $contactRequest = $this->acceptedContactRequest($owner, $requester);

        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

        Livewire::actingAs($owner)->test(SentRequests::class)
            ->call('reveal', $contactRequest->id);
    }

    public function test_unrelated_user_cannot_reveal(): void
    {
        $contactRequest = $this->acceptedContactRequest();
        $unrelated = $this->activeUser();

        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

        Livewire::actingAs($unrelated)->test(SentRequests::class)
            ->call('reveal', $contactRequest->id);
    }

    public function test_reveal_is_not_blocked_during_maintenance_mode(): void
    {
        $owner = User::factory()->create(['email' => 'owner@example.test']);
        $owner->save();
        Profile::factory()->for($owner)->create([
            'show_phone' => false,
            'show_email' => true,
        ]);
        $requester = $this->activeUser();
        $contactRequest = $this->acceptedContactRequest($owner, $requester);

        Setting::set('maintenance_mode', true);

        Livewire::actingAs($requester)->test(SentRequests::class)
            ->call('reveal', $contactRequest->id)
            ->assertHasNoErrors()
            ->assertSeeText('owner@example.test');
    }
}
