<?php

namespace Tests\Feature\Profile;

use App\Http\Livewire\Profile\EditProfile;
use App\Models\Profile;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * پوشش PROF-001. وضعیت اجرا: Not Executed — رجوع به TEST_PLAN.md.
 */
class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_authenticated_user_can_update_profile(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        Profile::factory()->create(['user_id' => $user->id]);

        Livewire::actingAs($user)
            ->test(EditProfile::class)
            ->set('display_name', 'نام جدید')
            ->set('city', 'Burnaby')
            ->set('country_code', 'CA')
            ->set('phone', '+16045550123')
            ->set('telegram_username', 'sample_user_1')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('profiles', ['user_id' => $user->id, 'display_name' => 'نام جدید', 'city' => 'Burnaby']);
        $this->assertEquals('+16045550123', $user->fresh()->phone);
    }

    public function test_uploading_new_avatar_deletes_old_avatar_file(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $user->assignRole('user');
        $oldPath = 'avatars/old-avatar.jpg';
        Storage::disk('public')->put($oldPath, 'fake-old-content');
        Profile::factory()->create(['user_id' => $user->id, 'avatar_path' => $oldPath]);

        Livewire::actingAs($user)
            ->test(EditProfile::class)
            ->set('display_name', 'کاربر')
            ->set('avatar', UploadedFile::fake()->image('new-avatar.jpg'))
            ->call('save')
            ->assertHasNoErrors();

        Storage::disk('public')->assertMissing($oldPath);

        $newPath = $user->fresh()->profile->avatar_path;
        $this->assertNotNull($newPath);
        $this->assertNotEquals($oldPath, $newPath);
        Storage::disk('public')->assertExists($newPath);
    }

    /**
     * رفع اشکال Revision 3 مورد ۱۱: اگر Transaction دیتابیس (ذخیره
     * User/Profile) شکست بخورد، فایل آواتار تازه‌آپلودشده باید پاک شود —
     * نباید هیچ فایل یتیمی روی Storage بماند. اینجا شکست Transaction با
     * Mock کردن مستقیم DB::transaction شبیه‌سازی می‌شود (بدون نیاز به یک
     * سناریوی واقعی Race Condition در دیتابیس).
     */
    public function test_failed_transaction_deletes_newly_uploaded_avatar_and_leaves_old_file_untouched(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $user->assignRole('user');
        $oldPath = 'avatars/old-avatar.jpg';
        Storage::disk('public')->put($oldPath, 'fake-old-content');
        Profile::factory()->create(['user_id' => $user->id, 'avatar_path' => $oldPath]);

        DB::shouldReceive('transaction')
            ->once()
            ->andThrow(new \RuntimeException('simulated database failure'));

        // به‌جای $this->expectException() (که اجرای تست را بلافاصله بعد
        // از Exception متوقف می‌کند و اجازه بررسی وضعیت Storage بعد از آن
        // را نمی‌دهد)، Exception عمداً دستی گرفته می‌شود تا هم رخ‌دادن
        // واقعی آن تأیید شود و هم اثر جانبی آن (پاک‌شدن فایل یتیمی، دست‌
        // نخوردن فایل قدیمی) بعد از آن سنجیده شود.
        $thrown = null;

        try {
            Livewire::actingAs($user)
                ->test(EditProfile::class)
                ->set('display_name', 'کاربر')
                ->set('avatar', UploadedFile::fake()->image('new-avatar.jpg'))
                ->call('save');
        } catch (\Throwable $e) {
            $thrown = $e;
        }

        $this->assertInstanceOf(\RuntimeException::class, $thrown);

        // فایل جدید (که قبل از Transaction آپلود شده بود) باید پاک شده باشد؛
        // یعنی در پوشه avatars فقط همان فایل قدیمی باید باقی مانده باشد،
        // نه فایل قدیمی + یک فایل یتیمی جدید.
        $freshProfile = $user->fresh()->profile;
        Storage::disk('public')->assertExists($oldPath);
        $this->assertCount(
            1,
            Storage::disk('public')->allFiles('avatars'),
            'فایل آواتار تازه‌آپلودشده باید بعد از شکست Transaction پاک شده باشد (بدون فایل یتیمی).'
        );
        $this->assertEquals($oldPath, $freshProfile->avatar_path, 'رکورد Profile نباید تغییر کرده باشد چون Transaction Rollback شد.');
    }

    public function test_removing_avatar_deletes_the_file_from_storage(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $user->assignRole('user');
        $path = 'avatars/to-be-removed.jpg';
        Storage::disk('public')->put($path, 'fake-content');
        Profile::factory()->create(['user_id' => $user->id, 'avatar_path' => $path]);

        Livewire::actingAs($user)
            ->test(EditProfile::class)
            ->call('removeAvatar');

        Storage::disk('public')->assertMissing($path);
        $this->assertNull($user->fresh()->profile->avatar_path);
    }

    public function test_duplicate_telegram_username_is_rejected(): void
    {
        $existing = User::factory()->create(['telegram_username' => 'taken_username']);
        $user = User::factory()->create();
        $user->assignRole('user');
        Profile::factory()->create(['user_id' => $user->id]);

        Livewire::actingAs($user)
            ->test(EditProfile::class)
            ->set('display_name', 'کاربر')
            ->set('telegram_username', 'taken_username')
            ->set('contact_preference', 'telegram')
            ->call('save')
            ->assertHasErrors(['telegram_username']);
    }
}
