<?php

namespace Tests\Feature\TravelerVerification;

use App\Http\Livewire\TravelerVerifications\MyVerifications;
use App\Models\TravelerVerification;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 2 Slice 10C-A — پوشش صفحه احرازهویت‌شده «درخواست‌های احرازهویت
 * من». این Component هیچ منطق مالکیت/دیدپذیری خودش ندارد (رجوع به docblock
 * MyVerifications) — این تست تمرکزش روی سیم‌کشی UI و مرزهای امنیتی
 * (هرگز درخواست کاربر دیگر، هیچ فیلد محرمانه/reviewer-only) است.
 */
class MyVerificationsUiTest extends TestCase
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
        $this->get('/my-traveler-verifications')->assertRedirect('/login');
    }

    public function test_unverified_user_is_redirected_to_verification_notice(): void
    {
        $user = User::factory()->unverified()->create();
        $user->assignRole('user');

        $this->actingAs($user)->get('/my-traveler-verifications')->assertRedirect(route('verification.notice'));
    }

    public function test_suspended_user_cannot_access_the_page(): void
    {
        $user = User::factory()->suspended()->create();
        $user->assignRole('user');

        $this->actingAs($user)->get('/my-traveler-verifications')->assertForbidden();
    }

    public function test_banned_user_cannot_access_the_page(): void
    {
        $user = User::factory()->banned()->create();
        $user->assignRole('user');

        $this->actingAs($user)->get('/my-traveler-verifications')->assertForbidden();
    }

    // -----------------------------------------------------------------
    // مالکیت
    // -----------------------------------------------------------------

    public function test_owner_sees_all_their_own_verification_statuses(): void
    {
        $user = $this->makeUser();

        TravelerVerification::factory()->for($user)->create(['origin_city' => 'Pending City']);
        TravelerVerification::factory()->for($user)->approved()->create(['origin_city' => 'Approved City']);
        TravelerVerification::factory()->for($user)->rejected()->create(['origin_city' => 'Rejected City']);
        TravelerVerification::factory()->for($user)->expired()->create(['origin_city' => 'Expired City']);
        TravelerVerification::factory()->for($user)->cancelled()->create(['origin_city' => 'Cancelled City']);

        $component = Livewire::actingAs($user)->test(MyVerifications::class);

        $component->assertSee('Pending City')->assertSee(__('traveler_verifications.status_pending'));
        $component->assertSee('Approved City')->assertSee(__('traveler_verifications.status_approved'));
        $component->assertSee('Rejected City')->assertSee(__('traveler_verifications.status_rejected'));
        $component->assertSee('Expired City')->assertSee(__('traveler_verifications.status_expired'));
        $component->assertSee('Cancelled City')->assertSee(__('traveler_verifications.status_cancelled'));
    }

    public function test_owner_does_not_see_another_users_verification_requests(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();

        TravelerVerification::factory()->for($user)->create(['origin_city' => 'My Own City']);
        TravelerVerification::factory()->for($other)->create(['origin_city' => 'Someone Elses City']);

        Livewire::actingAs($user)->test(MyVerifications::class)
            ->assertSee('My Own City')
            ->assertDontSee('Someone Elses City');
    }

    public function test_owner_role_viewing_their_own_requests_sees_only_their_own(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $other = $this->makeUser();

        TravelerVerification::factory()->for($owner)->create(['origin_city' => 'Owners Own City']);
        TravelerVerification::factory()->for($other)->create(['origin_city' => 'Other Pending City']);

        Livewire::actingAs($owner)->test(MyVerifications::class)
            ->assertSee('Owners Own City')
            ->assertDontSee('Other Pending City');
    }

    // -----------------------------------------------------------------
    // دلیل رد
    // -----------------------------------------------------------------

    public function test_rejection_reason_is_visible_to_the_owner(): void
    {
        $user = $this->makeUser();
        TravelerVerification::factory()->for($user)->rejected()->create([
            'origin_city' => 'Rejected With Reason City',
            'rejection_reason' => 'Missing travel dates',
        ]);

        Livewire::actingAs($user)->test(MyVerifications::class)
            ->assertSee('Missing travel dates');
    }

    public function test_another_users_rejection_reason_never_leaks(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();

        TravelerVerification::factory()->for($other)->rejected()->create([
            'rejection_reason' => 'Sensitive reason for the other user only',
        ]);

        Livewire::actingAs($user)->test(MyVerifications::class)
            ->assertDontSee('Sensitive reason for the other user only');
    }

    // -----------------------------------------------------------------
    // فیلدهای محرمانه/reviewer-only
    // -----------------------------------------------------------------

    public function test_contact_phone_is_never_shown_to_the_owner(): void
    {
        $user = $this->makeUser();
        TravelerVerification::factory()->for($user)->create(['contact_phone' => '+16045551234']);

        Livewire::actingAs($user)->test(MyVerifications::class)
            ->assertDontSee('+16045551234');
    }

    // -----------------------------------------------------------------
    // رندر صفحه / RTL / Pagination
    // -----------------------------------------------------------------

    public function test_page_renders_successfully_with_rtl_layout(): void
    {
        $user = $this->makeUser();

        $response = $this->actingAs($user)->get('/my-traveler-verifications');

        $response->assertOk();
        $response->assertSee('dir="rtl"', false);
        $response->assertSeeText(__('traveler_verifications.my_requests_title'));
    }

    public function test_shows_empty_state_when_user_has_no_requests(): void
    {
        $user = $this->makeUser();

        Livewire::actingAs($user)->test(MyVerifications::class)
            ->assertSee(__('traveler_verifications.my_requests_empty'));
    }

    public function test_pagination_when_enough_requests_exist(): void
    {
        $user = $this->makeUser();

        for ($i = 1; $i <= 11; $i++) {
            TravelerVerification::factory()->for($user)->create([
                'origin_city' => "City number {$i}",
                'created_at' => now()->subMinutes($i),
            ]);
        }

        $component = Livewire::actingAs($user)->test(MyVerifications::class);

        $component->assertSee('City number 1')->assertDontSee('City number 11');

        $component->call('gotoPage', 2)->assertSee('City number 11');
    }
}
