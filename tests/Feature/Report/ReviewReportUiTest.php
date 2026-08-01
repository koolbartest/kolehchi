<?php

namespace Tests\Feature\Report;

use App\Enums\ReportCategory;
use App\Http\Livewire\Interactions\MyInteractions;
use App\Models\Interaction;
use App\Models\Report;
use App\Models\Review;
use App\Models\User;
use App\Services\ReviewService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 15D-C — Review Report UI wiring. Every test here drives
 * App\Http\Livewire\Interactions\MyInteractions::reportReview(), the
 * participant-facing entry point added in this Phase for the Review-target
 * reportability App\Services\ReportService/App\Policies\ReportPolicy already
 * supported since Phase 15D-A but had no UI caller for. No business rule is
 * re-asserted here beyond confirming the UI correctly delegates to, and
 * correctly reacts to, that Service — the exhaustive rule-level coverage
 * already lives in tests/Feature/Report/ReviewReportTest.php.
 */
class ReviewReportUiTest extends TestCase
{
    use RefreshDatabase;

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
     * Mirrors tests/Feature/Report/ReviewReportTest.php's identical helper —
     * a real Review via App\Services\ReviewService::submit() so reviewer_id/
     * reviewee_id are genuinely the two distinct participants of a completed
     * Interaction.
     */
    private function reviewFrom(User $reviewer, User $reviewee): Review
    {
        $interaction = $this->completedInteraction($reviewer, $reviewee);

        return $this->reviewService()->submit($reviewer, $interaction, 4, 'Coverage fixture review.');
    }

    // -----------------------------------------------------------------
    // Eligible reviewee can report through the UI
    // -----------------------------------------------------------------

