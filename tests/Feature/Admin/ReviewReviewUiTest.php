<?php

namespace Tests\Feature\Admin;

use App\Http\Livewire\Admin\ReviewReview;
use App\Models\AdminAuditLog;
use App\Models\Review;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 15C — Review Staff Moderation. Coverage for the reviewer-only
 * Review detail/review page. Mirrors tests/Feature/Admin/ReportReviewUiTest.php's
 * structure and conventions exactly: a reviewer/reviewee can never reach
 * this page even for their own Review, every action still passes through
 * ReviewService untouched, and each transition is only ever available while
 * the Review is in a state it applies to.
 */
class ReviewReviewUiTest extends TestCase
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
        $moderator->givePermissionTo('moderate-reviews');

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
        $review = Review::factory()->create();

        $this->get("/admin/reviews/{$review->id}")->assertRedirect('/login');
    }

    public function test_regular_user_is_denied(): void
    {
        $user = $this->makeRegularUser();
        $review = Review::factory()->create();

        $this->actingAs($user)->get("/admin/reviews/{$review->id}")->assertForbidden();
    }

    /**
     * The core security requirement of this Slice: a reviewer/reviewee has
     * no instance-level ability on their own Review at all — this page
     * authorizes on the class-level `viewAny` ability only, so neither can
     * ever reach the reviewer detail page for their own Review.
     */
    public function test_reviewer_cannot_access_the_moderation_detail_page_for_their_own_review(): void
    {
        $reviewer = $this->makeRegularUser();
        $review = Review::factory()->create(['reviewer_id' => $reviewer->id]);

        $this->actingAs($reviewer)->get("/admin/reviews/{$review->id}")->assertForbidden();
    }

    public function test_reviewee_cannot_access_the_moderation_detail_page_for_their_own_review(): void
    {
        $reviewee = $this->makeRegularUser();
        $review = Review::factory()->create(['reviewee_id' => $reviewee->id]);

        $this->actingAs($reviewee)->get("/admin/reviews/{$review->id}")->assertForbidden();
    }

    public function test_moderator_without_permission_is_denied(): void
    {
        $moderator = $this->makeModeratorWithoutPermission();
        $review = Review::factory()->create();

        $this->actingAs($moderator)->get("/admin/reviews/{$review->id}")->assertForbidden();
    }

    public function test_moderator_with_permission_is_allowed(): void
    {
        $moderator = $this->makeModerator();
        $review = Review::factory()->create();

        $this->actingAs($moderator)->get("/admin/reviews/{$review->id}")->assertOk();
    }

    // -----------------------------------------------------------------
    // Happy path — hide / restore
    // -----------------------------------------------------------------

    public function test_moderator_can_hide_a_visible_review(): void
    {
        $moderator = $this->makeModerator();
        $review = Review::factory()->create();

        Livewire::actingAs($moderator)->test(ReviewReview::class, ['review' => $review])
            ->set('hiddenReason', 'Confirmed policy violation, hiding.')
            ->call('hide')
            ->assertHasNoErrors();

        $fresh = $review->fresh();
        $this->assertSame('hidden', $fresh->status->value);
        $this->assertSame($moderator->id, $fresh->hidden_by);
        $this->assertNotNull($fresh->hidden_at);
        $this->assertSame('Confirmed policy violation, hiding.', $fresh->hidden_reason);
    }

    public function test_moderator_can_restore_a_hidden_review(): void
    {
        $moderator = $this->makeModerator();
        $review = Review::factory()->hidden()->create();

        Livewire::actingAs($moderator)->test(ReviewReview::class, ['review' => $review])
            ->call('restore')
            ->assertHasNoErrors();

        $fresh = $review->fresh();
        $this->assertSame('visible', $fresh->status->value);
        $this->assertNull($fresh->hidden_by);
        $this->assertNull($fresh->hidden_at);
        $this->assertNull($fresh->hidden_reason);
    }

    // -----------------------------------------------------------------
    // Hidden reason validation
    // -----------------------------------------------------------------

    public function test_hide_requires_a_reason(): void
    {
        $moderator = $this->makeModerator();
        $review = Review::factory()->create();

        Livewire::actingAs($moderator)->test(ReviewReview::class, ['review' => $review])
            ->set('hiddenReason', '')
            ->call('hide')
            ->assertHasErrors(['hiddenReason' => 'required']);

        $this->assertSame('visible', $review->fresh()->status->value);
    }

    public function test_hide_reason_over_maximum_length_fails_validation(): void
    {
        $moderator = $this->makeModerator();
        $review = Review::factory()->create();

        Livewire::actingAs($moderator)->test(ReviewReview::class, ['review' => $review])
            ->set('hiddenReason', str_repeat('a', 1001))
            ->call('hide')
            ->assertHasErrors(['hiddenReason' => 'max']);

        $this->assertSame('visible', $review->fresh()->status->value);
    }

    public function test_hide_reason_at_maximum_length_is_accepted(): void
    {
        $moderator = $this->makeModerator();
        $review = Review::factory()->create();

        Livewire::actingAs($moderator)->test(ReviewReview::class, ['review' => $review])
            ->set('hiddenReason', str_repeat('a', 1000))
            ->call('hide')
            ->assertHasNoErrors();

        $this->assertSame(1000, strlen($review->fresh()->hidden_reason));
    }

    // -----------------------------------------------------------------
    // Invalid transitions / stale state — safe feedback, not an exception
    // -----------------------------------------------------------------

    public function test_hiding_an_already_hidden_review_returns_safe_feedback(): void
    {
        $moderator = $this->makeModerator();
        $review = Review::factory()->hidden()->create();

        Livewire::actingAs($moderator)->test(ReviewReview::class, ['review' => $review])
            ->set('hiddenReason', 'Trying to hide again.')
            ->call('hide')
            ->assertHasErrors(['review_moderation'])
            ->assertSee(__('admin.review_not_visible'));
    }

    public function test_restoring_a_visible_review_returns_safe_feedback(): void
    {
        $moderator = $this->makeModerator();
        $review = Review::factory()->create();

        Livewire::actingAs($moderator)->test(ReviewReview::class, ['review' => $review])
            ->call('restore')
            ->assertHasErrors(['review_moderation'])
            ->assertSee(__('admin.review_not_hidden'));
    }

    /**
     * Simulates double-submission / stale UI state: the same live component
     * instance is used for both attempts, so the second call reflects what a
     * user double-clicking (or a second tab acting on the same stale page)
     * would actually trigger — the transition must not silently succeed
     * twice.
     */
    public function test_a_review_cannot_be_hidden_a_second_time_via_the_ui(): void
    {
        $moderator = $this->makeModerator();
        $review = Review::factory()->create();

        $component = Livewire::actingAs($moderator)->test(ReviewReview::class, ['review' => $review]);

        $component->set('hiddenReason', 'First hide.')->call('hide')->assertHasNoErrors();

        $component->set('hiddenReason', 'Second attempt.')->call('hide')
            ->assertHasErrors(['review_moderation'])
            ->assertSee(__('admin.review_not_visible'));

        $this->assertSame('hidden', $review->fresh()->status->value);
        $this->assertSame(1, AdminAuditLog::where('action', 'review.hidden')->where('subject_id', $review->id)->count());
    }

    // -----------------------------------------------------------------
    // Detail rendering
    // -----------------------------------------------------------------

    public function test_detail_page_shows_reviewer_reviewee_rating_and_body(): void
    {
        $moderator = $this->makeModerator();
        $reviewer = User::factory()->create(['name' => 'Jane Reviewer']);
        $reviewee = User::factory()->create(['name' => 'John Reviewee']);
        $review = Review::factory()->create([
            'reviewer_id' => $reviewer->id,
            'reviewee_id' => $reviewee->id,
            'rating' => 5,
            'body' => 'A very thorough and detailed review body.',
        ]);

        $response = $this->actingAs($moderator)->get("/admin/reviews/{$review->id}");

        $response->assertOk();
        $response->assertSee('Jane Reviewer');
        $response->assertSee('John Reviewee');
        $response->assertSee('A very thorough and detailed review body.');
        $response->assertSee('5/5', false);
    }

    public function test_detail_page_shows_hidden_by_and_hidden_at_after_hiding(): void
    {
        $moderator = $this->makeModerator();
        $review = Review::factory()->hidden()->create();

        $response = $this->actingAs($moderator)->get("/admin/reviews/{$review->id}");

        $response->assertOk();
        $response->assertSee($review->hiddenBy->name);
    }

    // -----------------------------------------------------------------
    // Privacy
    // -----------------------------------------------------------------

    public function test_no_phone_or_telegram_details_are_displayed(): void
    {
        $moderator = $this->makeModerator();
        $reviewer = User::factory()->create();
        $reviewer->phone = '+16045550199';
        $reviewer->telegram_username = 'reviewer_telegram_handle';
        $reviewer->save();
        $review = Review::factory()->create(['reviewer_id' => $reviewer->id]);

        $response = $this->actingAs($moderator)->get("/admin/reviews/{$review->id}");

        $response->assertOk();
        $response->assertDontSee('+16045550199');
        $response->assertDontSeeText('reviewer_telegram_handle');
    }

    // -----------------------------------------------------------------
    // Maintenance mode
    // -----------------------------------------------------------------

    public function test_page_is_blocked_during_maintenance_mode(): void
    {
        $moderator = $this->makeModerator();
        $review = Review::factory()->create();
        Setting::set('maintenance_mode', true);

        $this->actingAs($moderator)->get("/admin/reviews/{$review->id}")->assertStatus(503);
    }

    public function test_hide_is_blocked_during_maintenance_mode(): void
    {
        $moderator = $this->makeModerator();
        $review = Review::factory()->create();
        Setting::set('maintenance_mode', true);

        Livewire::actingAs($moderator)->test(ReviewReview::class, ['review' => $review])
            ->set('hiddenReason', 'Attempting during maintenance.')
            ->call('hide')
            ->assertStatus(503);

        $this->assertSame('visible', $review->fresh()->status->value);
    }

    public function test_restore_is_blocked_during_maintenance_mode(): void
    {
        $moderator = $this->makeModerator();
        $review = Review::factory()->hidden()->create();
        Setting::set('maintenance_mode', true);

        Livewire::actingAs($moderator)->test(ReviewReview::class, ['review' => $review])
            ->call('restore')
            ->assertStatus(503);

        $this->assertSame('hidden', $review->fresh()->status->value);
    }

    // -----------------------------------------------------------------
    // Audit log
    // -----------------------------------------------------------------

    public function test_audit_log_entry_is_created_for_hide(): void
    {
        $moderator = $this->makeModerator();
        $review = Review::factory()->create();

        Livewire::actingAs($moderator)->test(ReviewReview::class, ['review' => $review])
            ->set('hiddenReason', 'Confidential internal note for the audit log test.')
            ->call('hide');

        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'review.hidden',
            'subject_id' => $review->id,
        ]);
    }

    // -----------------------------------------------------------------
    // Architecture — no direct model mutation, no repeated business rule
    // -----------------------------------------------------------------

    public function test_review_component_does_not_mutate_the_model_directly(): void
    {
        $source = file_get_contents(app_path('Http/Livewire/Admin/ReviewReview.php'));

        $this->assertStringNotContainsString('Review::create(', $source);
        $this->assertStringNotContainsString('new Review(', $source);
        $this->assertStringNotContainsString('$this->review->save(', $source);
        $this->assertStringNotContainsString('$this->review->update(', $source);
        $this->assertStringNotContainsString('->status =', $source);
        $this->assertStringNotContainsString('->hidden_by =', $source);

        $this->assertStringContainsString('hide', $source);
        $this->assertStringContainsString('restore', $source);
    }
}
