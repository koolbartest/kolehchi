<?php

namespace Tests\Feature\Telegram;

use App\Models\Advertisement;
use App\Models\TravelerVerification;
use App\Models\User;
use App\Services\Telegram\Commands\StaffModerationCommandHandler;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Phase 2 Slice 11F-1 — `/pendingads` and `/pendingverifications` must (1)
 * require a linked Telegram account, (2) require the linked user to pass
 * the same `viewAnyStatus` Staff ability the website admin panel already
 * gates on (checked fresh on every call, never trusting a role that existed
 * at link time), (3) show every owner's pending items, not just the
 * caller's own, and (4) never expose contact_phone or any field beyond the
 * minimum needed to identify an item for moderation.
 */
class StaffModerationCommandHandlerTest extends TestCase
{
    use RefreshDatabase;

    private function handler(): StaffModerationCommandHandler
    {
        return app(StaffModerationCommandHandler::class);
    }

    private function linkedUser(int $telegramUserId): User
    {
        $user = User::factory()->create();
        $user->telegram_user_id = $telegramUserId;
        $user->save();

        return $user;
    }

    private function linkedAdvertisementStaff(int $telegramUserId): User
    {
        $this->seed(RoleSeeder::class);
        $staff = $this->linkedUser($telegramUserId);
        $staff->assignRole('admin');

        return $staff;
    }

    private function linkedVerificationStaff(int $telegramUserId): User
    {
        $this->seed(RoleSeeder::class);
        $staff = $this->linkedUser($telegramUserId);
        $staff->assignRole('super_admin');

        return $staff;
    }

    private function linkedNormalUser(int $telegramUserId): User
    {
        $this->seed(RoleSeeder::class);
        $user = $this->linkedUser($telegramUserId);
        $user->assignRole('user');

        return $user;
    }

    // -----------------------------------------------------------------
    // /pendingads
    // -----------------------------------------------------------------

    public function test_unlinked_telegram_account_is_denied_for_pending_advertisements(): void
    {
        Http::fake();

        $this->handler()->pendingAdvertisements(12345, 999999);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.not_linked'));
    }

