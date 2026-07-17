<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * پوشش Revision 4 مورد ۷ (Email Verification اجباری روی Admin API) و
 * مورد ۱۳ (گروه‌بندی صحیح Search+Status و محدودیت per_page روی
 * Api\Admin\UserController و Api\Admin\AuditLogController).
 * وضعیت اجرا: Not Executed — رجوع به TEST_PLAN_R4.md.
 */
class AdminApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(SettingsSeeder::class);
    }

    private function tokenFor(User $user): string
    {
        return $user->createToken('test')->plainTextToken;
    }

    /**
     * کاربر Staff با نقش معتبر (از admin.staff عبور می‌کند) اما ایمیل
     * تأییدنشده — باید ۴۰۳ بگیرد، نه ۲۰۰.
     */
    public function test_unverified_staff_user_gets_403_on_admin_users_endpoint(): void
    {
        $admin = User::factory()->unverified()->create();
        $admin->assignRole('admin');

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($admin))
            ->getJson('/api/v1/admin/users');

        $response->assertStatus(403);
        $response->assertJsonPath('success', false);
    }

    public function test_unverified_staff_user_gets_403_on_admin_settings_endpoint(): void
    {
        $superAdmin = User::factory()->unverified()->create();
        $superAdmin->assignRole('super_admin');

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($superAdmin))
            ->getJson('/api/v1/admin/settings');

        $response->assertStatus(403);
        $response->assertJsonPath('success', false);
    }

    public function test_unverified_staff_user_gets_403_on_admin_audit_logs_endpoint(): void
    {
        $owner = User::factory()->unverified()->create();
        $owner->assignRole('owner');

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($owner))
            ->getJson('/api/v1/admin/audit-logs');

        $response->assertStatus(403);
        $response->assertJsonPath('success', false);
    }

    /**
     * تست متقارن: Staff با ایمیل تأییدشده باید بتواند مسیرهای Admin API
     * را ببیند (تا اطمینان یابیم verified واقعاً فقط کاربران تأییدنشده
     * را رد می‌کند، نه همه را).
     */
    public function test_verified_staff_user_can_access_admin_users_endpoint(): void
    {
        $admin = User::factory()->create(); // فکتوری پیش‌فرض: email_verified_at پر است.
        $admin->assignRole('admin');

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($admin))
            ->getJson('/api/v1/admin/users');

        $response->assertOk();
    }

    // -----------------------------------------------------------------
    // Revision 4 مورد ۱۳: گروه‌بندی صحیح Search+Status.
    // -----------------------------------------------------------------

    /**
     * سناریوی دقیق باگ قبلی: بدون گروه‌بندی صحیح در Closure، SQL نهایی
     * به‌صورت `name LIKE ? OR (email LIKE ? AND status = ?)` تفسیر
     * می‌شد — یعنی کاربری که فقط از نظر نام مطابقت داشت (مستقل از
     * Status) هم در نتیجه فیلترشده با Status ظاهر می‌شد. این تست دقیقاً
     * سه کاربر می‌سازد که فقط ترکیب صحیح (نام/ایمیل AND وضعیت) باید یک
     * نتیجه برگرداند.
     */
    public function test_admin_users_search_and_status_filter_combine_with_and_not_or(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        // مطابق Search («Zed») اما Status اشتباه — با گروه‌بندی صحیح نباید برگردد.
        User::factory()->create(['name' => 'Zed Active User', 'status' => User::STATUS_ACTIVE]);

        // مطابق Status («suspended») اما اصلاً مطابق Search نیست — نباید برگردد.
        User::factory()->create(['name' => 'No Match Here', 'status' => User::STATUS_SUSPENDED]);

        // مطابق هر دو — تنها رکوردی که باید برگردد.
        $expected = User::factory()->create(['name' => 'Zed Suspended User', 'status' => User::STATUS_SUSPENDED]);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($admin))
            ->getJson('/api/v1/admin/users?search=Zed&status=suspended');

        $response->assertOk();

        $ids = collect($response->json('data'))->pluck('id');

        $this->assertTrue($ids->contains($expected->id));
        $this->assertSame(1, $ids->count(), 'فقط رکوردی که هم Search و هم Status را هم‌زمان برآورده می‌کند باید برگردد.');
    }

    // -----------------------------------------------------------------
    // Revision 4 مورد ۱۳: محدودیت per_page (حداقل ۱، حداکثر ۱۰۰).
    // -----------------------------------------------------------------

    public function test_admin_users_per_page_is_clamped_to_one_hundred_maximum(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        User::factory()->count(105)->create();

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($admin))
            ->getJson('/api/v1/admin/users?per_page=99999');

        $response->assertOk();
        $this->assertCount(100, $response->json('data'));
    }

    public function test_admin_users_per_page_is_clamped_to_one_minimum(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        User::factory()->count(5)->create();

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($admin))
            ->getJson('/api/v1/admin/users?per_page=0');

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
    }

    public function test_audit_logs_per_page_is_clamped_to_one_hundred_maximum(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('owner');

        $auditLog = app(\App\Services\AuditLogService::class);
        for ($i = 0; $i < 105; $i++) {
            $auditLog->log($owner, 'test.bulk_entry', User::class, $owner->id, [], []);
        }

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($owner))
            ->getJson('/api/v1/admin/audit-logs?per_page=99999');

        $response->assertOk();
        $this->assertCount(100, $response->json('data'));
    }

    public function test_audit_logs_per_page_is_clamped_to_one_minimum(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('owner');

        $auditLog = app(\App\Services\AuditLogService::class);
        for ($i = 0; $i < 5; $i++) {
            $auditLog->log($owner, 'test.bulk_entry', User::class, $owner->id, [], []);
        }

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($owner))
            ->getJson('/api/v1/admin/audit-logs?per_page=-5');

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
    }
}
