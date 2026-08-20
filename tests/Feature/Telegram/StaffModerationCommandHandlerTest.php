<?php

namespace Tests\Feature\Telegram;

use App\Jobs\PublishAdvertisementToTelegramJob;
use App\Models\Advertisement;
use App\Models\Setting;
use App\Models\TravelerVerification;
use App\Models\User;
use App\Services\Telegram\Commands\StaffModerationCommandHandler;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Phase 2 Slice 11F-1 — `/pendingads` and `/pendingverifications` must (1)
 * require a linked Telegram account, (2) require the linked user to pass
 * the same `viewAnyStatus` Staff ability the website admin panel already
 * gates on (checked fresh on every call, never trusting a role that existed
 * at link time), (3) show every owner's pending items, not just the
 * caller's own, and (4) never expose contact_phone or any field beyond the
 * minimum needed to identify an item for moderation.
 *
 * Phase 2 Slice 11F-2 — `/staffapprovead`/`/staffrejectad` must (1) require
 * the same live-checked `approve`/`reject` Staff ability
 * AdvertisementService itself enforces (never a duplicated rule here), (2)
 * never write a status transition directly (always through
 * AdvertisementService::approve()/reject()), (3) let approve() alone keep
 * triggering the Slice 11E-2 Telegram publish flow while reject() never
 * does, and (4) treat a second call against an already-transitioned
 * advertisement, or a genuinely concurrent one, safely — no duplicate
 * transition, no duplicate publish.
 *
 * Phase 2 Slice 11F-3 — `/staffapproveverification`/
 * `/staffrejectverification` mirror Slice 11F-2 exactly but for
 * TravelerVerification: live-checked `approve`/`reject` Staff ability via
 * TravelerVerificationService (including the canModerate() asymmetry where
 * a plain `admin` role alone is not sufficient), never a direct status
 * write, and safe handling of already-approved/rejected/expired/cancelled
 * records, duplicate calls, and concurrent moderation. No Telegram publish
 * concept exists for TravelerVerification at all, so there is nothing to
 * verify is *not* triggered here (unlike the reject-never-publishes check
 * needed for Advertisement).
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

    // -----------------------------------------------------------------
    // /staffapprovead, /staffrejectad
    // -----------------------------------------------------------------

    private function pendingAdvertisement(?User $owner = null): Advertisement
    {
        return Advertisement::factory()->for($owner ?? User::factory()->create())->create([
            'status' => Advertisement::STATUS_PENDING_REVIEW,
        ]);
    }

    public function test_authorized_staff_approves_a_valid_advertisement(): void
    {
        Http::fake();
        $this->linkedAdvertisementStaff(777);
        $ad = $this->pendingAdvertisement();

        $this->handler()->approveAdvertisement(12345, 777, (string) $ad->id);

        $this->assertSame(Advertisement::STATUS_PUBLISHED, $ad->fresh()->status);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_approve_success', ['id' => $ad->id]));
    }

    public function test_authorized_staff_rejects_with_reason(): void
    {
        Http::fake();
        $this->linkedAdvertisementStaff(777);
        $ad = $this->pendingAdvertisement();

        $this->handler()->rejectAdvertisement(12345, 777, "{$ad->id} Missing route details");

        $ad->refresh();
        $this->assertSame(Advertisement::STATUS_REJECTED, $ad->status);
        $this->assertSame('Missing route details', $ad->rejection_reason);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_reject_success', ['id' => $ad->id]));
    }

    public function test_authorized_staff_rejects_without_reason(): void
    {
        Http::fake();
        $this->linkedAdvertisementStaff(777);
        $ad = $this->pendingAdvertisement();

        $this->handler()->rejectAdvertisement(12345, 777, (string) $ad->id);

        $ad->refresh();
        $this->assertSame(Advertisement::STATUS_REJECTED, $ad->status);
        $this->assertNull($ad->rejection_reason);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_reject_success', ['id' => $ad->id]));
    }

    public function test_normal_user_is_denied_for_approve(): void
    {
        Http::fake();
        $this->linkedNormalUser(555);
        $ad = $this->pendingAdvertisement();

        $this->handler()->approveAdvertisement(12345, 555, (string) $ad->id);

        $this->assertSame(Advertisement::STATUS_PENDING_REVIEW, $ad->fresh()->status);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_not_authorized'));
    }

    public function test_normal_user_is_denied_for_reject(): void
    {
        Http::fake();
        $this->linkedNormalUser(555);
        $ad = $this->pendingAdvertisement();

        $this->handler()->rejectAdvertisement(12345, 555, (string) $ad->id);

        $this->assertSame(Advertisement::STATUS_PENDING_REVIEW, $ad->fresh()->status);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_not_authorized'));
    }

    public function test_unlinked_account_is_denied_for_approve(): void
    {
        Http::fake();
        $ad = $this->pendingAdvertisement();

        $this->handler()->approveAdvertisement(12345, 999999, (string) $ad->id);

        $this->assertSame(Advertisement::STATUS_PENDING_REVIEW, $ad->fresh()->status);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.not_linked'));
    }

    public function test_unlinked_account_is_denied_for_reject(): void
    {
        Http::fake();
        $ad = $this->pendingAdvertisement();

        $this->handler()->rejectAdvertisement(12345, 999999, (string) $ad->id);

        $this->assertSame(Advertisement::STATUS_PENDING_REVIEW, $ad->fresh()->status);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.not_linked'));
    }

    public function test_staff_role_removed_after_linking_is_denied_for_approve(): void
    {
        Http::fake();
        $staff = $this->linkedAdvertisementStaff(777);
        $ad = $this->pendingAdvertisement();

        $staff->removeRole('admin');

        $this->handler()->approveAdvertisement(12345, 777, (string) $ad->id);

        $this->assertSame(Advertisement::STATUS_PENDING_REVIEW, $ad->fresh()->status);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_not_authorized'));
    }

    public function test_missing_id_shows_invalid_id_message(): void
    {
        Http::fake();

        $this->handler()->approveAdvertisement(12345, 777, '');

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_invalid_advertisement_id'));
    }

    public function test_non_numeric_id_shows_invalid_id_message(): void
    {
        Http::fake();

        $this->handler()->approveAdvertisement(12345, 777, 'abc');

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_invalid_advertisement_id'));
    }

    public function test_nonexistent_id_shows_not_found_message(): void
    {
        Http::fake();
        $this->linkedAdvertisementStaff(777);

        $this->handler()->approveAdvertisement(12345, 777, '999999');

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_ad_not_found'));
    }

    public function test_already_approved_advertisement_is_rejected_as_not_pending(): void
    {
        Http::fake();
        $this->linkedAdvertisementStaff(777);
        $ad = Advertisement::factory()->for(User::factory()->create())->published()->create();

        $this->handler()->approveAdvertisement(12345, 777, (string) $ad->id);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_ad_not_pending'));
    }

    public function test_already_rejected_advertisement_is_rejected_as_not_pending(): void
    {
        Http::fake();
        $this->linkedAdvertisementStaff(777);
        $ad = Advertisement::factory()->for(User::factory()->create())->rejected()->create();

        $this->handler()->rejectAdvertisement(12345, 777, (string) $ad->id);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_ad_not_pending'));
    }

    public function test_deleted_advertisement_shows_not_found_message(): void
    {
        Http::fake();
        $this->linkedAdvertisementStaff(777);
        $ad = $this->pendingAdvertisement();
        $ad->delete();

        $this->handler()->approveAdvertisement(12345, 777, (string) $ad->id);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_ad_not_found'));
    }

    public function test_archived_advertisement_is_rejected_as_not_pending(): void
    {
        Http::fake();
        $this->linkedAdvertisementStaff(777);
        $ad = Advertisement::factory()->for(User::factory()->create())->create(['status' => Advertisement::STATUS_ARCHIVED]);

        $this->handler()->approveAdvertisement(12345, 777, (string) $ad->id);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_ad_not_pending'));
    }

    public function test_suspended_advertisement_is_rejected_as_not_pending(): void
    {
        Http::fake();
        $this->linkedAdvertisementStaff(777);
        $ad = Advertisement::factory()->for(User::factory()->create())->create(['status' => Advertisement::STATUS_SUSPENDED]);

        $this->handler()->rejectAdvertisement(12345, 777, (string) $ad->id);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_ad_not_pending'));
    }

    public function test_expired_advertisement_is_rejected_as_not_pending(): void
    {
        Http::fake();
        $this->linkedAdvertisementStaff(777);
        $ad = Advertisement::factory()->for(User::factory()->create())->create(['status' => Advertisement::STATUS_EXPIRED]);

        $this->handler()->approveAdvertisement(12345, 777, (string) $ad->id);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_ad_not_pending'));
    }

    public function test_duplicate_approve_command_is_rejected_as_not_pending_on_the_second_call(): void
    {
        Http::fake();
        $this->linkedAdvertisementStaff(777);
        $ad = $this->pendingAdvertisement();

        $this->handler()->approveAdvertisement(12345, 777, (string) $ad->id);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_approve_success', ['id' => $ad->id]));

        $this->handler()->approveAdvertisement(12345, 777, (string) $ad->id);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_ad_not_pending'));

        $this->assertSame(Advertisement::STATUS_PUBLISHED, $ad->fresh()->status);
    }

    public function test_concurrent_moderation_of_the_same_advertisement_is_rejected_with_in_progress_message(): void
    {
        Http::fake();
        $this->linkedAdvertisementStaff(777);
        $ad = $this->pendingAdvertisement();

        $lock = Cache::lock("telegram_staff_ad_moderate:{$ad->id}", 15);
        $this->assertTrue($lock->get());

        $this->handler()->approveAdvertisement(12345, 777, (string) $ad->id);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_moderation_in_progress'));
        $this->assertSame(Advertisement::STATUS_PENDING_REVIEW, $ad->fresh()->status);

        $lock->release();
    }

    public function test_reject_reason_too_long_is_rejected_with_a_validation_message(): void
    {
        Http::fake();
        $this->linkedAdvertisementStaff(777);
        $ad = $this->pendingAdvertisement();

        $this->handler()->rejectAdvertisement(12345, 777, $ad->id.' '.str_repeat('a', 501));

        Http::assertSent(fn ($request) => str_contains($request['text'], __('telegram.staff_invalid_reject_reason', ['error' => ''])));
        $this->assertSame(Advertisement::STATUS_PENDING_REVIEW, $ad->fresh()->status);
    }

    /**
     * PERMANENT KOLEHCHI POLICY — website ads must never be published to
     * Telegram, under any circumstance, including approval issued via the
     * Telegram bot itself (`/staffapprovead`). Forces the legacy
     * `telegram_publish_enabled` setting to true to prove it has zero
     * effect (see App\Services\Telegram\AdvertisementPublisher's docblock).
     */
    public function test_traveler_approval_never_dispatches_a_publish_job_even_with_the_legacy_setting_forced_on(): void
    {
        Queue::fake();
        Http::fake();
        $this->linkedAdvertisementStaff(777);
        Setting::set('telegram_publish_enabled', true);
        $ad = Advertisement::factory()->for(User::factory()->create())->traveler()->create([
            'status' => Advertisement::STATUS_PENDING_REVIEW,
        ]);

        $this->handler()->approveAdvertisement(12345, 777, (string) $ad->id);

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
    }

    public function test_rejection_never_dispatches_publication(): void
    {
        Queue::fake();
        Http::fake();
        $this->linkedAdvertisementStaff(777);
        Setting::set('telegram_publish_enabled', true);
        $ad = Advertisement::factory()->for(User::factory()->create())->traveler()->create([
            'status' => Advertisement::STATUS_PENDING_REVIEW,
        ]);

        $this->handler()->rejectAdvertisement(12345, 777, (string) $ad->id.' Not eligible');

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
    }

    public function test_approve_success_message_does_not_expose_owner_email_or_internal_fields(): void
    {
        Http::fake();
        $this->linkedAdvertisementStaff(777);
        $owner = User::factory()->create(['email' => 'owner-secret@example.com']);
        $ad = $this->pendingAdvertisement($owner);

        $this->handler()->approveAdvertisement(12345, 777, (string) $ad->id);

        Http::assertSent(fn ($request) => ! str_contains($request['text'], 'owner-secret@example.com'));
    }

    // -----------------------------------------------------------------
    // /staffapproveverification, /staffrejectverification
    // -----------------------------------------------------------------

    private function pendingVerification(?User $owner = null): TravelerVerification
    {
        return TravelerVerification::factory()->for($owner ?? User::factory()->create())->create();
    }

    public function test_authorized_staff_approves_a_valid_verification(): void
    {
        Http::fake();
        $this->linkedVerificationStaff(777);
        $verification = $this->pendingVerification();

        $this->handler()->approveVerification(12345, 777, (string) $verification->id);

        $verification->refresh();
        $this->assertSame(TravelerVerification::STATUS_APPROVED, $verification->status);
        $this->assertNotNull($verification->reviewed_at);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_approve_verification_success', ['id' => $verification->id]));
    }

    public function test_authorized_staff_rejects_verification_with_reason(): void
    {
        Http::fake();
        $this->linkedVerificationStaff(777);
        $verification = $this->pendingVerification();

        $this->handler()->rejectVerification(12345, 777, "{$verification->id} Documents unclear");

        $verification->refresh();
        $this->assertSame(TravelerVerification::STATUS_REJECTED, $verification->status);
        $this->assertSame('Documents unclear', $verification->rejection_reason);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_reject_verification_success', ['id' => $verification->id]));
    }

    public function test_authorized_staff_rejects_verification_without_reason(): void
    {
        Http::fake();
        $this->linkedVerificationStaff(777);
        $verification = $this->pendingVerification();

        $this->handler()->rejectVerification(12345, 777, (string) $verification->id);

        $verification->refresh();
        $this->assertSame(TravelerVerification::STATUS_REJECTED, $verification->status);
        $this->assertNull($verification->rejection_reason);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_reject_verification_success', ['id' => $verification->id]));
    }

    public function test_normal_user_is_denied_for_verification_approve(): void
    {
        Http::fake();
        $this->linkedNormalUser(555);
        $verification = $this->pendingVerification();

        $this->handler()->approveVerification(12345, 555, (string) $verification->id);

        $this->assertSame(TravelerVerification::STATUS_PENDING, $verification->fresh()->status);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_not_authorized'));
    }

    public function test_normal_user_is_denied_for_verification_reject(): void
    {
        Http::fake();
        $this->linkedNormalUser(555);
        $verification = $this->pendingVerification();

        $this->handler()->rejectVerification(12345, 555, (string) $verification->id);

        $this->assertSame(TravelerVerification::STATUS_PENDING, $verification->fresh()->status);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_not_authorized'));
    }

    /**
     * TravelerVerificationPolicy::canModerate() does NOT grant plain `admin`
     * by role alone (unlike AdvertisementPolicy) — same asymmetry already
     * regression-tested for /pendingverifications in Slice 11F-1, must hold
     * for the mutation commands too.
     */
    public function test_admin_role_alone_is_not_sufficient_for_verification_approve(): void
    {
        Http::fake();
        $this->seed(RoleSeeder::class);
        $admin = $this->linkedUser(888);
        $admin->assignRole('admin');
        $verification = $this->pendingVerification();

        $this->handler()->approveVerification(12345, 888, (string) $verification->id);

        $this->assertSame(TravelerVerification::STATUS_PENDING, $verification->fresh()->status);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_not_authorized'));
    }

    public function test_unlinked_account_is_denied_for_verification_approve(): void
    {
        Http::fake();
        $verification = $this->pendingVerification();

        $this->handler()->approveVerification(12345, 999999, (string) $verification->id);

        $this->assertSame(TravelerVerification::STATUS_PENDING, $verification->fresh()->status);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.not_linked'));
    }

    public function test_unlinked_account_is_denied_for_verification_reject(): void
    {
        Http::fake();
        $verification = $this->pendingVerification();

        $this->handler()->rejectVerification(12345, 999999, (string) $verification->id);

        $this->assertSame(TravelerVerification::STATUS_PENDING, $verification->fresh()->status);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.not_linked'));
    }

    public function test_staff_role_removed_after_linking_is_denied_for_verification_approve(): void
    {
        Http::fake();
        $staff = $this->linkedVerificationStaff(777);
        $verification = $this->pendingVerification();

        $staff->removeRole('super_admin');

        $this->handler()->approveVerification(12345, 777, (string) $verification->id);

        $this->assertSame(TravelerVerification::STATUS_PENDING, $verification->fresh()->status);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_not_authorized'));
    }

    public function test_missing_verification_id_shows_invalid_id_message(): void
    {
        Http::fake();

        $this->handler()->approveVerification(12345, 777, '');

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_invalid_verification_id'));
    }

    public function test_non_numeric_verification_id_shows_invalid_id_message(): void
    {
        Http::fake();

        $this->handler()->approveVerification(12345, 777, 'abc');

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_invalid_verification_id'));
    }

    public function test_nonexistent_verification_id_shows_not_found_message(): void
    {
        Http::fake();
        $this->linkedVerificationStaff(777);

        $this->handler()->approveVerification(12345, 777, '999999');

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_verification_not_found'));
    }

    public function test_already_approved_verification_is_rejected_as_not_pending(): void
    {
        Http::fake();
        $this->linkedVerificationStaff(777);
        $verification = TravelerVerification::factory()->for(User::factory()->create())->approved()->create();

        $this->handler()->approveVerification(12345, 777, (string) $verification->id);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_verification_not_pending'));
    }

    public function test_already_rejected_verification_is_rejected_as_not_pending(): void
    {
        Http::fake();
        $this->linkedVerificationStaff(777);
        $verification = TravelerVerification::factory()->for(User::factory()->create())->rejected()->create();

        $this->handler()->rejectVerification(12345, 777, (string) $verification->id);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_verification_not_pending'));
    }

    public function test_expired_verification_is_rejected_as_not_pending(): void
    {
        Http::fake();
        $this->linkedVerificationStaff(777);
        $verification = TravelerVerification::factory()->for(User::factory()->create())->expired()->create();

        $this->handler()->approveVerification(12345, 777, (string) $verification->id);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_verification_not_pending'));
    }

    public function test_cancelled_verification_is_rejected_as_not_pending(): void
    {
        Http::fake();
        $this->linkedVerificationStaff(777);
        $verification = TravelerVerification::factory()->for(User::factory()->create())->cancelled()->create();

        $this->handler()->rejectVerification(12345, 777, (string) $verification->id);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_verification_not_pending'));
    }

    public function test_duplicate_approve_verification_command_is_rejected_as_not_pending_on_the_second_call(): void
    {
        Http::fake();
        $this->linkedVerificationStaff(777);
        $verification = $this->pendingVerification();

        $this->handler()->approveVerification(12345, 777, (string) $verification->id);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_approve_verification_success', ['id' => $verification->id]));

        $this->handler()->approveVerification(12345, 777, (string) $verification->id);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_verification_not_pending'));

        $this->assertSame(TravelerVerification::STATUS_APPROVED, $verification->fresh()->status);
    }

    public function test_concurrent_moderation_of_the_same_verification_is_rejected_with_in_progress_message(): void
    {
        Http::fake();
        $this->linkedVerificationStaff(777);
        $verification = $this->pendingVerification();

        $lock = Cache::lock("telegram_staff_verification_moderate:{$verification->id}", 15);
        $this->assertTrue($lock->get());

        $this->handler()->approveVerification(12345, 777, (string) $verification->id);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_moderation_in_progress'));
        $this->assertSame(TravelerVerification::STATUS_PENDING, $verification->fresh()->status);

        $lock->release();
    }

    public function test_verification_moderation_lock_does_not_collide_with_advertisement_moderation_lock(): void
    {
        Http::fake();
        $this->linkedAdvertisementStaff(777);
        $this->linkedVerificationStaff(778);
        $ad = $this->pendingAdvertisement();
        $verification = $this->pendingVerification();

        // Same numeric id on purpose, different domains — the lock key
        // prefix must keep them independent.
        $lock = Cache::lock("telegram_staff_ad_moderate:{$ad->id}", 15);
        $this->assertTrue($lock->get());

        $this->handler()->approveVerification(12345, 778, (string) $verification->id);

        $this->assertSame(TravelerVerification::STATUS_APPROVED, $verification->fresh()->status);

        $lock->release();
    }

    public function test_verification_reject_reason_too_long_is_rejected_with_a_validation_message(): void
    {
        Http::fake();
        $this->linkedVerificationStaff(777);
        $verification = $this->pendingVerification();

        $this->handler()->rejectVerification(12345, 777, $verification->id.' '.str_repeat('a', 501));

        Http::assertSent(fn ($request) => str_contains($request['text'], __('telegram.staff_invalid_reject_reason', ['error' => ''])));
        $this->assertSame(TravelerVerification::STATUS_PENDING, $verification->fresh()->status);
    }

    public function test_verification_approve_success_message_does_not_expose_contact_phone_or_owner_email(): void
    {
        Http::fake();
        $this->linkedVerificationStaff(777);
        $owner = User::factory()->create(['email' => 'owner-secret@example.com']);
        $verification = TravelerVerification::factory()->for($owner)->create(['contact_phone' => '+16045550199']);

        $this->handler()->approveVerification(12345, 777, (string) $verification->id);

        Http::assertSent(fn ($request) => ! str_contains($request['text'], '+16045550199')
            && ! str_contains($request['text'], 'owner-secret@example.com'));
    }
}