    public function test_normal_user_is_denied_for_pending_advertisements(): void
    {
        Http::fake();
        $this->linkedNormalUser(555);

        $this->handler()->pendingAdvertisements(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_not_authorized'));
    }

    public function test_authorized_staff_sees_pending_advertisements(): void
    {
        Http::fake();
        $this->linkedAdvertisementStaff(777);

        $owner = User::factory()->create();
        $pending = Advertisement::factory()->for($owner)->create([
            'status' => Advertisement::STATUS_PENDING_REVIEW,
            'title' => 'Vancouver to Tehran cargo',
        ]);
        Advertisement::factory()->for($owner)->published()->create();

        $this->handler()->pendingAdvertisements(12345, 777);

        Http::assertSent(function ($request) use ($pending) {
            return str_contains($request['text'], '#'.$pending->id)
                && str_contains($request['text'], 'Vancouver to Tehran cargo')
                && substr_count($request['text'], '#') === 1;
        });
    }

    public function test_empty_pending_advertisement_queue_shows_empty_message(): void
    {
        Http::fake();
        $this->linkedAdvertisementStaff(777);

        $this->handler()->pendingAdvertisements(12345, 777);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_pendingads_empty'));
    }

    /**
     * Security-critical: authorization must be re-checked live on every
     * call, never trusting the role that existed when the Telegram account
     * was linked.
     */
    public function test_staff_role_removed_after_linking_is_denied_on_the_next_call(): void
    {
        Http::fake();
        $staff = $this->linkedAdvertisementStaff(777);

        $this->handler()->pendingAdvertisements(12345, 777);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_pendingads_empty'));

        $staff->removeRole('admin');

        $this->handler()->pendingAdvertisements(12345, 777);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_not_authorized'));
    }

    public function test_pending_advertisement_queue_is_capped_at_the_result_limit(): void
    {
        Http::fake();
        $this->linkedAdvertisementStaff(777);

        $owner = User::factory()->create();
        Advertisement::factory()->for($owner)->count(15)->create(['status' => Advertisement::STATUS_PENDING_REVIEW]);

        $this->handler()->pendingAdvertisements(12345, 777);

        Http::assertSent(fn ($request) => substr_count($request['text'], '#') === 10);
    }

    public function test_pending_advertisement_meta_fields_are_never_shown(): void
    {
        Http::fake();
        $this->linkedAdvertisementStaff(777);

        $owner = User::factory()->create();
        Advertisement::factory()->for($owner)->traveler()->create([
            'status' => Advertisement::STATUS_PENDING_REVIEW,
            'meta_json' => ['available_weight_kg' => 12.5, 'price_per_kg' => 9.99],
        ]);

        $this->handler()->pendingAdvertisements(12345, 777);

        Http::assertSent(fn ($request) => ! str_contains($request['text'], 'available_weight_kg')
            && ! str_contains($request['text'], '12.5'));
    }

    // -----------------------------------------------------------------
    // /pendingverifications
    // -----------------------------------------------------------------

    public function test_unlinked_telegram_account_is_denied_for_pending_verifications(): void
    {
        Http::fake();

        $this->handler()->pendingTravelerVerifications(12345, 999999);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.not_linked'));
    }

    public function test_normal_user_is_denied_for_pending_verifications(): void
    {
        Http::fake();
        $this->linkedNormalUser(555);

        $this->handler()->pendingTravelerVerifications(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_not_authorized'));
    }

    /**
     * TravelerVerificationPolicy::canModerate() does NOT grant plain `admin`
     * by role alone (unlike AdvertisementPolicy) — confirms this command
     * relies on the real policy, not a duplicated/looser rule.
     */
    public function test_admin_role_alone_is_not_sufficient_for_pending_verifications(): void
    {
        Http::fake();
        $this->seed(RoleSeeder::class);
        $admin = $this->linkedUser(888);
        $admin->assignRole('admin');

        $this->handler()->pendingTravelerVerifications(12345, 888);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_not_authorized'));
    }

    public function test_moderator_with_explicit_permission_sees_pending_verifications(): void
    {
        Http::fake();
        $this->seed(RoleSeeder::class);
        $moderator = $this->linkedUser(999);
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('approve-traveler-verifications');

        $owner = User::factory()->create();
        $pending = TravelerVerification::factory()->for($owner)->create();

        $this->handler()->pendingTravelerVerifications(12345, 999);

        Http::assertSent(fn ($request) => str_contains($request['text'], '#'.$pending->id));
    }

    public function test_authorized_staff_sees_pending_verifications(): void
    {
        Http::fake();
        $this->linkedVerificationStaff(777);

        $owner = User::factory()->create();
        $pending = TravelerVerification::factory()->for($owner)->create();
        TravelerVerification::factory()->for($owner)->approved()->create();

        $this->handler()->pendingTravelerVerifications(12345, 777);

        Http::assertSent(function ($request) use ($pending) {
            return str_contains($request['text'], '#'.$pending->id)
                && substr_count($request['text'], '#') === 1;
        });
    }

    public function test_empty_pending_verification_queue_shows_empty_message(): void
    {
        Http::fake();
        $this->linkedVerificationStaff(777);

        $this->handler()->pendingTravelerVerifications(12345, 777);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_pendingverifications_empty'));
    }

    public function test_pending_verification_queue_is_capped_at_the_result_limit(): void
    {
        Http::fake();
        $this->linkedVerificationStaff(777);

        $owner = User::factory()->create();
        TravelerVerification::factory()->for($owner)->count(15)->create();

        $this->handler()->pendingTravelerVerifications(12345, 777);

        Http::assertSent(fn ($request) => substr_count($request['text'], '#') === 10);
    }

    public function test_contact_phone_is_never_shown_in_pending_verifications(): void
    {
        Http::fake();
        $this->linkedVerificationStaff(777);

        $owner = User::factory()->create();
        TravelerVerification::factory()->for($owner)->create(['contact_phone' => '+16045550199']);

        $this->handler()->pendingTravelerVerifications(12345, 777);

        Http::assertSent(fn ($request) => ! str_contains($request['text'], '+16045550199'));
    }

    public function test_notes_are_never_shown_in_pending_verifications(): void
    {
        Http::fake();
        $this->linkedVerificationStaff(777);

        $owner = User::factory()->create();
        TravelerVerification::factory()->for($owner)->create(['notes' => 'Carrying a sealed envelope, very unique note text']);

        $this->handler()->pendingTravelerVerifications(12345, 777);

        Http::assertSent(fn ($request) => ! str_contains($request['text'], 'sealed envelope'));
    }
}
