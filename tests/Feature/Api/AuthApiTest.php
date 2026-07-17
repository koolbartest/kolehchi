<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

/**
 * پوشش رفع اشکال Revision 1: ورود API قبلاً از Auth::attempt() مبتنی بر
 * Session استفاده می‌کرد. اکنون Token بدون ایجاد Session وب صادر می‌شود و
 * کاربر suspended/banned هرگز Token دریافت نمی‌کند.
 * وضعیت اجرا: Not Executed — رجوع به TEST_PLAN.md.
 */
class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_login_issues_token_without_creating_web_session(): void
    {
        $user = User::factory()->create(['password' => bcrypt('CorrectPass123')]);
        $user->assignRole('user');

        $response = $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'CorrectPass123',
        ]);

        $response->assertOk();
        $response->assertJsonPath('success', true);
        $this->assertNotEmpty($response->json('data.token'));

        // هیچ Session Auth Guard وبی ایجاد نشده — این یک درخواست API صرفاً Stateless است.
        $this->assertGuest('web');
    }

    /**
     * پیش‌شرط سخت‌افزاری Revision 3 مورد ۱: اگر `php artisan install:api`
     * قبل از Migration اجرا نشده باشد، جدول Sanctum وجود ندارد و همه
     * تست‌های Login/Token در این فایل با خطای «جدول یافت نشد» شکست
     * می‌خورند نه با یک پیام Assertion روشن. این تست فقط یک بررسی صریح و
     * زودهنگام (Fail Fast با پیام روشن) است؛ خودش جایگزین install:api
     * واقعی نیست.
     */
    public function test_personal_access_tokens_table_exists(): void
    {
        $this->assertTrue(
            Schema::hasTable('personal_access_tokens'),
            'جدول personal_access_tokens وجود ندارد — قبل از migrate باید php artisan install:api اجرا شود (رجوع به INSTALL_LOCAL.md / INSTALL_CPANEL.md).'
        );
    }

    /**
     * صدور Token واقعی: بعد از Login موفق، یک رکورد در جدول
     * personal_access_tokens ثبت شده باشد و به کاربر صحیح متصل باشد.
     */
    public function test_successful_login_creates_a_real_personal_access_token_record(): void
    {
        $user = User::factory()->create(['password' => bcrypt('CorrectPass123')]);
        $user->assignRole('user');

        $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'CorrectPass123',
        ])->assertOk();

        $this->assertSame(1, PersonalAccessToken::where('tokenable_id', $user->id)
            ->where('tokenable_type', User::class)
            ->count());
    }

    public function test_login_rejects_invalid_credentials(): void
    {
        $user = User::factory()->create(['password' => bcrypt('CorrectPass123')]);

        $response = $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'WrongPassword',
        ]);

        $response->assertStatus(401);
        $response->assertJsonPath('success', false);
    }

    /**
     * «banned user cannot obtain API token» — رفع اشکال Revision 1.
     */
    public function test_banned_user_cannot_obtain_api_token(): void
    {
        $user = User::factory()->banned()->create(['password' => bcrypt('CorrectPass123')]);
        $user->assignRole('user');

        $response = $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'CorrectPass123',
        ]);

        $response->assertStatus(403);
        $response->assertJsonPath('success', false);
        $this->assertEmpty($response->json('data.token'));
    }

    public function test_suspended_user_cannot_obtain_api_token(): void
    {
        $user = User::factory()->suspended()->create(['password' => bcrypt('CorrectPass123')]);
        $user->assignRole('user');

        $response = $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'CorrectPass123',
        ]);

        $response->assertStatus(403);
        $response->assertJsonPath('success', false);
    }

    /**
     * Logout باید Token فعلی را واقعاً از جدول personal_access_tokens حذف
     * کند (Revocation واقعی، نه فقط پاسخ موفق بدون اثر در DB).
     */
    public function test_logout_revokes_the_current_access_token(): void
    {
        $user = User::factory()->create(['password' => bcrypt('CorrectPass123')]);
        $user->assignRole('user');

        $login = $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'CorrectPass123',
        ])->assertOk();

        $token = $login->json('data.token');
        $this->assertSame(1, PersonalAccessToken::where('tokenable_id', $user->id)->count());

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/logout')
            ->assertOk();

        $this->assertSame(0, PersonalAccessToken::where('tokenable_id', $user->id)->count());
    }

    /**
     * رفع اشکال Revision 4 مورد ۱۰: بعد از Reset موفق Password از طریق
     * API، همه Tokenهای صادرشده قبلی این کاربر (حتی از یک Device دیگر)
     * باید باطل شوند — رجوع به
     * App\Models\User::revokeAllTokensAndOtherSessions() برای تحلیل کامل.
     */
    public function test_api_password_reset_revokes_all_existing_sanctum_tokens(): void
    {
        $user = User::factory()->create(['password' => bcrypt('OldPass123')]);
        $user->assignRole('user');

        // شبیه‌سازی دو Token صادرشده از دو Device مختلف قبل از Reset.
        $user->createToken('device-one');
        $user->createToken('device-two');
        $this->assertSame(2, PersonalAccessToken::where('tokenable_id', $user->id)->count());

        $token = Password::createToken($user);

        $response = $this->postJson('/api/v1/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'NewStrongPass123',
            'password_confirmation' => 'NewStrongPass123',
        ]);

        $response->assertOk();
        $this->assertSame(0, PersonalAccessToken::where('tokenable_id', $user->id)->count());
    }
}
