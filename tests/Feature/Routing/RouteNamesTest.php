<?php

namespace Tests\Feature\Routing;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * پوشش رفع اشکال Revision 1: نام Route وب (`verification.verify`) و API
 * قبلاً هر دو `verification.verify` بودند که باعث تداخل نام و شکست
 * احتمالی `php artisan route:cache` می‌شد. اکنون نام API متفاوت
 * (`api.verification.verify`) است.
 * وضعیت اجرا: Not Executed — رجوع به TEST_PLAN.md.
 */
class RouteNamesTest extends TestCase
{
    public function test_no_duplicate_route_names_are_registered(): void
    {
        $names = collect(Route::getRoutes())
            ->map(fn ($route) => $route->getName())
            ->filter()
            ->values();

        $duplicates = $names->duplicates();

        $this->assertTrue(
            $duplicates->isEmpty(),
            'Duplicate route names found: '.$duplicates->implode(', ')
        );
    }

    public function test_web_and_api_verification_routes_have_distinct_names(): void
    {
        $webRoute = collect(Route::getRoutes())->first(fn ($route) => $route->getName() === 'verification.verify');
        $apiRoute = collect(Route::getRoutes())->first(fn ($route) => $route->getName() === 'api.verification.verify');

        $this->assertNotNull($webRoute, 'Named web route verification.verify is missing.');
        $this->assertNotNull($apiRoute, 'Named API route api.verification.verify is missing.');
        $this->assertNotEquals($webRoute->uri(), $apiRoute->uri());
    }
}
