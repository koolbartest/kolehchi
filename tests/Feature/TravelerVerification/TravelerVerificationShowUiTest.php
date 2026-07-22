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
 * Phase 2 Slice 10C-C — پوشش صفحه جزئیات یک درخواست احرازهویت برای مالک
 * آن. این Component هیچ منطق Status/مالکیت خودش ندارد (رجوع به docblock
 * Show) — این تست تمرکزش روی مرزهای امنیتی (owner-only، هرگز
 * contact_phone/هویت reviewer) است. پوشش لغو (10C-D) در
 * TravelerVerificationCancelUiTest است.
 */
class TravelerVerificationShowUiTest extends TestCase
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

    // -----------------------------------------------------------------
    // دسترسی
    // -----------------------------------------------------------------

    public function test_guest_is_redirected_to_login(): void
    {
        $verification = TravelerVerification::factory()->create();

        $this->get("/traveler-verifications/{$verification->id}")->assertRedirect('/login');
    }

    public function test_owner_can_view_their_own_request(): void
    {
        $user = $this->makeUser();
        $verification = TravelerVerification::factory()->for($user)->create(['origin_city' => 'Vancouver']);

        $response = $this->actingAs($user)->get("/traveler-verifications/{$verification->id}");

        $response->assertOk();
        $response->assertSee('dir="rtl"', false);
        $response->assertSeeText('Vancouver');
    }

    public function test_another_owner_cannot_view_someone_elses_request(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();
        $verification = TravelerVerification::factory()->for($other)->create();

        $this->actingAs($user)->get("/traveler-verifications/{$verification->id}")->assertForbidden();
    }

    public function test_staff_reviewer_cannot_view_this_owner_only_page(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $user = $this->makeUser();
        $verification = TravelerVerification::factory()->for($user)->create();

        // owner role passes TravelerVerificationPolicy::view() (staff branch),
        // but this page is explicitly owner-only — see Show::mount().
        $this->actingAs($owner)->get("/traveler-verifications/{$verification->id}")->assertForbidden();
    }

    // -----------------------------------------------------------------
    // فیلدهای محرمانه/reviewer-only
    // -----------------------------------------------------------------

    public function test_contact_phone_is_never_shown(): void
    {
        $user = $this->makeUser();
        $verification = TravelerVerification::factory()->for($user)->create(['contact_phone' => '+16045551234']);

        Livewire::actingAs($user)->test(Show::class, ['travelerVerification' => $verification])
            ->assertDontSee('+16045551234');
    }

    public function test_reviewer_identity_is_never_shown(): void
    {
        $user = $this->makeUser();
        $reviewer = User::factory()->create(['name' => 'Secret Reviewer Name']);
        $verification = TravelerVerification::factory()->for($user)->rejected()->create([
            'reviewed_by' => $reviewer->id,
        ]);

        Livewire::actingAs($user)->test(Show::class, ['travelerVerification' => $verification])
            ->assertDontSee('Secret Reviewer Name');
    }

    public function test_rejection_reason_is_visible_to_the_owner(): void
    {
        $user = $this->makeUser();
        $verification = TravelerVerification::factory()->for($user)->rejected()->create([
            'rejection_reason' => 'Missing flight details',
        ]);

        Livewire::actingAs($user)->test(Show::class, ['travelerVerification' => $verification])
            ->assertSee('Missing flight details');
    }

    // -----------------------------------------------------------------
    // معماری — بدون نوشتن مستقیم روی مدل
    // -----------------------------------------------------------------

    public function test_show_component_does_not_write_to_the_model_directly(): void
    {
        $source = file_get_contents(app_path('Http/Livewire/TravelerVerifications/Show.php'));

        $this->assertStringNotContainsString('->save(', $source);
        $this->assertStringNotContainsString('->update(', $source);
        $this->assertStringNotContainsString('->forceFill(', $source);
    }
}
