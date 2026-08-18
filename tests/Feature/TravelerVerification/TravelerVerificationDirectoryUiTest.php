<?php

namespace Tests\Feature\TravelerVerification;

use App\Http\Livewire\TravelerVerifications\Directory;
use App\Models\Advertisement;
use App\Models\TravelerVerification;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 2 Slice 10D — پوشش فهرست عمومی «مسافران احرازهویت‌شده». این
 * Component هیچ منطق دیدپذیری خودش ندارد (رجوع به docblock Directory) —
 * این تست تمرکزش روی مرزهای امنیتی است: فقط approved/غیرمنقضی نمایش داده
 * می‌شود، هیچ فیلد محرمانه/داخلی (contact_phone، notes، rejection_reason،
 * reviewed_by، reviewed_at) هرگز Render نمی‌شود، و آگهی مرتبط فقط وقتی
 * نشان داده می‌شود که واقعاً برای عموم قابل‌مشاهده باشد.
 */
class TravelerVerificationDirectoryUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    // -----------------------------------------------------------------
    // دسترسی مهمان
    // -----------------------------------------------------------------

    public function test_guest_can_view_the_directory(): void
    {
        $response = $this->get('/traveler-verifications');

        $response->assertOk();
        $response->assertSee('dir="rtl"', false);
        $response->assertSeeText(__('traveler_verifications.directory_title'));
    }

    public function test_authenticated_user_can_also_view_the_directory(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $this->actingAs($user)->get('/traveler-verifications')->assertOk();
    }

    // -----------------------------------------------------------------
    // فقط approved/فعال نمایش داده می‌شود
    // -----------------------------------------------------------------

    public function test_pending_verification_is_hidden(): void
    {
        TravelerVerification::factory()->create(['origin_city' => 'Pending City']);

        Livewire::test(Directory::class)->assertDontSee('Pending City');
    }

    public function test_rejected_verification_is_hidden(): void
    {
        TravelerVerification::factory()->rejected()->create(['origin_city' => 'Rejected City']);

        Livewire::test(Directory::class)->assertDontSee('Rejected City');
    }

    public function test_cancelled_verification_is_hidden(): void
    {
        TravelerVerification::factory()->cancelled()->create(['origin_city' => 'Cancelled City']);

        Livewire::test(Directory::class)->assertDontSee('Cancelled City');
    }

    public function test_expired_verification_is_hidden(): void
    {
        TravelerVerification::factory()->expired()->create(['origin_city' => 'Expired City']);

        Livewire::test(Directory::class)->assertDontSee('Expired City');
    }

    public function test_approved_verification_past_its_grace_day_is_hidden(): void
    {
        TravelerVerification::factory()->approved()->create([
            'origin_city' => 'Long Gone City',
            'flight_date' => today()->subDays(5)->toDateString(),
        ]);

        Livewire::test(Directory::class)->assertDontSee('Long Gone City');
    }

    public function test_approved_active_verification_appears(): void
    {
        TravelerVerification::factory()->approved()->create([
            'origin_city' => 'Active City',
            'flight_date' => now()->addDays(5)->toDateString(),
        ]);

        Livewire::test(Directory::class)->assertSee('Active City');
    }

    public function test_approved_verification_on_its_grace_day_still_appears(): void
    {
        TravelerVerification::factory()->approved()->create([
            'origin_city' => 'Grace Day City',
            'flight_date' => today()->subDay()->toDateString(),
        ]);

        Livewire::test(Directory::class)->assertSee('Grace Day City');
    }

    // -----------------------------------------------------------------
    // فیلدهای محرمانه/داخلی هرگز Render نمی‌شوند
    // -----------------------------------------------------------------

    public function test_contact_phone_is_never_rendered(): void
    {
        TravelerVerification::factory()->approved()->create([
            'flight_date' => now()->addDays(5)->toDateString(),
            'contact_phone' => '+16045551234',
        ]);

        Livewire::test(Directory::class)->assertDontSee('+16045551234');
    }

    public function test_notes_are_never_rendered(): void
    {
        TravelerVerification::factory()->approved()->create([
            'flight_date' => now()->addDays(5)->toDateString(),
            'notes' => 'Secret internal note text',
        ]);

        Livewire::test(Directory::class)->assertDontSee('Secret internal note text');
    }

    public function test_rejection_reason_is_never_rendered(): void
    {
        // A rejected record is hidden entirely, but guard against the field
        // ever leaking even if a future edit changes the visibility scope.
        TravelerVerification::factory()->rejected()->create([
            'rejection_reason' => 'Sensitive rejection detail',
        ]);

        Livewire::test(Directory::class)->assertDontSee('Sensitive rejection detail');
    }

    public function test_reviewer_identity_is_never_rendered(): void
    {
        $reviewer = User::factory()->create(['name' => 'Secret Reviewer Name']);
        TravelerVerification::factory()->approved()->create([
            'flight_date' => now()->addDays(5)->toDateString(),
            'reviewed_by' => $reviewer->id,
        ]);

        Livewire::test(Directory::class)->assertDontSee('Secret Reviewer Name');
    }

    public function test_reviewed_at_timestamp_is_never_rendered(): void
    {
        $verification = TravelerVerification::factory()->approved()->create([
            'flight_date' => now()->addDays(5)->toDateString(),
            'reviewed_at' => '2026-01-15 10:00:00',
        ]);

        Livewire::test(Directory::class)->assertDontSee('2026-01-15');
        $this->assertNotNull($verification->reviewed_at);
    }

    // -----------------------------------------------------------------
    // فیلدهای عمومی امن نمایش داده می‌شوند
    // -----------------------------------------------------------------

    public function test_traveler_display_name_is_shown(): void
    {
        $traveler = User::factory()->create(['name' => 'Public Traveler Name']);
        TravelerVerification::factory()->for($traveler)->approved()->create([
            'flight_date' => now()->addDays(5)->toDateString(),
        ]);

        Livewire::test(Directory::class)->assertSee('Public Traveler Name');
    }

    public function test_flight_date_and_active_until_date_are_shown(): void
    {
        $flightDate = now()->addDays(5);

        TravelerVerification::factory()->approved()->create([
            'flight_date' => $flightDate->toDateString(),
        ]);

        Livewire::test(Directory::class)
            ->assertSee($flightDate->toDateString())
            ->assertSee($flightDate->copy()->addDay()->toDateString()); // active-until = flight_date + 1 day
    }

    // -----------------------------------------------------------------
    // آگهی مرتبط فقط وقتی «امن» است نشان داده می‌شود
    // -----------------------------------------------------------------

    public function test_linked_publicly_visible_advertisement_is_shown(): void
    {
        $advertisement = Advertisement::factory()->published()->create(['title' => 'Safe Linked Ad', 'expires_at' => null]);
        TravelerVerification::factory()->approved()->forAdvertisement($advertisement)->create([
            'flight_date' => now()->addDays(5)->toDateString(),
        ]);

        Livewire::test(Directory::class)->assertSee('Safe Linked Ad');
    }

    public function test_linked_pending_review_advertisement_is_not_exposed(): void
    {
        $advertisement = Advertisement::factory()->create(['title' => 'Unsafe Pending Ad', 'status' => Advertisement::STATUS_PENDING_REVIEW]);
        TravelerVerification::factory()->approved()->forAdvertisement($advertisement)->create([
            'flight_date' => now()->addDays(5)->toDateString(),
        ]);

        Livewire::test(Directory::class)->assertDontSee('Unsafe Pending Ad');
    }

    public function test_linked_rejected_advertisement_is_not_exposed(): void
    {
        $advertisement = Advertisement::factory()->rejected()->create(['title' => 'Unsafe Rejected Ad']);
        TravelerVerification::factory()->approved()->forAdvertisement($advertisement)->create([
            'flight_date' => now()->addDays(5)->toDateString(),
        ]);

        Livewire::test(Directory::class)->assertDontSee('Unsafe Rejected Ad');
    }

    public function test_linked_suspended_advertisement_is_not_exposed(): void
    {
        $advertisement = Advertisement::factory()->create(['title' => 'Unsafe Suspended Ad', 'status' => Advertisement::STATUS_SUSPENDED]);
        TravelerVerification::factory()->approved()->forAdvertisement($advertisement)->create([
            'flight_date' => now()->addDays(5)->toDateString(),
        ]);

        Livewire::test(Directory::class)->assertDontSee('Unsafe Suspended Ad');
    }

    public function test_linked_expired_advertisement_is_not_exposed(): void
    {
        $advertisement = Advertisement::factory()->expired()->create(['title' => 'Unsafe Expired Ad']);
        TravelerVerification::factory()->approved()->forAdvertisement($advertisement)->create([
            'flight_date' => now()->addDays(5)->toDateString(),
        ]);

        Livewire::test(Directory::class)->assertDontSee('Unsafe Expired Ad');
    }

    public function test_linked_soft_deleted_advertisement_is_not_exposed(): void
    {
        $advertisement = Advertisement::factory()->published()->create(['title' => 'Unsafe Deleted Ad', 'expires_at' => null]);
        $verification = TravelerVerification::factory()->approved()->forAdvertisement($advertisement)->create([
            'flight_date' => now()->addDays(5)->toDateString(),
        ]);
        $advertisement->delete();

        Livewire::test(Directory::class)->assertDontSee('Unsafe Deleted Ad');
        $this->assertNotNull($verification->fresh());
    }

    public function test_verification_without_a_linked_advertisement_renders_fine(): void
    {
        TravelerVerification::factory()->approved()->create([
            'origin_city' => 'No Ad City',
            'flight_date' => now()->addDays(5)->toDateString(),
            'advertisement_id' => null,
        ]);

        Livewire::test(Directory::class)->assertSee('No Ad City');
    }

    // -----------------------------------------------------------------
    // فیلترها
    // -----------------------------------------------------------------

    public function test_filters_by_origin_and_destination_city(): void
    {
        TravelerVerification::factory()->approved()->create([
            'origin_city' => 'Vancouver', 'destination_city' => 'Tehran',
            'flight_date' => now()->addDays(5)->toDateString(),
        ]);
        TravelerVerification::factory()->approved()->create([
            'origin_city' => 'Toronto', 'destination_city' => 'Tehran',
            'flight_date' => now()->addDays(5)->toDateString(),
        ]);

        Livewire::test(Directory::class)
            ->set('originCity', 'Vancouver')
            ->assertSee('Vancouver')
            ->assertDontSee('Toronto');
    }

    public function test_filters_by_flight_date_range(): void
    {
        TravelerVerification::factory()->approved()->create([
            'origin_city' => 'In Range City',
            'flight_date' => now()->addDays(5)->toDateString(),
        ]);
        TravelerVerification::factory()->approved()->create([
            'origin_city' => 'Out Of Range City',
            'flight_date' => now()->addDays(60)->toDateString(),
        ]);

        Livewire::test(Directory::class)
            ->set('flightDateFrom', now()->toDateString())
            ->set('flightDateTo', now()->addDays(10)->toDateString())
            ->assertSee('In Range City')
            ->assertDontSee('Out Of Range City');
    }

    // -----------------------------------------------------------------
    // رندر صفحه / RTL / Pagination / حالت خالی
    // -----------------------------------------------------------------

    public function test_shows_empty_state_when_nothing_matches(): void
    {
        Livewire::test(Directory::class)->assertSee(__('traveler_verifications.directory_no_results'));
    }

    public function test_pagination_when_enough_verifications_exist(): void
    {
        // publicQuery() orders by soonest flight_date first, so each record
        // gets a distinct future date to make page 1 vs page 2 deterministic.
        for ($i = 1; $i <= 13; $i++) {
            TravelerVerification::factory()->approved()->create([
                'origin_city' => "Directory City {$i}",
                'flight_date' => now()->addDays($i)->toDateString(),
            ]);
        }

        $component = Livewire::test(Directory::class);

        $component->assertSee('Directory City 1')->assertDontSee('Directory City 13');

        $component->call('gotoPage', 2)->assertSee('Directory City 13');
    }

    // -----------------------------------------------------------------
    // معماری — بدون Query مستقیم در Blade/Component
    // -----------------------------------------------------------------

    public function test_directory_component_uses_the_query_service_exclusively(): void
    {
        $componentSource = file_get_contents(app_path('Http/Livewire/TravelerVerifications/Directory.php'));
        $viewSource = file_get_contents(resource_path('views/livewire/traveler-verifications/directory.blade.php'));

        $this->assertStringContainsString('$travelerVerifications->publicQuery(', $componentSource);
        $this->assertStringNotContainsString('TravelerVerification::query()', $componentSource);
        $this->assertStringNotContainsString('TravelerVerification::where(', $componentSource);
        $this->assertStringNotContainsString('DB::table', $viewSource);
        $this->assertStringNotContainsString('::query()', $viewSource);
    }
}
