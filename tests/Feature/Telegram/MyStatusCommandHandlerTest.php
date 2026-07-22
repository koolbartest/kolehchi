<?php

namespace Tests\Feature\Telegram;

use App\Models\TravelerVerification;
use App\Models\User;
use App\Services\Telegram\Commands\MyStatusCommandHandler;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Phase 2 Slice 11B — `/mystatus` must (1) require a linked Telegram
 * account, (2) show only the linked user's own TravelerVerification
 * requests regardless of the actor's role, and (3) never expose
 * contact_phone.
 */
class MyStatusCommandHandlerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function handler(): MyStatusCommandHandler
    {
        return app(MyStatusCommandHandler::class);
    }

    public function test_unlinked_telegram_account_receives_link_instructions(): void
    {
        Http::fake();

        $this->handler()->handle(12345, 999999);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && $request['chat_id'] === 12345
            && $request['text'] === __('telegram.not_linked'));
    }

    public function test_linked_user_sees_own_verification_status(): void
    {
        Http::fake();

        $user = User::factory()->create();
        $user->telegram_user_id = 555;
        $user->save();
        $user->assignRole('user');

        TravelerVerification::factory()->for($user)->approved()->create();

        $this->handler()->handle(12345, 555);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && str_contains($request['text'], TravelerVerification::STATUS_APPROVED));
    }

    public function test_linked_user_with_no_requests_sees_empty_message(): void
    {
        Http::fake();

        $user = User::factory()->create();
        $user->telegram_user_id = 555;
        $user->save();
        $user->assignRole('user');

        $this->handler()->handle(12345, 555);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && $request['text'] === __('telegram.mystatus_empty'));
    }

    public function test_linked_user_never_sees_another_users_verification(): void
    {
        Http::fake();

        $user = User::factory()->create();
        $user->telegram_user_id = 555;
        $user->save();
        $user->assignRole('user');

        $other = User::factory()->create();
        TravelerVerification::factory()->for($other)->approved()->create();

        $this->handler()->handle(12345, 555);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && $request['text'] === __('telegram.mystatus_empty'));
    }

    /**
     * Security-critical: TravelerVerificationQueryService::query() returns
     * *every* user's records for a staff actor when no user_id filter is
     * given. /mystatus is a personal command, so a Telegram account linked
     * to a staff member must still only ever see their own requests here.
     */
    public function test_linked_staff_account_sees_only_their_own_requests_not_everyones(): void
    {
        Http::fake();

        $staff = User::factory()->create();
        $staff->telegram_user_id = 777;
        $staff->save();
        $staff->assignRole('admin');

        $ownVerification = TravelerVerification::factory()->for($staff)->create();

        $otherUser = User::factory()->create();
        TravelerVerification::factory()->for($otherUser)->count(3)->create();

        $this->handler()->handle(12345, 777);

        Http::assertSent(function ($request) use ($ownVerification) {
            if (! str_contains($request->url(), 'sendMessage')) {
                return false;
            }

            return substr_count($request['text'], '#') === 1
                && str_contains($request['text'], '#'.$ownVerification->id);
        });
    }

    public function test_contact_phone_is_never_shown(): void
    {
        Http::fake();

        $user = User::factory()->create();
        $user->telegram_user_id = 555;
        $user->save();
        $user->assignRole('user');

        TravelerVerification::factory()->for($user)->create(['contact_phone' => '+16045550199']);

        $this->handler()->handle(12345, 555);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
            && ! str_contains($request['text'], '+16045550199'));
    }
}
