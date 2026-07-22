<?php

namespace Tests\Feature\TravelerVerification;

use App\Http\Livewire\TravelerVerifications\Show;
use App\Models\TravelerVerification;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 2 Slice 10C-D — پوشش لغو یک درخواست احرازهویت pending از صفحه
 * جزئیات مالک (Show). این Component هیچ منطق مجاز بودن انتقال Status
 * خودش ندارد — همه‌چیز به TravelerVerificationService::cancel() سپرده
 * می‌شود (رجوع به docblock Show) — این تست تمرکزش روی سیم‌کشی UI (پیام
 * تأیید، دکمه فقط برای pending) و مرزهای امنیتی (هرگز لغو درخواست کاربر
 * دیگر) است، نه تکرار پوشش کامل TravelerVerificationServiceTest (Slice
 * 10A) که همه انتقال‌های نامعتبر را از قبل پوشش می‌دهد.
 */
class TravelerVerificationCancelUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function makeUser(): User
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
    }

    public function test_owner_can_cancel_a_pending_request(): void
    {
        $user = $this->makeUser();
        $verification = TravelerVerification::factory()->for($user)->create();

        Livewire::actingAs($user)->test(Show::class, ['travelerVerification' => $verification])
            ->call('cancel')
            ->assertSee(__('traveler_verifications.status_cancelled'));

        $this->assertSame(TravelerVerification::STATUS_CANCELLED, $verification->fresh()->status);
    }

    public function test_cancellation_shows_a_confirmation_message(): void
    {
        $user = $this->makeUser();
        $verification = TravelerVerification::factory()->for($user)->create();

        Livewire::actingAs($user)->test(Show::class, ['travelerVerification' => $verification])
            ->call('cancel')
            ->assertSee(__('traveler_verifications.cancel_success'));
    }

    public function test_cancel_button_is_shown_for_a_pending_request(): void
    {
        $user = $this->makeUser();
        $verification = TravelerVerification::factory()->for($user)->create();

        Livewire::actingAs($user)->test(Show::class, ['travelerVerification' => $verification])
            ->assertSee(__('traveler_verifications.cancel_button'));
    }

    public function test_cancel_button_has_a_confirmation_prompt(): void
    {
        $user = $this->makeUser();
        $verification = TravelerVerification::factory()->for($user)->create();

        $response = $this->actingAs($user)->get("/traveler-verifications/{$verification->id}");

        $response->assertSee('onclick="return confirm(', false);
    }

    // -----------------------------------------------------------------
    // انتقال‌های نامعتبر مسدود می‌شوند
    // -----------------------------------------------------------------

    public function test_cancel_button_is_not_shown_for_an_approved_request(): void
    {
        $user = $this->makeUser();
        $verification = TravelerVerification::factory()->for($user)->approved()->create();

        Livewire::actingAs($user)->test(Show::class, ['travelerVerification' => $verification])
            ->assertDontSee(__('traveler_verifications.cancel_button'));
    }

    public function test_cancel_button_is_not_shown_for_a_rejected_request(): void
    {
        $user = $this->makeUser();
        $verification = TravelerVerification::factory()->for($user)->rejected()->create();

        Livewire::actingAs($user)->test(Show::class, ['travelerVerification' => $verification])
            ->assertDontSee(__('traveler_verifications.cancel_button'));
    }

    public function test_cancel_button_is_not_shown_for_an_expired_request(): void
    {
        $user = $this->makeUser();
        $verification = TravelerVerification::factory()->for($user)->expired()->create();

        Livewire::actingAs($user)->test(Show::class, ['travelerVerification' => $verification])
            ->assertDontSee(__('traveler_verifications.cancel_button'));
    }

    public function test_cancel_button_is_not_shown_for_an_already_cancelled_request(): void
    {
        $user = $this->makeUser();
        $verification = TravelerVerification::factory()->for($user)->cancelled()->create();

        Livewire::actingAs($user)->test(Show::class, ['travelerVerification' => $verification])
            ->assertDontSee(__('traveler_verifications.cancel_button'));
    }

    public function test_calling_cancel_directly_on_an_already_rejected_request_raises_an_error(): void
    {
        $user = $this->makeUser();
        $verification = TravelerVerification::factory()->for($user)->rejected()->create();

        $this->expectException(\RuntimeException::class);

        Livewire::actingAs($user)->test(Show::class, ['travelerVerification' => $verification])
            ->call('cancel');
    }

    // -----------------------------------------------------------------
    // مالکیت
    // -----------------------------------------------------------------

    public function test_another_user_cannot_reach_someone_elses_request_to_cancel_it(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();
        $verification = TravelerVerification::factory()->for($other)->create();

        // mount() itself already blocks $user from reaching this component
        // for $other's record (403), so the cancel action is unreachable.
        $this->actingAs($user)
            ->get("/traveler-verifications/{$verification->id}")
            ->assertForbidden();

        $this->assertSame(TravelerVerification::STATUS_PENDING, $verification->fresh()->status);
    }

    // -----------------------------------------------------------------
    // معماری — بدون نوشتن مستقیم روی مدل
    // -----------------------------------------------------------------

    public function test_show_component_delegates_cancellation_to_the_service(): void
    {
        $source = file_get_contents(app_path('Http/Livewire/TravelerVerifications/Show.php'));

        $this->assertStringNotContainsString('->save(', $source);
        $this->assertStringNotContainsString('->update(', $source);
        $this->assertStringNotContainsString('->forceFill(', $source);
        $this->assertStringContainsString('$travelerVerificationService->cancel(', $source);
    }
}
