<?php

namespace Tests\Feature\Review;

use App\Enums\ReviewStatus;
use App\Exceptions\Review\ReviewException;
use App\Models\AdminAuditLog;
use App\Models\Review;
use App\Models\User;
use App\Services\ReviewService;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 15C — Review Staff Moderation. Coverage for
 * App\Services\ReviewService's staff moderation transitions: hide()/
 * restore(). Complements tests/Feature/Review/ReviewServiceTest.php, which
 * covers submit() only.
 */
class ReviewModerationServiceTest extends TestCase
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

    private function moderator(): User
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('moderate-reviews');

        return $moderator;
    }

    private function moderatorWithoutPermission(): User
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');

        return $moderator;
    }

    // -----------------------------------------------------------------
    // visible -> hidden
    // -----------------------------------------------------------------

    public function test_staff_can_hide_a_visible_review(): void
    {
        $moderator = $this->moderator();
        $review = Review::factory()->create();

        $updated = $this->service()->hide($moderator, $review, 'Contains a policy violation.');

        $this->assertSame(ReviewStatus::Hidden, $updated->status);
        $this->assertSame($moderator->id, $updated->hidden_by);
        $this->assertNotNull($updated->hidden_at);
        $this->assertSame('Contains a policy violation.', $updated->hidden_reason);
    }

    public function test_hide_requires_moderate_reviews_permission(): void
    {
        $moderator = $this->moderatorWithoutPermission();
        $review = Review::factory()->create();

        $this->expectException(AuthorizationException::class);

        $this->service()->hide($moderator, $review, 'Attempting without permission.');
    }

    public function test_hiding_an_already_hidden_review_fails_safely(): void
    {
        $moderator = $this->moderator();
        $review = Review::factory()->hidden()->create();

        try {
            $this->service()->hide($moderator, $review, 'Trying to hide again.');
            $this->fail('Expected ReviewException was not thrown.');
        } catch (ReviewException $e) {
            $this->assertSame('not_visible', $e->reason);
        }
    }

    // -----------------------------------------------------------------
    // hidden_reason validation
    // -----------------------------------------------------------------

    public function test_hide_reason_is_required(): void
    {
        $moderator = $this->moderator();
        $review = Review::factory()->create();

        try {
            $this->service()->hide($moderator, $review, '');
            $this->fail('Expected ReviewException was not thrown.');
        } catch (ReviewException $e) {
            $this->assertSame('hidden_reason_invalid', $e->reason);
        }

        $this->assertTrue($review->fresh()->isVisible());
    }

    public function test_hide_reason_over_maximum_length_is_rejected(): void
    {
        $moderator = $this->moderator();
        $review = Review::factory()->create();

        try {
            $this->service()->hide($moderator, $review, str_repeat('a', 1001));
            $this->fail('Expected ReviewException was not thrown.');
        } catch (ReviewException $e) {
            $this->assertSame('hidden_reason_invalid', $e->reason);
        }
    }

    public function test_hide_reason_at_maximum_length_is_accepted(): void
    {
        $moderator = $this->moderator();
        $review = Review::factory()->create();

        $updated = $this->service()->hide($moderator, $review, str_repeat('a', 1000));

        $this->assertSame(1000, strlen($updated->hidden_reason));
    }

    // -----------------------------------------------------------------
    // hidden -> visible
    // -----------------------------------------------------------------

    public function test_staff_can_restore_a_hidden_review(): void
    {
        $moderator = $this->moderator();
        $review = Review::factory()->hidden()->create();

        $updated = $this->service()->restore($moderator, $review);

        $this->assertSame(ReviewStatus::Visible, $updated->status);
        $this->assertNull($updated->hidden_by);
        $this->assertNull($updated->hidden_at);
        $this->assertNull($updated->hidden_reason);
    }

    public function test_restore_requires_moderate_reviews_permission(): void
    {
        $moderator = $this->moderatorWithoutPermission();
        $review = Review::factory()->hidden()->create();

        $this->expectException(AuthorizationException::class);

        $this->service()->restore($moderator, $review);
    }

    public function test_restoring_a_visible_review_fails_safely(): void
    {
        $moderator = $this->moderator();
        $review = Review::factory()->create();

        try {
            $this->service()->restore($moderator, $review);
            $this->fail('Expected ReviewException was not thrown.');
        } catch (ReviewException $e) {
            $this->assertSame('not_hidden', $e->reason);
        }
    }

    // -----------------------------------------------------------------
    // Suspended staff
    // -----------------------------------------------------------------

    public function test_suspended_staff_cannot_hide_a_review(): void
    {
        $moderator = $this->moderator();
        $moderator->status = 'suspended';
        $moderator->save();
        $review = Review::factory()->create();

        $this->expectException(AuthorizationException::class);

        $this->service()->hide($moderator, $review, 'Attempting while suspended.');
    }

    public function test_suspended_staff_cannot_restore_a_review(): void
    {
        $moderator = $this->moderator();
        $moderator->status = 'suspended';
        $moderator->save();
        $review = Review::factory()->hidden()->create();

        $this->expectException(AuthorizationException::class);

        $this->service()->restore($moderator, $review);
    }

    // -----------------------------------------------------------------
    // Never alters reviewer/reviewee/interaction/rating/body
    // -----------------------------------------------------------------

    public function test_hide_never_alters_reviewer_reviewee_interaction_rating_or_body(): void
    {
        $moderator = $this->moderator();
        $review = Review::factory()->create([
            'rating' => 4,
            'body' => 'Original reviewer text.',
        ]);

        $updated = $this->service()->hide($moderator, $review, 'Staff notes only.');

        $this->assertSame($review->interaction_id, $updated->interaction_id);
        $this->assertSame($review->reviewer_id, $updated->reviewer_id);
        $this->assertSame($review->reviewee_id, $updated->reviewee_id);
        $this->assertSame(4, $updated->rating);
        $this->assertSame('Original reviewer text.', $updated->body);
    }

    public function test_restore_never_alters_reviewer_reviewee_interaction_rating_or_body(): void
    {
        $moderator = $this->moderator();
        $review = Review::factory()->hidden()->create([
            'rating' => 2,
            'body' => 'Original reviewer text.',
        ]);

        $updated = $this->service()->restore($moderator, $review);

        $this->assertSame($review->interaction_id, $updated->interaction_id);
        $this->assertSame($review->reviewer_id, $updated->reviewer_id);
        $this->assertSame($review->reviewee_id, $updated->reviewee_id);
        $this->assertSame(2, $updated->rating);
        $this->assertSame('Original reviewer text.', $updated->body);
    }

    // -----------------------------------------------------------------
    // Audit log — excludes hidden_reason and body
    // -----------------------------------------------------------------

    public function test_audit_log_is_written_for_hide_and_excludes_hidden_reason_and_body(): void
    {
        $moderator = $this->moderator();
        $review = Review::factory()->create(['body' => 'Sensitive reviewer free text.']);

        $this->service()->hide($moderator, $review, 'Confidential staff-only moderation reason.');

        $log = AdminAuditLog::where('action', 'review.hidden')
            ->where('subject_id', $review->id)
            ->firstOrFail();

        $encoded = json_encode([$log->before_json, $log->after_json]);
        $this->assertStringNotContainsString('Confidential staff-only moderation reason.', $encoded);
        $this->assertStringNotContainsString('Sensitive reviewer free text.', $encoded);
        $this->assertSame('hidden', $log->after_json['status']);
        $this->assertSame($moderator->id, $log->after_json['hidden_by'] ?? null);
        $this->assertArrayNotHasKey('hidden_reason', $log->after_json);
        $this->assertArrayNotHasKey('body', $log->after_json);
    }

    public function test_audit_log_is_written_for_restore_and_excludes_hidden_reason(): void
    {
        $moderator = $this->moderator();
        $review = Review::factory()->hidden()->create(['hidden_reason' => 'Confidential original hide reason.']);

        $this->service()->restore($moderator, $review);

        $log = AdminAuditLog::where('action', 'review.restored')
            ->where('subject_id', $review->id)
            ->firstOrFail();

        $this->assertStringNotContainsString('Confidential original hide reason.', json_encode([$log->before_json, $log->after_json]));
        $this->assertSame('visible', $log->after_json['status']);
    }

    // -----------------------------------------------------------------
    // Privacy
    // -----------------------------------------------------------------

    public function test_no_phone_or_telegram_information_is_persisted_by_moderation(): void
    {
        $moderator = $this->moderator();
        $reviewer = User::factory()->create();
        $reviewer->phone = '+16045550199';
        $reviewer->telegram_username = 'reviewer_telegram';
        $reviewer->save();
        $review = Review::factory()->create(['reviewer_id' => $reviewer->id]);

        $updated = $this->service()->hide($moderator, $review, 'Privacy coverage.');

        $columns = array_keys($updated->getAttributes());
        $this->assertNotContains('phone', $columns);
        $this->assertNotContains('phone_encrypted', $columns);
        $this->assertNotContains('telegram_username', $columns);
    }
}
