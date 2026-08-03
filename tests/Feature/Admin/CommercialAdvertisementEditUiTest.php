<?php

namespace Tests\Feature\Admin;

use App\Enums\CommercialAdvertisementPlacement;
use App\Enums\CommercialAdvertisementType;
use App\Http\Livewire\Admin\CommercialAdvertisementEdit;
use App\Models\CommercialAdvertisement;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 18C — coverage for the Commercial Advertisement (sponsor
 * placement) admin edit form. No business rule of its own (see
 * CommercialAdvertisementEdit's docblock) — this test focuses on access
 * control and UI wiring, not re-covering CommercialAdvertisementServiceTest
 * (Phase 18B).
 */
class CommercialAdvertisementEditUiTest extends TestCase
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

    // -----------------------------------------------------------------
    // Access
    // -----------------------------------------------------------------

    public function test_guest_is_redirected_to_login(): void
    {
        $ad = CommercialAdvertisement::factory()->create();

        $this->get("/admin/commercial-advertisements/{$ad->id}/edit")->assertRedirect('/login');
    }

    public function test_regular_user_is_denied(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        $ad = CommercialAdvertisement::factory()->create();

        $this->actingAs($user)->get("/admin/commercial-advertisements/{$ad->id}/edit")->assertForbidden();
    }

    public function test_admin_is_allowed(): void
    {
        $admin = $this->makeAdmin();
        $ad = CommercialAdvertisement::factory()->create();

        $this->actingAs($admin)->get("/admin/commercial-advertisements/{$ad->id}/edit")->assertOk();
    }

    // -----------------------------------------------------------------
    // Pre-fill
    // -----------------------------------------------------------------

    public function test_form_is_prefilled_with_the_current_values(): void
    {
        $admin = $this->makeAdmin();
        $ad = CommercialAdvertisement::factory()->create([
            'type' => CommercialAdvertisementType::Banner,
            'placement' => CommercialAdvertisementPlacement::SearchBanner,
            'title' => 'Existing Placement',
            'rotation_weight' => 4,
        ]);

        Livewire::actingAs($admin)
            ->test(CommercialAdvertisementEdit::class, ['commercialAdvertisement' => $ad])
            ->assertSet('type', 'banner')
            ->assertSet('placement', 'search_banner')
            ->assertSet('title', 'Existing Placement')
            ->assertSet('rotation_weight', '4');
    }

    // -----------------------------------------------------------------
    // Successful update
    // -----------------------------------------------------------------

    public function test_valid_submission_updates_the_commercial_advertisement_and_redirects(): void
    {
        $admin = $this->makeAdmin();
        $ad = CommercialAdvertisement::factory()->create(['title' => 'Old Title']);

        $component = Livewire::actingAs($admin)
            ->test(CommercialAdvertisementEdit::class, ['commercialAdvertisement' => $ad])
            ->set('title', 'New Title')
            ->call('save');

        $component->assertRedirect(route('admin.commercial-advertisements'));

        $this->assertSame('New Title', $ad->fresh()->title);
    }

    public function test_blank_rotation_weight_on_update_falls_back_to_one_not_null(): void
    {
        $admin = $this->makeAdmin();
        $ad = CommercialAdvertisement::factory()->create(['rotation_weight' => 5]);

        Livewire::actingAs($admin)
            ->test(CommercialAdvertisementEdit::class, ['commercialAdvertisement' => $ad])
            ->set('rotation_weight', '')
            ->call('save');

        $this->assertSame(1, $ad->fresh()->rotation_weight);
    }

    public function test_status_cannot_be_changed_through_this_form(): void
    {
        $admin = $this->makeAdmin();
        $ad = CommercialAdvertisement::factory()->create();

        $component = Livewire::actingAs($admin)
            ->test(CommercialAdvertisementEdit::class, ['commercialAdvertisement' => $ad]);

        $this->assertFalse(property_exists($component->instance(), 'status'));
    }

    // -----------------------------------------------------------------
    // Validation
    // -----------------------------------------------------------------

    public function test_missing_title_is_rejected(): void
    {
        $admin = $this->makeAdmin();
        $ad = CommercialAdvertisement::factory()->create();

        $component = Livewire::actingAs($admin)
            ->test(CommercialAdvertisementEdit::class, ['commercialAdvertisement' => $ad])
            ->set('title', '')
            ->call('save');

        $component->assertHasErrors(['title' => 'required']);
        $this->assertNotSame('', $ad->fresh()->title);
    }

    public function test_ends_at_before_starts_at_is_rejected(): void
    {
        $admin = $this->makeAdmin();
        $ad = CommercialAdvertisement::factory()->create();

        $component = Livewire::actingAs($admin)
            ->test(CommercialAdvertisementEdit::class, ['commercialAdvertisement' => $ad])
            ->set('starts_at', now()->addDays(10)->format('Y-m-d\TH:i'))
            ->set('ends_at', now()->format('Y-m-d\TH:i'))
            ->call('save');

        $component->assertHasErrors(['ends_at']);
    }
}
