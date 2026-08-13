<?php

namespace Tests\Feature\Profile;

use App\Http\Livewire\Profile\EditProfile;
use App\Models\Advertisement;
use App\Models\Profile;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * پوشش PROF-001.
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
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('profiles', ['user_id' => $user->id, 'display_name' => 'نام جدید', 'city' => 'Burnaby']);
    }

    /**
     * آدرس فیلدی اختیاری و خصوصی است — جدا از country_code/city موجود.
     */
    public function test_optional_address_saves_correctly(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        Profile::factory()->create(['user_id' => $user->id]);

        Livewire::actingAs($user)
            ->test(EditProfile::class)
            ->set('display_name', $user->name)
            ->set('address', '123 Main St, Unit 4')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('profiles', ['user_id' => $user->id, 'address' => '123 Main St, Unit 4']);
    }

    public function test_address_remains_null_when_left_blank(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        Profile::factory()->create(['user_id' => $user->id, 'address' => null]);

        Livewire::actingAs($user)
            ->test(EditProfile::class)
            ->set('display_name', $user->name)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('profiles', ['user_id' => $user->id, 'address' => null]);
    }

    /**
     * قرارداد محصول تازه: email/phone فیلدهای امنیتی/هویتی حساب‌اند، نه
     * اطلاعات پروفایل قابل‌ویرایش — App\Http\Livewire\Profile\EditProfile
     * این دو Property را با #[Locked] علامت‌گذاری کرده تا Livewire خودش
     * هر تلاش برای تغییرشان (حتی یک درخواست دست‌کاری‌شده، نه فقط UI) را با
     * CannotUpdateLockedPropertyException رد کند.
     */
    public function test_web_profile_edit_cannot_change_phone(): void
    {
        $user = User::factory()->create(['phone' => '+16045550100']);
        $user->assignRole('user');
        Profile::factory()->create(['user_id' => $user->id]);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::actingAs($user)
            ->test(EditProfile::class)
            ->set('phone', '+16045559999');
    }

    public function test_web_profile_edit_cannot_change_email(): void
    {
        $user = User::factory()->create(['email' => 'original@example.test']);
        $user->assignRole('user');
        Profile::factory()->create(['user_id' => $user->id]);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::actingAs($user)
            ->test(EditProfile::class)
            ->set('email', 'changed@example.test');
    }

    /**
     * رفع اشکال واقعی: کاربری که (مثلاً از طریق koolbar:seed-owner) بدون
     * ردیف Profile ساخته شده، قبلاً باز کردن /profile را با خطای Fatal
     * «Attempt to read property "bio" on null» شکست می‌داد — رجوع به
     * docblock EditProfile::mount(). این تست عمداً هیچ Profile::factory()
     * نمی‌سازد.
     */
    public function test_authenticated_user_without_a_profile_row_can_open_the_page(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $this->assertNull($user->profile);

        Livewire::actingAs($user)
            ->test(EditProfile::class)
            ->assertOk()
            ->assertSet('display_name', $user->name)
            ->assertSet('bio', null)
            ->assertSet('show_phone', false)
            ->assertSet('show_email', false);

        $this->actingAs($user)->get('/profile')->assertOk();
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

    // -----------------------------------------------------------------
    // Mini-hero — شمار آگهی معتبر + تاریخ عضویت
    // -----------------------------------------------------------------

    /**
     * تعریف «معتبر/منتشرشده» دقیقاً همان Advertisement::scopePubliclyVisible()
     * موجود است (status=published و منقضی‌نشده) — همان Scope که
     * AdvertisementQueryService برای دیدپذیری عمومی استفاده می‌کند. هیچ
     * وضعیت تازه‌ای حدس زده نشده.
     */
    public function test_mini_hero_shows_correct_published_advertisement_count(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        Profile::factory()->create(['user_id' => $user->id]);

        Advertisement::factory()->for($user)->published()->create();
        Advertisement::factory()->for($user)->published()->create();
        Advertisement::factory()->for($user)->create(['status' => Advertisement::STATUS_PENDING_REVIEW]);
        Advertisement::factory()->for($user)->create(['status' => Advertisement::STATUS_REJECTED]);
        Advertisement::factory()->for($user)->create(['status' => Advertisement::STATUS_SUSPENDED]);
        Advertisement::factory()->for($user)->create(['status' => Advertisement::STATUS_ARCHIVED]);
        Advertisement::factory()->for($user)->expired()->create();
        Advertisement::factory()->for($user)->published()->create()->delete(); // soft-deleted

        $response = $this->actingAs($user)->get('/profile');

        $response->assertOk();
        $response->assertSeeText(__('profile.stat_ads_label'));
        // جست‌وجوی دقیق «>2<» (نه فقط «2» به‌تنهایی) تا با هیچ عدد دیگری
        // در صفحه (مثلاً یک Attribute یا شمارهٔ دیگر) به‌اشتباه تطبیق نخورد.
        $response->assertSee('>2<', false);
    }

    /**
     * تاریخ عضویت باید ماه+سال خوانا و هماهنگ با زبان فعلی باشد، نه عدد
     * خام (مثل «۰۳-۲۰۲۵») — رجوع به docblock @php در Blade برای این‌که
     * چرا از locale()->translatedFormat() خودِ Carbon استفاده شده، بدون
     * افزودن هیچ Dependency تقویم جلالی تازه‌ای.
     */
    public function test_mini_hero_shows_join_date_as_human_readable_month_and_year(): void
    {
        $user = User::factory()->create(['created_at' => '2025-03-17 10:22:00']);
        $user->assignRole('user');
        Profile::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->get('/profile');

        $response->assertOk();
        $response->assertSeeText(__('profile.stat_joined_label'));
        // تأییدشده مستقیماً روی همین محیط: Carbon::parse(...)->locale('fa')
        // ->translatedFormat('F Y') برای این تاریخ دقیقاً «مارس 2025» است.
        $response->assertSeeText('مارس 2025');
        $response->assertDontSeeText('10:22');
        $response->assertDontSeeText('2025-03-17');
        $response->assertDontSeeText('2025-03');
    }
}
