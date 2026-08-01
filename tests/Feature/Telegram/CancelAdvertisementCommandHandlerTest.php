<?php

namespace Tests\Feature\Telegram;

use App\Jobs\NotifyAdvertisementOwnerJob;
use App\Models\AdminAuditLog;
use App\Models\Advertisement;
use App\Models\User;
use App\Services\Telegram\AdvertisementCancellationStore;
use App\Services\Telegram\Commands\CancelAdvertisementCommandHandler;
use App\Services\Telegram\TelegramCommandRouter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Phase 16D — coverage for the owner-only Advertisement cancellation flow
 * (`/myads` → `/canceladvertisement <id>` → `/confirmcancel`/`/abortcancel`),
 * mirroring tests/Feature/Telegram/PostAdvertisementCommandHandlerTest.php
 * and ConfirmAdvertisementCommandHandlerTest.php's exact structure and
 * conventions. No business rule is re-asserted beyond confirming this class
 * correctly delegates to, and correctly reacts to,
 * App\Services\AdvertisementService::cancelByOwner() — the exhaustive
 * rule-level coverage for that method lives in
 * tests/Feature/Advertisement/AdvertisementServiceTest.php.
 */
class CancelAdvertisementCommandHandlerTest extends TestCase
{
    use RefreshDatabase;

    private function handler(): CancelAdvertisementCommandHandler
    {
        return app(CancelAdvertisementCommandHandler::class);
    }

    private function store(): AdvertisementCancellationStore
    {
        return app(AdvertisementCancellationStore::class);
    }

    private function router(): TelegramCommandRouter
    {
        return app(TelegramCommandRouter::class);
    }

    private function linkedUser(int $telegramUserId = 555): User
    {
        $user = User::factory()->create();
        $user->telegram_user_id = $telegramUserId;
        $user->save();

        return $user;
    }

    private function ownedAdvertisement(User $owner, array $overrides = []): Advertisement
    {
        return Advertisement::factory()->create($overrides + ['user_id' => $owner->id]);
    }

    private function textUpdate(int $chatId, int $telegramUserId, string $text): array
    {
        return [
            'message' => [
                'message_id' => 1,
                'chat' => ['id' => $chatId],
                'from' => ['id' => $telegramUserId, 'username' => 'tester'],
                'text' => $text,
            ],
        ];
    }

    // -----------------------------------------------------------------
    // 1. Linked owner can list their cancellable Advertisements
    // -----------------------------------------------------------------

