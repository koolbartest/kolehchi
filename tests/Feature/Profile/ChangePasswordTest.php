<?php

namespace Tests\Feature\Profile;

use App\Http\Livewire\Profile\ChangePassword;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * پوشش Revision 4 مورد ۱۰: بعد از تغییر موفق Password از پنل پروفایل،
 * همه Sanctum Token های کاربر و Session های *دیگر* او باید باطل شوند.
 * رجوع به تحلیل کامل تصمیم در docblock App\Models\User::revokeAllTokensAndOtherSessions().
 *
 * توجه (وضعیت اجرا: Not Executed — رجوع به TEST_PLAN_R4.md): محیط تست
 * این پروژه طبق phpunit.xml با SESSION_DRIVER=array اجرا می‌شود (استاندارد
 * برای سرعت تست)، یعنی هیچ‌کدام از درخواست‌های همین فایل تست هرگز واقعاً
 * یک ردیف در جدول sessions نمی‌نویسند. به همین دلیل، برای آزمایش واقعی
 * منطق حذف («Session های دیگر پاک شوند»)، یک ردیف شبیه‌سازی‌شده مستقیماً
 * با DB::table('sessions')->insert() ساخته می‌شود — دقیقاً همان الگویی که
 * در Production با SESSION_DRIVER=database واقعاً اتفاق می‌افتد. این فایل
 * ادعای جداگانه‌ای درباره «دست‌نخوردن Session فعلی» نمی‌کند، چون تحت
 * SESSION_DRIVER=array اصلاً مفهوم «ردیف Session فعلی» در تست وجود ندارد؛
 * آن بخش از رفتار صرفاً در سطح استدلال منطقی کد (رجوع به docblock مدل)
 * مستند شده، نه با یک Assertion مستقل قابل اجرا در این محیط.
 */
class ChangePasswordTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_changing_password_updates_the_hash(): void
    {
        $user = User::factory()->create(['password' => bcrypt('OldPass123')]);
        $user->assignRole('user');

        Livewire::actingAs($user)
            ->test(ChangePassword::class)
            ->set('current_password', 'OldPass123')
            ->set('password', 'NewStrongPass123')
            ->set('password_confirmation', 'NewStrongPass123')
            ->call('update')
            ->assertHasNoErrors();

        $this->assertTrue(Hash::check('NewStrongPass123', $user->fresh()->password));
    }

    public function test_changing_password_revokes_all_existing_sanctum_tokens(): void
    {
        $user = User::factory()->create(['password' => bcrypt('OldPass123')]);
        $user->assignRole('user');
        $user->createToken('device-one');
        $user->createToken('device-two');
        $this->assertSame(2, PersonalAccessToken::where('tokenable_id', $user->id)->count());

        Livewire::actingAs($user)
            ->test(ChangePassword::class)
            ->set('current_password', 'OldPass123')
            ->set('password', 'NewStrongPass123')
            ->set('password_confirmation', 'NewStrongPass123')
            ->call('update')
            ->assertHasNoErrors();

        $this->assertSame(0, PersonalAccessToken::where('tokenable_id', $user->id)->count());
    }

    public function test_changing_password_deletes_other_web_session_rows(): void
    {
        $user = User::factory()->create(['password' => bcrypt('OldPass123')]);
        $user->assignRole('user');

        DB::table('sessions')->insert([
            'id' => 'other-device-session-id',
            'user_id' => $user->id,
            'ip_address' => '203.0.113.9',
            'user_agent' => 'other-device',
            'payload' => base64_encode('irrelevant'),
            'last_activity' => now()->timestamp,
        ]);

        Livewire::actingAs($user)
            ->test(ChangePassword::class)
            ->set('current_password', 'OldPass123')
            ->set('password', 'NewStrongPass123')
            ->set('password_confirmation', 'NewStrongPass123')
            ->call('update')
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('sessions', ['id' => 'other-device-session-id']);
    }

    public function test_changing_password_with_wrong_current_password_does_not_revoke_tokens(): void
    {
        $user = User::factory()->create(['password' => bcrypt('OldPass123')]);
        $user->assignRole('user');
        $user->createToken('device-one');

        Livewire::actingAs($user)
            ->test(ChangePassword::class)
            ->set('current_password', 'WrongPassword')
            ->set('password', 'NewStrongPass123')
            ->set('password_confirmation', 'NewStrongPass123')
            ->call('update')
            ->assertHasErrors(['current_password']);

        $this->assertSame(1, PersonalAccessToken::where('tokenable_id', $user->id)->count());
    }
}
