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
                'phone' => '+16045550111',
            ]);

        $response->assertOk();
        $this->assertDatabaseHas('profiles', [
            'user_id' => $user->id,
            'display_name' => 'کاربر جدید',
            'city' => 'Vancouver',
        ]);
        $this->assertSame('+16045550111', $user->fresh()->phone);
    }

    /**
     * اگر نوشتن Profile (مرحله دوم Transaction) شکست بخورد، تغییرات User
     * (مرحله اول، مثل Phone) هم باید Rollback شوند — نه این‌که User
     * به‌روزرسانی‌شده باقی بماند در حالی که Profile به‌روزرسانی نشده است.
     */
    public function test_update_profile_rolls_back_user_changes_when_transaction_fails(): void
    {
        $this->withoutExceptionHandling();

        $user = User::factory()->create(['phone' => null]);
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
                    'phone' => '+16045550122',
                ]);
        } catch (\Throwable $e) {
            $thrown = $e;
        }

        $this->assertInstanceOf(\RuntimeException::class, $thrown);
        $this->assertNull($user->fresh()->phone, 'Phone نباید تغییر کرده باشد چون Transaction Rollback شد.');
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
     * Phase 20 Hardening، مورد ۴B: قبلاً /me/profile، /me/privacy و
     * /me/avatar بیرون از Middleware account.active بودند — Token معتبر
     * یک کاربر Suspended/Banned می‌توانست phone را null کند و بدین ترتیب
     * Uniqueness (phone_hash) را دور بزند و با یک حساب تازه دوباره ثبت‌نام
     * کند. این تست تأیید می‌کند نوشتن روی این مسیرها اکنون برای حساب
     * غیرفعال رد می‌شود، در حالی که GET /me (صرفاً مشاهده) همچنان کار می‌کند.
     */
    public function test_suspended_user_cannot_update_profile(): void
    {
        $user = User::factory()->suspended()->create(['phone' => '+16045550199']);
        $user->assignRole('user');

        $response = $this->withHeaders($this->authHeader($user))
            ->patchJson('/api/v1/me/profile', [
                'display_name' => 'تلاش برای دور زدن',
                'phone' => null,
            ]);

        $response->assertStatus(403);
        $this->assertSame('+16045550199', $user->fresh()->phone, 'Phone نباید حذف شده باشد.');
    }

    public function test_banned_user_cannot_update_profile(): void
    {
        $user = User::factory()->banned()->create(['phone' => '+16045550188']);
        $user->assignRole('user');

        $response = $this->withHeaders($this->authHeader($user))
            ->patchJson('/api/v1/me/profile', [
                'display_name' => 'تلاش برای دور زدن',
                'phone' => null,
            ]);

        $response->assertStatus(403);
        $this->assertSame('+16045550188', $user->fresh()->phone, 'Phone نباید حذف شده باشد.');
    }

    public function test_suspended_user_cannot_update_privacy(): void
    {
        $user = User::factory()->suspended()->create();
        $user->assignRole('user');

        $response = $this->withHeaders($this->authHeader($user))
            ->patchJson('/api/v1/me/privacy', [
                'show_phone' => true,
                'show_telegram' => true,
                'contact_preference' => 'both',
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
