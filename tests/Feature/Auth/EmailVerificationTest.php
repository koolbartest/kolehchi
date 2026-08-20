<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * پوشش AUTH-001 (Email Verification). وضعیت اجرا: Not Executed — رجوع به TEST_PLAN.md.
 */
class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_email_can_be_verified_via_signed_url(): void
    {
        Event::fake();

        $user = User::factory()->unverified()->create();
        $user->assignRole('user');

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        $this->actingAs($user)->get($verificationUrl)->assertRedirect(route('dashboard'));

        $this->assertNotNull($user->fresh()->email_verified_at);
        Event::assertDispatched(Verified::class);
    }

    public function test_invalid_verification_hash_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();
        $user->assignRole('user');

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => 'wrong-hash']
        );

        $this->actingAs($user)->get($verificationUrl)->assertForbidden();
        $this->assertNull($user->fresh()->email_verified_at);
    }

    /**
     * Slice 2: a signed link built with id=B but hash=A's email must not
     * verify B — EmailVerificationRequest::authorize() checks the route id
     * *and* the hash both belong to the currently authenticated user, so a
     * link cannot be replayed against a different account it wasn't issued
     * for, even by a legitimately authenticated user.
     */
    public function test_verification_link_cannot_be_used_by_a_different_user_than_it_was_issued_for(): void
    {
        $issuedFor = User::factory()->unverified()->create();
        $issuedFor->assignRole('user');

        $otherUser = User::factory()->unverified()->create();
        $otherUser->assignRole('user');

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $otherUser->id, 'hash' => sha1($issuedFor->email)]
        );

        $this->actingAs($otherUser)->get($verificationUrl)->assertForbidden();
        $this->assertNull($otherUser->fresh()->email_verified_at);
        $this->assertNull($issuedFor->fresh()->email_verified_at);
    }

    /**
     * Idempotency: visiting a still-valid link after already verifying must
     * not re-dispatch Verified (avoids duplicate downstream side effects)
     * and must still redirect safely to the dashboard.
     */
    public function test_already_verified_user_visiting_verification_link_is_a_safe_no_op(): void
    {
        Event::fake([Verified::class]);

        $user = User::factory()->create(); // factory default: already verified
        $user->assignRole('user');
        $verifiedAt = $user->email_verified_at;

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        $this->actingAs($user)->get($verificationUrl)->assertRedirect(route('dashboard'));

        $this->assertTrue($user->fresh()->email_verified_at->equalTo($verifiedAt));
        Event::assertNotDispatched(Verified::class);
    }

    public function test_resend_verification_sends_a_new_notification_to_an_unverified_user(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->create();
        $user->assignRole('user');

        $this->actingAs($user)
            ->post(route('verification.send'))
            ->assertRedirect();

        Notification::assertSentToTimes($user, VerifyEmailNotification::class, 1);
    }

    public function test_resend_verification_does_not_notify_an_already_verified_user(): void
    {
        Notification::fake();

        $user = User::factory()->create(); // already verified
        $user->assignRole('user');

        $this->actingAs($user)
            ->post(route('verification.send'))
            ->assertRedirect(route('dashboard'));

        Notification::assertNothingSent();
    }

    /**
     * routes/web.php applies throttle:6,1 to verification.send independently
     * of the register-action rate limit — this proves the route-level
     * middleware itself is actually enforced, not just declared.
     */
    public function test_resend_verification_is_rate_limited(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->create();
        $user->assignRole('user');

        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($user)->post(route('verification.send'));
        }

        $this->actingAs($user)->post(route('verification.send'))->assertStatus(429);
    }

    public function test_guest_cannot_trigger_resend_verification(): void
    {
        $this->post(route('verification.send'))->assertRedirect(route('login'));
    }

    /**
     * Alpha hotfix: the notice page must visually match the shared
     * Kolehchi guest/auth background (same asset/overlay as
     * resources/views/layouts/guest.blade.php) instead of a plain white
     * page. This also pins the resend/logout forms still being present
     * and pointed at the correct routes after the markup change.
     */
    public function test_verification_notice_page_uses_the_shared_guest_background_and_keeps_its_actions(): void
    {
        $user = User::factory()->unverified()->create();
        $user->assignRole('user');

        $response = $this->actingAs($user)->get(route('verification.notice'));

        $response->assertOk();
        $response->assertSee('images/landing/reference/hero-composite.jpg', false);
        $response->assertSee(route('verification.send'), false);
        $response->assertSee(route('logout'), false);
    }
}
