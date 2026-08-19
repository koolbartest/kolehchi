<?php

namespace Tests\Feature\Profile;

use App\Http\Livewire\Profile\ActivateTelegram;
use App\Models\Profile;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Kolehchi registration redesign Slice 4 — website-side coverage for the
 * "request code" / "enter code" step: prerequisite gating (email verified,
 * profile complete, Telegram linked), rate limiting at the component
 * boundary, and the end-to-end success path. OTP correctness itself
 * (hashing, expiry, attempts, cross-user isolation) is covered by
 * Tests\Feature\Telegram\TelegramActivationServiceTest — this file only
 * exercises the web-facing wiring around that service.
 */
class ActivateTelegramUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function eligibleUser(int $telegramUserId, array $overrides = []): User
    {
        $user = User::factory()->create(array_merge(['phone' => '+1604555'.random_int(1000, 9999)], $overrides));
        $user->assignRole('user');
        $user->telegram_user_id = $telegramUserId;
        $user->save();
        Profile::factory()->create(['user_id' => $user->id, 'country_code' => 'CA']);

        return $user;
    }

    private function lastSentCode(): string
    {
        $lastRequest = Http::recorded()->last()[0];

        preg_match('/(\d{6})/', $lastRequest['text'], $matches);

        return $matches[1];
    }

    // -----------------------------------------------------------------
    // Prerequisite gating.
    // -----------------------------------------------------------------

    public function test_unverified_email_cannot_reach_the_activation_page(): void
    {
        $user = User::factory()->unverified()->create();
        $user->assignRole('user');

        $this->actingAs($user)
            ->get(route('profile.telegram.activate'))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_incomplete_profile_redirects_to_profile_completion(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        $user->telegram_user_id = 555001;
        $user->save();
        // No Profile row / no phone — profile intentionally incomplete.

        Livewire::actingAs($user)
            ->test(ActivateTelegram::class)
            ->assertRedirect(route('profile.complete'));
    }

    public function test_unlinked_telegram_redirects_to_the_link_flow(): void
    {
        $user = User::factory()->create(['phone' => '+16045551111']);
        $user->assignRole('user');
        Profile::factory()->create(['user_id' => $user->id, 'country_code' => 'CA']);
        // telegram_user_id left null.

        Livewire::actingAs($user)
            ->test(ActivateTelegram::class)
            ->assertRedirect(route('profile.telegram'));
    }

    public function test_already_activated_user_is_redirected_to_the_dashboard(): void
    {
        $user = $this->eligibleUser(555002, ['telegram_activated_at' => now()]);

        Livewire::actingAs($user)
            ->test(ActivateTelegram::class)
            ->assertRedirect(route('dashboard'));
    }

    public function test_suspended_user_cannot_reach_the_activation_page(): void
    {
        $user = $this->eligibleUser(555003);
        $user->status = User::STATUS_SUSPENDED;
        $user->suspended_until = now()->addDays(3);
        $user->save();

        $this->actingAs($user)
            ->get(route('profile.telegram.activate'))
            ->assertForbidden();
    }

    // -----------------------------------------------------------------
    // Eligible user — send + verify happy path.
    // -----------------------------------------------------------------

    public function test_eligible_user_can_reach_the_page_and_request_a_code(): void
    {
        Http::fake();
        $user = $this->eligibleUser(555004);

        Livewire::actingAs($user)
            ->test(ActivateTelegram::class)
            ->assertOk()
            ->call('sendCode')
            ->assertHasNoErrors()
            ->assertSet('codeSent', true);

        Http::assertSent(fn ($request) => $request['chat_id'] === 555004);
    }

    public function test_correct_code_activates_and_redirects_to_dashboard(): void
    {
        Http::fake();
        $user = $this->eligibleUser(555005);

        $component = Livewire::actingAs($user)
            ->test(ActivateTelegram::class)
            ->call('sendCode');

        $code = $this->lastSentCode();

        $component->set('code', $code)
            ->call('verify')
            ->assertRedirect(route('dashboard'));

        $this->assertTrue($user->fresh()->isTelegramActivated());
    }

    public function test_wrong_code_shows_an_error_and_does_not_activate(): void
    {
        Http::fake();
        $user = $this->eligibleUser(555006);

        Livewire::actingAs($user)
            ->test(ActivateTelegram::class)
            ->call('sendCode')
            ->set('code', '000000')
            ->call('verify')
            ->assertHasErrors(['code']);

        $this->assertFalse($user->fresh()->isTelegramActivated());
    }

    public function test_resend_cooldown_blocks_an_immediate_second_send(): void
    {
        Http::fake();
        $user = $this->eligibleUser(555007);

        Livewire::actingAs($user)
            ->test(ActivateTelegram::class)
            ->call('sendCode')
            ->call('sendCode')
            ->assertHasErrors(['code']);

        Http::assertSentCount(1);
    }

    // -----------------------------------------------------------------
    // Rate limiting at the component boundary.
    // -----------------------------------------------------------------

    public function test_verification_attempts_are_rate_limited_independently_of_the_per_code_cap(): void
    {
        Http::fake();
        $user = $this->eligibleUser(555008);

        $component = Livewire::actingAs($user)
            ->test(ActivateTelegram::class)
            ->call('sendCode');

        for ($i = 0; $i < 10; $i++) {
            $component->set('code', '000000')->call('verify');
        }

        $component->set('code', '000000')->call('verify')
            ->assertHasErrors(['rate_limit']);
    }
}
