<?php

namespace Tests\Feature\Admin;

use App\Http\Livewire\Admin\ReviewModeration;
use App\Models\Interaction;
use App\Models\Review;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 15C — Review Staff Moderation. Coverage for the reviewer-only
 * Review moderation queue. Mirrors tests/Feature/Admin/ReportModerationUiTest.php's
 * structure and conventions exactly (access boundaries, nav-link visibility,
 * no mutating action on this page).
 */
class ReviewModerationUiTest extends TestCase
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
        $moderator->givePermissionTo('moderate-reviews');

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
        $this->get('/admin/reviews')->assertRedirect('/login');
    }

    public function test_regular_user_is_denied(): void
    {
        $user = $this->makeRegularUser();

        $this->actingAs($user)->get('/admin/reviews')->assertForbidden();
    }

    /**
     * A reviewer passes no instance-level ability on their own submitted
     * Review at all in this Slice (participant-facing review viewing is out
     * of scope) — confirming the reviewer cannot reach the moderation
     * surface either way.
     */
    public function test_reviewer_cannot_access_the_moderation_queue(): void
    {
        $reviewer = $this->makeRegularUser();
        Review::factory()->create(['reviewer_id' => $reviewer->id]);

        $this->actingAs($reviewer)->get('/admin/reviews')->assertForbidden();
    }

    public function test_moderator_without_permission_is_denied(): void
    {
        $moderator = $this->makeModeratorWithoutPermission();

        $this->actingAs($moderator)->get('/admin/reviews')->assertForbidden();
    }

    public function test_moderator_with_permission_is_allowed(): void
    {
        $moderator = $this->makeModeratorWithPermission();

        $this->actingAs($moderator)->get('/admin/reviews')->assertOk();
    }

    public function test_admin_role_alone_is_denied(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get('/admin/reviews')->assertForbidden();
    }

    public function test_owner_role_is_allowed(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('owner');

        $this->actingAs($owner)->get('/admin/reviews')->assertOk();
    }

    public function test_super_admin_is_allowed(): void
    {
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        $this->actingAs($superAdmin)->get('/admin/reviews')->assertOk();
    }

    // -----------------------------------------------------------------
    // Filters
    // -----------------------------------------------------------------

    public function test_status_filter_narrows_the_queue(): void
    {
        $moderator = $this->makeModeratorWithPermission();
        $visible = Review::factory()->create();
        $hidden = Review::factory()->hidden()->create();

        Livewire::actingAs($moderator)->test(ReviewModeration::class)
            ->set('status', 'hidden')
            ->assertViewHas('reviews', function ($reviews) use ($visible, $hidden) {
                $ids = $reviews->pluck('id')->all();

                return in_array($hidden->id, $ids, true) && ! in_array($visible->id, $ids, true);
            });
    }

    // -----------------------------------------------------------------
    // Pagination
    // -----------------------------------------------------------------

    public function test_the_queue_is_paginated(): void
    {
        $moderator = $this->makeModeratorWithPermission();
        Review::factory()->count(20)->create();

        Livewire::actingAs($moderator)->test(ReviewModeration::class)
            ->assertViewHas('reviews', function ($reviews) {
                return $reviews->count() === 15 && $reviews->total() === 20;
            });
    }

    public function test_updating_the_filter_resets_pagination_to_the_first_page(): void
    {
        $moderator = $this->makeModeratorWithPermission();
        Review::factory()->count(20)->hidden()->create();

        Livewire::actingAs($moderator)->test(ReviewModeration::class)
            ->call('gotoPage', 2)
            ->set('status', 'hidden')
            ->assertViewHas('reviews', fn ($reviews) => $reviews->currentPage() === 1);
    }

    // -----------------------------------------------------------------
    // Empty state
    // -----------------------------------------------------------------

    public function test_shows_empty_state_when_no_reviews_exist(): void
    {
        $moderator = $this->makeModeratorWithPermission();

        Livewire::actingAs($moderator)->test(ReviewModeration::class)
            ->assertSee(__('admin.reviews_empty'));
    }

    // -----------------------------------------------------------------
    // Safe summaries
    // -----------------------------------------------------------------

    public function test_queue_shows_reviewer_reviewee_and_interaction_summary(): void
    {
        $moderator = $this->makeModeratorWithPermission();
        $reviewer = User::factory()->create(['name' => 'Jane Reviewer']);
        $reviewee = User::factory()->create(['name' => 'John Reviewee']);
        $interaction = Interaction::factory()->completed()->create(['owner_id' => $reviewer->id, 'requester_id' => $reviewee->id]);
        Review::factory()->create([
            'interaction_id' => $interaction->id,
            'reviewer_id' => $reviewer->id,
            'reviewee_id' => $reviewee->id,
        ]);

        $response = $this->actingAs($moderator)->get('/admin/reviews');

        $response->assertOk();
        $response->assertSee('Jane Reviewer');
        $response->assertSee('John Reviewee');
        $response->assertSee('#'.$interaction->id, false);
    }

    // -----------------------------------------------------------------
    // Privacy
    // -----------------------------------------------------------------

    public function test_no_phone_telegram_or_review_body_is_displayed_in_the_queue(): void
    {
        $moderator = $this->makeModeratorWithPermission();
        $reviewer = User::factory()->create();
        $reviewer->phone = '+16045550199';
        $reviewer->telegram_username = 'reviewer_telegram_handle';
        $reviewer->save();
        Review::factory()->create(['reviewer_id' => $reviewer->id, 'body' => 'A very specific and identifying review body sentence.']);

        Livewire::actingAs($moderator)->test(ReviewModeration::class)
            ->assertDontSee('+16045550199')
            ->assertDontSeeText('reviewer_telegram_handle')
            ->assertDontSee('A very specific and identifying review body sentence.');
    }

    // -----------------------------------------------------------------
    // Maintenance mode
    // -----------------------------------------------------------------

    public function test_page_is_blocked_during_maintenance_mode(): void
    {
        $moderator = $this->makeModeratorWithPermission();
        Setting::set('maintenance_mode', true);

        $this->actingAs($moderator)->get('/admin/reviews')->assertStatus(503);
    }

    // -----------------------------------------------------------------
    // Nav link
    // -----------------------------------------------------------------

    public function test_nav_link_appears_for_authorized_moderator(): void
    {
        $moderator = $this->makeModeratorWithPermission();

        $response = $this->actingAs($moderator)->get('/admin');

        $response->assertOk();
        $response->assertSee(route('admin.reviews'), false);
    }

    public function test_nav_link_does_not_appear_for_moderator_without_permission(): void
    {
        $moderator = $this->makeModeratorWithoutPermission();

        $response = $this->actingAs($moderator)->get('/admin');

        $response->assertOk();
        $response->assertDontSee(route('admin.reviews'), false);
    }

    public function test_nav_link_does_not_appear_for_admin_role_alone(): void
    {
        $admin = $this->makeAdmin();

        $response = $this->actingAs($admin)->get('/admin');

        $response->assertOk();
        $response->assertDontSee(route('admin.reviews'), false);
    }

    // -----------------------------------------------------------------
    // Architecture — no direct model mutation
    // -----------------------------------------------------------------

    public function test_moderation_component_does_not_mutate_the_model_directly(): void
    {
        $source = file_get_contents(app_path('Http/Livewire/Admin/ReviewModeration.php'));

        $this->assertStringNotContainsString('Review::create(', $source);
        $this->assertStringNotContainsString('new Review(', $source);
        $this->assertStringNotContainsString('->save(', $source);
        $this->assertStringNotContainsString('->update(', $source);
        $this->assertStringNotContainsString('->status =', $source);
    }
}
