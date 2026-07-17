<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * پوشش رفع اشکال Revision 3 مورد ۹: همه انواع رایج خطای API (Validation،
 * Unauthenticated، Forbidden، Not Found) باید دقیقاً همان Envelope
 * استاندارد پروژه را برگردانند — رجوع به bootstrap/app.php.
 * وضعیت اجرا: Not Executed — رجوع به TEST_PLAN.md.
 */
class ApiErrorFormatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(SettingsSeeder::class);
    }

    private function assertUniformErrorEnvelope($response): void
    {
        $response->assertJsonStructure([
            'success',
            'error' => ['code', 'message', 'fields'],
        ]);
        $response->assertJsonPath('success', false);
    }

    public function test_validation_error_uses_uniform_envelope_not_default_laravel_format(): void
    {
        $response = $this->postJson('/api/v1/register', []);

        $response->assertStatus(422);
        $this->assertUniformErrorEnvelope($response);
        $response->assertJsonPath('error.code', 'VALIDATION_ERROR');
        // فرمت پیش‌فرض Laravel کلید top-level «message» و «errors» دارد؛
        // این‌ها نباید در پاسخ نهایی به‌جای Envelope استاندارد باشند.
        $this->assertArrayNotHasKey('errors', $response->json());
    }

    public function test_unauthenticated_request_uses_uniform_envelope(): void
    {
        $response = $this->getJson('/api/v1/me');

        $response->assertStatus(401);
        $this->assertUniformErrorEnvelope($response);
        $response->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    /**
     * سناریوی AuthorizationException واقعی (نه فقط abort(403) خام
     * Middleware): Moderator یک نقش Staff معتبر است (از admin.staff عبور
     * می‌کند) اما SettingPolicy::viewAny() او را رد می‌کند.
     */
    public function test_forbidden_via_policy_uses_uniform_envelope(): void
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $token = $moderator->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/admin/settings');

        $response->assertStatus(403);
        $this->assertUniformErrorEnvelope($response);
    }

    public function test_undefined_api_route_uses_uniform_not_found_envelope(): void
    {
        $response = $this->getJson('/api/v1/this-route-does-not-exist');

        $response->assertStatus(404);
        $this->assertUniformErrorEnvelope($response);
        $response->assertJsonPath('error.code', 'NOT_FOUND');
    }

    // -----------------------------------------------------------------
    // Revision 4 مورد ۱۵: خطاهای غیرمنتظره ۵۰۰ (Exception ساختگی).
    // -----------------------------------------------------------------

    /**
     * یک Route موقت و مخصوص همین تست ثبت می‌شود که عمداً یک Exception
     * معمولی (نه ValidationException/AuthorizationException/... — یعنی
     * دقیقاً همان نوع خطای «غیرمنتظره» که قبلاً هیچ Renderer اختصاصی آن
     * را نمی‌گرفت) پرتاب می‌کند. در Production (APP_DEBUG=false) پیام
     * باید همیشه متن عمومی امن باشد، هرگز متن واقعی Exception ساختگی
     * («این یک خطای ساختگی برای تست است...») که ممکن است حاوی جزئیات
     * حساس باشد.
     */
    public function test_unexpected_exception_uses_uniform_envelope_without_leaking_message_in_production(): void
    {
        config(['app.debug' => false]);

        Route::middleware('api')->get('/api/v1/__test/fabricated-exception', function () {
            throw new \RuntimeException('حاوی جزئیات فرضاً حساس که هرگز نباید به کلاینت درز کند');
        });

        $response = $this->getJson('/api/v1/__test/fabricated-exception');

        $response->assertStatus(500);
        $this->assertUniformErrorEnvelope($response);
        $response->assertJsonPath('error.code', 'INTERNAL_ERROR');
        $response->assertJsonPath('error.message', __('common.generic_error'));
        $this->assertStringNotContainsString('جزئیات فرضاً حساس', $response->getContent());
        $this->assertArrayNotHasKey('trace', $response->json());
        $this->assertArrayNotHasKey('file', $response->json());
        $this->assertArrayNotHasKey('line', $response->json());
    }

    /**
     * تست متقارن: در حالت Debug (محیط توسعه)، پیام واقعی Exception برای
     * کمک به عیب‌یابی نمایش داده می‌شود — تا اثبات شود مسیر Debug هم واقعاً
     * کار می‌کند، نه این‌که Fallback همیشه پیام عمومی برگرداند.
     */
    public function test_unexpected_exception_shows_real_message_when_debug_mode_is_enabled(): void
    {
        config(['app.debug' => true]);

        Route::middleware('api')->get('/api/v1/__test/fabricated-exception-debug', function () {
            throw new \RuntimeException('debug-mode-visible-message');
        });

        $response = $this->getJson('/api/v1/__test/fabricated-exception-debug');

        $response->assertStatus(500);
        $this->assertUniformErrorEnvelope($response);
        $response->assertJsonPath('error.message', 'debug-mode-visible-message');
    }

    /**
     * یک Exception ساختگی که HttpExceptionInterface را پیاده نمی‌کند
     * (بدون هیچ کد وضعیت HTTP معنادار خودش) همیشه باید ۵۰۰ بگیرد — نه
     * مثلاً ۲۰۰ یا کد پیش‌فرض دیگر.
     */
    public function test_unexpected_exception_always_returns_http_500(): void
    {
        config(['app.debug' => false]);

        Route::middleware('api')->get('/api/v1/__test/fabricated-type-error', function () {
            throw new \TypeError('fabricated type error');
        });

        $response = $this->getJson('/api/v1/__test/fabricated-type-error');

        $response->assertStatus(500);
        $this->assertUniformErrorEnvelope($response);
    }
}
