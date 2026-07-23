<?php

namespace Tests\Feature\Telegram;

use App\Models\Advertisement;
use App\Models\Setting;
use App\Models\User;
use App\Services\Telegram\AdvertisementDraftStore;
use App\Services\Telegram\Commands\PostAdvertisementCommandHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Phase 2 Slice 11C-B-2 — `/confirm` coverage: the only path that ever
 * calls AdvertisementService::create() from Telegram. Draft retention
 * behavior per rejection type is a deliberate product decision (see
 * PostAdvertisementCommandHandler's class docblock) and is asserted
 * explicitly below, not just the resulting chat message.
 */
class ConfirmAdvertisementCommandHandlerTest extends TestCase
{
    use RefreshDatabase;

    private function handler(): PostAdvertisementCommandHandler
    {
        return app(PostAdvertisementCommandHandler::class);
    }

    private function drafts(): AdvertisementDraftStore
    {
        return app(AdvertisementDraftStore::class);
    }

    private function linkedUser(int $telegramUserId = 555): User
    {
        $user = User::factory()->create();
        $user->telegram_user_id = $telegramUserId;
        $user->save();

        return $user;
    }

    private function seedConfirmReadyDraft(int $telegramUserId, array $overrides = []): void
    {
        $data = array_merge([
            'type' => 'cargo',
            'title' => 'Test ad',
            'origin_country' => null,
            'origin_city' => null,
            'destination_country' => null,
            'destination_city' => null,
            'travel_date' => null,
            'description' => null,
            'price' => null,
            'currency' => null,
        ], $overrides);

        $this->drafts()->put($telegramUserId, ['step' => 'confirm', 'data' => $data]);
    }

    // -----------------------------------------------------------------
    // Happy path
    // -----------------------------------------------------------------

    public function test_confirm_creates_a_cargo_advertisement_published_immediately_and_clears_the_draft(): void
    {
        Http::fake();
        $user = $this->linkedUser();
        $this->seedConfirmReadyDraft(555, ['type' => 'cargo', 'title' => 'Cargo ad']);

        $this->handler()->confirm(12345, 555);

        $this->assertDatabaseHas('advertisements', [
            'user_id' => $user->id,
            'type' => 'cargo',
            'status' => Advertisement::STATUS_PUBLISHED,
        ]);
        $this->assertNull($this->drafts()->get(555));
        Http::assertSent(fn ($request) => str_contains($request['text'], Advertisement::STATUS_PUBLISHED));
    }

    public function test_confirm_creates_a_traveler_advertisement_as_pending_review(): void
    {
        Http::fake();
        $this->linkedUser();
        $this->seedConfirmReadyDraft(555, ['type' => 'traveler', 'title' => 'Traveler ad']);

        $this->handler()->confirm(12345, 555);

        $this->assertDatabaseHas('advertisements', [
            'type' => 'traveler',
            'status' => Advertisement::STATUS_PENDING_REVIEW,
        ]);
        $this->assertNull($this->drafts()->get(555));
    }

    // -----------------------------------------------------------------
    // No draft / wrong step
    // -----------------------------------------------------------------

    public function test_confirm_with_no_active_draft_sends_a_safe_message_and_creates_nothing(): void
    {
        Http::fake();
        $this->linkedUser();

        $this->handler()->confirm(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.post_no_active_draft'));
        $this->assertSame(0, Advertisement::query()->count());
    }

    public function test_confirm_while_still_mid_conversation_sends_a_safe_message_and_creates_nothing(): void
    {
        Http::fake();
        $this->linkedUser();
        $this->drafts()->put(555, ['step' => 'title', 'data' => ['type' => 'cargo']]);

        $this->handler()->confirm(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.post_no_active_draft'));
        $this->assertSame(0, Advertisement::query()->count());
    }

    // -----------------------------------------------------------------
    // Unlinked at confirm time — draft always cleared
    // -----------------------------------------------------------------

    public function test_confirm_with_unlinked_account_clears_the_draft_and_creates_nothing(): void
    {
        Http::fake();
        $this->seedConfirmReadyDraft(999999);

        $this->handler()->confirm(12345, 999999);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.post_confirm_unlinked'));
        $this->assertNull($this->drafts()->get(999999));
        $this->assertSame(0, Advertisement::query()->count());
    }

    // -----------------------------------------------------------------
    // Eligibility rejection — draft retained
    // -----------------------------------------------------------------

    public function test_eligibility_rejection_shows_the_shared_message_and_keeps_the_draft(): void
    {
        Http::fake();
        $user = $this->linkedUser();
        Setting::set('advertisement_monthly_limit_enabled', true);
        Setting::set('free_active_listings_per_month', 1);
        Advertisement::factory()->for($user)->create(['created_at' => now()]);

        $this->seedConfirmReadyDraft(555);

        $this->handler()->confirm(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('advertisements.monthly_limit_reached'));
        $this->assertNotNull($this->drafts()->get(555));
        $this->assertSame(1, Advertisement::query()->count());
    }

    // -----------------------------------------------------------------
    // Authorization rejection — draft retained
    // -----------------------------------------------------------------

    public function test_suspended_user_is_rejected_with_a_safe_message_and_the_draft_is_kept(): void
    {
        Http::fake();
        $user = User::factory()->suspended()->create();
        $user->telegram_user_id = 555;
        $user->save();

        $this->seedConfirmReadyDraft(555);

        $this->handler()->confirm(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.post_not_authorized'));
        $this->assertNotNull($this->drafts()->get(555));
        $this->assertSame(0, Advertisement::query()->count());
    }

    // -----------------------------------------------------------------
    // Idempotency
    // -----------------------------------------------------------------

    public function test_confirming_twice_in_a_row_only_creates_one_advertisement(): void
    {
        Http::fake();
        $this->linkedUser();
        $this->seedConfirmReadyDraft(555);

        $this->handler()->confirm(12345, 555);
        $this->handler()->confirm(12345, 555);

        $this->assertSame(1, Advertisement::query()->count());
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.post_no_active_draft'));
    }

    public function test_confirm_while_lock_is_already_held_sends_a_retry_message_and_creates_nothing(): void
    {
        Http::fake();
        $this->linkedUser();
        $this->seedConfirmReadyDraft(555);

        $lock = Cache::lock('telegram_ad_confirm:555', 15);
        $lock->get();

        try {
            $this->handler()->confirm(12345, 555);

            Http::assertSent(fn ($request) => $request['text'] === __('telegram.post_confirm_in_progress'));
            $this->assertSame(0, Advertisement::query()->count());
            $this->assertNotNull($this->drafts()->get(555));
        } finally {
            $lock->release();
        }
    }
}
