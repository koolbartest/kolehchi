<?php

namespace Tests\Feature\Telegram;

use App\Exceptions\Telegram\TelegramLinkException;
use App\Models\TelegramLinkToken;
use App\Models\User;
use App\Services\Telegram\TelegramLinkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 2 Slice 11A — coverage for the account-linking rules described in
 * TelegramLinkService's docblock: single-use, short-lived, hashed tokens,
 * and no Telegram account can silently steal another user's link.
 */
class TelegramLinkServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): TelegramLinkService
    {
        return app(TelegramLinkService::class);
    }

    public function test_valid_token_links_telegram_identity_to_user(): void
    {
        $user = User::factory()->create();

        $token = $this->service()->generateLinkToken($user);
        $linked = $this->service()->consumeLinkToken($token, 555111, 'someusername');

        $this->assertSame($user->id, $linked->id);
        $this->assertSame(555111, $linked->fresh()->telegram_user_id);
        $this->assertSame('someusername', $linked->fresh()->telegram_username);
    }

    public function test_token_hash_is_stored_not_the_raw_token(): void
    {
        $user = User::factory()->create();

        $token = $this->service()->generateLinkToken($user);

        $this->assertDatabaseMissing('telegram_link_tokens', ['token_hash' => $token]);
        $this->assertSame(1, TelegramLinkToken::query()->where('user_id', $user->id)->count());
    }

    public function test_token_cannot_be_consumed_twice(): void
    {
        $user = User::factory()->create();
        $token = $this->service()->generateLinkToken($user);

        $this->service()->consumeLinkToken($token, 555111, 'first');

        $this->expectException(TelegramLinkException::class);
        $this->service()->consumeLinkToken($token, 555111, 'first');
    }

    public function test_expired_token_is_rejected(): void
    {
        $user = User::factory()->create();
        $token = $this->service()->generateLinkToken($user);

        TelegramLinkToken::query()->where('user_id', $user->id)->update(['expires_at' => now()->subMinute()]);

        $this->expectException(TelegramLinkException::class);
        $this->service()->consumeLinkToken($token, 555111, 'first');
    }

    public function test_unknown_token_is_rejected(): void
    {
        $this->expectException(TelegramLinkException::class);
        $this->service()->consumeLinkToken('not-a-real-token', 555111, 'first');
    }

    public function test_telegram_id_already_linked_to_another_user_is_rejected(): void
    {
        $existingOwner = User::factory()->create();
        $existingOwner->telegram_user_id = 999222;
        $existingOwner->save();

        $requester = User::factory()->create();
        $token = $this->service()->generateLinkToken($requester);

        $this->expectException(TelegramLinkException::class);
        $this->service()->consumeLinkToken($token, 999222, 'someone-else');
    }

    public function test_generating_a_new_token_invalidates_the_previous_unused_one(): void
    {
        $user = User::factory()->create();

        $firstToken = $this->service()->generateLinkToken($user);
        $this->service()->generateLinkToken($user);

        $this->expectException(TelegramLinkException::class);
        $this->service()->consumeLinkToken($firstToken, 555111, 'first');
    }

    public function test_a_user_can_relink_to_a_different_telegram_account(): void
    {
        $user = User::factory()->create();
        $user->telegram_user_id = 111111;
        $user->save();

        $token = $this->service()->generateLinkToken($user);
        $linked = $this->service()->consumeLinkToken($token, 222222, 'new-username');

        $this->assertSame(222222, $linked->fresh()->telegram_user_id);
        $this->assertSame('new-username', $linked->fresh()->telegram_username);
    }
}
