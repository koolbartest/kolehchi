<?php

namespace Tests\Feature\Report;

use App\Enums\ReportStatus;
use App\Exceptions\Report\ReportException;
use App\Models\AdminAuditLog;
use App\Models\Report;
use App\Models\User;
use App\Services\ReportService;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 15B-C — coverage for App\Services\ReportService's staff moderation
 * transitions: markUnderReview()/resolve()/dismiss(). Complements
 * tests/Feature/Report/ReportServiceTest.php, which covers submit() only.
 */
class ReportModerationServiceTest extends TestCase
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

    private function moderator(): User
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('moderate-reports');

        return $moderator;
    }

    private function moderatorWithoutPermission(): User
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');

        return $moderator;
    }

    // -----------------------------------------------------------------
    // open -> under_review
    // -----------------------------------------------------------------

    public function test_staff_can_mark_an_open_report_under_review(): void
    {
        $moderator = $this->moderator();
        $report = Report::factory()->create();

        $updated = $this->service()->markUnderReview($moderator, $report);

        $this->assertSame(ReportStatus::UnderReview, $updated->status);
        $this->assertNull($updated->resolved_by);
        $this->assertNull($updated->resolved_at);
    }

    public function test_mark_under_review_requires_moderate_reports_permission(): void
    {
        $moderator = $this->moderatorWithoutPermission();
        $report = Report::factory()->create();

        $this->expectException(AuthorizationException::class);

        $this->service()->markUnderReview($moderator, $report);
    }

    public function test_mark_under_review_fails_on_an_already_under_review_report(): void
    {
        $moderator = $this->moderator();
        $report = Report::factory()->underReview()->create();

        try {
            $this->service()->markUnderReview($moderator, $report);
            $this->fail('Expected ReportException was not thrown.');
        } catch (ReportException $e) {
            $this->assertSame('not_open', $e->reason);
        }
    }

    public function test_mark_under_review_fails_on_a_resolved_report(): void
    {
        $moderator = $this->moderator();
        $report = Report::factory()->resolved()->create();

        try {
            $this->service()->markUnderReview($moderator, $report);
            $this->fail('Expected ReportException was not thrown.');
        } catch (ReportException $e) {
            $this->assertSame('not_open', $e->reason);
        }
    }

    public function test_mark_under_review_fails_on_a_dismissed_report(): void
    {
        $moderator = $this->moderator();
        $report = Report::factory()->dismissed()->create();

        try {
            $this->service()->markUnderReview($moderator, $report);
            $this->fail('Expected ReportException was not thrown.');
        } catch (ReportException $e) {
            $this->assertSame('not_open', $e->reason);
        }
    }

    // -----------------------------------------------------------------
    // open -> resolved / dismissed
    // -----------------------------------------------------------------

    public function test_staff_can_resolve_an_open_report(): void
    {
        $moderator = $this->moderator();
        $report = Report::factory()->create();

        $updated = $this->service()->resolve($moderator, $report, 'Confirmed and actioned.');

        $this->assertSame(ReportStatus::Resolved, $updated->status);
        $this->assertSame($moderator->id, $updated->resolved_by);
        $this->assertNotNull($updated->resolved_at);
        $this->assertSame('Confirmed and actioned.', $updated->resolution_notes);
    }

    public function test_staff_can_dismiss_an_open_report(): void
    {
        $moderator = $this->moderator();
        $report = Report::factory()->create();

        $updated = $this->service()->dismiss($moderator, $report, 'No policy violation found.');

        $this->assertSame(ReportStatus::Dismissed, $updated->status);
        $this->assertSame($moderator->id, $updated->resolved_by);
        $this->assertNotNull($updated->resolved_at);
    }

    // -----------------------------------------------------------------
    // under_review -> resolved / dismissed
    // -----------------------------------------------------------------

    public function test_staff_can_resolve_an_under_review_report(): void
    {
        $moderator = $this->moderator();
        $report = Report::factory()->underReview()->create();

        $updated = $this->service()->resolve($moderator, $report);

        $this->assertSame(ReportStatus::Resolved, $updated->status);
        $this->assertSame($moderator->id, $updated->resolved_by);
    }

    public function test_staff_can_dismiss_an_under_review_report(): void
    {
        $moderator = $this->moderator();
        $report = Report::factory()->underReview()->create();

        $updated = $this->service()->dismiss($moderator, $report);

        $this->assertSame(ReportStatus::Dismissed, $updated->status);
        $this->assertSame($moderator->id, $updated->resolved_by);
    }

    public function test_resolution_notes_are_optional(): void
    {
        $moderator = $this->moderator();
        $report = Report::factory()->create();

        $updated = $this->service()->resolve($moderator, $report);

        $this->assertNull($updated->resolution_notes);
    }

    // -----------------------------------------------------------------
    // Terminal states cannot transition again
    // -----------------------------------------------------------------

    public function test_a_resolved_report_cannot_be_resolved_again(): void
    {
        $moderator = $this->moderator();
        $report = Report::factory()->resolved()->create();

        try {
            $this->service()->resolve($moderator, $report, 'Trying again.');
            $this->fail('Expected ReportException was not thrown.');
        } catch (ReportException $e) {
            $this->assertSame('not_actionable', $e->reason);
        }
    }

    public function test_a_resolved_report_cannot_be_dismissed(): void
    {
        $moderator = $this->moderator();
        $report = Report::factory()->resolved()->create();

        try {
            $this->service()->dismiss($moderator, $report);
            $this->fail('Expected ReportException was not thrown.');
        } catch (ReportException $e) {
            $this->assertSame('not_actionable', $e->reason);
        }
    }

    public function test_a_dismissed_report_cannot_be_dismissed_again(): void
    {
        $moderator = $this->moderator();
        $report = Report::factory()->dismissed()->create();

        try {
            $this->service()->dismiss($moderator, $report);
            $this->fail('Expected ReportException was not thrown.');
        } catch (ReportException $e) {
            $this->assertSame('not_actionable', $e->reason);
        }
    }

    public function test_a_dismissed_report_cannot_be_resolved(): void
    {
        $moderator = $this->moderator();
        $report = Report::factory()->dismissed()->create();

        try {
            $this->service()->resolve($moderator, $report);
            $this->fail('Expected ReportException was not thrown.');
        } catch (ReportException $e) {
            $this->assertSame('not_actionable', $e->reason);
        }
    }

    public function test_resolve_requires_moderate_reports_permission(): void
    {
        $moderator = $this->moderatorWithoutPermission();
        $report = Report::factory()->create();

        $this->expectException(AuthorizationException::class);

        $this->service()->resolve($moderator, $report);
    }

    public function test_dismiss_requires_moderate_reports_permission(): void
    {
        $moderator = $this->moderatorWithoutPermission();
        $report = Report::factory()->create();

        $this->expectException(AuthorizationException::class);

        $this->service()->dismiss($moderator, $report);
    }

    public function test_suspended_staff_cannot_perform_any_transition(): void
    {
        $moderator = $this->moderator();
        $moderator->status = 'suspended';
        $moderator->save();
        $report = Report::factory()->create();

        $this->expectException(AuthorizationException::class);

        $this->service()->markUnderReview($moderator, $report);
    }

    // -----------------------------------------------------------------
    // Never alters reporter/target/category/explanation
    // -----------------------------------------------------------------

    public function test_transitions_never_alter_reporter_target_category_or_explanation(): void
    {
        $moderator = $this->moderator();
        $target = User::factory()->create();
        $report = Report::factory()->forTarget($target)->create([
            'category' => 'fraud',
            'explanation' => 'Original reporter explanation.',
        ]);

        $updated = $this->service()->resolve($moderator, $report, 'Staff notes only.');

        $this->assertSame($report->reporter_id, $updated->reporter_id);
        $this->assertSame($report->reportable_type, $updated->reportable_type);
        $this->assertSame($report->reportable_id, $updated->reportable_id);
        $this->assertSame('fraud', $updated->category->value);
        $this->assertSame('Original reporter explanation.', $updated->explanation);
    }

    // -----------------------------------------------------------------
    // Audit log — excludes explanation/resolution_notes
    // -----------------------------------------------------------------

    public function test_audit_log_is_written_for_mark_under_review(): void
    {
        $moderator = $this->moderator();
        $report = Report::factory()->create();

        $this->service()->markUnderReview($moderator, $report);

        $log = AdminAuditLog::where('action', 'report.under_review')
            ->where('subject_id', $report->id)
            ->firstOrFail();

        $this->assertSame($moderator->id, $log->actor_user_id);
    }

    public function test_audit_log_is_written_for_resolve_and_excludes_resolution_notes(): void
    {
        $moderator = $this->moderator();
        $report = Report::factory()->create(['explanation' => 'Sensitive reporter explanation.']);

        $this->service()->resolve($moderator, $report, 'Confidential staff-only notes.');

        $log = AdminAuditLog::where('action', 'report.resolved')
            ->where('subject_id', $report->id)
            ->firstOrFail();

        $encoded = json_encode([$log->before_json, $log->after_json]);
        $this->assertStringNotContainsString('Confidential staff-only notes.', $encoded);
        $this->assertStringNotContainsString('Sensitive reporter explanation.', $encoded);
        $this->assertSame('resolved', $log->after_json['status']);
        $this->assertSame($moderator->id, $log->after_json['resolved_by'] ?? null);
    }

    public function test_audit_log_is_written_for_dismiss_and_excludes_resolution_notes(): void
    {
        $moderator = $this->moderator();
        $report = Report::factory()->create();

        $this->service()->dismiss($moderator, $report, 'Confidential dismissal notes.');

        $log = AdminAuditLog::where('action', 'report.dismissed')
            ->where('subject_id', $report->id)
            ->firstOrFail();

        $this->assertStringNotContainsString('Confidential dismissal notes.', json_encode($log->after_json));
    }
}