    public function test_linked_owner_can_list_their_cancellable_advertisements(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $pending = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PENDING_REVIEW, 'title' => 'Pending ad']);
        $published = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED, 'title' => 'Published ad']);
        $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_ARCHIVED, 'title' => 'Already archived']);

        $this->handler()->list(12345, 555);

        Http::assertSent(function ($request) use ($pending, $published) {
            return str_contains($request['text'], 'Pending ad')
                && str_contains($request['text'], (string) $pending->id)
                && str_contains($request['text'], 'Published ad')
                && str_contains($request['text'], (string) $published->id)
                && ! str_contains($request['text'], 'Already archived');
        });
    }

    public function test_list_is_empty_when_the_owner_has_no_cancellable_advertisements(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_ARCHIVED]);

        $this->handler()->list(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.myads_empty'));
    }

    public function test_an_unlinked_user_cannot_list_advertisements(): void
    {
        Http::fake();

        $this->handler()->list(12345, 999);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.not_linked'));
    }

    // -----------------------------------------------------------------
    // 2. Linked owner receives a confirmation prompt
    // -----------------------------------------------------------------

    public function test_request_shows_a_confirmation_prompt_for_the_owners_own_advertisement(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED, 'title' => 'My listing']);

        $this->handler()->request(12345, 555, (string) $advertisement->id);

        Http::assertSent(fn ($request) => str_contains($request['text'], 'My listing')
            && str_contains($request['text'], '/confirmcancel')
            && str_contains($request['text'], '/abortcancel'));
        $this->assertSame($advertisement->id, $this->store()->get(555));
    }

    // -----------------------------------------------------------------
    // 10. Cancellation is not performed before explicit confirmation
    // -----------------------------------------------------------------

    public function test_the_advertisement_is_not_changed_until_confirmcancel_is_sent(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED]);

        $this->handler()->request(12345, 555, (string) $advertisement->id);

        $this->assertSame(Advertisement::STATUS_PUBLISHED, $advertisement->fresh()->status);
    }

    // -----------------------------------------------------------------
    // 3. Confirmed cancellation updates the same central Advertisement record
    // -----------------------------------------------------------------

    public function test_confirm_cancels_the_same_central_advertisement_record(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED, 'title' => 'My listing']);
        $this->handler()->request(12345, 555, (string) $advertisement->id);

        $this->handler()->confirm(12345, 555);

        $this->assertDatabaseHas('advertisements', [
            'id' => $advertisement->id,
            'status' => Advertisement::STATUS_ARCHIVED,
        ]);
        $this->assertNull($this->store()->get(555));
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.cancel_success', ['title' => 'My listing']));
    }

    public function test_confirm_writes_exactly_one_audit_log_entry(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED]);
        $this->handler()->request(12345, 555, (string) $advertisement->id);

        $this->handler()->confirm(12345, 555);

        $this->assertSame(
            1,
            AdminAuditLog::where('action', 'advertisement.cancelled_by_owner')->where('subject_id', $advertisement->id)->count()
        );
    }

    // -----------------------------------------------------------------
    // 4. Cancelled Advertisement disappears from active results
    // -----------------------------------------------------------------

    public function test_a_cancelled_advertisement_is_no_longer_publicly_visible(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED]);
        $this->handler()->request(12345, 555, (string) $advertisement->id);

        $this->handler()->confirm(12345, 555);

        $this->assertFalse($advertisement->fresh()->isPubliclyVisible());
    }

    // -----------------------------------------------------------------
    // 5. User cannot cancel another user's Advertisement
    // -----------------------------------------------------------------

    public function test_a_user_cannot_request_cancellation_of_another_users_advertisement(): void
    {
        Http::fake();
        $owner = User::factory()->create();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED]);
        $this->linkedUser(555);

        $this->handler()->request(12345, 555, (string) $advertisement->id);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.cancel_not_found'));
        $this->assertNull($this->store()->get(555));
        $this->assertSame(Advertisement::STATUS_PUBLISHED, $advertisement->fresh()->status);
    }

    public function test_confirm_cannot_be_used_to_cancel_another_users_advertisement_via_a_stale_pending_entry(): void
    {
        Http::fake();
        $owner = User::factory()->create();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED]);
        $this->linkedUser(555);
        // Simulates a pending entry that no longer resolves to a row this
        // caller owns (e.g. ownership changed) — confirm() must re-validate,
        // not trust the cached id blindly.
        $this->store()->put(555, $advertisement->id);

        $this->handler()->confirm(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.cancel_not_cancelable'));
        $this->assertSame(Advertisement::STATUS_PUBLISHED, $advertisement->fresh()->status);
    }

    // -----------------------------------------------------------------
    // 6. Unlinked user cannot cancel
    // -----------------------------------------------------------------

    public function test_an_unlinked_user_cannot_request_cancellation(): void
    {
        Http::fake();
        $owner = User::factory()->create();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED]);

        $this->handler()->request(12345, 999, (string) $advertisement->id);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.not_linked'));
        $this->assertSame(Advertisement::STATUS_PUBLISHED, $advertisement->fresh()->status);
    }

    public function test_an_unlinked_user_cannot_confirm(): void
    {
        Http::fake();

        $this->handler()->confirm(12345, 999);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.cancel_nothing_pending'));
    }

    // -----------------------------------------------------------------
    // 7. Already cancelled/non-cancellable Advertisement — safe message, no transition
    // -----------------------------------------------------------------

    public function test_an_already_archived_advertisement_cannot_be_requested_for_cancellation(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_ARCHIVED]);

        $this->handler()->request(12345, 555, (string) $advertisement->id);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.cancel_not_found'));
    }

    public function test_a_suspended_advertisement_cannot_be_requested_for_cancellation(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_SUSPENDED]);

        $this->handler()->request(12345, 555, (string) $advertisement->id);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.cancel_not_found'));
    }

    public function test_an_advertisement_that_becomes_non_cancellable_between_request_and_confirm_produces_a_safe_message(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED]);
        $this->handler()->request(12345, 555, (string) $advertisement->id);
        $advertisement->forceFill(['status' => Advertisement::STATUS_SUSPENDED])->save();

        $this->handler()->confirm(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.cancel_not_cancelable'));
        $this->assertSame(Advertisement::STATUS_SUSPENDED, $advertisement->fresh()->status);
        $this->assertSame(0, AdminAuditLog::where('action', 'advertisement.cancelled_by_owner')->count());
    }

    // -----------------------------------------------------------------
    // 8. Repeated confirmation does not duplicate the transition or audit entry
    // -----------------------------------------------------------------

    public function test_a_repeated_confirm_after_success_does_not_duplicate_the_transition(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED]);
        $this->handler()->request(12345, 555, (string) $advertisement->id);
        $this->handler()->confirm(12345, 555);

        $this->handler()->confirm(12345, 555);

        $this->assertSame(1, AdminAuditLog::where('action', 'advertisement.cancelled_by_owner')->count());
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.cancel_nothing_pending'));
    }

    public function test_a_repeated_telegram_update_for_the_same_confirm_command_does_not_duplicate_the_transition(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED]);
        $this->handler()->request(12345, 555, (string) $advertisement->id);

        // Two separate updates both invoking /confirmcancel, exactly as the
        // router would dispatch two distinct (already deduped-by-update_id
        // upstream) webhook deliveries.
        $this->router()->handle($this->textUpdate(12345, 555, '/confirmcancel'));
        $this->router()->handle($this->textUpdate(12345, 555, '/confirmcancel'));

        $this->assertSame(1, AdminAuditLog::where('action', 'advertisement.cancelled_by_owner')->count());
        $this->assertSame(Advertisement::STATUS_ARCHIVED, $advertisement->fresh()->status);
    }

    // -----------------------------------------------------------------
    // 9. Invalid or stale input is rejected safely
    // -----------------------------------------------------------------

    public function test_a_non_numeric_id_is_rejected_safely(): void
    {
        Http::fake();
        $this->linkedUser();

        $this->handler()->request(12345, 555, 'not-a-number');

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.cancel_invalid_id'));
        $this->assertNull($this->store()->get(555));
    }

    public function test_a_stale_expired_pending_confirmation_is_rejected_safely(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED]);
        $this->handler()->request(12345, 555, (string) $advertisement->id);
        // Simulates the store's own TTL having lapsed.
        $this->store()->forget(555);

        $this->handler()->confirm(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.cancel_nothing_pending'));
        $this->assertSame(Advertisement::STATUS_PUBLISHED, $advertisement->fresh()->status);
    }

    public function test_abort_discards_a_pending_confirmation(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED]);
        $this->handler()->request(12345, 555, (string) $advertisement->id);

        $this->handler()->abort(12345, 555);

        $this->assertNull($this->store()->get(555));
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.cancel_aborted'));

        $this->handler()->confirm(12345, 555);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.cancel_nothing_pending'));
        $this->assertSame(Advertisement::STATUS_PUBLISHED, $advertisement->fresh()->status);
    }

    public function test_abort_with_nothing_pending_produces_a_safe_message(): void
    {
        Http::fake();
        $this->linkedUser();

        $this->handler()->abort(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.cancel_nothing_pending'));
    }

    // -----------------------------------------------------------------
    // 11. No hard deletion occurs
    // -----------------------------------------------------------------

    public function test_no_hard_deletion_occurs(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED]);
        $this->handler()->request(12345, 555, (string) $advertisement->id);

        $this->handler()->confirm(12345, 555);

        $this->assertDatabaseHas('advertisements', ['id' => $advertisement->id]);
        $this->assertNotNull(Advertisement::find($advertisement->id));
    }

    // -----------------------------------------------------------------
    // 12. Telegram send failure after cancellation does not roll back
    // -----------------------------------------------------------------

    public function test_a_telegram_send_failure_after_cancellation_does_not_roll_back_the_change(): void
    {
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED]);
        Http::fake();
        $this->handler()->request(12345, 555, (string) $advertisement->id);

        Http::fake(function () {
            throw new ConnectionException('Telegram is unreachable');
        });
        Log::shouldReceive('warning')
            ->once()
            ->withArgs(fn ($message) => str_contains($message, 'could not be sent'));

        $this->handler()->confirm(12345, 555);

        $this->assertSame(Advertisement::STATUS_ARCHIVED, $advertisement->fresh()->status);
        $this->assertSame(1, AdminAuditLog::where('action', 'advertisement.cancelled_by_owner')->count());
    }

    // -----------------------------------------------------------------
    // 13. Phase 16B/16C notification wiring is unaffected
    // -----------------------------------------------------------------

    public function test_cancellation_does_not_dispatch_the_phase_16b_moderation_notification_job(): void
    {
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED]);
        Http::fake();
        $this->handler()->request(12345, 555, (string) $advertisement->id);

        Queue::fake();

        $this->handler()->confirm(12345, 555);

        Queue::assertNotPushed(NotifyAdvertisementOwnerJob::class);
    }
}
