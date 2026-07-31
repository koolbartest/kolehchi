<?php

namespace Tests\Feature\Review;

use App\Enums\ReviewStatus;
use App\Exceptions\Review\ReviewException;
use App\Models\AdminAuditLog;
use App\Models\Interaction;
use App\Models\Review;
use App\Models\Setting;
use App\Models\User;
use App\Policies\ReviewPolicy;
use App\Services\ReviewService;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 15C — Review Domain and Submission. Coverage for
 * App\Services\ReviewService::submit(), the sole write path this Slice
 * builds. No hide()/restore() moderation transition exists yet (future
 * Slice) — no user-facing UI exists yet either.
 */
class ReviewServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function service(): ReviewService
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

    // -----------------------------------------------------------------
    // Successful submission
    // -----------------------------------------------------------------

    public function test_owner_can_submit_a_review_after_completion(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->completedInteraction($owner, $requester);

        $review = $this->service()->submit($owner, $interaction, 5, 'Great, reliable traveler.');

        $this->assertSame($interaction->id, $review->interaction_id);
        $this->assertSame($owner->id, $review->reviewer_id);
        $this->assertSame($requester->id, $review->reviewee_id);
        $this->assertSame(5, $review->rating);
        $this->assertSame('Great, reliable traveler.', $review->body);
        $this->assertSame(ReviewStatus::Visible, $review->status);
    }

    public function test_requester_can_submit_a_review_after_completion(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->completedInteraction($owner, $requester);

        $review = $this->service()->submit($requester, $interaction, 4);

        $this->assertSame($requester->id, $review->reviewer_id);
        $this->assertSame($owner->id, $review->reviewee_id);
    }

    public function test_body_is_optional(): void
    {
        $owner = $this->activeUser();
        $interaction = $this->completedInteraction($owner);

        $review = $this->service()->submit($owner, $interaction, 3);

        $this->assertNull($review->body);
    }

    public function test_both_participants_may_independently_submit_their_own_review(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->completedInteraction($owner, $requester);

        $ownerReview = $this->service()->submit($owner, $interaction, 5);
        $requesterReview = $this->service()->submit($requester, $interaction, 2);

        $this->assertNotSame($ownerReview->id, $requesterReview->id);
        $this->assertSame(2, Review::where('interaction_id', $interaction->id)->count());
    }

    // -----------------------------------------------------------------
    // Rating validation
    // -----------------------------------------------------------------

    public function test_rating_of_zero_is_rejected(): void
    {
        $owner = $this->activeUser();
        $interaction = $this->completedInteraction($owner);

        try {
            $this->service()->submit($owner, $interaction, 0);
            $this->fail('Expected ReviewException was not thrown.');
        } catch (ReviewException $e) {
            $this->assertSame('rating_invalid', $e->reason);
        }

        $this->assertSame(0, Review::count());
    }

    public function test_rating_of_six_is_rejected(): void
    {
        $owner = $this->activeUser();
        $interaction = $this->completedInteraction($owner);

        try {
            $this->service()->submit($owner, $interaction, 6);
            $this->fail('Expected ReviewException was not thrown.');
        } catch (ReviewException $e) {
            $this->assertSame('rating_invalid', $e->reason);
        }
    }

    public function test_rating_boundaries_one_and_five_are_accepted(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interactionA = $this->completedInteraction($owner, $requester);
        $interactionB = $this->completedInteraction($owner, $requester);

        $low = $this->service()->submit($owner, $interactionA, 1);
        $high = $this->service()->submit($requester, $interactionB, 5);

        $this->assertSame(1, $low->rating);
        $this->assertSame(5, $high->rating);
    }

    // -----------------------------------------------------------------
    // Body validation
    // -----------------------------------------------------------------

    public function test_body_over_maximum_length_is_rejected(): void
    {
        $owner = $this->activeUser();
        $interaction = $this->completedInteraction($owner);

        try {
            $this->service()->submit($owner, $interaction, 4, str_repeat('a', 2001));
            $this->fail('Expected ReviewException was not thrown.');
        } catch (ReviewException $e) {
            $this->assertSame('body_invalid', $e->reason);
        }

        $this->assertSame(0, Review::count());
    }

    public function test_body_at_maximum_length_is_accepted(): void
    {
        $owner = $this->activeUser();
        $interaction = $this->completedInteraction($owner);

        $review = $this->service()->submit($owner, $interaction, 4, str_repeat('a', 2000));

        $this->assertSame(2000, strlen($review->body));
    }

    // -----------------------------------------------------------------
    // Interaction completion requirement
    // -----------------------------------------------------------------

    public function test_review_is_rejected_for_an_active_interaction(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = Interaction::factory()->create(['owner_id' => $owner->id, 'requester_id' => $requester->id]);

        try {
            $this->service()->submit($owner, $interaction, 5);
            $this->fail('Expected ReviewException was not thrown.');
        } catch (ReviewException $e) {
            $this->assertSame('interaction_not_completed', $e->reason);
        }

        $this->assertSame(0, Review::count());
    }

    public function test_review_is_rejected_for_a_disputed_interaction(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = Interaction::factory()->disputed()->create(['owner_id' => $owner->id, 'requester_id' => $requester->id]);

        $this->expectException(ReviewException::class);

        $this->service()->submit($owner, $interaction, 5);
    }

    public function test_review_is_rejected_for_a_cancelled_interaction(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = Interaction::factory()->cancelled()->create(['owner_id' => $owner->id, 'requester_id' => $requester->id]);

        $this->expectException(ReviewException::class);

        $this->service()->submit($owner, $interaction, 5);
    }

    // -----------------------------------------------------------------
    // Participant-only submission
    // -----------------------------------------------------------------

    public function test_non_participant_cannot_submit_a_review(): void
    {
        $interaction = $this->completedInteraction();
        $outsider = $this->activeUser();

        $this->expectException(AuthorizationException::class);

        $this->service()->submit($outsider, $interaction, 5);
    }

    public function test_suspended_user_cannot_submit_a_review(): void
    {
        $owner = User::factory()->suspended()->create();
        $requester = $this->activeUser();
        $interaction = $this->completedInteraction($owner, $requester);

        $this->expectException(AuthorizationException::class);

        $this->service()->submit($owner, $interaction, 5);
    }

    public function test_policy_directly_denies_non_participant(): void
    {
        $interaction = $this->completedInteraction();
        $outsider = $this->activeUser();

        $this->assertFalse((new ReviewPolicy)->submit($outsider, $interaction));
    }

    /**
     * A staff member holding the `owner`/`super_admin` role would otherwise
     * pass every ability check in the application via
     * AppServiceProvider::Gate::before's global bypass (`submit` is not in
     * its $selfActionSensitiveAbilities exclusion list). ReviewService::
     * submit() independently re-verifies participant status against the
     * freshly locked Interaction row specifically to close that gap — see
     * that method's docblock. This proves staff cannot submit a review "on
     * behalf of" a participant even while holding the most privileged role
     * in the application.
     */
    public function test_staff_with_owner_role_cannot_submit_a_review_for_an_interaction_they_are_not_part_of(): void
    {
        $staff = $this->activeUser();
        $staff->assignRole('owner');
        $interaction = $this->completedInteraction();

        $this->expectException(AuthorizationException::class);

        $this->service()->submit($staff, $interaction, 5);
    }

    // -----------------------------------------------------------------
    // Duplicate review prevention
    // -----------------------------------------------------------------

    public function test_duplicate_review_from_the_same_reviewer_is_rejected(): void
    {
        $owner = $this->activeUser();
        $interaction = $this->completedInteraction($owner);
        $this->service()->submit($owner, $interaction, 5, 'First review.');

        try {
            $this->service()->submit($owner, $interaction, 1, 'Second attempt, same reviewer.');
            $this->fail('Expected ReviewException was not thrown.');
        } catch (ReviewException $e) {
            $this->assertSame('duplicate_review', $e->reason);
        }

        $this->assertSame(1, Review::where('interaction_id', $interaction->id)->where('reviewer_id', $owner->id)->count());
    }

    public function test_duplicate_reviews_are_prevented_by_a_database_unique_constraint(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->completedInteraction($owner, $requester);
        $this->service()->submit($owner, $interaction, 5);

        $this->expectException(QueryException::class);

        Review::query()->insert([
            'interaction_id' => $interaction->id,
            'reviewer_id' => $owner->id,
            'reviewee_id' => $requester->id,
            'rating' => 3,
            'status' => 'visible',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // -----------------------------------------------------------------
    // Transaction rollback / race safety
    // -----------------------------------------------------------------

    public function test_review_is_rejected_when_interaction_no_longer_exists(): void
    {
        $owner = $this->activeUser();
        $interaction = $this->completedInteraction($owner);
        $interactionId = $interaction->id;
        $interaction->delete();

        try {
            $this->service()->submit($owner, $interaction, 5);
            $this->fail('Expected ReviewException was not thrown.');
        } catch (ReviewException $e) {
            $this->assertSame('interaction_not_found', $e->reason);
        }

        $this->assertSame(0, Review::where('interaction_id', $interactionId)->count());
    }

    // -----------------------------------------------------------------
    // Audit log
    // -----------------------------------------------------------------

    public function test_audit_log_is_written_for_a_submitted_review(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->completedInteraction($owner, $requester);

        $review = $this->service()->submit($owner, $interaction, 5, 'Audit log coverage.');

        $log = AdminAuditLog::where('action', 'review.submitted')
            ->where('subject_id', $review->id)
            ->firstOrFail();

        $this->assertSame($owner->id, $log->actor_user_id);
        $this->assertSame(Review::class, $log->subject_type);
        $this->assertSame(5, $log->after_json['rating']);
        $this->assertSame($requester->id, $log->after_json['reviewee_id']);
    }

    public function test_audit_log_never_contains_the_free_text_review_body(): void
    {
        $owner = $this->activeUser();
        $interaction = $this->completedInteraction($owner);

        $this->service()->submit($owner, $interaction, 5, 'A very specific and identifying sentence.');

        $log = AdminAuditLog::where('action', 'review.submitted')->firstOrFail();
        $this->assertArrayNotHasKey('body', $log->after_json);
        $this->assertStringNotContainsString('A very specific and identifying sentence.', json_encode($log->after_json));
    }

    // -----------------------------------------------------------------
    // Privacy
    // -----------------------------------------------------------------

    public function test_no_phone_or_telegram_information_is_persisted(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $requester->phone = '+16045550199';
        $requester->telegram_username = 'requester_telegram';
        $requester->save();
        $interaction = $this->completedInteraction($owner, $requester);

        $review = $this->service()->submit($owner, $interaction, 5, 'Privacy coverage.');

        $columns = array_keys($review->getAttributes());
        $this->assertNotContains('phone', $columns);
        $this->assertNotContains('phone_encrypted', $columns);
        $this->assertNotContains('telegram_username', $columns);
    }

    public function test_audit_log_never_contains_phone_or_telegram_information(): void
    {
        $owner = $this->activeUser();
        $owner->phone = '+16045550199';
        $owner->save();
        $interaction = $this->completedInteraction($owner);

        $this->service()->submit($owner, $interaction, 5, 'Privacy audit coverage.');

        $log = AdminAuditLog::where('action', 'review.submitted')->firstOrFail();
        $this->assertStringNotContainsString('+16045550199', json_encode($log->after_json));
    }

    // -----------------------------------------------------------------
    // Maintenance mode
    // -----------------------------------------------------------------

    /**
     * Same precedent as App\Services\ReportService/UserBlockService —
     * maintenance mode is enforced only at the Livewire/route/middleware
     * layer, never inside a Service. This Slice ships no UI, so calling
     * ReviewService directly is unaffected.
     */
    public function test_review_submission_is_not_blocked_by_maintenance_mode(): void
    {
        Setting::set('maintenance_mode', true);

        $owner = $this->activeUser();
        $interaction = $this->completedInteraction($owner);

        $review = $this->service()->submit($owner, $interaction, 5);

        $this->assertInstanceOf(Review::class, $review);
    }

    // -----------------------------------------------------------------
    // Moderation-readiness (status defaults, no hard delete)
    // -----------------------------------------------------------------

    public function test_submitted_review_defaults_to_visible_status(): void
    {
        $owner = $this->activeUser();
        $interaction = $this->completedInteraction($owner);

        $review = $this->service()->submit($owner, $interaction, 5);

        $this->assertTrue($review->isVisible());
        $this->assertFalse($review->isHidden());
    }
}
