<?php

namespace Tests\Feature\Admin;

use App\Http\Livewire\Admin\ReportReview;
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
 * Phase 15B-C — coverage for the reviewer-only Report detail/review page.
 * Mirrors tests/Feature/Admin/InteractionDisputeReviewUiTest.php's structure
 * and conventions exactly: a reporter can never reach this page even for
 * their own submitted report, every action still passes through
 * ReportService untouched, and each transition is only ever available while
 * the report is in a state it applies to.
 */
class ReportReviewUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function makeModerator(): User
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('moderate-reports');

        return $moderator;
    }

    private function makeModeratorWithoutPermission(): User
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');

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
        $report = Report::factory()->create();

        $this->get("/admin/reports/{$report->id}")->assertRedirect('/login');
    }

    public function test_regular_user_is_denied(): void
    {
        $user = $this->makeRegularUser();
        $report = Report::factory()->create();

        $this->actingAs($user)->get("/admin/reports/{$report->id}")->assertForbidden();
    }

    /**
     * The core security requirement of this Slice: a reporter passes
     * ReportPolicy::view() on their own record, but this page authorizes on
     * the class-level `viewAny` ability instead — a reporter must never
     * reach the reviewer detail page for their own report.
     */
    public function test_reporter_cannot_access_the_reviewer_detail_page_for_their_own_report(): void
    {
        $reporter = $this->makeRegularUser();
        $report = Report::factory()->create(['reporter_id' => $reporter->id]);

        $this->actingAs($reporter)->get("/admin/reports/{$report->id}")->assertForbidden();
    }

    public function test_moderator_without_permission_is_denied(): void
    {
        $moderator = $this->makeModeratorWithoutPermission();
        $report = Report::factory()->create();

        $this->actingAs($moderator)->get("/admin/reports/{$report->id}")->assertForbidden();
    }

    public function test_moderator_with_permission_is_allowed(): void
    {
        $moderator = $this->makeModerator();
        $report = Report::factory()->create();

        $this->actingAs($moderator)->get("/admin/reports/{$report->id}")->assertOk();
    }

    // -----------------------------------------------------------------
    // Happy path — mark under review / resolve / dismiss
    // -----------------------------------------------------------------

    public function test_moderator_can_mark_an_open_report_under_review(): void
    {
        $moderator = $this->makeModerator();
        $report = Report::factory()->create();

        Livewire::actingAs($moderator)->test(ReportReview::class, ['report' => $report])
            ->call('markUnderReview')
            ->assertHasNoErrors();

        $this->assertSame('under_review', $report->fresh()->status->value);
    }

    public function test_moderator_can_resolve_an_open_report(): void
    {
        $moderator = $this->makeModerator();
        $report = Report::factory()->create();

        Livewire::actingAs($moderator)->test(ReportReview::class, ['report' => $report])
            ->set('resolutionNotes', 'Confirmed violation, action taken.')
            ->call('resolve')
            ->assertHasNoErrors();

        $fresh = $report->fresh();
        $this->assertSame('resolved', $fresh->status->value);
        $this->assertSame($moderator->id, $fresh->resolved_by);
        $this->assertNotNull($fresh->resolved_at);
        $this->assertSame('Confirmed violation, action taken.', $fresh->resolution_notes);
    }

    public function test_moderator_can_dismiss_an_open_report(): void
    {
        $moderator = $this->makeModerator();
        $report = Report::factory()->create();

        Livewire::actingAs($moderator)->test(ReportReview::class, ['report' => $report])
            ->set('resolutionNotes', 'No policy violation found.')
            ->call('dismiss')
            ->assertHasNoErrors();

        $fresh = $report->fresh();
        $this->assertSame('dismissed', $fresh->status->value);
        $this->assertSame($moderator->id, $fresh->resolved_by);
    }

    public function test_moderator_can_resolve_an_under_review_report(): void
    {
        $moderator = $this->makeModerator();
        $report = Report::factory()->underReview()->create();

        Livewire::actingAs($moderator)->test(ReportReview::class, ['report' => $report])
            ->call('resolve')
            ->assertHasNoErrors();

        $this->assertSame('resolved', $report->fresh()->status->value);
    }

    public function test_moderator_can_dismiss_an_under_review_report(): void
    {
        $moderator = $this->makeModerator();
        $report = Report::factory()->underReview()->create();

        Livewire::actingAs($moderator)->test(ReportReview::class, ['report' => $report])
            ->call('dismiss')
            ->assertHasNoErrors();

        $this->assertSame('dismissed', $report->fresh()->status->value);
    }

    public function test_resolution_notes_are_optional(): void
    {
        $moderator = $this->makeModerator();
        $report = Report::factory()->create();

        Livewire::actingAs($moderator)->test(ReportReview::class, ['report' => $report])
            ->call('resolve')
            ->assertHasNoErrors();

        $this->assertNull($report->fresh()->resolution_notes);
    }

    // -----------------------------------------------------------------
    // Resolution notes validation
    // -----------------------------------------------------------------

    public function test_resolution_notes_over_maximum_length_fail_validation(): void
    {
        $moderator = $this->makeModerator();
        $report = Report::factory()->create();

        Livewire::actingAs($moderator)->test(ReportReview::class, ['report' => $report])
            ->set('resolutionNotes', str_repeat('a', 1001))
            ->call('resolve')
            ->assertHasErrors(['resolutionNotes' => 'max']);

        $this->assertSame('open', $report->fresh()->status->value);
    }

    public function test_resolution_notes_at_maximum_length_are_accepted(): void
    {
        $moderator = $this->makeModerator();
        $report = Report::factory()->create();

        Livewire::actingAs($moderator)->test(ReportReview::class, ['report' => $report])
            ->set('resolutionNotes', str_repeat('a', 1000))
            ->call('resolve')
            ->assertHasNoErrors();

        $this->assertSame(1000, strlen($report->fresh()->resolution_notes));
    }

    // -----------------------------------------------------------------
    // Invalid transitions / stale state — safe feedback, not an exception
    // -----------------------------------------------------------------

    public function test_marking_an_already_under_review_report_returns_safe_feedback(): void
    {
        $moderator = $this->makeModerator();
        $report = Report::factory()->underReview()->create();

        Livewire::actingAs($moderator)->test(ReportReview::class, ['report' => $report])
            ->call('markUnderReview')
            ->assertHasErrors(['report_moderation'])
            ->assertSee(__('admin.report_not_open'));
    }

    public function test_marking_a_resolved_report_under_review_returns_safe_feedback(): void
    {
        $moderator = $this->makeModerator();
        $report = Report::factory()->resolved()->create();

        Livewire::actingAs($moderator)->test(ReportReview::class, ['report' => $report])
            ->call('markUnderReview')
            ->assertHasErrors(['report_moderation'])
            ->assertSee(__('admin.report_not_open'));
    }

    public function test_resolving_an_already_resolved_report_returns_safe_feedback(): void
    {
        $moderator = $this->makeModerator();
        $report = Report::factory()->resolved()->create();

        Livewire::actingAs($moderator)->test(ReportReview::class, ['report' => $report])
            ->call('resolve')
            ->assertHasErrors(['report_moderation'])
            ->assertSee(__('admin.report_not_actionable'));
    }

    public function test_dismissing_a_dismissed_report_returns_safe_feedback(): void
    {
        $moderator = $this->makeModerator();
        $report = Report::factory()->dismissed()->create();

        Livewire::actingAs($moderator)->test(ReportReview::class, ['report' => $report])
            ->call('dismiss')
            ->assertHasErrors(['report_moderation'])
            ->assertSee(__('admin.report_not_actionable'));
    }

    /**
     * Simulates double-submission / stale UI state: the same live component
     * instance is used for both attempts, so the second call reflects what
     * a user double-clicking (or a second tab acting on the same stale page)
     * would actually trigger — the transition must not silently succeed
     * twice, and the report must remain in the first successful outcome.
     */
    public function test_a_report_cannot_be_resolved_a_second_time_via_the_ui(): void
    {
        $moderator = $this->makeModerator();
        $report = Report::factory()->create();

        $component = Livewire::actingAs($moderator)->test(ReportReview::class, ['report' => $report]);

        $component->call('resolve')->assertHasNoErrors();

        $component->call('dismiss')
            ->assertHasErrors(['report_moderation'])
            ->assertSee(__('admin.report_not_actionable'));

        $this->assertSame('resolved', $report->fresh()->status->value);
    }

    public function test_double_clicking_resolve_only_applies_the_transition_once(): void
    {
        $moderator = $this->makeModerator();
        $report = Report::factory()->create();

        $component = Livewire::actingAs($moderator)->test(ReportReview::class, ['report' => $report]);

        $component->call('resolve')->assertHasNoErrors();
        $component->call('resolve')
            ->assertHasErrors(['report_moderation'])
            ->assertSee(__('admin.report_not_actionable'));

        $this->assertSame(1, \App\Models\AdminAuditLog::where('action', 'report.resolved')
            ->where('subject_id', $report->id)->count());
    }

    // -----------------------------------------------------------------
    // Missing/deleted target handling
    // -----------------------------------------------------------------

    public function test_a_report_against_a_deleted_advertisement_renders_a_safe_placeholder(): void
    {
        $moderator = $this->makeModerator();
        $advertisement = Advertisement::factory()->for(User::factory())->published()->create();
        $report = Report::factory()->forTarget($advertisement)->create();
        $advertisement->forceDelete();

        $response = $this->actingAs($moderator)->get("/admin/reports/{$report->id}");

        $response->assertOk();
        $response->assertSee(__('admin.reports_target_missing'));
    }

    // -----------------------------------------------------------------
    // Detail rendering
    // -----------------------------------------------------------------

    public function test_detail_page_shows_reporter_category_explanation_and_target(): void
    {
        $moderator = $this->makeModerator();
        $reporter = User::factory()->create(['name' => 'Jane Reporter']);
        $target = User::factory()->create(['name' => 'John Target']);
        $report = Report::factory()->forTarget($target)->create([
            'reporter_id' => $reporter->id,
            'category' => 'harassment',
            'explanation' => 'Repeated unwanted contact after being asked to stop.',
        ]);

        $response = $this->actingAs($moderator)->get("/admin/reports/{$report->id}");

        $response->assertOk();
        $response->assertSee('Jane Reporter');
        $response->assertSee('John Target');
        $response->assertSee('Repeated unwanted contact after being asked to stop.');
    }

    public function test_detail_page_shows_resolved_by_and_resolved_at_after_resolution(): void
    {
        $moderator = $this->makeModerator();
        $report = Report::factory()->resolved()->create();

        $response = $this->actingAs($moderator)->get("/admin/reports/{$report->id}");

        $response->assertOk();
        $response->assertSee($report->resolvedBy->name);
    }

    // -----------------------------------------------------------------
    // Privacy
    // -----------------------------------------------------------------

    public function test_no_phone_or_telegram_details_are_displayed(): void
    {
        $moderator = $this->makeModerator();
        $target = User::factory()->create();
        $target->phone = '+16045550199';
        $target->telegram_username = 'target_telegram_handle';
        $target->save();
        $report = Report::factory()->forTarget($target)->create();

        $response = $this->actingAs($moderator)->get("/admin/reports/{$report->id}");

        $response->assertOk();
        $response->assertDontSee('+16045550199');
        $response->assertDontSeeText('target_telegram_handle');
    }

    public function test_no_phone_or_telegram_details_leak_via_an_interaction_target(): void
    {
        $moderator = $this->makeModerator();
        $owner = User::factory()->create();
        $owner->phone = '+16045550199';
        $owner->telegram_username = 'owner_telegram_handle';
        $owner->save();
        $interaction = Interaction::factory()->create(['owner_id' => $owner->id]);
        $report = Report::factory()->forTarget($interaction)->create();

        $response = $this->actingAs($moderator)->get("/admin/reports/{$report->id}");

        $response->assertOk();
        $response->assertDontSee('+16045550199');
        $response->assertDontSeeText('owner_telegram_handle');
    }

    // -----------------------------------------------------------------
    // Maintenance mode
    // -----------------------------------------------------------------

    public function test_page_is_blocked_during_maintenance_mode(): void
    {
        $moderator = $this->makeModerator();
        $report = Report::factory()->create();
        Setting::set('maintenance_mode', true);

        $this->actingAs($moderator)->get("/admin/reports/{$report->id}")->assertStatus(503);
    }

    public function test_mark_under_review_is_blocked_during_maintenance_mode(): void
    {
        $moderator = $this->makeModerator();
        $report = Report::factory()->create();
        Setting::set('maintenance_mode', true);

        Livewire::actingAs($moderator)->test(ReportReview::class, ['report' => $report])
            ->call('markUnderReview')
            ->assertStatus(503);

        $this->assertSame('open', $report->fresh()->status->value);
    }

    public function test_resolve_is_blocked_during_maintenance_mode(): void
    {
        $moderator = $this->makeModerator();
        $report = Report::factory()->create();
        Setting::set('maintenance_mode', true);

        Livewire::actingAs($moderator)->test(ReportReview::class, ['report' => $report])
            ->call('resolve')
            ->assertStatus(503);

        $this->assertSame('open', $report->fresh()->status->value);
    }

    public function test_dismiss_is_blocked_during_maintenance_mode(): void
    {
        $moderator = $this->makeModerator();
        $report = Report::factory()->create();
        Setting::set('maintenance_mode', true);

        Livewire::actingAs($moderator)->test(ReportReview::class, ['report' => $report])
            ->call('dismiss')
            ->assertStatus(503);

        $this->assertSame('open', $report->fresh()->status->value);
    }

    // -----------------------------------------------------------------
    // Audit log
    // -----------------------------------------------------------------

    public function test_audit_log_entry_is_created_for_resolve(): void
    {
        $moderator = $this->makeModerator();
        $report = Report::factory()->create();

        Livewire::actingAs($moderator)->test(ReportReview::class, ['report' => $report])
            ->set('resolutionNotes', 'Confidential internal note for the audit log test.')
            ->call('resolve');

        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'report.resolved',
            'subject_id' => $report->id,
        ]);
    }

    // -----------------------------------------------------------------
    // Architecture — no direct model mutation, no repeated business rule
    // -----------------------------------------------------------------

    public function test_review_component_does_not_mutate_the_model_directly(): void
    {
        $source = file_get_contents(app_path('Http/Livewire/Admin/ReportReview.php'));

        $this->assertStringNotContainsString('Report::create(', $source);
        $this->assertStringNotContainsString('new Report(', $source);
        $this->assertStringNotContainsString('$this->report->save(', $source);
        $this->assertStringNotContainsString('$this->report->update(', $source);
        $this->assertStringNotContainsString('->status =', $source);
        $this->assertStringNotContainsString('->resolved_by =', $source);

        $this->assertStringContainsString('markUnderReview', $source);
        $this->assertStringContainsString('resolve', $source);
        $this->assertStringContainsString('dismiss', $source);
    }
}
