<?php

namespace Tests\Feature\Telegram;

use App\Models\Advertisement;
use App\Models\User;
use App\Services\Telegram\AdvertisementDraftStore;
use App\Services\Telegram\Commands\PostAdvertisementCommandHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Phase 2 Slice 11C-B-1 — conversation-skeleton coverage only. `/confirm`
 * is intentionally not wired to AdvertisementService::create() yet (Slice
 * 11C-B-2's responsibility), so no test here expects an Advertisement row
 * to ever be created.
 */
class PostAdvertisementCommandHandlerTest extends TestCase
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

    // -----------------------------------------------------------------
    // /post
    // -----------------------------------------------------------------

    public function test_post_by_unlinked_account_sends_link_instructions_and_creates_no_draft(): void
    {
        Http::fake();

        $this->handler()->start(12345, 999999);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.not_linked'));
        $this->assertNull($this->drafts()->get(999999));
    }

    public function test_post_by_linked_account_starts_a_draft_and_prompts_for_type(): void
    {
        Http::fake();
        $this->linkedUser(555);

        $this->handler()->start(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.post_prompt_type'));
        $this->assertSame(['step' => 'type', 'data' => []], $this->drafts()->get(555));
    }

    public function test_post_with_an_already_active_draft_warns_and_does_not_overwrite_it(): void
    {
        Http::fake();
        $this->linkedUser(555);

        $this->handler()->start(12345, 555);
        $this->handler()->handleStepInput(12345, 555, 'cargo');
        $draftBefore = $this->drafts()->get(555);

        $this->handler()->start(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.post_draft_already_active'));
        $this->assertSame($draftBefore, $this->drafts()->get(555));
    }

    // -----------------------------------------------------------------
    // /cancel
    // -----------------------------------------------------------------

    public function test_cancel_with_no_active_draft_sends_a_safe_message(): void
    {
        Http::fake();

        $this->handler()->cancel(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.post_no_active_draft'));
    }

    public function test_cancel_clears_an_active_draft(): void
    {
        Http::fake();
        $this->linkedUser(555);
        $this->handler()->start(12345, 555);

        $this->handler()->cancel(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.post_cancelled'));
        $this->assertNull($this->drafts()->get(555));
    }

    // -----------------------------------------------------------------
    // Step-by-step collection
    // -----------------------------------------------------------------

    public function test_step_input_with_no_active_draft_is_silently_ignored(): void
    {
        Http::fake();

        $this->handler()->handleStepInput(12345, 555, 'hello');

        Http::assertNothingSent();
    }

    public function test_invalid_type_is_rejected_and_does_not_advance_the_step(): void
    {
        Http::fake();
        $this->linkedUser(555);
        $this->handler()->start(12345, 555);

        $this->handler()->handleStepInput(12345, 555, 'airplane');

        $this->assertSame('type', $this->drafts()->get(555)['step']);
        Http::assertSent(fn ($request) => $request['text'] !== __('telegram.post_prompt_type'));
    }

    public function test_type_step_accepts_case_insensitive_input_and_advances(): void
    {
        Http::fake();
        $this->linkedUser(555);
        $this->handler()->start(12345, 555);

        $this->handler()->handleStepInput(12345, 555, 'CARGO');

        $draft = $this->drafts()->get(555);
        $this->assertSame('title', $draft['step']);
        $this->assertSame('cargo', $draft['data']['type']);
    }

    public function test_required_title_step_cannot_be_skipped(): void
    {
        Http::fake();
        $this->linkedUser(555);
        $this->handler()->start(12345, 555);
        $this->handler()->handleStepInput(12345, 555, 'cargo');

        $this->handler()->handleStepInput(12345, 555, '-');

        $this->assertSame('title', $this->drafts()->get(555)['step']);
    }

    public function test_optional_step_can_be_skipped_with_a_dash_and_stores_null(): void
    {
        Http::fake();
        $this->linkedUser(555);
        $this->handler()->start(12345, 555);
        $this->handler()->handleStepInput(12345, 555, 'cargo');
        $this->handler()->handleStepInput(12345, 555, 'Test title');

        $this->handler()->handleStepInput(12345, 555, '-');

        $draft = $this->drafts()->get(555);
        $this->assertSame('origin_city', $draft['step']);
        $this->assertNull($draft['data']['origin_country']);
    }

    public function test_completing_all_steps_reaches_confirm_with_a_summary_and_creates_no_advertisement(): void
    {
        Http::fake();
        $this->linkedUser(555);

        $this->handler()->start(12345, 555);
        $this->handler()->handleStepInput(12345, 555, 'cargo');
        $this->handler()->handleStepInput(12345, 555, 'My cargo ad');
        $this->handler()->handleStepInput(12345, 555, '-'); // origin_country
        $this->handler()->handleStepInput(12345, 555, 'Vancouver'); // origin_city
        $this->handler()->handleStepInput(12345, 555, '-'); // destination_country
        $this->handler()->handleStepInput(12345, 555, 'Tehran'); // destination_city
        $this->handler()->handleStepInput(12345, 555, '-'); // travel_date
        $this->handler()->handleStepInput(12345, 555, '-'); // description
        $this->handler()->handleStepInput(12345, 555, '-'); // price
        $this->handler()->handleStepInput(12345, 555, 'CAD'); // currency

        $draft = $this->drafts()->get(555);
        $this->assertSame('confirm', $draft['step']);
        $this->assertSame(0, Advertisement::query()->count());

        Http::assertSent(fn ($request) => str_contains($request['text'], __('telegram.post_summary_title'))
            && str_contains($request['text'], 'My cargo ad')
            && str_contains($request['text'], __('telegram.post_summary_footer')));
    }

    public function test_plain_text_at_confirm_step_re_shows_the_summary_and_does_not_submit(): void
    {
        Http::fake();
        $this->linkedUser(555);
        $this->handler()->start(12345, 555);
        foreach (['cargo', 'My cargo ad', '-', '-', '-', '-', '-', '-', '-', '-'] as $reply) {
            $this->handler()->handleStepInput(12345, 555, $reply);
        }

        $this->handler()->handleStepInput(12345, 555, 'anything');

        $this->assertSame('confirm', $this->drafts()->get(555)['step']);
        $this->assertSame(0, Advertisement::query()->count());
        Http::assertSent(fn ($request) => str_contains($request['text'], __('telegram.post_summary_title')));
    }

    // -----------------------------------------------------------------
    // Actor re-resolved on every step
    // -----------------------------------------------------------------

    public function test_unlinking_mid_conversation_aborts_the_draft_on_the_next_step(): void
    {
        Http::fake();
        $user = $this->linkedUser(555);
        $this->handler()->start(12345, 555);
        $this->handler()->handleStepInput(12345, 555, 'cargo');

        $user->telegram_user_id = null;
        $user->save();

        $this->handler()->handleStepInput(12345, 555, 'My title');

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.not_linked'));
        $this->assertNull($this->drafts()->get(555));
    }
}
