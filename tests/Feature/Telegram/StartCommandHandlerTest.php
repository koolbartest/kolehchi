<?php

namespace Tests\Feature\Telegram;

use App\Models\User;
use App\Services\Telegram\Commands\StartCommandHandler;
use App\Services\Telegram\TelegramLinkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Phase 2 Slice 11A — end-to-end coverage of the `/start` command handler
 * (the only command wired in this slice): translating a Telegram deep-link
 * payload into a TelegramLinkService call and the corresponding chat reply.
 */
class StartCommandHandlerTest extends TestCase
{
    use RefreshDatabase;

    private function handler(): StartCommandHandler
    {
        return app(StartCommandHandler::class);
    }

    public function test_start_without_token_sends_instructions(): void
    {
        Http::fake();

        $this->handler()->handle(12345, 999, 'tester', '');

        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && $request['chat_id'] === 12345
            && $request['text'] === __('telegram.start_no_token'));
    }

    public function test_start_with_valid_token_links_account_and_confirms(): void
    {
        Http::fake();

        $user = User::factory()->create();
        $token = app(TelegramLinkService::class)->generateLinkToken($user);

        $this->handler()->handle(12345, 999, 'tester', $token);

        $this->assertSame(999, $user->fresh()->telegram_user_id);
        $this->assertSame('tester', $user->fresh()->telegram_username);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && $request['text'] === __('telegram.link_success'));
    }

    public function test_start_with_invalid_token_sends_generic_error(): void
    {
        Http::fake();

        $this->handler()->handle(12345, 999, 'tester', 'garbage-token');

        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && $request['text'] === __('telegram.invalid_or_expired'));
    }

    public function test_start_with_token_already_linked_to_another_account_sends_conflict_message(): void
    {
        Http::fake();

        $existingOwner = User::factory()->create();
        $existingOwner->telegram_user_id = 999;
        $existingOwner->save();

        $requester = User::factory()->create();
        $token = app(TelegramLinkService::class)->generateLinkToken($requester);

        $this->handler()->handle(12345, 999, 'tester', $token);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && $request['text'] === __('telegram.already_linked'));
    }
}
