<?php

namespace Tests\Feature\Auth;

use App\Http\Livewire\Auth\Register;
use App\Models\ReservedUsername;
use App\Models\User;
use Database\Seeders\ReservedUsernameSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use App\Notifications\VerifyEmailNotification;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * پوشش AUTH-001: ایمیل تکراری رد شود، Password Policy امن، Email Verification
 * ارسال شود، حساب قبل از تأیید ایمیل دسترسی محدود دارد (پوشش‌داده در
 * Feature/Admin/AdminAccessTest و Feature/Profile با middleware verified).
 *
 * Kolehchi registration redesign Slice 1: initial registration now collects
 * only username/email/password/password_confirmation, restricted to an
 * approved email-domain allowlist, with an admin-managed reserved-username
 * list. name/phone/Profile creation move to a later profile-completion
 * slice — not covered here.
 *
 * وضعیت اجرا: Not Executed — رجوع به TEST_PLAN.md.
 */
class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function register(array $overrides = [])
    {
        $defaults = [
            'username' => 'sampleuser',
            'email' => 'sample.user@gmail.com',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
        ];

        $component = Livewire::test(Register::class);

        foreach (array_merge($defaults, $overrides) as $field => $value) {
            $component->set($field, $value);
        }

        return $component->call('register');
    }

    public function test_user_can_register_with_valid_data(): void
    {
        Notification::fake();

        $this->register()->assertHasNoErrors();

        $this->assertDatabaseHas('users', ['email' => 'sample.user@gmail.com', 'username' => 'sampleuser']);

        $user = User::where('email', 'sample.user@gmail.com')->first();
        $this->assertTrue($user->hasRole('user'));
        $this->assertNull($user->name);
        $this->assertNull($user->profile);

        Notification::assertSentToTimes($user, VerifyEmailNotification::class, 1);
    }

    /**
     * رفع اشکال Revision 4 مورد ۲: بعد از حذف ثبت دستی
     * `Event::listen(Registered::class, ...)` از AppServiceProvider (که
     * در بازبینی Revision 3 نادرست تشخیص داده شد)، این تست صریحاً تضمین
     * می‌کند ثبت‌نام وب دقیقاً یک Notification تأیید ایمیل می‌فرستد —
     * نه صفر (که یعنی رفتار خودکار Laravel واقعاً وجود ندارد و باید
     * دوباره دستی ثبت شود) و نه دو عدد (که یعنی یک منبع تکراری پنهان
     * وجود دارد).
     */
    public function test_web_registration_sends_exactly_one_verification_notification(): void
    {
        Notification::fake();

        $this->register(['username' => 'exactlyone', 'email' => 'exactly-one@gmail.com'])
            ->assertHasNoErrors();

        $user = User::where('email', 'exactly-one@gmail.com')->firstOrFail();

        Notification::assertSentToTimes($user, VerifyEmailNotification::class, 1);
        // جداسازی شفاف Flow: ثبت‌نام وب هرگز نباید Notification API-محور را بفرستد.
        Notification::assertNotSentTo($user, \App\Notifications\ApiVerifyEmailNotification::class);
    }

    public function test_duplicate_email_is_rejected(): void
    {
        User::factory()->create(['email' => 'taken@gmail.com']);

        $this->register(['username' => 'anotheruser', 'email' => 'taken@gmail.com'])
            ->assertHasErrors(['email']);
    }

    public function test_weak_password_is_rejected(): void
    {
        $this->register(['username' => 'weakpassuser', 'password' => '12345678', 'password_confirmation' => '12345678'])
            ->assertHasErrors(['password']);
    }

    // -----------------------------------------------------------------
    // PRE-BETA Alpha smoke-test adjustment — password minimum length
    // lowered from 10 to 8 for registration only (App\Support\
    // PasswordPolicy::rules(8), see that class's docblock).
    // -----------------------------------------------------------------

    public function test_eight_character_password_is_accepted(): void
    {
        $this->register(['username' => 'eightcharpass', 'password' => 'Pass1234', 'password_confirmation' => 'Pass1234'])
            ->assertHasNoErrors();
    }

    public function test_seven_character_password_is_rejected(): void
    {
        $this->register(['username' => 'sevencharpass', 'password' => 'Pass123', 'password_confirmation' => 'Pass123'])
            ->assertHasErrors(['password']);
    }

    /**
     * رفع اشکال Revision 3 مورد ۷: Middleware `throttle` سطح Route فقط
     * بارگذاری اول صفحه /register را می‌پوشاند، نه فراخوانی واقعی متد
     * register() که از طریق Endpoint مشترک داخلی Livewire ارسال می‌شود.
     * این تست مستقیماً محدودیت درون‌متدی جدید را آزمایش می‌کند.
     */
    public function test_register_action_is_rate_limited_independently_of_route_middleware(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->register(['username' => 'ratelimit'.$i, 'email' => "ratelimit{$i}@gmail.com"]);
        }

        $this->register(['username' => 'onemoreattempt', 'email' => 'onemoreattempt@gmail.com'])
            ->assertHasErrors(['rate_limit']);
    }

    public function test_unverified_user_cannot_access_dashboard(): void
    {
        $user = User::factory()->unverified()->create();
        $user->assignRole('user');

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('verification.notice'));
    }

    // -----------------------------------------------------------------
    // Email domain allowlist (server-side, case-insensitive).
    // -----------------------------------------------------------------

    public function test_allowed_email_domains_are_accepted(): void
    {
        $domains = ['gmail.com', 'yahoo.com', 'icloud.com', 'hotmail.com', 'outlook.com'];

        foreach ($domains as $index => $domain) {
            $this->register(['username' => "user{$index}domain", 'email' => "user{$index}@{$domain}"])
                ->assertHasNoErrors();
        }
    }

    public function test_disallowed_email_domain_is_rejected(): void
    {
        $this->register(['username' => 'baddomainuser', 'email' => 'someone@protonmail.com'])
            ->assertHasErrors(['email']);
    }

    public function test_email_domain_allowlist_is_case_insensitive(): void
    {
        $this->register(['username' => 'caseinsensitive', 'email' => 'Someone@GMAIL.COM'])
            ->assertHasNoErrors();

        $this->assertDatabaseHas('users', ['email' => 'someone@gmail.com']);
    }

    // -----------------------------------------------------------------
    // PRE-BETA Alpha smoke-test adjustment — username must be ASCII/Latin
    // only (English letters, digits, underscore), normalized to lowercase
    // on storage.
    // -----------------------------------------------------------------

    public function test_english_letters_only_username_is_accepted(): void
    {
        $this->register(['username' => 'shahram', 'email' => 'shahram@gmail.com'])
            ->assertHasNoErrors();
    }

    public function test_digits_in_username_are_accepted(): void
    {
        $this->register(['username' => 'shahram24', 'email' => 'shahram24@gmail.com'])
            ->assertHasNoErrors();
    }

    public function test_underscore_in_username_is_accepted(): void
    {
        $this->register(['username' => 'shahram_van', 'email' => 'shahramvan@gmail.com'])
            ->assertHasNoErrors();
    }

    public function test_persian_username_is_rejected(): void
    {
        $component = $this->register(['username' => 'شهرام', 'email' => 'persianuser@gmail.com']);

        $component->assertHasErrors(['username' => 'regex']);

        $this->assertSame(
            'نام کاربری فقط می‌تواند شامل حروف انگلیسی، عدد و _ باشد.',
            $component->errors()->first('username')
        );
    }

    public function test_spaces_in_username_are_rejected(): void
    {
        $this->register(['username' => 'shahram van', 'email' => 'spaceduser@gmail.com'])
            ->assertHasErrors(['username' => 'regex']);
    }

    public function test_hyphen_in_username_is_rejected(): void
    {
        $this->register(['username' => 'shahram-van', 'email' => 'hyphenuser@gmail.com'])
            ->assertHasErrors(['username' => 'regex']);
    }

    public function test_other_unicode_characters_in_username_are_rejected(): void
    {
        // Cyrillic lookalike letters — not Persian/Arabic, not ASCII either.
        $this->register(['username' => 'шahram', 'email' => 'cyrillicuser@gmail.com'])
            ->assertHasErrors(['username' => 'regex']);
    }

    public function test_uppercase_username_is_normalized_to_lowercase_on_storage(): void
    {
        $this->register(['username' => 'Shahram24', 'email' => 'shahramupper@gmail.com'])
            ->assertHasNoErrors();

        $this->assertDatabaseHas('users', ['username' => 'shahram24']);
        $this->assertDatabaseMissing('users', ['username' => 'Shahram24']);
    }

    /**
     * Alpha smoke-test fix — lang/fa/validation.php previously had no
     * 'username' entry in its 'attributes' map, so ANY generic rule
     * failure on this field (not just regex — e.g. min:3) would fall back
     * to the raw, untranslated English word "username" inside an
     * otherwise-Persian sentence. Covers a rule other than regex
     * specifically, so this does not just re-prove the custom regex
     * message above.
     */
    public function test_persian_username_error_never_shows_the_raw_english_word_username(): void
    {
        $component = $this->register(['username' => 'ab', 'email' => 'tooshortuser@gmail.com']);

        $component->assertHasErrors(['username' => 'min']);

        $this->assertStringNotContainsString('username', $component->errors()->first('username'));
        $this->assertStringContainsString('نام کاربری', $component->errors()->first('username'));
    }

    // -----------------------------------------------------------------
    // Username uniqueness.
    // -----------------------------------------------------------------

    public function test_username_must_be_unique(): void
    {
        User::factory()->create(['username' => 'takenusername']);

        $this->register(['username' => 'takenusername', 'email' => 'other@gmail.com'])
            ->assertHasErrors(['username']);
    }

    public function test_username_uniqueness_is_case_insensitive(): void
    {
        User::factory()->create(['username' => 'JohnDoe']);

        $this->register(['username' => 'johndoe', 'email' => 'other@gmail.com'])
            ->assertHasErrors(['username']);
    }

    // -----------------------------------------------------------------
    // Reserved usernames — normalization/variant bypass resistance.
    // -----------------------------------------------------------------

    public function test_seeded_reserved_username_is_blocked(): void
    {
        $this->seed(ReservedUsernameSeeder::class);

        $this->register(['username' => 'admin', 'email' => 'admin-attempt@gmail.com'])
            ->assertHasErrors(['username']);
    }

    public function test_reserved_username_check_is_case_insensitive(): void
    {
        $this->seed(ReservedUsernameSeeder::class);

        $this->register(['username' => 'ADMIN', 'email' => 'admin-attempt2@gmail.com'])
            ->assertHasErrors(['username']);
    }

    public function test_reserved_username_check_ignores_hyphen_and_underscore(): void
    {
        $this->seed(ReservedUsernameSeeder::class);

        $this->register(['username' => 'ad-min_', 'email' => 'admin-attempt3@gmail.com'])
            ->assertHasErrors(['username']);
    }

    public function test_reserved_username_check_blocks_persian_variant(): void
    {
        $this->seed(ReservedUsernameSeeder::class);

        $this->register(['username' => 'شهرام', 'email' => 'shahram-attempt@gmail.com'])
            ->assertHasErrors(['username']);
    }

    public function test_reserved_username_check_blocks_arabic_yeh_kaf_lookalike_variant(): void
    {
        $this->seed(ReservedUsernameSeeder::class);

        // شهرام seeded with Persian Yeh (ی)/Kaf (ک); this input uses the
        // Arabic Yeh (ي)/Kaf (ك) visual lookalikes to attempt a bypass.
        $arabicVariant = "\u{0634}\u{0647}\u{0631}\u{0627}\u{0645}";

        $this->register(['username' => $arabicVariant, 'email' => 'shahram-attempt2@gmail.com'])
            ->assertHasErrors(['username']);
    }

    public function test_reserved_username_check_collapses_kolehchi_spacing_variants(): void
    {
        $this->seed(ReservedUsernameSeeder::class);

        // "کوله چی" (regular space) — must still be blocked even though the
        // seeded label used a zero-width non-joiner ("کوله‌چی").
        $this->register(['username' => 'کوله چی', 'email' => 'kolehchi-attempt@gmail.com'])
            ->assertHasErrors(['username']);
    }

    public function test_non_reserved_username_is_accepted(): void
    {
        $this->seed(ReservedUsernameSeeder::class);

        $this->register(['username' => 'totallyfineuser', 'email' => 'fine@gmail.com'])
            ->assertHasNoErrors();
    }

    public function test_reserved_username_list_is_admin_manageable_without_code_changes(): void
    {
        ReservedUsername::create([
            'normalized_value' => \App\Support\UsernameNormalizer::normalize('newlyblocked'),
            'label' => 'newlyblocked',
            'reason' => 'Added by an admin after launch, not seeded.',
        ]);

        $this->register(['username' => 'newlyblocked', 'email' => 'newlyblocked@gmail.com'])
            ->assertHasErrors(['username']);
    }

    // -----------------------------------------------------------------
    // Backward compatibility — pre-existing users are unaffected.
    // -----------------------------------------------------------------

    public function test_pre_existing_user_without_username_can_still_log_in(): void
    {
        $user = User::factory()->create(['username' => null, 'password' => bcrypt('CorrectPass123')]);
        $user->assignRole('user');

        Livewire::test(\App\Http\Livewire\Auth\Login::class)
            ->set('email', $user->email)
            ->set('password', 'CorrectPass123')
            ->call('login')
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }
}
