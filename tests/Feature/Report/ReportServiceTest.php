<?php

namespace Tests\Feature\Report;

use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use App\Exceptions\Report\ReportException;
use App\Models\AdminAuditLog;
use App\Models\Advertisement;
use App\Models\Interaction;
use App\Models\Report;
use App\Models\Setting;
use App\Models\User;
use App\Policies\ReportPolicy;
use App\Services\ReportService;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 15B-A — coverage for App\Services\ReportService::submit(), the sole
 * write path this Phase builds. No resolve()/dismiss() exists yet (Phase
 * 15B-C) — "resolved"/"dismissed" fixtures below are created directly via
 * ReportFactory states, simulating what that future phase's Service methods
 * will eventually produce, purely to test that historical resolved/
 * dismissed reports never block a fresh one.
 */
class ReportServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function service(): ReportService
    {
        return app(ReportService::class);
    }

    private function activeUser(): User
    {
        return User::factory()->create();
    }

    // -----------------------------------------------------------------
    // Each approved target type
    // -----------------------------------------------------------------

    public function test_user_can_report_another_user(): void
    {
        $reporter = $this->activeUser();
        $target = $this->activeUser();

        $report = $this->service()->submit($reporter, $target, ReportCategory::Harassment, 'Repeated unwanted messages.');

        $this->assertSame($reporter->id, $report->reporter_id);
        $this->assertSame($target->getMorphClass(), $report->reportable_type);
        $this->assertSame($target->id, $report->reportable_id);
        $this->assertSame(ReportCategory::Harassment, $report->category);
        $this->assertSame(ReportStatus::Open, $report->status);
    }

    public function test_user_can_report_an_advertisement(): void
    {
        $reporter = $this->activeUser();
        $advertisement = Advertisement::factory()->published()->create();

        $report = $this->service()->submit($reporter, $advertisement, ReportCategory::Fraud, 'This listing looks fraudulent.');

        $this->assertSame($advertisement->getMorphClass(), $report->reportable_type);
        $this->assertSame($advertisement->id, $report->reportable_id);
    }

    public function test_participant_can_report_an_interaction(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = Interaction::factory()->create([
            'owner_id' => $owner->id,
            'requester_id' => $requester->id,
        ]);

        $report = $this->service()->submit($requester, $interaction, ReportCategory::UnsafeBehavior, 'Unsafe meetup conditions.');

        $this->assertSame($interaction->getMorphClass(), $report->reportable_type);
        $this->assertSame($interaction->id, $report->reportable_id);
    }

    public function test_explanation_is_optional(): void
    {
        $reporter = $this->activeUser();
        $target = $this->activeUser();

        $report = $this->service()->submit($reporter, $target, ReportCategory::Other);

        $this->assertNull($report->explanation);
    }

    // -----------------------------------------------------------------
    // Self-report rejection
    // -----------------------------------------------------------------

    public function test_user_cannot_report_themselves(): void
    {
        $user = $this->activeUser();

        $this->expectException(AuthorizationException::class);

        $this->service()->submit($user, $user, ReportCategory::Abuse, 'Reporting myself.');
    }

    public function test_user_cannot_report_their_own_advertisement(): void
    {
        $owner = $this->activeUser();
        $advertisement = Advertisement::factory()->published()->create(['user_id' => $owner->id]);

        $this->expectException(AuthorizationException::class);

        $this->service()->submit($owner, $advertisement, ReportCategory::Other, 'Reporting my own listing.');
    }

    // -----------------------------------------------------------------
    // Unauthorized target rejection
    // -----------------------------------------------------------------

    public function test_user_cannot_report_an_advertisement_they_cannot_view(): void
    {
        $reporter = $this->activeUser();
        $advertisement = Advertisement::factory()->create(['status' => Advertisement::STATUS_PENDING_REVIEW]);

        $this->expectException(AuthorizationException::class);

        $this->service()->submit($reporter, $advertisement, ReportCategory::Other, 'Cannot legitimately see this listing.');
    }

    public function test_non_participant_cannot_report_an_interaction(): void
    {
        $interaction = Interaction::factory()->create();
        $outsider = $this->activeUser();

        $this->expectException(AuthorizationException::class);

        $this->service()->submit($outsider, $interaction, ReportCategory::Fraud, 'Not part of this interaction.');
    }

    public function test_suspended_user_cannot_submit_a_report(): void
    {
        $suspended = User::factory()->suspended()->create();
        $target = $this->activeUser();

        $this->expectException(AuthorizationException::class);

        $this->service()->submit($suspended, $target, ReportCategory::Abuse, 'Attempting while suspended.');
    }

    /**
     * Tests App\Policies\ReportPolicy directly, bypassing Gate::forUser()
     * entirely — mirrors the identical direct-Policy-instantiation pattern
     * tests/Feature/Interaction/InteractionServiceTest.php already uses for
     * an equivalent Policy-only assertion.
     */
    public function test_policy_directly_denies_self_report(): void
    {
        $user = $this->activeUser();

        $this->assertFalse((new ReportPolicy)->submit($user, $user));
    }

    // -----------------------------------------------------------------
    // Duplicate-open-report behavior
    // -----------------------------------------------------------------

    public function test_duplicate_open_report_against_the_same_target_is_rejected(): void
    {
        $reporter = $this->activeUser();
        $target = $this->activeUser();
        $this->service()->submit($reporter, $target, ReportCategory::Abuse, 'First report.');

        try {
            $this->service()->submit($reporter, $target, ReportCategory::Fraud, 'Second report, same target.');
            $this->fail('Expected ReportException was not thrown.');
        } catch (ReportException $e) {
            $this->assertSame('duplicate_open_report', $e->reason);
        }

        $this->assertSame(1, Report::where('reporter_id', $reporter->id)->count());
    }

    public function test_duplicate_under_review_report_against_the_same_target_is_rejected(): void
    {
        $reporter = $this->activeUser();
        $target = $this->activeUser();
        Report::factory()->underReview()->forTarget($target)->create(['reporter_id' => $reporter->id]);

        $this->expectException(ReportException::class);

        $this->service()->submit($reporter, $target, ReportCategory::Fraud, 'Another report while under review.');
    }

    public function test_a_different_reporter_may_still_report_the_same_target(): void
    {
        $target = $this->activeUser();
        $firstReporter = $this->activeUser();
        $secondReporter = $this->activeUser();
        $this->service()->submit($firstReporter, $target, ReportCategory::Abuse, 'First reporter.');

        $report = $this->service()->submit($secondReporter, $target, ReportCategory::Fraud, 'Second, different reporter.');

        $this->assertSame($secondReporter->id, $report->reporter_id);
    }

    // -----------------------------------------------------------------
    // Resolved/dismissed history preservation
    // -----------------------------------------------------------------

    public function test_a_resolved_report_does_not_block_a_new_report(): void
    {
        $reporter = $this->activeUser();
        $target = $this->activeUser();
        $priorReport = Report::factory()->resolved()->forTarget($target)->create(['reporter_id' => $reporter->id]);

        $newReport = $this->service()->submit($reporter, $target, ReportCategory::Harassment, 'A new incident occurred.');

        $this->assertNotSame($priorReport->id, $newReport->id);
        $this->assertSame(ReportStatus::Resolved, $priorReport->fresh()->status);
        $this->assertSame(ReportStatus::Open, $newReport->status);
    }

    public function test_a_dismissed_report_does_not_block_a_new_report(): void
    {
        $reporter = $this->activeUser();
        $target = $this->activeUser();
        Report::factory()->dismissed()->forTarget($target)->create(['reporter_id' => $reporter->id]);

        $newReport = $this->service()->submit($reporter, $target, ReportCategory::Harassment, 'A new incident occurred.');

        $this->assertSame(ReportStatus::Open, $newReport->status);
        $this->assertSame(2, Report::where('reporter_id', $reporter->id)->count());
    }

    // -----------------------------------------------------------------
    // Explanation validation
    // -----------------------------------------------------------------

    public function test_explanation_over_maximum_length_is_rejected(): void
    {
        $reporter = $this->activeUser();
        $target = $this->activeUser();

        try {
            $this->service()->submit($reporter, $target, ReportCategory::Other, str_repeat('a', 2001));
            $this->fail('Expected ReportException was not thrown.');
        } catch (ReportException $e) {
            $this->assertSame('explanation_invalid', $e->reason);
        }

        $this->assertSame(0, Report::count());
    }

    public function test_explanation_at_maximum_length_is_accepted(): void
    {
        $reporter = $this->activeUser();
        $target = $this->activeUser();

        $report = $this->service()->submit($reporter, $target, ReportCategory::Other, str_repeat('a', 2000));

        $this->assertSame(2000, strlen($report->explanation));
    }

    // -----------------------------------------------------------------
    // Transaction rollback
    // -----------------------------------------------------------------

    public function test_target_not_found_does_not_create_a_report(): void
    {
        $reporter = $this->activeUser();
        $target = $this->activeUser();
        $target->delete();

        try {
            $this->service()->submit($reporter, $target, ReportCategory::Abuse, 'Target no longer exists.');
            $this->fail('Expected ReportException was not thrown.');
        } catch (ReportException $e) {
            $this->assertSame('reportable_not_found', $e->reason);
        }

        $this->assertSame(0, Report::count());
    }

    // -----------------------------------------------------------------
    // Audit log
    // -----------------------------------------------------------------

    public function test_audit_log_is_written_for_a_submitted_report(): void
    {
        $reporter = $this->activeUser();
        $target = $this->activeUser();

        $report = $this->service()->submit($reporter, $target, ReportCategory::Abuse, 'Audit log coverage.');

        $log = AdminAuditLog::where('action', 'report.submitted')
            ->where('subject_id', $report->id)
            ->firstOrFail();

        $this->assertSame($reporter->id, $log->actor_user_id);
        $this->assertSame(Report::class, $log->subject_type);
        $this->assertSame('abuse', $log->after_json['category']);
    }

    // -----------------------------------------------------------------
    // Privacy
    // -----------------------------------------------------------------

    public function test_no_phone_or_telegram_information_is_persisted(): void
    {
        $reporter = $this->activeUser();
        $target = $this->activeUser();
        $target->phone = '+16045550199';
        $target->telegram_username = 'target_telegram';
        $target->save();

        $report = $this->service()->submit($reporter, $target, ReportCategory::Abuse, 'Privacy coverage.');

        $columns = array_keys($report->getAttributes());
        $this->assertNotContains('phone', $columns);
        $this->assertNotContains('phone_encrypted', $columns);
        $this->assertNotContains('telegram_username', $columns);
    }

    public function test_audit_log_never_contains_phone_or_telegram_information(): void
    {
        $reporter = $this->activeUser();
        $reporter->phone = '+16045550199';
        $reporter->save();
        $target = $this->activeUser();

        $this->service()->submit($reporter, $target, ReportCategory::Abuse, 'Privacy audit coverage.');

        $log = AdminAuditLog::where('action', 'report.submitted')->firstOrFail();
        $this->assertStringNotContainsString('+16045550199', json_encode($log->after_json));
    }

    // -----------------------------------------------------------------
    // Maintenance mode
    // -----------------------------------------------------------------

    /**
     * Maintenance mode is enforced only at the Livewire/route/middleware
     * layer in this project (App\Http\Middleware\CheckMaintenanceMode,
     * App\Http\Livewire\Concerns\BlocksDuringMaintenance) — no existing
     * Service checks it directly (see ContactRequestService/
     * InteractionService). This Phase ships no UI, so ReportService follows
     * the exact same precedent: calling it directly is unaffected by the
     * Setting.
     */
    public function test_report_submission_is_not_blocked_by_maintenance_mode(): void
    {
        Setting::set('maintenance_mode', true);

        $reporter = $this->activeUser();
        $target = $this->activeUser();

        $report = $this->service()->submit($reporter, $target, ReportCategory::Abuse, 'Maintenance mode coverage.');

        $this->assertInstanceOf(Report::class, $report);
    }

    // -----------------------------------------------------------------
    // Staff moderation visibility
    // -----------------------------------------------------------------

    public function test_staff_with_permission_can_view_any_reports(): void
    {
        $staff = $this->activeUser();
        $staff->assignRole('moderator');
        $staff->givePermissionTo('moderate-reports');

        $this->assertTrue((new ReportPolicy)->viewAny($staff));
    }

    public function test_moderator_without_permission_cannot_view_any_reports(): void
    {
        $moderator = $this->activeUser();
        $moderator->assignRole('moderator');

        $this->assertFalse((new ReportPolicy)->viewAny($moderator));
    }

    public function test_reporter_can_view_their_own_report(): void
    {
        $reporter = $this->activeUser();
        $target = $this->activeUser();
        $report = $this->service()->submit($reporter, $target, ReportCategory::Abuse, 'Own report visibility.');

        $this->assertTrue((new ReportPolicy)->view($reporter, $report));
    }

    public function test_unrelated_user_cannot_view_someone_elses_report(): void
    {
        $reporter = $this->activeUser();
        $target = $this->activeUser();
        $report = $this->service()->submit($reporter, $target, ReportCategory::Abuse, 'Not my report.');
        $outsider = $this->activeUser();

        $this->assertFalse((new ReportPolicy)->view($outsider, $report));
    }
}
