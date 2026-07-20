<?php

namespace Tests\Feature\Advertisement;

use App\Http\Livewire\Advertisements\MyAdvertisements;
use App\Models\Advertisement;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 2 Slice 6 — پوشش صفحه احرازهویت‌شده «آگهی‌های من». این Component
 * هیچ منطق مالکیت/دیدپذیری خودش ندارد (رجوع به docblock MyAdvertisements)
 * — این تست تمرکزش روی سیم‌کشی UI و مرزهای امنیتی (هرگز آگهی کاربر دیگر،
 * حتی برای Staff) است.
 */
class MyAdvertisementsUiTest extends TestCase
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
        $this->get('/my-advertisements')->assertRedirect('/login');
    }

    public function test_unverified_user_is_redirected_to_verification_notice(): void
    {
        $user = User::factory()->unverified()->create();
        $user->assignRole('user');

        $this->actingAs($user)->get('/my-advertisements')->assertRedirect(route('verification.notice'));
    }

    public function test_suspended_user_cannot_access_the_page(): void
    {
        $user = User::factory()->suspended()->create();
        $user->assignRole('user');

        $this->actingAs($user)->get('/my-advertisements')->assertForbidden();
    }

    public function test_banned_user_cannot_access_the_page(): void
    {
        $user = User::factory()->banned()->create();
        $user->assignRole('user');

        $this->actingAs($user)->get('/my-advertisements')->assertForbidden();
    }

    // -----------------------------------------------------------------
    // مالکیت
    // -----------------------------------------------------------------

    public function test_owner_sees_all_their_own_advertisement_statuses(): void
    {
        $user = $this->makeUser();

        Advertisement::factory()->for($user)->create(['title' => 'Pending Ad', 'status' => Advertisement::STATUS_PENDING_REVIEW]);
        Advertisement::factory()->for($user)->published()->create(['title' => 'Published Ad']);
        Advertisement::factory()->for($user)->create(['title' => 'Rejected Ad', 'status' => Advertisement::STATUS_REJECTED]);
        Advertisement::factory()->for($user)->create(['title' => 'Suspended Ad', 'status' => Advertisement::STATUS_SUSPENDED]);
        Advertisement::factory()->for($user)->expired()->create(['title' => 'Expired Ad']);
        Advertisement::factory()->for($user)->create(['title' => 'Archived Ad', 'status' => Advertisement::STATUS_ARCHIVED]);

        $component = Livewire::actingAs($user)->test(MyAdvertisements::class);

        $component->assertSee('Pending Ad')->assertSee(__('advertisements.status_pending_review'));
        $component->assertSee('Published Ad')->assertSee(__('advertisements.status_published'));
        $component->assertSee('Rejected Ad')->assertSee(__('advertisements.status_rejected'));
        $component->assertSee('Suspended Ad')->assertSee(__('advertisements.status_suspended'));
        $component->assertSee('Expired Ad')->assertSee(__('advertisements.status_expired'));
        $component->assertSee('Archived Ad')->assertSee(__('advertisements.status_archived'));
    }

    public function test_owner_does_not_see_another_users_advertisements(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();

        Advertisement::factory()->for($user)->published()->create(['title' => 'My Own Ad']);
        Advertisement::factory()->for($other)->published()->create(['title' => 'Someone Elses Ad']);

        Livewire::actingAs($user)->test(MyAdvertisements::class)
            ->assertSee('My Own Ad')
            ->assertDontSee('Someone Elses Ad');
    }

    public function test_admin_viewing_my_advertisements_sees_only_their_own_ads(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $other = $this->makeUser();

        Advertisement::factory()->for($admin)->published()->create(['title' => 'Admins Own Ad']);
        Advertisement::factory()->for($other)->create(['title' => 'Other Pending Ad', 'status' => Advertisement::STATUS_PENDING_REVIEW]);

        Livewire::actingAs($admin)->test(MyAdvertisements::class)
            ->assertSee('Admins Own Ad')
            ->assertDontSee('Other Pending Ad');
    }

    // -----------------------------------------------------------------
    // دلیل رد/تعلیق
    // -----------------------------------------------------------------

    public function test_rejection_reason_is_visible_to_the_owner(): void
    {
        $user = $this->makeUser();
        Advertisement::factory()->for($user)->create([
            'title' => 'Rejected With Reason',
            'status' => Advertisement::STATUS_REJECTED,
            'rejection_reason' => 'Missing route details',
        ]);

        Livewire::actingAs($user)->test(MyAdvertisements::class)
            ->assertSee('Missing route details');
    }

    public function test_suspension_reason_is_visible_to_the_owner(): void
    {
        $user = $this->makeUser();
        Advertisement::factory()->for($user)->create([
            'title' => 'Suspended With Reason',
            'status' => Advertisement::STATUS_SUSPENDED,
            'rejection_reason' => 'Reported by another user',
        ]);

        Livewire::actingAs($user)->test(MyAdvertisements::class)
            ->assertSee('Reported by another user');
    }

    public function test_another_users_rejection_reason_never_leaks(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();

        Advertisement::factory()->for($other)->create([
            'title' => 'Other Users Rejected Ad',
            'status' => Advertisement::STATUS_REJECTED,
            'rejection_reason' => 'Sensitive reason for the other user only',
        ]);

        Livewire::actingAs($user)->test(MyAdvertisements::class)
            ->assertDontSee('Sensitive reason for the other user only');
    }

    // -----------------------------------------------------------------
    // نمای عمومی
    // -----------------------------------------------------------------

    public function test_public_view_link_shown_only_for_publicly_visible_advertisement(): void
    {
        $user = $this->makeUser();
        $visible = Advertisement::factory()->for($user)->published()->create(['title' => 'Visible Ad', 'expires_at' => null]);
        $pending = Advertisement::factory()->for($user)->create(['title' => 'Pending Ad', 'status' => Advertisement::STATUS_PENDING_REVIEW]);

        $response = $this->actingAs($user)->get('/my-advertisements');

        $response->assertOk();
        // اشاره دقیق به href با گیومه بسته: از Slice 8 هر دو آگهی (حتی
        // Pending) یک پیوند «ویرایش» با آدرس /advertisements/{id}/edit هم
        // دارند که با /advertisements/{id} پیشوند مشترک دارد — بدون گیومه
        // بسته، assertDontSee به‌اشتباه با همان پیوند ویرایش تداخل می‌کند.
        $response->assertSee('href="'.route('advertisements.show', $visible).'"', false);
        $response->assertDontSee('href="'.route('advertisements.show', $pending).'"', false);
    }

    // -----------------------------------------------------------------
    // رندر صفحه / RTL / Pagination
    // -----------------------------------------------------------------

    public function test_page_renders_successfully_with_rtl_layout(): void
    {
        $user = $this->makeUser();

        $response = $this->actingAs($user)->get('/my-advertisements');

        $response->assertOk();
        $response->assertSee('dir="rtl"', false);
        $response->assertSeeText(__('advertisements.my_ads_title'));
    }

    public function test_shows_empty_state_when_user_has_no_advertisements(): void
    {
        $user = $this->makeUser();

        Livewire::actingAs($user)->test(MyAdvertisements::class)
            ->assertSee(__('advertisements.my_ads_empty'));
    }

    public function test_pagination_when_enough_advertisements_exist(): void
    {
        $user = $this->makeUser();

        for ($i = 1; $i <= 11; $i++) {
            Advertisement::factory()->for($user)->published()->create([
                'title' => "My Ad number {$i}",
                'created_at' => now()->subMinutes($i),
            ]);
        }

        $component = Livewire::actingAs($user)->test(MyAdvertisements::class);

        $component->assertSee('My Ad number 1')->assertDontSee('My Ad number 11');

        $component->call('gotoPage', 2)->assertSee('My Ad number 11');
    }
}
