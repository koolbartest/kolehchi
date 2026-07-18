<?php

namespace Tests\Feature\Pwa;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * پوشش «service worker registration and PWA icon existence» — رفع اشکال
 * Revision 1: قبلاً Service Worker در JS ثبت نمی‌شد و آیکون‌ها فقط یادداشت
 * متنی Placeholder بودند (نه فایل تصویری واقعی).
 * وضعیت اجرا: Not Executed — رجوع به TEST_PLAN.md.
 */
class PwaTest extends TestCase
{
    use RefreshDatabase;

    public function test_manifest_json_exists_and_references_existing_icon_files(): void
    {
        $manifestPath = public_path('manifest.json');
        $this->assertFileExists($manifestPath);

        $manifest = json_decode(file_get_contents($manifestPath), true);
        $this->assertIsArray($manifest);
        $this->assertNotEmpty($manifest['icons']);

        foreach ($manifest['icons'] as $icon) {
            $iconPath = public_path(ltrim($icon['src'], '/'));
            $this->assertFileExists($iconPath, "Icon referenced in manifest.json does not exist: {$icon['src']}");
            $this->assertGreaterThan(0, filesize($iconPath), "Icon file is empty: {$icon['src']}");
        }
    }

    public function test_icon_192_and_512_are_real_image_files_not_placeholders(): void
    {
        $icon192 = public_path('icons/icon-192.png');
        $icon512 = public_path('icons/icon-512.png');

        $this->assertFileExists($icon192);
        $this->assertFileExists($icon512);

        // بررسی PNG Signature واقعی (8 بایت اول)، نه یک فایل متنی جایگزین.
        $pngSignature = "\x89PNG\r\n\x1a\n";
        $this->assertEquals($pngSignature, substr(file_get_contents($icon192), 0, 8));
        $this->assertEquals($pngSignature, substr(file_get_contents($icon512), 0, 8));
    }

    public function test_service_worker_file_exists_and_excludes_sensitive_paths(): void
    {
        $swPath = public_path('sw.js');
        $this->assertFileExists($swPath);

        $contents = file_get_contents($swPath);
        foreach (['/admin', '/profile', '/login', '/register', '/api'] as $sensitivePath) {
            $this->assertStringContainsString($sensitivePath, $contents, "sw.js must explicitly exclude {$sensitivePath} from interception.");
        }
    }

    public function test_service_worker_registration_script_is_wired_up_in_bootstrap_js(): void
    {
        $bootstrapPath = resource_path('js/bootstrap.js');
        $this->assertFileExists($bootstrapPath);

        $contents = file_get_contents($bootstrapPath);
        $this->assertStringContainsString('serviceWorker', $contents);
        $this->assertStringContainsString("register('/sw.js')", $contents);
    }

    public function test_offline_fallback_route_is_reachable(): void
    {
        $this->get(route('offline'))->assertOk();
    }
}
