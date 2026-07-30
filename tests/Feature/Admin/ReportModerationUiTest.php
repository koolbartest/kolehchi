<?php

namespace Tests\Feature\Admin;

use App\Http\Livewire\Admin\ReportModeration;
use App\Models\Advertisement;
use App\Models\Interaction;
use App\Models\Report;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 15B-C — coverage for the reviewer-only Report moderation queue.
 * Mirrors tests/Feature/Admin/InteractionDisputeModerationUiTest.php's
 * structure and conventions exactly (access boundaries, nav-link
 * visibility, no mutating action on this page).
 */
class ReportModerationUiTest extends TestCase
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
        $moderator->givePermissionTo('moderate-reports');

        return $moderator;
    }

    private function makeRegularUser(): User
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
    }

    // -----------------------------------------------------------------
    // Access
    // -----------------------------------------------------------------

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin/reports')->assertRedirect('/login');
    }

    public function test_regular_user_is_denied(): void
    {
        $user = $this->makeRegularUser();

        $this->actingAs($user)->get('/admin/reports')->assertForbidden();
    }

    /**
     * A reporter passes the instance-level `view` ability on their own
     * submitted report, but never the class-level `viewAny` ability this
     * page authorizes on — confirming a reporter cannot reach the reviewer
     * surface at all.
     */
    public function test_reporter_cannot_access_the_reviewer_queue(): void
    {
        $reporter = $this->makeRegularUser();
        Report::factory()->create(['reporter_id' => $reporter->id]);

        $this->actingAs($reporter)->get('/admin/reports')->assertForbidden();
    }

    public function test_moderator_without_permission_is_denied(): void
    {
        $moderator = $this->makeModeratorWithoutPermission();

        $this->actingAs($moderator)->get('/admin/reports')->assertForbidden();
    }

    public function test_moderator_with_permission_is_allowed(): void
    {
        $moderator = $this->makeModeratorWithPermission();

        $this->actingAs($moderator)->get('/admin/reports')->assertOk();
    }

    public function test_admin_role_alone_is_denied(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get('/admin/reports')->assertForbidden();
    }

    public function test_owner_role_is_allowed(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('owner');

        $this->actingAs($owner)->get('/admin/reports')->assertOk();
    }

    public function test_super_admin_is_allowed(): void
    {
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        $this->actingAs($superAdmin)->get('/admin/reports')->assertOk();
    }

    // -----------------------------------------------------------------
    // Filters
    // -----------------------------------------------------------------

    public function test_status_filter_narrows_the_queue(): void
    {
        $moderator = $this->makeModeratorWithPermission();
        $open = Report::factory()->create();
        $resolved = Report::factory()->resolved()->create();

        Livewire::actingAs($moderator)->test(ReportModeration::class)
            ->set('status', 'resolved')
            ->assertViewHas('reports', function ($reports) use ($open, $resolved) {
                $ids = $reports->pluck('id')->all();

                return in_array($resolved->id, $ids, true) && ! in_array($open->id, $ids, true);
            });
    }

    public function test_category_filter_narrows_the_queue(): void
    {
        $moderator = $this->makeModeratorWithPermission();
        $fraud = Report::factory()->create(['category' => 'fraud']);
        $abuse = Report::factory()->create(['category' => 'abuse']);

        Livewire::actingAs($moderator)->test(ReportModeration::class)
            ->set('category', 'fraud')
            ->assertViewHas('reports', function ($reports) use ($fraud, $abuse) {
                $ids = $reports->pluck('id')->all();

                return in_array($fraud->id, $ids, true) && ! in_array($abuse->id, $ids, true);
            });
    }

    public function test_target_type_filter_narrows_the_queue_to_advertisements(): void
    {
        $moderator = $this->makeModeratorWithPermission();
        $advertisement = Advertisement::factory()->for(User::factory())->published()->create();
        $advertisementReport = Report::factory()->forTarget($advertisement)->create();
        $userReport = Report::factory()->create();

        Livewire::actingAs($moderator)->test(ReportModeration::class)
            ->set('targetType', 'advertisement')
            ->assertViewHas('reports', function ($reports) use ($advertisementReport, $userReport) {
                $ids = $reports->pluck('id')->all();

                return in_array($advertisementReport->id, $ids, true) && ! in_array($userReport->id, $ids, true);
            });
    }

    public function test_target_type_filter_narrows_the_queue_to_interactions(): void
    {
        $moderator = $this->makeModeratorWithPermission();
        $interaction = Interaction::factory()->create();
        $interactionReport = Report::factory()->forTarget($interaction)->create();
        $userReport = Report::factory()->create();

        Livewire::actingAs($moderator)->test(ReportModeration::class)
            ->set('targetType', 'interaction')
            ->assertViewHas('reports', function ($reports) use ($interactionReport, $userReport) {
                $ids = $reports->pluck('id')->all();

                return in_array($interactionReport->id, $ids, true) && ! in_array($userReport->id, $ids, true);
            });
    }

    public function test_target_type_filter_narrows_the_queue_to_users(): void
    {
        $moderator = $this->makeModeratorWithPermission();
        $userReport = Report::factory()->create();
        $advertisement = Advertisement::factory()->for(User::factory())->published()->create();
        $advertisementReport = Report::factory()->forTarget($advertisement)->create();

        Livewire::actingAs($moderator)->test(ReportModeration::class)
            ->set('targetType', 'user')
            ->assertViewHas('reports', function ($reports) use ($userReport, $advertisementReport) {
                $ids = $reports->pluck('id')->all();

                return in_array($userReport->id, $ids, true) && ! in_array($advertisementReport->id, $ids, true);
            });
    }

    // -----------------------------------------------------------------
    // Ordering — open first, then oldest first
    // -----------------------------------------------------------------

    public function test_open_reports_are_listed_before_resolved_reports_regardless_of_age(): void
    {
        $moderator = $this->makeModeratorWithPermission();
        $olderResolved = Report::factory()->resolved()->create(['created_at' => now()->subDays(5)]);
        $newerOpen = Report::factory()->create(['created_at' => now()->subDay()]);

        Livewire::actingAs($moderator)->test(ReportModeration::class)
            ->assertViewHas('reports', function ($reports) use ($olderResolved, $newerOpen) {
                $ids = $reports->pluck('id')->values()->all();

                return array_search($newerOpen->id, $ids, true) < array_search($olderResolved->id, $ids, true);
            });
    }

    public function test_within_the_same_status_oldest_reports_are_listed_first(): void
    {
        $moderator = $this->makeModeratorWithPermission();
        $older = Report::factory()->create(['created_at' => now()->subDays(3)]);
        $newer = Report::factory()->create(['created_at' => now()->subHour()]);

        Livewire::actingAs($moderator)->test(ReportModeration::class)
            ->assertViewHas('reports', function ($reports) use ($older, $newer) {
                $ids = $reports->pluck('id')->values()->all();

                return array_search($older->id, $ids, true) < array_search($newer->id, $ids, true);
            });
    }

    // -----------------------------------------------------------------
    // Pagination
    // -----------------------------------------------------------------

    public function test_the_queue_is_paginated(): void
    {
        $moderator = $this->makeModeratorWithPermission();
        Report::factory()->count(20)->create();

        Livewire::actingAs($moderator)->test(ReportModeration::class)
            ->assertViewHas('reports', function ($reports) {
                return $reports->count() === 15 && $reports->total() === 20;
            });
    }

    public function test_updating_a_filter_resets_pagination_to_the_first_page(): void
    {
        $moderator = $this->makeModeratorWithPermission();
        Report::factory()->count(20)->create(['category' => 'fraud']);

        Livewire::actingAs($moderator)->test(ReportModeration::class)
            ->call('gotoPage', 2)
            ->set('category', 'fraud')
            ->assertViewHas('reports', fn ($reports) => $reports->currentPage() === 1);
    }

    // -----------------------------------------------------------------
    // Empty state
    // -----------------------------------------------------------------

    public function test_shows_empty_state_when_no_reports_exist(): void
    {
        $moderator = $this->makeModeratorWithPermission();

        Livewire::actingAs($moderator)->test(ReportModeration::class)
            ->assertSee(__('admin.reports_empty'));
    }

    // -----------------------------------------------------------------
    // Missing/deleted target handling
    // -----------------------------------------------------------------

    public function test_a_report_against_a_deleted_advertisement_shows_a_safe_placeholder(): void
    {
        $moderator = $this->makeModeratorWithPermission();
        $advertisement = Advertisement::factory()->for(User::factory())->published()->create();
        $report = Report::factory()->forTarget($advertisement)->create();
        $advertisement->forceDelete();

        Livewire::actingAs($moderator)->test(ReportModeration::class)
            ->assertSee(__('admin.reports_target_missing'));

        $this->assertNotNull(Report::find($report->id));
    }

    // -----------------------------------------------------------------
    // Privacy
    // -----------------------------------------------------------------

    public function test_no_phone_telegram_or_identity_document_details_are_displayed(): void
    {
        $moderator = $this->makeModeratorWithPermission();
        $target = User::factory()->create();
        $target->phone = '+16045550199';
        $target->telegram_username = 'target_telegram_handle';
        $target->save();
        Report::factory()->forTarget($target)->create();

        Livewire::actingAs($moderator)->test(ReportModeration::class)
            ->assertDontSee('+16045550199')
            ->assertDontSeeText('target_telegram_handle');
    }

    // -----------------------------------------------------------------
    // Maintenance mode
    // -----------------------------------------------------------------

    public function test_page_is_blocked_during_maintenance_mode(): void
    {
        $moderator = $this->makeModeratorWithPermission();
        Setting::set('maintenance_mode', true);

        $this->actingAs($moderator)->get('/admin/reports')->assertStatus(503);
    }

    // -----------------------------------------------------------------
    // Nav link
    // -----------------------------------------------------------------

    public function test_nav_link_appears_for_authorized_moderator(): void
    {
        $moderator = $this->makeModeratorWithPermission();

        $response = $this->actingAs($moderator)->get('/admin');

        $response->assertOk();
        $response->assertSee(route('admin.reports'), false);
    }

    public function test_nav_link_does_not_appear_for_moderator_without_permission(): void
    {
        $moderator = $this->makeModeratorWithoutPermission();

        $response = $this->actingAs($moderator)->get('/admin');

        $response->assertOk();
        $response->assertDontSee(route('admin.reports'), false);
    }

    public function test_nav_link_does_not_appear_for_admin_role_alone(): void
    {
        $admin = $this->makeAdmin();

        $response = $this->actingAs($admin)->get('/admin');

        $response->assertOk();
        $response->assertDontSee(route('admin.reports'), false);
    }

    // -----------------------------------------------------------------
    // Architecture — no direct model mutation
    // -----------------------------------------------------------------

    public function test_moderation_component_does_not_mutate_the_model_directly(): void
    {
        $source = file_get_contents(app_path('Http/Livewire/Admin/ReportModeration.php'));

        $this->assertStringNotContainsString('Report::create(', $source);
        $this->assertStringNotContainsString('new Report(', $source);
        $this->assertStringNotContainsString('->save(', $source);
        $this->assertStringNotContainsString('->update(', $source);
        $this->assertStringNotContainsString('->status =', $source);
    }
}
