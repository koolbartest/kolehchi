<?php

namespace Tests\Feature\UserBlock;

use App\Enums\ContactRequestStatus;
use App\Http\Livewire\Advertisements\Show as AdvertisementShow;
use App\Http\Livewire\ContactRequests\ReceivedRequests;
use App\Http\Livewire\ContactRequests\SentRequests;
use App\Models\Advertisement;
use App\Models\ContactRequest;
use App\Models\Interaction;
use App\Models\Profile;
use App\Models\User;
use App\Models\UserBlock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 15B-B1 — user-facing Block/Unblock from the two legitimate
 * counterpart-user surfaces (Advertisement detail's owner, and the
 * Received/Sent Contact Request lists' counterpart), plus the resulting
 * effect on secure contact release. Every test here exercises the Livewire
 * Component's delegation to App\Services\UserBlockService — the exhaustive
 * rule-level coverage already lives in
 * tests/Feature/UserBlock/UserBlockServiceTest.php and
 * tests/Feature/ContactRequest/ContactRequestServiceTest.php.
 */
class BlockUiTest extends TestCase
{
    use RefreshDatabase;

    private function activeUser(): User
    {
        return User::factory()->create();
    }

    private function publishedAdvertisement(?User $owner = null): Advertisement
    {
        return Advertisement::factory()->for($owner ?? User::factory()->create())->published()->create();
    }

    // -----------------------------------------------------------------
    // Block success (Advertisement detail page)
    // -----------------------------------------------------------------

    public function test_viewer_can_block_the_advertisement_owner(): void
    {
        $viewer = $this->activeUser();
        $owner = $this->activeUser();
        $advertisement = $this->publishedAdvertisement($owner);

        Livewire::actingAs($viewer)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->call('blockOwner')
            ->assertHasNoErrors()
            ->assertSet('isOwnerBlocked', true)
            ->assertSee(__('blocks.block_success'));

        $this->assertDatabaseHas('user_blocks', [
            'blocker_id' => $viewer->id,
            'blocked_id' => $owner->id,
            'status' => 'active',
        ]);
    }

    public function test_blocked_state_is_shown_on_page_load(): void
    {
        $viewer = $this->activeUser();
        $owner = $this->activeUser();
        $advertisement = $this->publishedAdvertisement($owner);
        UserBlock::factory()->create(['blocker_id' => $viewer->id, 'blocked_id' => $owner->id]);

        Livewire::actingAs($viewer)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->assertSet('isOwnerBlocked', true)
            ->assertSee(__('blocks.blocked_status_label'));
    }

    // -----------------------------------------------------------------
    // Pending ContactRequest cancellation after block
    // -----------------------------------------------------------------

    public function test_block_cancels_a_pending_contact_request_between_the_two_users(): void
    {
        $viewer = $this->activeUser();
        $owner = $this->activeUser();
        $advertisement = $this->publishedAdvertisement($owner);
        $pending = ContactRequest::factory()->for($advertisement)->for($viewer, 'requester')->for($owner, 'owner')->create([
            'status' => ContactRequestStatus::Pending,
        ]);

        Livewire::actingAs($viewer)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->call('blockOwner')
            ->assertHasNoErrors();

        $this->assertSame(ContactRequestStatus::Cancelled, $pending->fresh()->status);
    }

    // -----------------------------------------------------------------
    // Unblock success
    // -----------------------------------------------------------------

    public function test_viewer_can_unblock_the_advertisement_owner(): void
    {
        $viewer = $this->activeUser();
        $owner = $this->activeUser();
        $advertisement = $this->publishedAdvertisement($owner);
        UserBlock::factory()->create(['blocker_id' => $viewer->id, 'blocked_id' => $owner->id]);

        Livewire::actingAs($viewer)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->call('unblockOwner')
            ->assertHasNoErrors()
            ->assertSet('isOwnerBlocked', false)
            ->assertSee(__('blocks.unblock_success'));

        $this->assertSame('lifted', UserBlock::first()->status->value);
    }

    public function test_unblock_does_not_restore_a_cancelled_contact_request(): void
    {
        $viewer = $this->activeUser();
        $owner = $this->activeUser();
        $advertisement = $this->publishedAdvertisement($owner);
        $pending = ContactRequest::factory()->for($advertisement)->for($viewer, 'requester')->for($owner, 'owner')->create([
            'status' => ContactRequestStatus::Pending,
        ]);
        $component = Livewire::actingAs($viewer)->test(AdvertisementShow::class, ['advertisement' => $advertisement]);
        $component->call('blockOwner');

        $component->call('unblockOwner')->assertHasNoErrors();

        $this->assertSame(ContactRequestStatus::Cancelled, $pending->fresh()->status);
    }

    // -----------------------------------------------------------------
    // Block/unblock from the Received/Sent Contact Request pages
    // -----------------------------------------------------------------

    public function test_owner_can_block_a_requester_from_the_received_requests_page(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $advertisement = $this->publishedAdvertisement($owner);
        ContactRequest::factory()->for($advertisement)->for($requester, 'requester')->for($owner, 'owner')->create();

        Livewire::actingAs($owner)
            ->test(ReceivedRequests::class)
            ->call('blockUser', $requester->id)
            ->assertHasNoErrors()
            ->assertSee(__('blocks.block_success'));

        $this->assertDatabaseHas('user_blocks', ['blocker_id' => $owner->id, 'blocked_id' => $requester->id, 'status' => 'active']);
    }

    public function test_requester_can_block_an_owner_from_the_sent_requests_page(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $advertisement = $this->publishedAdvertisement($owner);
        ContactRequest::factory()->for($advertisement)->for($requester, 'requester')->for($owner, 'owner')->create();

        Livewire::actingAs($requester)
            ->test(SentRequests::class)
            ->call('blockUser', $owner->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('user_blocks', ['blocker_id' => $requester->id, 'blocked_id' => $owner->id, 'status' => 'active']);
    }

    // -----------------------------------------------------------------
    // Accepted ContactRequests / Interactions remain preserved
    // -----------------------------------------------------------------

    public function test_block_does_not_touch_an_accepted_contact_request_or_its_interaction(): void
    {
        $viewer = $this->activeUser();
        $owner = $this->activeUser();
        $advertisement = $this->publishedAdvertisement($owner);
        $accepted = ContactRequest::factory()->for($advertisement)->for($viewer, 'requester')->for($owner, 'owner')->accepted()->create();
        $interaction = Interaction::factory()->create([
            'contact_request_id' => $accepted->id,
            'owner_id' => $owner->id,
            'requester_id' => $viewer->id,
        ]);

        Livewire::actingAs($viewer)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->call('blockOwner')
            ->assertHasNoErrors();

        $this->assertSame(ContactRequestStatus::Accepted, $accepted->fresh()->status);
        $this->assertTrue($interaction->fresh()->isActive());
    }

    // -----------------------------------------------------------------
    // Secure contact release denied while blocked
    // -----------------------------------------------------------------

    public function test_secure_contact_release_is_denied_while_blocked(): void
    {
        $requester = $this->activeUser();
        $owner = $this->activeUser();
        $owner->phone = '+16045550100';
        $owner->save();
        Profile::factory()->for($owner)->create(['show_phone' => true, 'show_telegram' => true, 'contact_preference' => Profile::CONTACT_BOTH]);
        $advertisement = $this->publishedAdvertisement($owner);
        $accepted = ContactRequest::factory()->for($advertisement)->for($requester, 'requester')->for($owner, 'owner')->accepted()->create();
        UserBlock::factory()->create(['blocker_id' => $owner->id, 'blocked_id' => $requester->id]);

        Livewire::actingAs($requester)
            ->test(SentRequests::class)
            ->call('reveal', $accepted->id)
            ->assertHasErrors(['contact_request'])
            ->assertDontSee('+16045550100');
    }

    public function test_secure_contact_release_works_normally_when_not_blocked(): void
    {
        $requester = $this->activeUser();
        $owner = $this->activeUser();
        $owner->phone = '+16045550100';
        $owner->save();
        Profile::factory()->for($owner)->create(['show_phone' => true, 'show_telegram' => true, 'contact_preference' => Profile::CONTACT_BOTH]);
        $advertisement = $this->publishedAdvertisement($owner);
        $accepted = ContactRequest::factory()->for($advertisement)->for($requester, 'requester')->for($owner, 'owner')->accepted()->create();

        Livewire::actingAs($requester)
            ->test(SentRequests::class)
            ->call('reveal', $accepted->id)
            ->assertHasNoErrors()
            ->assertSee('+16045550100');
    }

    // -----------------------------------------------------------------
    // Privacy
    // -----------------------------------------------------------------

    public function test_no_phone_or_telegram_information_is_displayed_for_the_block_action(): void
    {
        $viewer = $this->activeUser();
        $owner = $this->activeUser();
        $owner->phone = '+16045550199';
        $owner->telegram_username = 'owner_handle';
        $owner->save();
        $advertisement = $this->publishedAdvertisement($owner);

        $result = Livewire::actingAs($viewer)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->call('blockOwner');

        $result->assertDontSee('+16045550199');
        $result->assertDontSeeText('owner_handle');
    }
}
