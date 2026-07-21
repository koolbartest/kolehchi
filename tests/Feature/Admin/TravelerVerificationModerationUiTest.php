<?php

namespace Tests\Feature\Admin;

use App\Http\Livewire\Admin\TravelerVerificationModeration;
use App\Models\TravelerVerification;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 2 Slice 10B-2 — coverage for the reviewer-only browse/filter page.
 * This Component has no mutating action and no business rule of its own
 * (see its docblock) — this test focuses on access boundaries, filter
 * wiring (delegated to TravelerVerificationQueryService), pagination, and
 * nav-link visibility.
 */
class TravelerVerificationModerationUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function makeAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    private function makeModeratorWithoutPermission(): User
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');

        return $moderator;
    }

    private function makeModeratorWithPermission(): User
    {
        $moderator = $this->makeModeratorWithoutPermission();
        $moderator->givePermissionTo('approve-traveler-verifications');

        return $moderator;
    }

    private function makeOwner(): User
    {
        $owner = User::factory()->create();
        $owner->assignRole('user');

        return $owner;
    }

    // -----------------------------------------------------------------
    // دسترسی
    // -----------------------------------------------------------------

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin/traveler-verifications')->assertRedirect('/login');
    }

    public function test_regular_user_is_denied(): void
    {
        $user = $this->makeOwner();

        $this->actingAs($user)->get('/admin/traveler-verifications')->assertForbidden();
    }

    /**
     * The owner of a TravelerVerification passes the instance-level `view`
     * ability on their own record, but never the class-level
     * `viewAnyStatus` ability this page authorizes on — confirming an
     * owner cannot reach the reviewer surface at all.
     */
    public function test_owner_of_a_verification_cannot_access_the_reviewer_list(): void
    {
        $owner = $this->makeOwner();
        TravelerVerification::factory()->for($owner)->create();

        $this->actingAs($owner)->get('/admin/traveler-verifications')->assertForbidden();
    }

    public function test_moderator_without_permission_is_denied(): void
    {
        $moderator = $this->makeModeratorWithoutPermission();

        $this->actingAs($moderator)->get('/admin/traveler-verifications')->assertForbidden();
    }

    public function test_moderator_with_permission_is_allowed(): void
    {
        $moderator = $this->makeModeratorWithPermission();

        $this->actingAs($moderator)->get('/admin/traveler-verifications')->assertOk();
    }

    public function test_admin_role_alone_is_denied(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get('/admin/traveler-verifications')->assertForbidden();
    }

    public function test_owner_role_is_allowed(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('owner');

        $this->actingAs($owner)->get('/admin/traveler-verifications')->assertOk();
    }

    public function test_super_admin_is_allowed(): void
    {
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        $this->actingAs($superAdmin)->get('/admin/traveler-verifications')->assertOk();
    }

    // -----------------------------------------------------------------
    // فیلترها — کاملاً از TravelerVerificationQueryService
    // -----------------------------------------------------------------

    public function test_filters_by_status(): void
    {
        $moderator = $this->makeModeratorWithPermission();
        $pending = TravelerVerification::factory()->create();
        $approved = TravelerVerification::factory()->approved()->create();

        Livewire::actingAs($moderator)->test(TravelerVerificationModeration::class)
            ->set('status', TravelerVerification::STATUS_PENDING)
            ->assertSee($pending->user->email)
            ->assertDontSee($approved->user->email);
    }

    public function test_filters_by_origin_and_destination(): void
    {
        $moderator = $this->makeModeratorWithPermission();
        $vancouver = TravelerVerification::factory()->create(['origin_country' => 'CA', 'origin_city' => 'Vancouver']);
        $sydney = TravelerVerification::factory()->create(['origin_country' => 'AU', 'origin_city' => 'Sydney']);

        Livewire::actingAs($moderator)->test(TravelerVerificationModeration::class)
            ->set('originCountry', 'AU')
            ->assertSee($sydney->user->email)
            ->assertDontSee($vancouver->user->email);
    }

    public function test_filters_by_flight_date_range(): void
    {
        $moderator = $this->makeModeratorWithPermission();
        $soon = TravelerVerification::factory()->create(['flight_date' => now()->addDays(2)->toDateString()]);
        $later = TravelerVerification::factory()->create(['flight_date' => now()->addDays(30)->toDateString()]);

        Livewire::actingAs($moderator)->test(TravelerVerificationModeration::class)
            ->set('flightDateFrom', now()->addDay()->toDateString())
            ->set('flightDateTo', now()->addDays(5)->toDateString())
            ->assertSee($soon->user->email)
            ->assertDontSee($later->user->email);
    }

    public function test_filters_by_owner_search_name_or_email(): void
    {
        $moderator = $this->makeModeratorWithPermission();
        $match = User::factory()->create(['name' => 'Searchable Traveler']);
        $noMatch = User::factory()->create(['name' => 'Someone Else']);
        $matchVerification = TravelerVerification::factory()->for($match)->create();
        $noMatchVerification = TravelerVerification::factory()->for($noMatch)->create();

        Livewire::actingAs($moderator)->test(TravelerVerificationModeration::class)
            ->set('ownerSearch', 'Searchable')
            ->assertSee($matchVerification->user->email)
            ->assertDontSee($noMatchVerification->user->email);
    }

    public function test_pagination_when_enough_verifications_exist(): void
    {
        $moderator = $this->makeModeratorWithPermission();

        $users = User::factory()->count(16)->sequence(fn ($sequence) => ['name' => "Traveler {$sequence->index}"])->create();
        foreach ($users as $index => $user) {
            TravelerVerification::factory()->for($user)->create(['created_at' => now()->subMinutes($index)]);
        }

        $component = Livewire::actingAs($moderator)->test(TravelerVerificationModeration::class);

        $component->assertSee('Traveler 0')->assertDontSee('Traveler 15');
        $component->call('gotoPage', 2)->assertSee('Traveler 15');
    }

    // -----------------------------------------------------------------
    // پیوند ناوبری
    // -----------------------------------------------------------------

    public function test_nav_link_appears_for_authorized_moderator(): void
    {
        $moderator = $this->makeModeratorWithPermission();

        $response = $this->actingAs($moderator)->get('/admin');

        $response->assertOk();
        $response->assertSee(route('admin.traveler-verifications'), false);
    }

    public function test_nav_link_does_not_appear_for_moderator_without_permission(): void
    {
        $moderator = $this->makeModeratorWithoutPermission();

        $response = $this->actingAs($moderator)->get('/admin');

        $response->assertOk();
        $response->assertDontSee(route('admin.traveler-verifications'), false);
    }

    public function test_nav_link_does_not_appear_for_admin_role_alone(): void
    {
        $admin = $this->makeAdmin();

        $response = $this->actingAs($admin)->get('/admin');

        $response->assertOk();
        $response->assertDontSee(route('admin.traveler-verifications'), false);
    }

    // -----------------------------------------------------------------
    // معماری — بدون تغییر مستقیم مدل، بدون تکرار قانون کسب‌وکار
    // -----------------------------------------------------------------

    public function test_moderation_component_does_not_mutate_the_model_directly(): void
    {
        $source = file_get_contents(app_path('Http/Livewire/Admin/TravelerVerificationModeration.php'));

        $this->assertStringNotContainsString('TravelerVerification::create(', $source);
        $this->assertStringNotContainsString('new TravelerVerification(', $source);
        $this->assertStringNotContainsString('->save(', $source);
        $this->assertStringNotContainsString('->update(', $source);
        $this->assertStringNotContainsString('->status =', $source);
    }
}