    public function test_the_reviewee_can_report_the_review_through_the_ui(): void
    {
        $reviewer = $this->activeUser();
        $reviewee = $this->activeUser();
        $review = $this->reviewFrom($reviewer, $reviewee);

        Livewire::actingAs($reviewee)
            ->test(MyInteractions::class)
            ->set("reviewReportCategories.{$review->id}", ReportCategory::Harassment->value)
            ->set("reviewReportExplanations.{$review->id}", 'This review is abusive.')
            ->call('reportReview', $review->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('reports', [
            'reporter_id' => $reviewee->id,
            'reportable_type' => 'review',
            'reportable_id' => $review->id,
            'category' => 'harassment',
            'status' => 'open',
        ]);
    }

    public function test_the_received_review_and_its_report_control_render_only_for_the_reviewee(): void
    {
        $reviewer = $this->activeUser();
        $reviewee = $this->activeUser();
        $review = $this->reviewFrom($reviewer, $reviewee);

        Livewire::actingAs($reviewee)
            ->test(MyInteractions::class)
            ->assertSee(__('reviews.review_about_you_label'))
            ->assertSee(__('reports.report_review_button'));
    }

    // -----------------------------------------------------------------
    // Reviewer cannot report their own Review
    // -----------------------------------------------------------------

    public function test_the_reviewer_does_not_see_a_report_control_for_their_own_review(): void
    {
        $reviewer = $this->activeUser();
        $reviewee = $this->activeUser();
        $this->reviewFrom($reviewer, $reviewee);

        Livewire::actingAs($reviewer)
            ->test(MyInteractions::class)
            ->assertDontSee(__('reviews.review_about_you_label'))
            ->assertDontSee(__('reports.report_review_button'));
    }

    public function test_the_reviewer_cannot_report_their_own_review_via_a_direct_call(): void
    {
        $reviewer = $this->activeUser();
        $reviewee = $this->activeUser();
        $review = $this->reviewFrom($reviewer, $reviewee);

        $this->expectException(ModelNotFoundException::class);

        Livewire::actingAs($reviewer)
            ->test(MyInteractions::class)
            ->set("reviewReportCategories.{$review->id}", ReportCategory::Other->value)
            ->call('reportReview', $review->id);

        $this->assertSame(0, Report::count());
    }

    // -----------------------------------------------------------------
    // Unrelated outsider cannot report the Review
    // -----------------------------------------------------------------

    public function test_an_unrelated_outsider_cannot_report_the_review_via_a_direct_call(): void
    {
        $reviewer = $this->activeUser();
        $reviewee = $this->activeUser();
        $review = $this->reviewFrom($reviewer, $reviewee);
        $outsider = $this->activeUser();

        $this->expectException(ModelNotFoundException::class);

        Livewire::actingAs($outsider)
            ->test(MyInteractions::class)
            ->set("reviewReportCategories.{$review->id}", ReportCategory::Other->value)
            ->call('reportReview', $review->id);

        $this->assertSame(0, Report::count());
    }

    // -----------------------------------------------------------------
    // Duplicate open Review report is rejected
    // -----------------------------------------------------------------

    public function test_a_duplicate_open_review_report_through_the_ui_is_rejected(): void
    {
        $reviewer = $this->activeUser();
        $reviewee = $this->activeUser();
        $review = $this->reviewFrom($reviewer, $reviewee);

        Livewire::actingAs($reviewee)
            ->test(MyInteractions::class)
            ->set("reviewReportCategories.{$review->id}", ReportCategory::Abuse->value)
            ->call('reportReview', $review->id)
            ->assertHasNoErrors();

        $component = Livewire::actingAs($reviewee)
            ->test(MyInteractions::class)
            ->set("reviewReportCategories.{$review->id}", ReportCategory::Fraud->value)
            ->call('reportReview', $review->id);

        $component->assertHasErrors(['review_report']);
        $this->assertSame(__('reports.duplicate_open_report'), $component->errors()->first('review_report'));
        $this->assertSame(1, Report::where('reporter_id', $reviewee->id)->count());
    }

    // -----------------------------------------------------------------
    // Resolved/dismissed history allows a new report
    // -----------------------------------------------------------------

    public function test_a_resolved_review_report_history_allows_a_new_report_through_the_ui(): void
    {
        $reviewer = $this->activeUser();
        $reviewee = $this->activeUser();
        $review = $this->reviewFrom($reviewer, $reviewee);
        Report::factory()->resolved()->forTarget($review)->create(['reporter_id' => $reviewee->id]);

        Livewire::actingAs($reviewee)
            ->test(MyInteractions::class)
            ->set("reviewReportCategories.{$review->id}", ReportCategory::Harassment->value)
            ->call('reportReview', $review->id)
            ->assertHasNoErrors();

        $this->assertSame(2, Report::where('reporter_id', $reviewee->id)->count());
    }

    public function test_a_dismissed_review_report_history_allows_a_new_report_through_the_ui(): void
    {
        $reviewer = $this->activeUser();
        $reviewee = $this->activeUser();
        $review = $this->reviewFrom($reviewer, $reviewee);
        Report::factory()->dismissed()->forTarget($review)->create(['reporter_id' => $reviewee->id]);

        Livewire::actingAs($reviewee)
            ->test(MyInteractions::class)
            ->set("reviewReportCategories.{$review->id}", ReportCategory::Harassment->value)
            ->call('reportReview', $review->id)
            ->assertHasNoErrors();

        $this->assertSame(2, Report::where('reporter_id', $reviewee->id)->count());
    }

    // -----------------------------------------------------------------
    // Shares the existing Report rate-limit bucket
    // -----------------------------------------------------------------

    /**
     * Consumes 5 of the shared 10-per-60s 'report:'.$actor->id budget via
     * reportInteraction() (an Interaction report) and the other 5 via
     * reportReview() (a Review report) — proving the two surfaces share one
     * budget rather than each having an independent 10-attempt allowance.
     */
    public function test_review_report_shares_the_existing_report_rate_limit_bucket(): void
    {
        $reviewee = $this->activeUser();

        $interactions = collect(range(1, 5))->map(
            fn () => $this->completedInteraction($this->activeUser(), $reviewee)
        );

        foreach ($interactions as $interaction) {
            Livewire::actingAs($reviewee)
                ->test(MyInteractions::class)
                ->set("reportCategories.{$interaction->id}", ReportCategory::Abuse->value)
                ->call('reportInteraction', $interaction->id)
                ->assertHasNoErrors();
        }

        $reviews = collect(range(1, 5))->map(
            fn () => $this->reviewFrom($this->activeUser(), $reviewee)
        );

        foreach ($reviews->take(4) as $review) {
            Livewire::actingAs($reviewee)
                ->test(MyInteractions::class)
                ->set("reviewReportCategories.{$review->id}", ReportCategory::Abuse->value)
                ->call('reportReview', $review->id)
                ->assertHasNoErrors();
        }

        // 5 interaction reports + 4 review reports = 9 of the shared budget;
        // the 10th (a Review report) must still succeed...
        Livewire::actingAs($reviewee)
            ->test(MyInteractions::class)
            ->set("reviewReportCategories.{$reviews->get(4)->id}", ReportCategory::Abuse->value)
            ->call('reportReview', $reviews->get(4)->id)
            ->assertHasNoErrors();

        // ...but the 11th attempt on either surface is rate-limited.
        $extraReview = $this->reviewFrom($this->activeUser(), $reviewee);

        Livewire::actingAs($reviewee)
            ->test(MyInteractions::class)
            ->set("reviewReportCategories.{$extraReview->id}", ReportCategory::Abuse->value)
            ->call('reportReview', $extraReview->id)
            ->assertHasErrors(['rate_limit']);

        $this->assertSame(10, Report::where('reporter_id', $reviewee->id)->count());
    }

    // -----------------------------------------------------------------
    // Privacy
    // -----------------------------------------------------------------

    public function test_rendered_output_and_messages_contain_no_sensitive_information(): void
    {
        $reviewer = $this->activeUser();
        $reviewer->phone = '+16045550199';
        $reviewer->telegram_username = 'reviewer_telegram';
        $reviewer->save();
        $reviewee = $this->activeUser();
        $reviewee->phone = '+16045551234';
        $reviewee->telegram_username = 'reviewee_telegram';
        $reviewee->save();
        $review = $this->reviewFrom($reviewer, $reviewee);

        $component = Livewire::actingAs($reviewee)
            ->test(MyInteractions::class)
            ->set("reviewReportCategories.{$review->id}", ReportCategory::Abuse->value)
            ->call('reportReview', $review->id);

        $component->assertHasNoErrors();
        $component->assertDontSee('+16045550199');
        $component->assertDontSee('reviewer_telegram');
        $component->assertDontSee('+16045551234');
        $component->assertDontSee('reviewee_telegram');

        $report = Report::where('reporter_id', $reviewee->id)->firstOrFail();
        $reportColumns = array_keys($report->getAttributes());
        $this->assertNotContains('phone', $reportColumns);
        $this->assertNotContains('phone_encrypted', $reportColumns);
        $this->assertNotContains('telegram_username', $reportColumns);
        $this->assertNotContains('passport', $reportColumns);
        $this->assertNotContains('passport_number', $reportColumns);
        $this->assertNotContains('verification_document', $reportColumns);
        $this->assertNotContains('document_path', $reportColumns);

        // Also verify a duplicate-open-report error message stays sensitive-data-free.
        $duplicateAttempt = Livewire::actingAs($reviewee)
            ->test(MyInteractions::class)
            ->set("reviewReportCategories.{$review->id}", ReportCategory::Fraud->value)
            ->call('reportReview', $review->id);

        $errorMessage = $duplicateAttempt->errors()->first('review_report');
        $this->assertStringNotContainsString('+16045550199', $errorMessage);
        $this->assertStringNotContainsString('reviewer_telegram', $errorMessage);
    }
}
