<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * پوشش رفع اشکال Revision 3 مورد ۱۴ (Mobile-first UI). این تست‌ها HTML
 * تولیدشده را برای وجود عناصر کلیدی Mobile-first (سایدبار Collapsible،
 * Card موبایل به‌جای فقط جدول، label/for) بررسی می‌کنند — نه رفتار بصری
 * واقعی مرورگر (که در این محیط بدون اجرای واقعی قابل تست نیست).
 * وضعیت اجرا: Not Executed — رجوع به TEST_PLAN.md.
 */
class MobileResponsiveUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_admin_layout_includes_collapsible_mobile_sidebar_markup(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertSee('id="admin-sidebar"', false);
        $response->assertSee('sidebarOpen', false);
        $response->assertSee('md:hidden', false);
    }

    public function test_user_management_page_renders_both_table_and_mobile_card_layout(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        User::factory()->count(2)->create()->each(fn ($u) => $u->assignRole('user'));

        $response = $this->actingAs($admin)->get(route('admin.users'));

        $response->assertOk();
        // نمای دسکتاپ (جدول، مخفی روی موبایل).
        $response->assertSee('hidden md:block', false);
        // نمای موبایل (Card، مخفی روی دسکتاپ).
        $response->assertSee('md:hidden', false);
    }

    public function test_login_form_labels_are_linked_to_inputs_via_id_and_for(): void
    {
        $response = $this->get(route('login'));

        $response->assertOk();
        $response->assertSee('for="login-email"', false);
        $response->assertSee('id="login-email"', false);
        $response->assertSee('for="login-password"', false);
        $response->assertSee('id="login-password"', false);
    }

    public function test_register_form_labels_are_linked_to_inputs_via_id_and_for(): void
    {
        $response = $this->get(route('register'));

        $response->assertOk();
        foreach (['name', 'email', 'phone', 'password', 'password-confirmation'] as $field) {
            $response->assertSee("for=\"register-{$field}\"", false);
            $response->assertSee("id=\"register-{$field}\"", false);
        }
    }
}
