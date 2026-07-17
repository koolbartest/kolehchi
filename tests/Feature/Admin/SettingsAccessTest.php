<?php

namespace Tests\Feature\Admin;

use App\Http\Livewire\Admin\SettingsManager;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * پوشش صریح دسترسی به تنظیمات (Settings Access) — رفع اشکال Revision 1:
 * تستی با این عنوان قبلاً واقعاً Settings Access را آزمایش نمی‌کرد.
 * این فایل هم Authorization صفحه، هم Whitelist سطح کلید (SettingsRegistry،
 * TD مربوط به Settings Authorization) و هم محدودیت Moderator را می‌آزماید.
 * وضعیت اجرا: Not Executed — رجوع به TEST_PLAN.md.
 */
class SettingsAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(SettingsSeeder::class);
    }

    public function test_moderator_cannot_view_settings_page(): void
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');

        $this->actingAs($moderator)->get(route('admin.settings'))->assertForbidden();
    }

    public function test_admin_can_update_general_setting_key(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        Livewire::actingAs($admin)
            ->test(SettingsManager::class)
            ->set('support_email', 'new-support@example.test')
            ->call('save');

        $this->assertEquals('new-support@example.test', Setting::value('support_email'));
    }

    /**
     * maintenance_mode یک کلید حساس است (فقط Owner/Super Admin — رجوع به
     * SettingsRegistry::EDITABLE_KEYS). Admin نباید بتواند آن را تغییر دهد،
     * حتی از طریق فرم یکسان.
     */
    public function test_admin_cannot_change_sensitive_maintenance_mode_key(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        Livewire::actingAs($admin)
            ->test(SettingsManager::class)
            ->set('support_email', (string) Setting::value('support_email'))
            ->set('maintenance_mode', true)
            ->call('save');

        $this->assertFalse((bool) Setting::value('maintenance_mode'));
    }

    public function test_super_admin_can_change_sensitive_maintenance_mode_key_with_password_confirmation(): void
    {
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        session(['auth.password_confirmed_at' => time()]);

        Livewire::actingAs($superAdmin)
            ->test(SettingsManager::class)
            ->set('support_email', (string) Setting::value('support_email'))
            ->set('maintenance_mode', true)
            ->call('save');

        $this->assertTrue((bool) Setting::value('maintenance_mode'));
    }

    /**
     * Validation اختصاصی هر کلید (Revision 3 مورد ۲): مقدار نامعتبر برای
     * support_email (نه یک ایمیل واقعی) باید رد شود، نه فقط چون خالی است.
     */
    public function test_api_rejects_invalid_email_value_for_support_email_key(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $token = $owner->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->patchJson('/api/v1/admin/settings/support_email', ['value' => 'not-an-email']);

        $response->assertStatus(422);
        $response->assertJsonPath('success', false);
    }

    /**
     * فرمت نامعتبر نام‌کاربری تلگرام (کوتاه‌تر از حداقل مجاز) باید رد شود.
     */
    public function test_api_rejects_invalid_telegram_username_format(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $token = $owner->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->patchJson('/api/v1/admin/settings/support_telegram_username', ['value' => '1a']);

        $response->assertStatus(422);
        $response->assertJsonPath('success', false);
    }

    /**
     * مقدار غیر Boolean برای maintenance_mode باید رد شود (حتی اگر actor
     * از نظر Role مجاز به تغییر این کلید باشد).
     */
    public function test_api_rejects_non_boolean_value_for_maintenance_mode(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $token = $owner->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->patchJson('/api/v1/admin/settings/maintenance_mode', [
                'value' => 'not-a-boolean',
                'current_password' => 'irrelevant',
            ]);

        $response->assertStatus(422);
    }

    /**
     * تغییر یک کلید حساس (maintenance_mode) از طریق API بدون ارسال
     * current_password باید رد شود — معادل API-محور Re-authentication
     * (Revision 3 مورد ۲).
     */
    public function test_api_rejects_sensitive_key_change_without_current_password(): void
    {
        $owner = User::factory()->create(['password' => bcrypt('CorrectPass123')]);
        $owner->assignRole('owner');
        $token = $owner->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->patchJson('/api/v1/admin/settings/maintenance_mode', ['value' => true]);

        $response->assertStatus(422);
        $this->assertFalse((bool) Setting::value('maintenance_mode'));
    }

    /**
     * current_password نادرست هم باید رد شود، حتی اگر actor مجاز به تغییر
     * این کلید از نظر Role باشد.
     */
    public function test_api_rejects_sensitive_key_change_with_wrong_current_password(): void
    {
        $owner = User::factory()->create(['password' => bcrypt('CorrectPass123')]);
        $owner->assignRole('owner');
        $token = $owner->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->patchJson('/api/v1/admin/settings/maintenance_mode', [
                'value' => true,
                'current_password' => 'WrongPassword',
            ]);

        $response->assertStatus(403);
        $this->assertFalse((bool) Setting::value('maintenance_mode'));
    }

    /**
     * current_password صحیح → تغییر باید موفق شود.
     */
    public function test_api_allows_sensitive_key_change_with_correct_current_password(): void
    {
        $owner = User::factory()->create(['password' => bcrypt('CorrectPass123')]);
        $owner->assignRole('owner');
        $token = $owner->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->patchJson('/api/v1/admin/settings/maintenance_mode', [
                'value' => true,
                'current_password' => 'CorrectPass123',
            ]);

        $response->assertOk();
        $this->assertTrue((bool) Setting::value('maintenance_mode'));
    }

    /**
     * رفع اشکال Revision 3 مورد ۲: تغییر مقدار یک کلید نباید متادیتای
     * موجود آن (group/is_public) را با مقدار پیش‌فرض بازنویسی کند.
     */
    public function test_updating_a_setting_value_preserves_existing_group_and_is_public(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $token = $owner->createToken('test')->plainTextToken;

        $before = Setting::where('key', 'support_email')->first();
        $originalGroup = $before->group;
        $originalIsPublic = $before->is_public;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->patchJson('/api/v1/admin/settings/support_email', ['value' => 'changed@example.test'])
            ->assertOk();

        $after = Setting::where('key', 'support_email')->first();
        $this->assertEquals($originalGroup, $after->group);
        $this->assertEquals($originalIsPublic, $after->is_public);
        $this->assertEquals('changed@example.test', $after->value_json);
    }

    /**
     * Whitelist سطح API: کلید خارج از SettingsRegistry::EDITABLE_KEYS
     * (مثل registration_fee_cad که فقط برای فازهای بعد Seed شده) نباید از
     * طریق Endpoint این فاز قابل تغییر باشد.
     */
    public function test_api_rejects_non_whitelisted_setting_key(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('owner');

        $token = $owner->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->patchJson('/api/v1/admin/settings/registration_fee_cad', ['value' => 999]);

        $response->assertStatus(404);
        $this->assertEquals(20, Setting::value('registration_fee_cad'));
    }

    // -----------------------------------------------------------------
    // Revision 4 مورد ۸: یکسان‌سازی Validation وب/API + Rate Limit مستقل
    // برای current_password.
    // -----------------------------------------------------------------

    /**
     * قبل از Revision 4، فرم وب فقط `max:32` روی support_telegram_username
     * اعمال می‌کرد (بدون Regex فرمت رسمی تلگرام)، در حالی که API با همان
     * مقدار را رد می‌کرد. اکنون هر دو مسیر مستقیماً SettingsRegistry::rules()
     * را صدا می‌زنند؛ این تست همان مقدار نامعتبری که API رد می‌کند
     * (`test_api_rejects_invalid_telegram_username_format` در بالا) را از
     * مسیر وب هم امتحان می‌کند تا یکسانی واقعی دو مسیر اثبات شود.
     */
    public function test_web_rejects_invalid_telegram_username_format_same_as_api(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        Livewire::actingAs($admin)
            ->test(SettingsManager::class)
            ->set('support_email', (string) Setting::value('support_email'))
            ->set('support_telegram_username', '1a')
            ->call('save')
            ->assertHasErrors(['support_telegram_username']);
    }

    public function test_web_accepts_valid_telegram_username_format_same_as_api(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        Livewire::actingAs($admin)
            ->test(SettingsManager::class)
            ->set('support_email', (string) Setting::value('support_email'))
            ->set('support_telegram_username', 'valid_username_1')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertEquals('valid_username_1', Setting::value('support_telegram_username'));
    }

    /**
     * رفع اشکال Revision 4 مورد ۸: بررسی current_password در API قبلاً
     * بدون هیچ Rate Limit مستقلی بود — تلاش‌های نامحدود برای حدس Password
     * فعلی actor ممکن بود. بعد از ۵ تلاش ناموفق پیاپی، تلاش ششم باید ۴۲۹
     * بگیرد، حتی اگر current_password ارسالی این‌بار صحیح باشد.
     */
    public function test_api_rate_limits_current_password_after_five_failed_attempts(): void
    {
        $owner = User::factory()->create(['password' => bcrypt('CorrectPass123')]);
        $owner->assignRole('owner');
        $token = $owner->createToken('test')->plainTextToken;

        for ($i = 0; $i < 5; $i++) {
            $this->withHeader('Authorization', "Bearer {$token}")
                ->patchJson('/api/v1/admin/settings/maintenance_mode', [
                    'value' => true,
                    'current_password' => 'WrongPassword',
                ])->assertStatus(403);
        }

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->patchJson('/api/v1/admin/settings/maintenance_mode', [
                'value' => true,
                'current_password' => 'CorrectPass123',
            ]);

        $response->assertStatus(429);
        $response->assertJsonPath('error.code', 'SETTING_REAUTH_RATE_LIMITED');
        $this->assertFalse((bool) Setting::value('maintenance_mode'));
    }

    /**
     * تست متقارن: تلاش‌های ناموفق کمتر از سقف نباید مانع یک درخواست
     * صحیح بعدی شوند (Limiter کاذب/بیش‌ازحد‌سخت‌گیرانه نیست) و بعد از
     * موفقیت، Limiter پاک می‌شود.
     */
    public function test_api_allows_current_password_check_after_a_few_failed_attempts_below_the_limit(): void
    {
        $owner = User::factory()->create(['password' => bcrypt('CorrectPass123')]);
        $owner->assignRole('owner');
        $token = $owner->createToken('test')->plainTextToken;

        for ($i = 0; $i < 2; $i++) {
            $this->withHeader('Authorization', "Bearer {$token}")
                ->patchJson('/api/v1/admin/settings/maintenance_mode', [
                    'value' => true,
                    'current_password' => 'WrongPassword',
                ])->assertStatus(403);
        }

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->patchJson('/api/v1/admin/settings/maintenance_mode', [
                'value' => true,
                'current_password' => 'CorrectPass123',
            ]);

        $response->assertOk();
        $this->assertTrue((bool) Setting::value('maintenance_mode'));
    }
}
