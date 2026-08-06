<?php

namespace Tests\Feature\ErrorPages;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Sprint 21 launch-critical polish — branded 403/404/419/429/500/503 error
 * pages plus the existing maintenance/offline fallbacks, all rendered via
 * the shared x-error-page component. Covers that each view renders its
 * translated title/message and a safe way back to the site, and that a
 * real unmatched route actually resolves to the branded 404 view end-to-end.
 */
class ErrorPagesUiTest extends TestCase
{
    use RefreshDatabase;

    public static function errorCodesProvider(): array
    {
        return [
            ['403'],
            ['404'],
            ['419'],
            ['429'],
            ['500'],
            ['503'],
        ];
    }

    #[DataProvider('errorCodesProvider')]
    public function test_error_view_renders_branded_title_message_and_home_link(string $code): void
    {
        $html = view("errors.{$code}")->render();

        $this->assertStringContainsString(__("errors.{$code}_title"), $html);
        $this->assertStringContainsString(__("errors.{$code}_message"), $html);
        $this->assertStringContainsString(__('errors.error_code_label', ['code' => $code]), $html);
        $this->assertStringContainsString(route('home'), $html);
        $this->assertStringContainsString(__('common.brand_name'), $html);
    }

    public function test_maintenance_view_renders_branded_content_without_stack_trace(): void
    {
        $html = view('errors.maintenance')->render();

        $this->assertStringContainsString(__('common.maintenance_title'), $html);
        $this->assertStringContainsString(__('common.maintenance_body'), $html);
        $this->assertStringContainsString(route('home'), $html);
        $this->assertStringNotContainsString('Stack trace', $html);
    }

    public function test_offline_view_renders_self_contained_without_external_assets(): void
    {
        $html = view('offline')->render();

        $this->assertStringContainsString(__('common.offline_title'), $html);
        $this->assertStringContainsString(__('common.offline_body'), $html);
        // Must stay self-contained (no @vite asset link) so the service
        // worker's precached copy still renders correctly with zero network.
        $this->assertStringNotContainsString('/build/assets', $html);
    }

    public function test_unmatched_route_resolves_to_the_branded_404_page(): void
    {
        $response = $this->get('/this-route-definitely-does-not-exist');

        $response->assertStatus(404);
        $response->assertSee(__('errors.404_title'));
        $response->assertDontSee('exception', false);
    }

    public function test_error_pages_never_expose_debug_information(): void
    {
        foreach (['403', '404', '419', '429', '500', '503'] as $code) {
            $html = view("errors.{$code}")->render();

            $this->assertStringNotContainsString('Stack trace', $html);
            $this->assertStringNotContainsString(base_path(), $html);
        }
    }
}
