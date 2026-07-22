<?php

namespace Tests\Feature\Telegram;

use App\Jobs\ProcessTelegramUpdateJob;
use App\Models\TelegramWebhookUpdate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Phase 2 Slice 11A — HTTP-level coverage for the only public entry point
 * of the Telegram integration: secret verification
 * (VerifyTelegramWebhookSecret) and update_id idempotency
 * (TelegramWebhookUpdate unique constraint). Queue::fake() is used so
 * these tests never actually run ProcessTelegramUpdateJob (and therefore
 * never make a real outbound Telegram API call) — that behavior is
 * covered separately by StartCommandHandlerTest.
 */
class TelegramWebhookControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['koolbar.telegram.webhook_secret' => 'test-secret']);
    }

    private function payload(int $updateId): array
    {
        return [
            'update_id' => $updateId,
            'message' => [
                'message_id' => 1,
                'chat' => ['id' => 12345],
                'from' => ['id' => 12345, 'username' => 'tester'],
                'text' => '/start',
            ],
        ];
    }

    public function test_webhook_rejects_request_without_secret_header(): void
    {
        Queue::fake();

        $response = $this->postJson('/api/telegram/v1/webhook', $this->payload(1001));

        $response->assertStatus(403);
        Queue::assertNotPushed(ProcessTelegramUpdateJob::class);
    }

    public function test_webhook_rejects_request_with_wrong_secret(): void
    {
        Queue::fake();

        $response = $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'wrong-secret')
            ->postJson('/api/telegram/v1/webhook', $this->payload(1002));

        $response->assertStatus(403);
        Queue::assertNotPushed(ProcessTelegramUpdateJob::class);
    }

    public function test_webhook_accepts_request_with_correct_secret_and_queues_job(): void
    {
        Queue::fake();

        $response = $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'test-secret')
            ->postJson('/api/telegram/v1/webhook', $this->payload(2002));

        $response->assertStatus(200);
        $response->assertJson(['ok' => true]);
        Queue::assertPushed(ProcessTelegramUpdateJob::class, 1);
        $this->assertDatabaseHas('telegram_webhook_updates', ['update_id' => 2002]);
    }

    public function test_duplicate_update_id_is_not_queued_twice(): void
    {
        Queue::fake();

        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'test-secret')
            ->postJson('/api/telegram/v1/webhook', $this->payload(3003))
            ->assertStatus(200);

        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'test-secret')
            ->postJson('/api/telegram/v1/webhook', $this->payload(3003))
            ->assertStatus(200);

        Queue::assertPushed(ProcessTelegramUpdateJob::class, 1);
        $this->assertSame(1, TelegramWebhookUpdate::query()->where('update_id', 3003)->count());
    }
}
