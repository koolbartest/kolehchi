<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PRE-BETA Alpha smoke-test adjustment — API-side mirror of
 * Tests\Feature\Auth\RegistrationTest's username-format and
 * password-length coverage (App\Http\Controllers\Api\AuthController::
 * register(), the same validation rules as the web Livewire flow —
 * App\Http\Livewire\Auth\Register). No dedicated focused test file for
 * API registration existed before this; general registration coverage
 * (email allowlist, reserved usernames, rate limiting, notification
 * dispatch) already exists elsewhere and is unaffected by this change, so
 * is not duplicated here.
 */
class RegistrationApiTest extends TestCase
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
            'username' => 'apisampleuser',
            'email' => 'api.sample.user@gmail.com',
            'password' => 'StrongPass123',
            'password_confirmation' => 'StrongPass123',
        ];

        return $this->postJson('/api/v1/register', array_merge($defaults, $overrides));
    }

    // -----------------------------------------------------------------
    // Username format (ASCII/Latin only), normalized to lowercase.
    // -----------------------------------------------------------------

    public function test_english_letters_only_username_is_accepted(): void
    {
        $this->register(['username' => 'shahram', 'email' => 'shahram@gmail.com'])
            ->assertCreated();
    }

    public function test_digits_in_username_are_accepted(): void
    {
        $this->register(['username' => 'shahram24', 'email' => 'shahram24@gmail.com'])
            ->assertCreated();
    }

    public function test_underscore_in_username_is_accepted(): void
    {
        $this->register(['username' => 'shahram_van', 'email' => 'shahramvan@gmail.com'])
            ->assertCreated();
    }

    public function test_persian_username_is_rejected(): void
    {
        $this->register(['username' => 'شهرام', 'email' => 'persianuser@gmail.com'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.fields.username.0', 'نام کاربری فقط می‌تواند شامل حروف انگلیسی، عدد و _ باشد.');
    }

    public function test_spaces_in_username_are_rejected(): void
    {
        $this->register(['username' => 'shahram van', 'email' => 'spaceduser@gmail.com'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.fields.username.0', fn ($message) => filled($message));
    }

    public function test_hyphen_in_username_is_rejected(): void
    {
        $this->register(['username' => 'shahram-van', 'email' => 'hyphenuser@gmail.com'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.fields.username.0', fn ($message) => filled($message));
    }

    public function test_other_unicode_characters_in_username_are_rejected(): void
    {
        // Cyrillic lookalike letters — not Persian/Arabic, not ASCII either.
        $this->register(['username' => 'шahram', 'email' => 'cyrillicuser@gmail.com'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.fields.username.0', fn ($message) => filled($message));
    }

    public function test_uppercase_username_is_normalized_to_lowercase_on_storage(): void
    {
        $this->register(['username' => 'Shahram24', 'email' => 'shahramupper@gmail.com'])
            ->assertCreated();

        $this->assertDatabaseHas('users', ['username' => 'shahram24']);
        $this->assertDatabaseMissing('users', ['username' => 'Shahram24']);
    }

    /**
     * Alpha smoke-test fix — see the identical web-side test in
     * Tests\Feature\Auth\RegistrationTest for the full rationale.
     */
    public function test_persian_username_error_never_shows_the_raw_english_word_username(): void
    {
        $response = $this->register(['username' => 'ab', 'email' => 'tooshortuser@gmail.com']);

        $response->assertUnprocessable();

        $message = $response->json('error.fields.username.0');
        $this->assertStringNotContainsString('username', $message);
        $this->assertStringContainsString('نام کاربری', $message);
    }

    // -----------------------------------------------------------------
    // Password length — minimum lowered from 10 to 8 for registration.
    // -----------------------------------------------------------------

    public function test_eight_character_password_is_accepted(): void
    {
        $this->register(['username' => 'eightcharpass', 'password' => 'Pass1234', 'password_confirmation' => 'Pass1234'])
            ->assertCreated();
    }

    public function test_seven_character_password_is_rejected(): void
    {
        $this->register(['username' => 'sevencharpass', 'password' => 'Pass123', 'password_confirmation' => 'Pass123'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.fields.password.0', fn ($message) => filled($message));
    }
}
