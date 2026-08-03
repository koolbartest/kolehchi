<?php

namespace Tests\Feature\Admin;

use App\Http\Livewire\Admin\CommercialAdvertisementCreate;
use App\Models\CommercialAdvertisement;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 18C — coverage for the Commercial Advertisement (sponsor
 * placement) admin create form. No business rule of its own (see
 * CommercialAdvertisementCreate's docblock) — this test focuses on access
 * control and UI wiring, not re-covering CommercialAdvertisementServiceTest
 * (Phase 18B).
 */
class CommercialAdvertisementCreateUiTest extends TestCase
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

    private function validFields(): array
    {
        return [
            'type' => 'text',
            'placement' => 'home_banner',
            'title' => 'New Sponsor Placement',
            'body' => 'Sponsor body text.',
            'image_path' => '',
            'link_url' => 'https://example.com',
            'starts_at' => now()->format('Y-m-d\TH:i'),
            'ends_at' => now()->addDays(30)->format('Y-m-d\TH:i'),
            'rotation_weight' => '2',
        ];
    }

    private function fillAndSave($component, array $fields)
    {
        foreach ($fields as $property => $value) {
            $component->set($property, $value);
        }

        return $component->call('save');
    }

    // -----------------------------------------------------------------
    // Access
    // -----------------------------------------------------------------

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin/commercial-advertisements/create')->assertRedirect('/login');
    }

    public function test_regular_user_is_denied(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $this->actingAs($user)->get('/admin/commercial-advertisements/create')->assertForbidden();
    }

    public function test_admin_is_allowed(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get('/admin/commercial-advertisements/create')->assertOk();
    }

    // -----------------------------------------------------------------
    // Successful creation
    // -----------------------------------------------------------------

    public function test_valid_submission_creates_a_commercial_advertisement_and_redirects(): void
    {
        $admin = $this->makeAdmin();

        $component = $this->fillAndSave(
            Livewire::actingAs($admin)->test(CommercialAdvertisementCreate::class),
            $this->validFields(),
        );

        $component->assertRedirect(route('admin.commercial-advertisements'));

        $ad = CommercialAdvertisement::where('title', 'New Sponsor Placement')->firstOrFail();
        $this->assertSame($admin->id, $ad->created_by);
        $this->assertSame(2, $ad->rotation_weight);
    }

    public function test_blank_rotation_weight_defaults_to_one(): void
    {
        $admin = $this->makeAdmin();
        $fields = $this->validFields();
        $fields['rotation_weight'] = '';

        $this->fillAndSave(Livewire::actingAs($admin)->test(CommercialAdvertisementCreate::class), $fields);

        $ad = CommercialAdvertisement::where('title', 'New Sponsor Placement')->firstOrFail();
        $this->assertSame(1, $ad->rotation_weight);
    }

    // -----------------------------------------------------------------
    // Validation
    // -----------------------------------------------------------------

    public function test_missing_title_is_rejected(): void
    {
        $admin = $this->makeAdmin();
        $fields = $this->validFields();
        $fields['title'] = '';

        $component = $this->fillAndSave(Livewire::actingAs($admin)->test(CommercialAdvertisementCreate::class), $fields);

        $component->assertHasErrors(['title' => 'required']);
    }

    public function test_missing_type_is_rejected(): void
    {
        $admin = $this->makeAdmin();
        $fields = $this->validFields();
        $fields['type'] = '';

        $component = $this->fillAndSave(Livewire::actingAs($admin)->test(CommercialAdvertisementCreate::class), $fields);

        $component->assertHasErrors(['type' => 'required']);
    }

    public function test_invalid_link_url_is_rejected(): void
    {
        $admin = $this->makeAdmin();
        $fields = $this->validFields();
        $fields['link_url'] = 'not-a-url';

        $component = $this->fillAndSave(Livewire::actingAs($admin)->test(CommercialAdvertisementCreate::class), $fields);

        $component->assertHasErrors(['link_url']);
    }

    public function test_ends_at_before_starts_at_is_rejected(): void
    {
        $admin = $this->makeAdmin();
        $fields = $this->validFields();
        $fields['starts_at'] = now()->addDays(10)->format('Y-m-d\TH:i');
        $fields['ends_at'] = now()->format('Y-m-d\TH:i');

        $component = $this->fillAndSave(Livewire::actingAs($admin)->test(CommercialAdvertisementCreate::class), $fields);

        $component->assertHasErrors(['ends_at']);
    }

    public function test_no_advertisement_is_created_when_validation_fails(): void
    {
        $admin = $this->makeAdmin();
        $fields = $this->validFields();
        $fields['title'] = '';

        $this->fillAndSave(Livewire::actingAs($admin)->test(CommercialAdvertisementCreate::class), $fields);

        $this->assertSame(0, CommercialAdvertisement::count());
    }
}
