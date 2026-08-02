<?php

namespace Tests\Feature\Telegram;

use App\Models\AdminAuditLog;
use App\Models\Advertisement;
use App\Models\User;
use App\Services\Telegram\AdvertisementEditStore;
use App\Services\Telegram\Commands\EditAdvertisementCommandHandler;
use App\Services\Telegram\TelegramCommandRouter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Phase 16E — coverage for the owner-only Advertisement editing flow
 * (`/editads` → `/editad <id>` → per-field prompts → `/confirmedit`/
 * `/abortedit`), mirroring
 * tests/Feature/Telegram/CancelAdvertisementCommandHandlerTest.php's exact
 * structure and conventions (Phase 16D). No business rule is re-asserted
 * beyond confirming this class correctly delegates to, and correctly reacts
 * to, App\Services\AdvertisementService::update() — the exhaustive
 * rule-level coverage for that method (including the automatic published
 * traveler → pending_review reversion) already lives in
 * tests/Feature/Advertisement/AdvertisementServiceTest.php; this file only
 * confirms Telegram wiring preserves that same behavior.
 */
class EditAdvertisementCommandHandlerTest extends TestCase
{
    use RefreshDatabase;

    private const REAL_STEPS = [
        'type', 'title', 'origin_country', 'origin_city',
        'destination_country', 'destination_city', 'travel_date',
        'description', 'price', 'currency',
    ];

    private function handler(): EditAdvertisementCommandHandler
    {
        return app(EditAdvertisementCommandHandler::class);
    }

    private function sessions(): AdvertisementEditStore
    {
        return app(AdvertisementEditStore::class);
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

    /**
     * Walks the caller's active session from 'type' through 'currency',
     * answering each step with $overrides[$step] if provided, otherwise '-'
     * (keep unchanged) — lands the session on the 'confirm' step.
     */
    private function walkToConfirm(int $chatId, int $telegramUserId, array $overrides = []): void
    {
        foreach (self::REAL_STEPS as $step) {
            $this->handler()->handleStepInput($chatId, $telegramUserId, $overrides[$step] ?? '-');
        }
    }

    /**
     * The static portion of telegram.edit_invalid_value up to the dynamic
     * :error placeholder — locale-independent (APP_LOCALE is 'fa' in this
     * environment, so a hardcoded English string would never match).
     */
    private function invalidValuePrefix(): string
    {
        $marker = '__MARKER__';

        return explode($marker, __('telegram.edit_invalid_value', ['error' => $marker]))[0];
    }

    // -----------------------------------------------------------------
    // 1. Linked owner can list their editable Advertisements
    // -----------------------------------------------------------------

    public function test_linked_owner_can_list_their_editable_advertisements(): void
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

    public function test_list_is_empty_when_the_owner_has_no_editable_advertisements(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_ARCHIVED]);

        $this->handler()->list(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.edit_empty'));
    }

    public function test_an_unlinked_user_cannot_list_editable_advertisements(): void
    {
        Http::fake();

        $this->handler()->list(12345, 999);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.not_linked'));
    }

    // -----------------------------------------------------------------
    // 2. Owner can start an edit session for their own Advertisement
    // -----------------------------------------------------------------

