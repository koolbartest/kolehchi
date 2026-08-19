<?php

namespace Tests\Feature\Telegram;

use App\Exceptions\Telegram\TelegramActivationException;
use App\Models\Profile;
use App\Models\TelegramActivationCode;
use App\Models\User;
use App\Services\Telegram\TelegramActivationService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Kolehchi registration redesign Slice 4 — coverage for the OTP rules
 * described in TelegramActivationService's docblock: cryptographically
 * secure 6-digit code, hash-not-raw storage, 10-minute expiry, single use,
 * bound to the correct user and linked Telegram identity, invalidate-on-
 * reissue, resend cooldown, capped attempts, and no cross-user activation.
 */
class TelegramActivationServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function service(): TelegramActivationService
    {
        return app(TelegramActivationService::class);
    }

    /**
     * Eligible: verified email (factory default), completed profile
     * (Slice 3: phone + profile.country_code), linked Telegram identity.
     */
    private function eligibleUser(int $telegramUserId, array $overrides = []): User
    {
        $user = User::factory()->create(array_merge(['phone' => '+1604555'.random_int(1000, 9999)], $overrides));
        $user->assignRole('user');
        $user->telegram_user_id = $telegramUserId;
        $user->save();
        Profile::factory()->create(['user_id' => $user->id, 'country_code' => 'CA']);

        return $user;
    }

    /**
     * Extracts the 6-digit code embedded in the most recent outgoing
     * telegram.activation_code_message send — the only way a test can ever
     * observe the raw code, since the service itself never returns or logs
     * it (see issueCode()'s docblock).
     */
    private function lastSentCode(): string
    {
        $lastRequest = Http::recorded()->last()[0];

        preg_match('/(\d{6})/', $lastRequest['text'], $matches);

        return $matches[1];
    }

    // -----------------------------------------------------------------
    // Issuance eligibility.
    // -----------------------------------------------------------------

    public function test_issuance_requires_verified_email(): void
    {
        Http::fake();
        $user = $this->eligibleUser(111111, ['email_verified_at' => null]);

        $this->expectException(TelegramActivationException::class);
        $this->service()->issueCode($user);
    }

    public function test_issuance_requires_completed_profile(): void
    {
        Http::fake();
        $user = User::factory()->create();
        $user->assignRole('user');
        $user->telegram_user_id = 222222;
        $user->save();
        // No phone, no Profile row — profile intentionally incomplete.

        $this->expectException(TelegramActivationException::class);
        $this->service()->issueCode($user);
    }

    public function test_issuance_requires_linked_telegram(): void
    {
        Http::fake();
        $user = User::factory()->create(['phone' => '+16045551234']);
        $user->assignRole('user');
        Profile::factory()->create(['user_id' => $user->id, 'country_code' => 'CA']);
        // telegram_user_id left null — never linked.

        $this->expectException(TelegramActivationException::class);
        $this->service()->issueCode($user);
    }

    public function test_already_activated_user_cannot_issue_a_new_code(): void
    {
        Http::fake();
        $user = $this->eligibleUser(333333, ['telegram_activated_at' => now()]);

        $this->expectException(TelegramActivationException::class);
        $this->service()->issueCode($user);
    }

    // -----------------------------------------------------------------
    // Dispatch + storage.
    // -----------------------------------------------------------------

    public function test_issuance_dispatches_to_the_linked_telegram_identity(): void
    {
        Http::fake();
        $user = $this->eligibleUser(444444);

        $this->service()->issueCode($user);

        Http::assertSent(fn ($request) => $request['chat_id'] === 444444);
    }

    public function test_code_is_stored_hashed_not_plaintext(): void
    {
        Http::fake();
        $user = $this->eligibleUser(555555);

        $this->service()->issueCode($user);
        $rawCode = $this->lastSentCode();

        $row = TelegramActivationCode::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertNotSame($rawCode, $row->code_hash);
        $this->assertDatabaseMissing('telegram_activation_codes', ['code_hash' => $rawCode]);
        $this->assertTrue(Hash::check($rawCode, $row->code_hash));
    }

    // -----------------------------------------------------------------
    // Verification — correct/wrong/expired/reused.
    // -----------------------------------------------------------------

    public function test_correct_code_activates_the_user(): void
    {
        Http::fake();
        $user = $this->eligibleUser(666666);
        $this->service()->issueCode($user);
        $code = $this->lastSentCode();

        $this->service()->verifyCode($user, $code);

        $this->assertTrue($user->fresh()->isTelegramActivated());
    }

    public function test_wrong_code_is_rejected_and_increments_attempts(): void
    {
        Http::fake();
        $user = $this->eligibleUser(777777);
        $this->service()->issueCode($user);

        try {
            $this->service()->verifyCode($user, '000000');
            $this->fail('Expected TelegramActivationException was not thrown.');
        } catch (TelegramActivationException $e) {
            $this->assertSame('invalid_code', $e->reason);
        }

        $this->assertSame(1, TelegramActivationCode::query()->where('user_id', $user->id)->firstOrFail()->attempts);
        $this->assertFalse($user->fresh()->isTelegramActivated());
    }

    public function test_expired_code_is_rejected(): void
    {
        Http::fake();
        $user = $this->eligibleUser(888888);
        $this->service()->issueCode($user);
        $code = $this->lastSentCode();

        TelegramActivationCode::query()->where('user_id', $user->id)->update(['expires_at' => now()->subMinute()]);

        $this->expectException(TelegramActivationException::class);
        $this->service()->verifyCode($user, $code);
    }

    public function test_reused_code_is_rejected(): void
    {
        Http::fake();
        $user = $this->eligibleUser(999999);
        $this->service()->issueCode($user);
        $code = $this->lastSentCode();

        $this->service()->verifyCode($user, $code);

        $this->expectException(TelegramActivationException::class);
        $this->service()->verifyCode($user, $code);
    }

    public function test_max_attempts_are_enforced(): void
    {
        Http::fake();
        $user = $this->eligibleUser(101010);
        $this->service()->issueCode($user);
        $code = $this->lastSentCode();

        for ($i = 0; $i < TelegramActivationService::MAX_ATTEMPTS; $i++) {
            try {
                $this->service()->verifyCode($user, '000000');
            } catch (TelegramActivationException) {
                // expected on every wrong attempt
            }
        }

        // Even the *correct* code must now be rejected — the cap already tripped.
        try {
            $this->service()->verifyCode($user, $code);
            $this->fail('Expected TelegramActivationException was not thrown.');
        } catch (TelegramActivationException $e) {
            $this->assertSame('max_attempts_exceeded', $e->reason);
        }

        $this->assertFalse($user->fresh()->isTelegramActivated());
    }

    // -----------------------------------------------------------------
    // New-code invalidation + resend cooldown.
    // -----------------------------------------------------------------

    public function test_issuing_a_new_code_invalidates_the_previous_one(): void
    {
        Http::fake();
        $user = $this->eligibleUser(121212);

        $this->service()->issueCode($user);
        $firstCode = $this->lastSentCode();

        TelegramActivationCode::query()->where('user_id', $user->id)->update(['sent_at' => now()->subMinutes(5)]);

        $this->service()->issueCode($user);

        $this->expectException(TelegramActivationException::class);
        $this->service()->verifyCode($user, $firstCode);
    }

    public function test_resend_cooldown_is_enforced(): void
    {
        Http::fake();
        $user = $this->eligibleUser(131313);
        $this->service()->issueCode($user);

        try {
            $this->service()->issueCode($user);
            $this->fail('Expected TelegramActivationException was not thrown.');
        } catch (TelegramActivationException $e) {
            $this->assertSame('cooldown_active', $e->reason);
        }
    }

    public function test_resend_is_allowed_after_cooldown_elapses(): void
    {
        Http::fake();
        $user = $this->eligibleUser(141414);
        $this->service()->issueCode($user);

        TelegramActivationCode::query()->where('user_id', $user->id)->update([
            'sent_at' => now()->subSeconds(TelegramActivationService::RESEND_COOLDOWN_SECONDS + 1),
        ]);

        $this->service()->issueCode($user);

        Http::assertSentCount(2);
    }

    // -----------------------------------------------------------------
    // Cross-user isolation + Telegram-identity binding.
    // -----------------------------------------------------------------

    public function test_one_users_code_cannot_activate_another_user(): void
    {
        Http::fake();
        $owner = $this->eligibleUser(151515);
        $intruder = $this->eligibleUser(161616);

        $this->service()->issueCode($owner);
        $code = $this->lastSentCode();

        $this->expectException(TelegramActivationException::class);
        $this->service()->verifyCode($intruder, $code);

        $this->assertFalse($intruder->fresh()->isTelegramActivated());
    }

    public function test_successful_verification_activates_only_the_correct_user(): void
    {
        Http::fake();
        $owner = $this->eligibleUser(171717);
        $bystander = $this->eligibleUser(181818);

        $this->service()->issueCode($owner);
        $code = $this->lastSentCode();
        $this->service()->verifyCode($owner, $code);

        $this->assertTrue($owner->fresh()->isTelegramActivated());
        $this->assertFalse($bystander->fresh()->isTelegramActivated());
    }

    /**
     * telegram_user_id is snapshotted on the code row at issuance (see the
     * migration docblock). If the user relinks to a different Telegram
     * account before entering the code, the code must fail safe rather than
     * silently activating against an identity it was never sent to.
     */
    public function test_relinking_telegram_after_issuance_invalidates_the_pending_code(): void
    {
        Http::fake();
        $user = $this->eligibleUser(191919);
        $this->service()->issueCode($user);
        $code = $this->lastSentCode();

        $user->telegram_user_id = 292929;
        $user->save();

        $this->expectException(TelegramActivationException::class);
        $this->service()->verifyCode($user->fresh(), $code);
    }

    // -----------------------------------------------------------------
    // Audit logging.
    // -----------------------------------------------------------------

    public function test_successful_activation_writes_an_audit_log_entry(): void
    {
        Http::fake();
        $user = $this->eligibleUser(202020);
        $this->service()->issueCode($user);
        $code = $this->lastSentCode();

        $this->service()->verifyCode($user, $code);

        $this->assertDatabaseHas('admin_audit_logs', [
            'actor_user_id' => $user->id,
            'action' => 'telegram_activation.activated',
            'subject_type' => User::class,
            'subject_id' => $user->id,
        ]);
    }

    public function test_audit_log_entry_does_not_contain_the_otp_value(): void
    {
        Http::fake();
        $user = $this->eligibleUser(212121);
        $this->service()->issueCode($user);
        $code = $this->lastSentCode();

        $this->service()->verifyCode($user, $code);

        $log = \App\Models\AdminAuditLog::query()->where('action', 'telegram_activation.activated')->firstOrFail();

        $this->assertStringNotContainsString($code, json_encode($log->toArray()));
    }
}
