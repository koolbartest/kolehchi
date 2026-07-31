<?php

namespace Tests\Feature\Report;

use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use App\Exceptions\Report\ReportException;
use App\Models\AdminAuditLog;
use App\Models\Interaction;
use App\Models\Report;
use App\Models\Review;
use App\Models\User;
use App\Policies\ReportPolicy;
use App\Services\ReportService;
use App\Services\ReviewService;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 15D-A — Review reportability. Coverage for
 * App\Services\ReportService::submit() when $target is a Review, routed
 * through App\Policies\ReportPolicy::canReportReview() (only the Review's
 * own reviewee may report it) and stored via the `review` morph alias
 * registered in App\Providers\AppServiceProvider. No parallel reporting
 * path is introduced here — every case below drives the same
 * ReportService/ReportPolicy the User/Advertisement/Interaction targets
 * already use (see tests/Feature/Report/ReportServiceTest.php).
 */
class ReviewReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function reportService(): ReportService
    {
        return app(ReportService::class);
    }

    private function reviewService(): ReviewService
    {
        return app(ReviewService::class);
    }

    private function activeUser(): User
    {
        return User::factory()->create();
    }

    private function completedInteraction(?User $owner = null, ?User $requester = null): Interaction
    {
        return Interaction::factory()->completed()->create([
            'owner_id' => ($owner ?? $this->activeUser())->id,
            'requester_id' => ($requester ?? $this->activeUser())->id,
        ]);
    }

    /**
     * Builds a real Review via App\Services\ReviewService::submit() (not a
     * bare factory state) so reviewer_id/reviewee_id are genuinely the two
     * distinct participants of a completed Interaction, exactly as
     * ReportPolicy::canReportReview() expects.
     */
    private function reviewFrom(User $reviewer, User $reviewee): Review
    {
        $interaction = $this->completedInteraction($reviewer, $reviewee);

        return $this->reviewService()->submit($reviewer, $interaction, 4, 'Coverage fixture review.');
    }

    // -----------------------------------------------------------------
    // Legitimate recipient (reviewee) can report
    // -----------------------------------------------------------------

    public function test_the_reviewee_can_report_the_review_written_about_them(): void
    {
        $reviewer = $this->activeUser();
        $reviewee = $this->activeUser();
        $review = $this->reviewFrom($reviewer, $reviewee);

        $report = $this->reportService()->submit($reviewee, $review, ReportCategory::Harassment, 'This review is abusive.');

        $this->assertSame($reviewee->id, $report->reporter_id);
        $this->assertSame($review->getMorphClass(), $report->reportable_type);
        $this->assertSame($review->id, $report->reportable_id);
        $this->assertSame(ReportStatus::Open, $report->status);
    }

    // -----------------------------------------------------------------
    // Reviewer self-report rejection
    // -----------------------------------------------------------------

    public function test_the_reviewer_cannot_report_their_own_review(): void
    {
        $reviewer = $this->activeUser();
        $reviewee = $this->activeUser();
        $review = $this->reviewFrom($reviewer, $reviewee);

        $this->expectException(AuthorizationException::class);

        $this->reportService()->submit($reviewer, $review, ReportCategory::Other, 'Reporting my own review.');
    }

    public function test_policy_directly_denies_the_reviewer_reporting_their_own_review(): void
    {
        $reviewer = $this->activeUser();
        $reviewee = $this->activeUser();
        $review = $this->reviewFrom($reviewer, $reviewee);

        $this->assertFalse((new ReportPolicy)->submit($reviewer, $review));
        $this->assertTrue((new ReportPolicy)->submit($reviewee, $review));
    }

    // -----------------------------------------------------------------
    // Unrelated outsider rejection
    // -----------------------------------------------------------------

    public function test_an_unrelated_outsider_cannot_report_the_review(): void
    {
        $reviewer = $this->activeUser();
        $reviewee = $this->activeUser();
        $review = $this->reviewFrom($reviewer, $reviewee);
        $outsider = $this->activeUser();

        $this->expectException(AuthorizationException::class);

        $this->reportService()->submit($outsider, $review, ReportCategory::Other, 'Not part of this review at all.');
    }

    // -----------------------------------------------------------------
    // Duplicate open/under_review rejection
    // -----------------------------------------------------------------

    public function test_a_duplicate_open_report_against_the_same_review_is_rejected(): void
    {
        $reviewer = $this->activeUser();
        $reviewee = $this->activeUser();
        $review = $this->reviewFrom($reviewer, $reviewee);
        $this->reportService()->submit($reviewee, $review, ReportCategory::Abuse, 'First report.');

        try {
            $this->reportService()->submit($reviewee, $review, ReportCategory::Fraud, 'Second report, same review.');
            $this->fail('Expected ReportException was not thrown.');
        } catch (ReportException $e) {
            $this->assertSame('duplicate_open_report', $e->reason);
        }

        $this->assertSame(1, Report::where('reporter_id', $reviewee->id)->count());
    }

    public function test_a_duplicate_under_review_report_against_the_same_review_is_rejected(): void
    {
        $reviewer = $this->activeUser();
        $reviewee = $this->activeUser();
        $review = $this->reviewFrom($reviewer, $reviewee);
        Report::factory()->underReview()->forTarget($review)->create(['reporter_id' => $reviewee->id]);

        $this->expectException(ReportException::class);

        $this->reportService()->submit($reviewee, $review, ReportCategory::Fraud, 'Another report while under review.');
    }

    // -----------------------------------------------------------------
    // Resolved/dismissed history allows a new report
    // -----------------------------------------------------------------

    public function test_a_resolved_report_history_allows_a_new_report_against_the_review(): void
    {
        $reviewer = $this->activeUser();
        $reviewee = $this->activeUser();
        $review = $this->reviewFrom($reviewer, $reviewee);
        $priorReport = Report::factory()->resolved()->forTarget($review)->create(['reporter_id' => $reviewee->id]);

        $newReport = $this->reportService()->submit($reviewee, $review, ReportCategory::Harassment, 'A new incident occurred.');

        $this->assertNotSame($priorReport->id, $newReport->id);
        $this->assertSame(ReportStatus::Resolved, $priorReport->fresh()->status);
        $this->assertSame(ReportStatus::Open, $newReport->status);
    }

    public function test_a_dismissed_report_history_allows_a_new_report_against_the_review(): void
    {
        $reviewer = $this->activeUser();
        $reviewee = $this->activeUser();
        $review = $this->reviewFrom($reviewer, $reviewee);
        Report::factory()->dismissed()->forTarget($review)->create(['reporter_id' => $reviewee->id]);

        $newReport = $this->reportService()->submit($reviewee, $review, ReportCategory::Harassment, 'A new incident occurred.');

        $this->assertSame(ReportStatus::Open, $newReport->status);
        $this->assertSame(2, Report::where('reporter_id', $reviewee->id)->count());
    }

    // -----------------------------------------------------------------
    // Polymorphic target stored/retrieved via the `review` morph alias
    // -----------------------------------------------------------------

    public function test_the_report_is_stored_and_retrieved_using_the_review_morph_alias(): void
    {
        $reviewer = $this->activeUser();
        $reviewee = $this->activeUser();
        $review = $this->reviewFrom($reviewer, $reviewee);

        $report = $this->reportService()->submit($reviewee, $review, ReportCategory::Other, 'Morph alias coverage.');

        $this->assertSame('review', $review->getMorphClass());
        $this->assertSame('review', $report->fresh()->reportable_type);

        $reloaded = Report::find($report->id);
        $this->assertInstanceOf(Review::class, $reloaded->reportable);
        $this->assertTrue($reloaded->reportable->is($review));

        $this->assertTrue($review->reports()->whereKey($report->id)->exists());
    }

    // -----------------------------------------------------------------
    // Privacy
    // -----------------------------------------------------------------

    public function test_no_sensitive_information_is_exposed_by_a_review_report(): void
    {
        $reviewer = $this->activeUser();
        $reviewee = $this->activeUser();
        $reviewer->phone = '+16045550199';
        $reviewer->telegram_username = 'reviewer_telegram';
        $reviewer->save();
        $review = $this->reviewFrom($reviewer, $reviewee);

        $report = $this->reportService()->submit($reviewee, $review, ReportCategory::Abuse, 'Privacy coverage.');

        $reportColumns = array_keys($report->getAttributes());
        $this->assertNotContains('phone', $reportColumns);
        $this->assertNotContains('phone_encrypted', $reportColumns);
        $this->assertNotContains('telegram_username', $reportColumns);
        $this->assertNotContains('passport', $reportColumns);
        $this->assertNotContains('passport_number', $reportColumns);
        $this->assertNotContains('verification_document', $reportColumns);
        $this->assertNotContains('document_path', $reportColumns);

        $log = AdminAuditLog::where('action', 'report.submitted')
            ->where('subject_id', $report->id)
            ->firstOrFail();

        $encoded = json_encode($log->after_json);
        $this->assertStringNotContainsString('+16045550199', $encoded);
        $this->assertStringNotContainsString('reviewer_telegram', $encoded);
        $this->assertArrayNotHasKey('body', $log->after_json);
    }
}