    public function test_owner_can_start_an_edit_session_for_their_own_advertisement(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED, 'title' => 'My listing']);

        $this->handler()->start(12345, 555, (string) $advertisement->id);

        $session = $this->sessions()->get(555);
        $this->assertSame($advertisement->id, $session['advertisement_id']);
        $this->assertSame('type', $session['step']);
        Http::assertSent(fn ($request) => str_contains($request['text'], 'My listing'));
    }

    public function test_starting_an_edit_session_while_one_is_already_active_does_not_overwrite_it(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $first = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED]);
        $second = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED]);
        $this->handler()->start(12345, 555, (string) $first->id);

        $this->handler()->start(12345, 555, (string) $second->id);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.edit_session_already_active'));
        $this->assertSame($first->id, $this->sessions()->get(555)['advertisement_id']);
    }

    // -----------------------------------------------------------------
    // 3. Another user cannot edit the Advertisement
    // -----------------------------------------------------------------

    public function test_another_user_cannot_start_an_edit_session_for_someone_elses_advertisement(): void
    {
        Http::fake();
        $owner = User::factory()->create();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED]);
        $this->linkedUser(555);

        $this->handler()->start(12345, 555, (string) $advertisement->id);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.edit_not_found'));
        $this->assertNull($this->sessions()->get(555));
    }

    public function test_confirm_cannot_be_used_to_edit_another_users_advertisement_via_a_tampered_session(): void
    {
        Http::fake();
        $owner = User::factory()->create();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED, 'title' => 'Original title']);
        $this->linkedUser(555);
        // Simulates a session that no longer resolves to a row this caller
        // owns (e.g. ownership changed, or the session was tampered with) —
        // confirm() must re-validate, not trust the cached id blindly.
        $this->sessions()->put(555, [
            'advertisement_id' => $advertisement->id,
            'step' => 'confirm',
            'original' => ['title' => 'Original title'],
            'data' => ['title' => 'Hijacked title'],
        ]);

        $this->handler()->confirm(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.edit_not_editable'));
        $this->assertSame('Original title', $advertisement->fresh()->title);
    }

    public function test_an_unlinked_user_cannot_start_an_edit_session(): void
    {
        Http::fake();
        $owner = User::factory()->create();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED]);

        $this->handler()->start(12345, 999, (string) $advertisement->id);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.not_linked'));
    }

    // -----------------------------------------------------------------
    // 4. No update occurs before explicit confirmation
    // -----------------------------------------------------------------

    public function test_the_advertisement_is_not_changed_until_confirmedit_is_sent(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED, 'title' => 'Original title']);
        $this->handler()->start(12345, 555, (string) $advertisement->id);

        $this->walkToConfirm(12345, 555, ['title' => 'New title']);

        $this->assertSame('Original title', $advertisement->fresh()->title);
        Http::assertSent(fn ($request) => str_contains($request['text'], 'Original title') && str_contains($request['text'], 'New title'));
    }

    // -----------------------------------------------------------------
    // 5 & 6. Valid confirmed changes update the same central record, and
    // Website-visible values reflect the Telegram edit
    // -----------------------------------------------------------------

    public function test_confirm_updates_the_same_central_advertisement_record(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, [
            'status' => Advertisement::STATUS_PUBLISHED,
            'type' => Advertisement::TYPE_CARGO,
            'title' => 'Original title',
            'origin_city' => 'Vancouver',
        ]);
        $this->handler()->start(12345, 555, (string) $advertisement->id);
        $this->walkToConfirm(12345, 555, ['title' => 'Updated title', 'origin_city' => 'Calgary']);

        $this->handler()->confirm(12345, 555);

        $this->assertDatabaseHas('advertisements', [
            'id' => $advertisement->id,
            'title' => 'Updated title',
            'origin_city' => 'Calgary',
        ]);
        $this->assertNull($this->sessions()->get(555));
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.edit_success', ['title' => 'Updated title']));
    }

    public function test_confirm_writes_exactly_one_audit_log_entry(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED, 'type' => Advertisement::TYPE_CARGO]);
        $this->handler()->start(12345, 555, (string) $advertisement->id);
        $this->walkToConfirm(12345, 555, ['title' => 'Updated title']);

        $this->handler()->confirm(12345, 555);

        $this->assertSame(
            1,
            AdminAuditLog::where('action', 'advertisement.updated')->where('subject_id', $advertisement->id)->count()
        );
    }

    public function test_website_query_reflects_the_telegram_edit(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED, 'type' => Advertisement::TYPE_CARGO]);
        $this->handler()->start(12345, 555, (string) $advertisement->id);
        $this->walkToConfirm(12345, 555, ['title' => 'Updated title', 'price' => '99.50']);

        $this->handler()->confirm(12345, 555);

        $fresh = Advertisement::query()->find($advertisement->id);
        $this->assertSame('Updated title', $fresh->title);
        $this->assertSame('99.50', (string) $fresh->price);
    }

    public function test_confirm_with_no_changes_saves_nothing_and_does_not_audit(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED, 'type' => Advertisement::TYPE_CARGO]);
        $updatedAt = $advertisement->updated_at;
        $this->handler()->start(12345, 555, (string) $advertisement->id);
        $this->walkToConfirm(12345, 555);

        $this->handler()->confirm(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.edit_no_changes'));
        $this->assertSame(0, AdminAuditLog::where('action', 'advertisement.updated')->where('subject_id', $advertisement->id)->count());
        $this->assertTrue($updatedAt->equalTo($advertisement->fresh()->updated_at));
    }

    // -----------------------------------------------------------------
    // 7. Existing validation rules reject invalid values
    // -----------------------------------------------------------------

    public function test_an_invalid_type_value_is_rejected_and_does_not_advance_the_step(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED]);
        $this->handler()->start(12345, 555, (string) $advertisement->id);

        $this->handler()->handleStepInput(12345, 555, 'spaceship');

        Http::assertSent(fn ($request) => str_starts_with($request['text'], $this->invalidValuePrefix()));
        $this->assertSame('type', $this->sessions()->get(555)['step']);
    }

    public function test_an_invalid_price_value_is_rejected_and_does_not_advance_the_step(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED]);
        $this->handler()->start(12345, 555, (string) $advertisement->id);
        foreach (['type', 'title', 'origin_country', 'origin_city', 'destination_country', 'destination_city', 'travel_date', 'description'] as $step) {
            $this->handler()->handleStepInput(12345, 555, '-');
        }

        $this->handler()->handleStepInput(12345, 555, 'not-a-number');

        Http::assertSent(fn ($request) => str_starts_with($request['text'], $this->invalidValuePrefix()));
        $this->assertSame('price', $this->sessions()->get(555)['step']);
    }

    // -----------------------------------------------------------------
    // 8. Non-editable Advertisement statuses are rejected safely
    // -----------------------------------------------------------------

    public function test_an_archived_advertisement_cannot_be_selected_for_editing(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_ARCHIVED]);

        $this->handler()->start(12345, 555, (string) $advertisement->id);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.edit_not_found'));
        $this->assertNull($this->sessions()->get(555));
    }

    public function test_a_rejected_advertisement_cannot_be_selected_for_editing(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_REJECTED]);

        $this->handler()->start(12345, 555, (string) $advertisement->id);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.edit_not_found'));
    }

    public function test_an_expired_advertisement_cannot_be_selected_for_editing(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_EXPIRED]);

        $this->handler()->start(12345, 555, (string) $advertisement->id);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.edit_not_found'));
    }

    public function test_a_suspended_advertisement_cannot_be_selected_for_editing(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_SUSPENDED]);

        $this->handler()->start(12345, 555, (string) $advertisement->id);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.edit_not_found'));
    }

    public function test_an_advertisement_that_becomes_non_editable_between_start_and_confirm_produces_a_safe_message(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED, 'type' => Advertisement::TYPE_CARGO]);
        $this->handler()->start(12345, 555, (string) $advertisement->id);
        $this->walkToConfirm(12345, 555, ['title' => 'Attempted update']);
        $advertisement->forceFill(['status' => Advertisement::STATUS_SUSPENDED])->save();

        $this->handler()->confirm(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.edit_not_editable'));
        $this->assertSame(Advertisement::STATUS_SUSPENDED, $advertisement->fresh()->status);
        $this->assertNotSame('Attempted update', $advertisement->fresh()->title);
        $this->assertSame(0, AdminAuditLog::where('action', 'advertisement.updated')->where('subject_id', $advertisement->id)->count());
    }

    // -----------------------------------------------------------------
    // 9. Stale or tampered edit sessions are rejected
    // -----------------------------------------------------------------

    public function test_a_stale_expired_edit_session_is_rejected_safely(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED]);
        $this->handler()->start(12345, 555, (string) $advertisement->id);
        // Simulates the store's own TTL having lapsed.
        $this->sessions()->forget(555);

        $this->handler()->confirm(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.edit_nothing_pending'));
    }

    public function test_confirm_with_no_session_at_all_is_rejected_safely(): void
    {
        Http::fake();
        $this->linkedUser();

        $this->handler()->confirm(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.edit_nothing_pending'));
    }

    public function test_abort_discards_an_in_progress_session(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED, 'title' => 'Untouched title']);
        $this->handler()->start(12345, 555, (string) $advertisement->id);

        $this->handler()->abort(12345, 555);

        $this->assertNull($this->sessions()->get(555));
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.edit_aborted'));
        $this->assertSame('Untouched title', $advertisement->fresh()->title);
    }

    public function test_abort_with_nothing_active_produces_a_safe_message(): void
    {
        Http::fake();
        $this->linkedUser();

        $this->handler()->abort(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.edit_no_active_session'));
    }

    // -----------------------------------------------------------------
    // 10. Repeated confirmation does not duplicate the update or audit entry
    // -----------------------------------------------------------------

    public function test_a_repeated_confirm_after_success_does_not_duplicate_the_update(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED, 'type' => Advertisement::TYPE_CARGO]);
        $this->handler()->start(12345, 555, (string) $advertisement->id);
        $this->walkToConfirm(12345, 555, ['title' => 'Updated title']);
        $this->handler()->confirm(12345, 555);

        $this->handler()->confirm(12345, 555);

        $this->assertSame(1, AdminAuditLog::where('action', 'advertisement.updated')->where('subject_id', $advertisement->id)->count());
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.edit_nothing_pending'));
    }

    public function test_a_repeated_telegram_update_for_the_same_confirmedit_command_does_not_duplicate_the_update(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED, 'type' => Advertisement::TYPE_CARGO, 'title' => 'Original title']);
        $this->router()->handle($this->textUpdate(12345, 555, "/editad {$advertisement->id}"));
        foreach (self::REAL_STEPS as $step) {
            $value = $step === 'title' ? 'Updated title' : '-';
            $this->router()->handle($this->textUpdate(12345, 555, $value));
        }

        // Two separate updates both invoking /confirmedit, exactly as the
        // router would dispatch two distinct (already deduped-by-update_id
        // upstream) webhook deliveries.
        $this->router()->handle($this->textUpdate(12345, 555, '/confirmedit'));
        $this->router()->handle($this->textUpdate(12345, 555, '/confirmedit'));

        $this->assertSame(1, AdminAuditLog::where('action', 'advertisement.updated')->where('subject_id', $advertisement->id)->count());
        $this->assertSame('Updated title', $advertisement->fresh()->title);
    }

    // -----------------------------------------------------------------
    // 11. Existing post-edit moderation/status behavior is preserved
    // -----------------------------------------------------------------

    public function test_editing_a_published_traveler_advertisement_reverts_it_to_pending_review(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, [
            'status' => Advertisement::STATUS_PUBLISHED,
            'type' => Advertisement::TYPE_TRAVELER,
            'title' => 'Original title',
        ]);
        $this->handler()->start(12345, 555, (string) $advertisement->id);
        $this->walkToConfirm(12345, 555, ['title' => 'Updated title']);

        $this->handler()->confirm(12345, 555);

        $this->assertSame(Advertisement::STATUS_PENDING_REVIEW, $advertisement->fresh()->status);
        $this->assertSame('Updated title', $advertisement->fresh()->title);
    }

    public function test_editing_a_published_cargo_advertisement_stays_published(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, [
            'status' => Advertisement::STATUS_PUBLISHED,
            'type' => Advertisement::TYPE_CARGO,
            'title' => 'Original title',
        ]);
        $this->handler()->start(12345, 555, (string) $advertisement->id);
        $this->walkToConfirm(12345, 555, ['title' => 'Updated title']);

        $this->handler()->confirm(12345, 555);

        $this->assertSame(Advertisement::STATUS_PUBLISHED, $advertisement->fresh()->status);
    }

    // -----------------------------------------------------------------
    // 12. No sensitive data is exposed
    // -----------------------------------------------------------------

    public function test_no_sensitive_data_is_exposed_across_the_edit_flow(): void
    {
        Http::fake();
        $moderator = User::factory()->create(['name' => 'Secret Moderator']);
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, [
            'status' => Advertisement::STATUS_PUBLISHED,
            'type' => Advertisement::TYPE_CARGO,
            'title' => 'My listing',
            'approved_by' => $moderator->id,
            'approved_at' => now(),
        ]);

        $this->handler()->list(12345, 555);
        $this->handler()->start(12345, 555, (string) $advertisement->id);
        $this->walkToConfirm(12345, 555, ['title' => 'Updated title']);
        $this->handler()->confirm(12345, 555);

        Http::assertSent(function ($request) {
            return ! str_contains($request['text'], 'Secret Moderator')
                && ! str_contains($request['text'], 'approved_by');
        });
    }

    // -----------------------------------------------------------------
    // 13. Telegram response failure after successful update does not roll back
    // -----------------------------------------------------------------

    public function test_a_telegram_send_failure_after_update_does_not_roll_back_the_change(): void
    {
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED, 'type' => Advertisement::TYPE_CARGO]);
        Http::fake();
        $this->handler()->start(12345, 555, (string) $advertisement->id);
        $this->walkToConfirm(12345, 555, ['title' => 'Updated title']);

        Http::fake(function () {
            throw new ConnectionException('Telegram is unreachable');
        });
        Log::shouldReceive('warning')
            ->once()
            ->withArgs(fn ($message) => str_contains($message, 'could not be sent'));

        $this->handler()->confirm(12345, 555);

        $this->assertSame('Updated title', $advertisement->fresh()->title);
        $this->assertSame(1, AdminAuditLog::where('action', 'advertisement.updated')->where('subject_id', $advertisement->id)->count());
    }

    // -----------------------------------------------------------------
    // No hard deletion or recreation occurs
    // -----------------------------------------------------------------

    public function test_no_hard_deletion_or_recreation_occurs(): void
    {
        Http::fake();
        $owner = $this->linkedUser();
        $advertisement = $this->ownedAdvertisement($owner, ['status' => Advertisement::STATUS_PUBLISHED, 'type' => Advertisement::TYPE_CARGO]);
        $countBefore = Advertisement::query()->count();
        $this->handler()->start(12345, 555, (string) $advertisement->id);
        $this->walkToConfirm(12345, 555, ['title' => 'Updated title']);

        $this->handler()->confirm(12345, 555);

        $this->assertSame($countBefore, Advertisement::query()->count());
        $this->assertDatabaseHas('advertisements', ['id' => $advertisement->id]);
    }
}
