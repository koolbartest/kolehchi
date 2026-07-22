<?php

namespace Tests\Feature\Telegram;

use App\Models\Advertisement;
use App\Services\Telegram\Commands\BrowseAdvertisementsCommandHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Phase 2 Slice 11B — `/browse` must show exactly the same set of
 * advertisements AdvertisementQueryService::publicQuery() would return to
 * any guest, and nothing else. No linked Telegram account is required.
 */
class BrowseCommandHandlerTest extends TestCase
{
    use RefreshDatabase;

    private function handler(): BrowseAdvertisementsCommandHandler
    {
        return app(BrowseAdvertisementsCommandHandler::class);
    }

    public function test_browse_shows_published_advertisement(): void
    {
        Http::fake();

        Advertisement::factory()->published()->create(['title' => 'Vancouver to Tehran cargo']);

        $this->handler()->handle(12345);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && $request['chat_id'] === 12345
            && str_contains($request['text'], 'Vancouver to Tehran cargo'));
    }

    public function test_browse_excludes_pending_review_advertisement(): void
    {
        Http::fake();

        Advertisement::factory()->create(['status' => Advertisement::STATUS_PENDING_REVIEW, 'title' => 'Hidden pending ad']);

        $this->handler()->handle(12345);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && $request['text'] === __('telegram.browse_empty'));
    }

    public function test_browse_excludes_rejected_advertisement(): void
    {
        Http::fake();

        Advertisement::factory()->rejected()->create(['title' => 'Hidden rejected ad']);

        $this->handler()->handle(12345);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && $request['text'] === __('telegram.browse_empty'));
    }

    public function test_browse_excludes_suspended_advertisement(): void
    {
        Http::fake();

        Advertisement::factory()->published()->create(['status' => Advertisement::STATUS_SUSPENDED, 'title' => 'Hidden suspended ad']);

        $this->handler()->handle(12345);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && $request['text'] === __('telegram.browse_empty'));
    }

    public function test_browse_excludes_expired_advertisement(): void
    {
        Http::fake();

        Advertisement::factory()->expired()->create(['title' => 'Hidden expired ad']);

        $this->handler()->handle(12345);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && $request['text'] === __('telegram.browse_empty'));
    }

    public function test_browse_with_no_advertisements_sends_empty_message(): void
    {
        Http::fake();

        $this->handler()->handle(12345);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && $request['text'] === __('telegram.browse_empty'));
    }

    public function test_browse_does_not_require_a_linked_account(): void
    {
        Http::fake();

        Advertisement::factory()->published()->create(['title' => 'Public ad visible to anyone']);

        // No User exists with telegram_user_id 999999 — the handler must
        // still respond, since /browse never resolves an actor at all.
        $this->handler()->handle(12345);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && str_contains($request['text'], 'Public ad visible to anyone'));
    }
}
