<?php

namespace Tests\Feature\Admin;

use App\Http\Livewire\Admin\InteractionDisputeModeration;
use App\Models\Interaction;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 14D — coverage for the reviewer-only disputed-Interactions queue.
 * Mirrors tests/Feature/Admin/TravelerVerificationModerationUiTest.php's
 * structure and conventions exactly (access boundaries, nav-link
 * visibility, no mutating action on this page).
 */
class InteractionDisputeModerationUiTest extends TestCase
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
        $moderator->givePermissionTo('resolve-interaction-disputes');

        return $moderator;
    }

    private function makeRegularUser(): User
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
    }

    private function disputedInteraction(?User $owner = null, ?User $requester = null, array $overrides = []): Interaction
    {
        return Interaction::factory()->disputed()->create(array_merge([
            'owner_id' => ($owner ?? User::factory()->create())->id,
            'requester_id' => ($requester ?? User::factory()->create())->id,
        ], $overrides));
    }

    // -----------------------------------------------------------------
    // Access
    // -----------------------------------------------------------------

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin/interaction-disputes')->assertRedirect('/login');
    }

    public function test_regular_user_is_denied(): void
    {
        $user = $this->makeRegularUser();

        $this->actingAs($user)->get('/admin/interaction-disputes')->assertForbidden();
    }

    /**
     * A participant in a disputed Interaction passes the instance-level
     * `view` ability on their own record, but never the class-level
     * `viewDisputes` ability this page authorizes on — confirming a
     * participant cannot reach the reviewer surface at all.
     */
    public function test_participant_in_a_dispute_cannot_access_the_reviewer_list(): void
    {
        $owner = $this->makeRegularUser();
        $this->disputedInteraction($owner);

        $this->actingAs($owner)->get('/admin/interaction-disputes')->assertForbidden();
    }

    public function test_moderator_without_permission_is_denied(): void
    {
        $moderator = $this->makeModeratorWithoutPermission();

        $this->actingAs($moderator)->get('/admin/interaction-disputes')->assertForbidden();
    }

    public function test_moderator_with_permission_is_allowed(): void
    {
        $moderator = $this->makeModeratorWithPermission();

        $this->actingAs($moderator)->get('/admin/interaction-disputes')->assertOk();
    }

    public function test_admin_role_alone_is_denied(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get('/admin/interaction-disputes')->assertForbidden();
    }

    public function test_owner_role_is_allowed(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('owner');

        $this->actingAs($owner)->get('/admin/interaction-disputes')->assertOk();
    }

    public function test_super_admin_is_allowed(): void
    {
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        $this->actingAs($superAdmin)->get('/admin/interaction-disputes')->assertOk();
    }

    // -----------------------------------------------------------------
    // Queue contents — disputed only
    // -----------------------------------------------------------------

    public function test_only_disputed_interactions_appear_in_the_queue(): void
    {
        $moderator = $this->makeModeratorWithPermission();

        $disputed = $this->disputedInteraction(null, null, []);
        $active = Interaction::factory()->create();
        $completed = Interaction::factory()->completed()->create();
        $cancelled = Interaction::factory()->cancelled()->create();

        $response = Livewire::actingAs($moderator)->test(InteractionDisputeModeration::class);

        $response->assertViewHas('interactions', function ($interactions) use ($disputed, $active, $completed, $cancelled) {
            $ids = $interactions->pluck('id')->all();

            return in_array($disputed->id, $ids, true)
                && ! in_array($active->id, $ids, true)
                && ! in_array($completed->id, $ids, true)
                && ! in_array($cancelled->id, $ids, true);
        });
    }

    public function test_shows_empty_state_when_no_disputes_exist(): void
    {
        $moderator = $this->makeModeratorWithPermission();

        Livewire::actingAs($moderator)->test(InteractionDisputeModeration::class)
            ->assertSee(__('admin.interaction_disputes_empty'));
    }

    // -----------------------------------------------------------------
    // Privacy
    // -----------------------------------------------------------------

    public function test_no_phone_or_telegram_details_are_displayed(): void
    {
        $moderator = $this->makeModeratorWithPermission();
        $owner = User::factory()->create();
        $owner->phone = '+16045550199';
        $owner->telegram_username = 'owner_telegram_handle';
        $owner->save();
        $this->disputedInteraction($owner);

        Livewire::actingAs($moderator)->test(InteractionDisputeModeration::class)
            ->assertDontSee('+16045550199')
            ->assertDontSeeText('owner_telegram_handle');
    }

    // -----------------------------------------------------------------
    // Maintenance mode
    // -----------------------------------------------------------------

    public function test_page_is_blocked_during_maintenance_mode(): void
    {
        $moderator = $this->makeModeratorWithPermission();
        Setting::set('maintenance_mode', true);

        $this->actingAs($moderator)->get('/admin/interaction-disputes')->assertStatus(503);
    }

    // -----------------------------------------------------------------
    // Nav link
    // -----------------------------------------------------------------

    public function test_nav_link_appears_for_authorized_moderator(): void
    {
        $moderator = $this->makeModeratorWithPermission();

        $response = $this->actingAs($moderator)->get('/admin');

        $response->assertOk();
        $response->assertSee(route('admin.interaction-disputes'), false);
    }

    public function test_nav_link_does_not_appear_for_moderator_without_permission(): void
    {
        $moderator = $this->makeModeratorWithoutPermission();

        $response = $this->actingAs($moderator)->get('/admin');

        $response->assertOk();
        $response->assertDontSee(route('admin.interaction-disputes'), false);
    }

    public function test_nav_link_does_not_appear_for_admin_role_alone(): void
    {
        $admin = $this->makeAdmin();

        $response = $this->actingAs($admin)->get('/admin');

        $response->assertOk();
        $response->assertDontSee(route('admin.interaction-disputes'), false);
    }

    // -----------------------------------------------------------------
    // Architecture — no direct model mutation, no repeated business rule
    // -----------------------------------------------------------------

    public function test_moderation_component_does_not_mutate_the_model_directly(): void
    {
        $source = file_get_contents(app_path('Http/Livewire/Admin/InteractionDisputeModeration.php'));

        $this->assertStringNotContainsString('Interaction::create(', $source);
        $this->assertStringNotContainsString('new Interaction(', $source);
        $this->assertStringNotContainsString('->save(', $source);
        $this->assertStringNotContainsString('->update(', $source);
        $this->assertStringNotContainsString('->status =', $source);
    }
}
