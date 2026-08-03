<?php

namespace Tests\Feature\Telegram;

use App\Models\TelegramDestination;
use App\Models\User;
use App\Services\Telegram\ChannelMembershipChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Phase 2 Slice 11C-A — caching/failure policy coverage for the single
 * class that decides Telegram channel membership. See the class docblock
 * for the exact contract each test below verifies.
 */
class ChannelMembershipCheckerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['koolbar.telegram.chat_id_channel' => '-100123']);
    }

    private function checker(): ChannelMembershipChecker
    {
        return app(ChannelMembershipChecker::class);
    }

    public function test_unlinked_actor_is_never_a_member_and_no_api_call_is_made(): void
    {
        Http::fake();

        $user = User::factory()->create();

        $this->assertFalse($this->checker()->isMember($user));
        Http::assertNothingSent();
    }

    public function test_missing_chat_id_configuration_fails_open_and_logs_a_warning(): void
    {
        config(['koolbar.telegram.chat_id_channel' => null]);
        Log::shouldReceive('warning')->once();
        Http::fake();

        $user = User::factory()->create();
        $user->telegram_user_id = 555;
        $user->save();

        $this->assertTrue($this->checker()->isMember($user));
        Http::assertNothingSent();
    }

    public function test_definitive_member_response_is_true_and_is_cached(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'result' => ['status' => 'member']])]);

        $user = User::factory()->create();
        $user->telegram_user_id = 555;
        $user->save();

        $this->assertTrue($this->checker()->isMember($user));
        $this->assertTrue($this->checker()->isMember($user));

        Http::assertSentCount(1);
    }

    public function test_definitive_left_response_is_false_and_is_cached(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'result' => ['status' => 'left']])]);

        $user = User::factory()->create();
        $user->telegram_user_id = 555;
        $user->save();

        $this->assertFalse($this->checker()->isMember($user));
        $this->assertFalse($this->checker()->isMember($user));

        Http::assertSentCount(1);
    }

    public function test_ok_false_response_means_never_joined_and_is_treated_as_not_a_member(): void
    {
        Http::fake(['*' => Http::response(['ok' => false, 'description' => 'user not found'])]);

        $user = User::factory()->create();
        $user->telegram_user_id = 555;
        $user->save();

        $this->assertFalse($this->checker()->isMember($user));
    }

    // -----------------------------------------------------------------
    // Phase 17E-B — resolves via the seeded TelegramDestination default
    // row when present, falling back to config exactly as before when it
    // is not (every test above never creates a TelegramDestination row,
    // so they already exercise — and continue to pass on — that unchanged
    // fallback path with zero changes to those tests themselves).
    // -----------------------------------------------------------------

    public function test_uses_the_seeded_default_destinations_channel_chat_id_over_config(): void
    {
        TelegramDestination::create([
            'code' => 'default',
            'label' => 'Default',
            'chat_id_group' => null,
            'chat_id_channel' => '-777',
            'is_default' => true,
        ]);
        Http::fake(['*' => Http::response(['ok' => true, 'result' => ['status' => 'member']])]);

        $user = User::factory()->create();
        $user->telegram_user_id = 555;
        $user->save();

        $this->assertTrue($this->checker()->isMember($user));
        Http::assertSent(fn ($request) => $request['chat_id'] === '-777');
    }

    public function test_falls_back_to_config_when_the_default_row_has_no_channel_value(): void
    {
        TelegramDestination::create([
            'code' => 'default',
            'label' => 'Default',
            'chat_id_group' => '-888',
            'chat_id_channel' => null,
            'is_default' => true,
        ]);
        Http::fake(['*' => Http::response(['ok' => true, 'result' => ['status' => 'member']])]);

        $user = User::factory()->create();
        $user->telegram_user_id = 555;
        $user->save();

        $this->assertTrue($this->checker()->isMember($user));
        // Row exists (with a group value) but its channel value is null —
        // falls back to the config value set in setUp() ('-100123').
        Http::assertSent(fn ($request) => $request['chat_id'] === '-100123');
    }

    public function test_connection_failure_fails_open_logs_a_warning_and_is_not_cached(): void
    {
        Log::shouldReceive('warning')->twice();

        $attempts = 0;
        Http::fake(function () use (&$attempts) {
            $attempts++;

            throw new ConnectionException('Connection timed out');
        });

        $user = User::factory()->create();
        $user->telegram_user_id = 555;
        $user->save();

        $this->assertTrue($this->checker()->isMember($user));
        // Second call still hits Telegram again — the fail-open result was
        // never cached, so a recovered API is checked again immediately.
        $this->assertTrue($this->checker()->isMember($user));

        $this->assertSame(2, $attempts);
    }
}
