<?php

namespace Tests\Feature\Api;

use App\Models\Profile;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * پوشش رفع اشکال Revision 4 مورد ۴: تراکنش اتمی Profile/Avatar در API و
 * جلوگیری از Orphan File — معادل API برای الگویی که در Revision 3 برای
 * نسخه وب (App\Http\Livewire\Profile\EditProfile) پیاده شد. رجوع به
 * REVIEW_FIXES_R4.md مورد ۴ برای تحلیل کامل.
 * وضعیت اجرا: Not Executed — رجوع به TEST_PLAN_R4.md.
 */
class ProfileApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function authHeader(User $user): array
    {
        $token = $user->createToken('test')->plainTextToken;

        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_update_profile_succeeds_for_user_without_existing_profile_row(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        // عمداً هیچ Profile از قبل ساخته نشده — باید updateOrCreate آن را بسازد.

        $response = $this->withHeaders($this->authHeader($user))
            ->patchJson('/api/v1/me/profile', [
                'display_name' => 'کاربر جدید',
                'city' => 'Vancouver',
                'country_code' => 'CA',
            ]);

        $response->assertOk();
        $this->assertDatabaseHas('profiles', [
            'user_id' => $user->id,
            'display_name' => 'کاربر جدید',
            'city' => 'Vancouver',
        ]);
    }

    public function test_update_profile_saves_optional_address(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        Profile::factory()->create(['user_id' => $user->id]);

        $response = $this->withHeaders($this->authHeader($user))
            ->patchJson('/api/v1/me/profile', [
                'display_name' => 'کاربر',
                'address' => '123 Main St, Unit 4',
            ]);

        $response->assertOk();
        $this->assertDatabaseHas('profiles', [
            'user_id' => $user->id,
            'address' => '123 Main St, Unit 4',
        ]);
    }

    /**
     * قرارداد محصول تازه: email/phone فیلدهای امنیتی/هویتی حساب‌اند —
     * این Endpoint دیگر هیچ‌گاه آن‌ها را نمی‌پذیرد. اگر یک Client صریحاً
     * phone/email را در بدنهٔ درخواست بفرستد، باید با خطای Validation رد
     * شود، نه این‌که بی‌صدا نادیده گرفته یا اعمال شود.
     */
    public function test_update_profile_rejects_a_submitted_phone_change(): void
    {
        $user = User::factory()->create(['phone' => '+16045550100']);
        $user->assignRole('user');

        $response = $this->withHeaders($this->authHeader($user))
            ->patchJson('/api/v1/me/profile', [
                'display_name' => 'کاربر',
                'phone' => '+16045559999',
            ]);

        $response->assertStatus(422);
        $response->assertJsonStructure(['error' => ['fields' => ['phone']]]);
        $this->assertSame('+16045550100', $user->fresh()->phone, 'Phone نباید تغییر کرده باشد.');
    }

    public function test_update_profile_rejects_a_submitted_email_change(): void
    {
        $user = User::factory()->create(['email' => 'original@example.test']);
        $user->assignRole('user');

        $response = $this->withHeaders($this->authHeader($user))
            ->patchJson('/api/v1/me/profile', [
                'display_name' => 'کاربر',
                'email' => 'changed@example.test',
            ]);

        $response->assertStatus(422);
        $response->assertJsonStructure(['error' => ['fields' => ['email']]]);
        $this->assertSame('original@example.test', $user->fresh()->email, 'Email نباید تغییر کرده باشد.');
    }

    /**
     * اگر نوشتن Profile (تنها نوشتن این Endpoint اکنون، چون phone/email
     * دیگر اینجا نوشته نمی‌شوند) شکست بخورد، هیچ تغییری نباید اعمال شده
     * باقی بماند.
     */
    public function test_update_profile_rolls_back_when_transaction_fails(): void
    {
        $this->withoutExceptionHandling();

        $user = User::factory()->create();
        $user->assignRole('user');
        Profile::factory()->create(['user_id' => $user->id, 'display_name' => 'نام قبلی']);

        DB::shouldReceive('transaction')
            ->once()
            ->andThrow(new \RuntimeException('simulated database failure'));

        $thrown = null;

        try {
            $this->withHeaders($this->authHeader($user))
                ->patchJson('/api/v1/me/profile', [
                    'display_name' => 'نام جدید',
                ]);
        } catch (\Throwable $e) {
            $thrown = $e;
        }

        $this->assertInstanceOf(\RuntimeException::class, $thrown);
        $this->assertSame(
            'نام قبلی',
            Profile::where('user_id', $user->id)->firstOrFail()->display_name
        );
    }

    public function test_upload_avatar_deletes_old_avatar_after_successful_save(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $user->assignRole('user');
        $oldPath = 'avatars/old-api-avatar.jpg';
        Storage::disk('public')->put($oldPath, 'fake-old-content');
        Profile::factory()->create(['user_id' => $user->id, 'avatar_path' => $oldPath]);

        $response = $this->withHeaders($this->authHeader($user))
            ->postJson('/api/v1/me/avatar', [
                'avatar' => UploadedFile::fake()->image('new-api-avatar.jpg'),
            ]);

        $response->assertOk();
        Storage::disk('public')->assertMissing($oldPath);

        $newPath = $user->fresh()->profile->avatar_path;
        $this->assertNotNull($newPath);
        $this->assertNotEquals($oldPath, $newPath);
        Storage::disk('public')->assertExists($newPath);
    }

    public function test_upload_avatar_creates_profile_row_via_update_or_create_when_missing(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $user->assignRole('user');
        // عمداً هیچ Profile از قبل وجود ندارد.

        $response = $this->withHeaders($this->authHeader($user))
            ->postJson('/api/v1/me/avatar', [
                'avatar' => UploadedFile::fake()->image('first-avatar.jpg'),
            ]);

        $response->assertOk();
        $this->assertNotNull($user->fresh()->profile);
        Storage::disk('public')->assertExists($user->fresh()->profile->avatar_path);
    }

    /**
     * اگر نوشتن دیتابیس (updateOrCreate روی Profile) شکست بخورد، فایل
     * تازه‌آپلودشده باید فوراً پاک شود (بدون فایل یتیمی روی Storage)، و
     * فایل قدیمی باید دست‌نخورده باقی بماند.
     */
    public function test_upload_avatar_deletes_newly_uploaded_file_and_leaves_old_file_untouched_when_transaction_fails(): void
    {
        $this->withoutExceptionHandling();

        Storage::fake('public');

        $user = User::factory()->create();
        $user->assignRole('user');
        $oldPath = 'avatars/old-api-avatar-2.jpg';
        Storage::disk('public')->put($oldPath, 'fake-old-content');
        Profile::factory()->create(['user_id' => $user->id, 'avatar_path' => $oldPath]);

        DB::shouldReceive('transaction')
            ->once()
            ->andThrow(new \RuntimeException('simulated database failure'));

        $thrown = null;

        try {
            $this->withHeaders($this->authHeader($user))
                ->postJson('/api/v1/me/avatar', [
                    'avatar' => UploadedFile::fake()->image('new-api-avatar-2.jpg'),
                ]);
        } catch (\Throwable $e) {
            $thrown = $e;
        }

        $this->assertInstanceOf(\RuntimeException::class, $thrown);
        Storage::disk('public')->assertExists($oldPath);
        $this->assertCount(
            1,
            Storage::disk('public')->allFiles('avatars'),
            'فایل آواتار تازه‌آپلودشده باید بعد از شکست Transaction پاک شده باشد (بدون فایل یتیمی).'
        );
        $this->assertEquals($oldPath, $user->fresh()->profile->avatar_path, 'رکورد Profile نباید تغییر کرده باشد چون Transaction Rollback شد.');
    }

    public function test_delete_avatar_removes_file_after_successful_database_update(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $user->assignRole('user');
        $path = 'avatars/to-be-removed-api.jpg';
        Storage::disk('public')->put($path, 'fake-content');
        Profile::factory()->create(['user_id' => $user->id, 'avatar_path' => $path]);

        $response = $this->withHeaders($this->authHeader($user))
            ->deleteJson('/api/v1/me/avatar');

        $response->assertOk();
        Storage::disk('public')->assertMissing($path);
        $this->assertNull($user->fresh()->profile->avatar_path);
    }

    /**
     * اگر نوشتن دیتابیس (پاک‌کردن avatar_path) شکست بخورد، فایل روی
     * Storage نباید حذف شود — در غیر این صورت رکورد دیتابیس همچنان به
     * مسیری اشاره می‌کند که دیگر روی دیسک وجود ندارد (ناهم‌خوانی
     * دیتابیس/فایل، دقیقاً برعکس سناریوی Orphan File).
     */
    /**
     * Phase 20 Hardening، مورد ۴B: /me/profile، /me/privacy و /me/avatar
     * پشت Middleware account.active هستند — Token معتبر یک کاربر
     * Suspended/Banned هم برای نوشتن روی این مسیرها رد می‌شود، در حالی که
     * GET /me (صرفاً مشاهده) همچنان کار می‌کند. توجه: تلاش قدیمی «Phone را
     * null کردن برای دور زدن Uniqueness» که این تست قبلاً می‌سنجید اکنون
     * برای **همهٔ** کاربران (نه فقط Suspended/Banned) ساختاری غیرممکن است،
     * چون phone دیگر اصلاً بخشی از این Endpoint نیست (رجوع به
     * test_update_profile_rejects_a_submitted_phone_change).
     */
    public function test_suspended_user_cannot_update_profile(): void
    {
        $user = User::factory()->suspended()->create();
        $user->assignRole('user');

        $response = $this->withHeaders($this->authHeader($user))
            ->patchJson('/api/v1/me/profile', [
                'display_name' => 'تلاش برای دور زدن',
            ]);

        $response->assertStatus(403);
    }

    public function test_banned_user_cannot_update_profile(): void
    {
        $user = User::factory()->banned()->create();
        $user->assignRole('user');

        $response = $this->withHeaders($this->authHeader($user))
            ->patchJson('/api/v1/me/profile', [
                'display_name' => 'تلاش برای دور زدن',
            ]);

        $response->assertStatus(403);
    }

    public function test_suspended_user_cannot_update_privacy(): void
    {
        $user = User::factory()->suspended()->create();
        $user->assignRole('user');

        $response = $this->withHeaders($this->authHeader($user))
            ->patchJson('/api/v1/me/privacy', [
                'show_phone' => true,
                'show_email' => true,
            ]);

        $response->assertStatus(403);
    }

    public function test_banned_user_cannot_upload_or_delete_avatar(): void
    {
        Storage::fake('public');

        $user = User::factory()->banned()->create();
        $user->assignRole('user');

        $this->withHeaders($this->authHeader($user))
            ->postJson('/api/v1/me/avatar', ['avatar' => UploadedFile::fake()->image('evasion.jpg')])
            ->assertStatus(403);

        $this->withHeaders($this->authHeader($user))
            ->deleteJson('/api/v1/me/avatar')
            ->assertStatus(403);
    }

    public function test_suspended_user_can_still_view_own_profile_via_get_me(): void
    {
        $user = User::factory()->suspended()->create();
        $user->assignRole('user');

        $this->withHeaders($this->authHeader($user))
            ->getJson('/api/v1/me')
            ->assertOk();
    }

    /**
     * قرارداد محصول تازه: GET /me دیگر telegram_username/telegram_user_id
     * خام را افشا نمی‌کند — فقط یک وضعیت فشردهٔ متصل/غیرمتصل، با همان
     * منطق سمت وب (App\Http\Livewire\Profile\EditProfile::mount()).
     */
    public function test_get_me_does_not_expose_raw_telegram_identity_fields(): void
    {
        $user = User::factory()->create(['telegram_username' => 'someone', 'telegram_user_id' => 123456789]);
        $user->assignRole('user');

        $response = $this->withHeaders($this->authHeader($user))
            ->getJson('/api/v1/me');

        $response->assertOk();
        $response->assertJsonMissingPath('data.telegram_username');
        $response->assertJsonMissingPath('data.telegram_user_id');
    }

    public function test_get_me_reports_telegram_connected_false_when_not_linked(): void
    {
        $user = User::factory()->create(['telegram_user_id' => null]);
        $user->assignRole('user');

        $this->withHeaders($this->authHeader($user))
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.telegram_connected', false);
    }

    public function test_get_me_reports_telegram_connected_true_when_linked(): void
    {
        $user = User::factory()->create(['telegram_user_id' => 123456789]);
        $user->assignRole('user');

        $this->withHeaders($this->authHeader($user))
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.telegram_connected', true);
    }

    public function test_delete_avatar_keeps_file_on_disk_when_database_update_fails(): void
    {
        $this->withoutExceptionHandling();

        Storage::fake('public');

        $user = User::factory()->create();
        $user->assignRole('user');
        $path = 'avatars/protected-from-db-failure.jpg';
        Storage::disk('public')->put($path, 'fake-content');
        Profile::factory()->create(['user_id' => $user->id, 'avatar_path' => $path]);

        DB::shouldReceive('transaction')
            ->once()
            ->andThrow(new \RuntimeException('simulated database failure'));

        $thrown = null;

        try {
            $this->withHeaders($this->authHeader($user))
                ->deleteJson('/api/v1/me/avatar');
        } catch (\Throwable $e) {
            $thrown = $e;
        }

        $this->assertInstanceOf(\RuntimeException::class, $thrown);
        Storage::disk('public')->assertExists($path);
        $this->assertEquals($path, $user->fresh()->profile->avatar_path, 'رکورد Profile نباید تغییر کرده باشد چون Transaction Rollback شد.');
    }
}
