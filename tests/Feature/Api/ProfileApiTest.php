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
