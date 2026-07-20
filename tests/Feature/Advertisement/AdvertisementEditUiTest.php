<?php

namespace Tests\Feature\Advertisement;

use App\Http\Livewire\Advertisements\Edit;
use App\Models\Advertisement;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 2 Slice 8 — پوشش فرم وب ویرایش آگهی. این Component هیچ منطق
 * مالکیت/Status/مجوزدهی خودش ندارد (رجوع به docblock Edit) — این تست
 * تمرکزش روی سیم‌کشی UI و مرزهای امنیتی است، نه تکرار پوشش کامل
 * AdvertisementServiceTest (Slice 2).
 */
class AdvertisementEditUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function makeUser(): User
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
    }

    // -----------------------------------------------------------------
    // دسترسی
    // -----------------------------------------------------------------

    public function test_guest_is_redirected_to_login(): void
    {
        $owner = $this->makeUser();
        $advertisement = Advertisement::factory()->for($owner)->published()->create();

        $this->get("/advertisements/{$advertisement->id}/edit")->assertRedirect('/login');
    }

    public function test_unverified_user_is_redirected_to_verification_notice(): void
    {
        $owner = $this->makeUser();
        $advertisement = Advertisement::factory()->for($owner)->published()->create();

        $unverified = User::factory()->unverified()->create();
        $unverified->assignRole('user');

        $this->actingAs($unverified)
            ->get("/advertisements/{$advertisement->id}/edit")
            ->assertRedirect(route('verification.notice'));
    }

    public function test_suspended_user_cannot_access_the_page(): void
    {
        $owner = $this->makeUser();
        $advertisement = Advertisement::factory()->for($owner)->published()->create();

        $suspended = User::factory()->suspended()->create();
        $suspended->assignRole('user');

        $this->actingAs($suspended)
            ->get("/advertisements/{$advertisement->id}/edit")
            ->assertForbidden();
    }

    public function test_banned_user_cannot_access_the_page(): void
    {
        $owner = $this->makeUser();
        $advertisement = Advertisement::factory()->for($owner)->published()->create();

        $banned = User::factory()->banned()->create();
        $banned->assignRole('user');

        $this->actingAs($banned)
            ->get("/advertisements/{$advertisement->id}/edit")
            ->assertForbidden();
    }

    public function test_owner_can_open_the_edit_page(): void
    {
        $owner = $this->makeUser();
        $advertisement = Advertisement::factory()->for($owner)->cargo()->published()->create(['title' => 'Original Title']);

        $response = $this->actingAs($owner)->get("/advertisements/{$advertisement->id}/edit");

        $response->assertOk();
        $response->assertSee('dir="rtl"', false);
        $response->assertSeeText(__('advertisements.edit_title'));
    }

    public function test_edit_page_prefills_existing_advertisement_fields(): void
    {
        $owner = $this->makeUser();
        $advertisement = Advertisement::factory()->for($owner)->cargo()->published()->create([
            'title' => 'Original Title',
            'description' => 'Original description',
            'origin_country' => 'CA',
            'origin_city' => 'Vancouver',
            'destination_country' => 'IR',
            'destination_city' => 'Tehran',
        ]);

        Livewire::actingAs($owner)->test(Edit::class, ['advertisement' => $advertisement])
            ->assertSet('type', Advertisement::TYPE_CARGO)
            ->assertSet('title', 'Original Title')
            ->assertSet('description', 'Original description')
            ->assertSet('origin_country', 'CA')
            ->assertSet('origin_city', 'Vancouver')
            ->assertSet('destination_country', 'IR')
            ->assertSet('destination_city', 'Tehran');
    }

    public function test_non_owner_regular_user_receives_403(): void
    {
        $owner = $this->makeUser();
        $other = $this->makeUser();
        $advertisement = Advertisement::factory()->for($owner)->published()->create();

        $this->actingAs($other)
            ->get("/advertisements/{$advertisement->id}/edit")
            ->assertForbidden();
    }

    public function test_editing_nonexistent_advertisement_returns_404(): void
    {
        $owner = $this->makeUser();

        $this->actingAs($owner)->get('/advertisements/999999/edit')->assertNotFound();
    }

    // -----------------------------------------------------------------
    // ویرایش موفق / مالکیت / Redirect
    // -----------------------------------------------------------------

    public function test_owner_can_update_their_advertisement(): void
    {
        $owner = $this->makeUser();
        $advertisement = Advertisement::factory()->for($owner)->cargo()->published()->create(['title' => 'Old Title']);

        Livewire::actingAs($owner)->test(Edit::class, ['advertisement' => $advertisement])
            ->set('title', 'New Title')
            ->call('save')
            ->assertRedirect(route('advertisements.mine'));

        $this->assertDatabaseHas('advertisements', ['id' => $advertisement->id, 'title' => 'New Title']);
    }

    public function test_updated_advertisement_keeps_the_original_owner(): void
    {
        $owner = $this->makeUser();
        $advertisement = Advertisement::factory()->for($owner)->cargo()->published()->create();

        Livewire::actingAs($owner)->test(Edit::class, ['advertisement' => $advertisement])
            ->set('title', 'Updated Title')
            ->call('save');

        $this->assertSame($owner->id, $advertisement->fresh()->user_id);
    }

    public function test_redirects_to_my_advertisements_after_successful_update(): void
    {
        $owner = $this->makeUser();
        $advertisement = Advertisement::factory()->for($owner)->cargo()->published()->create();

        Livewire::actingAs($owner)->test(Edit::class, ['advertisement' => $advertisement])
            ->set('title', 'Updated Title')
            ->call('save')
            ->assertRedirect(route('advertisements.mine'));
    }

    // -----------------------------------------------------------------
    // قوانین گردش‌کار — بدون تغییر
    // -----------------------------------------------------------------

    public function test_editing_material_field_on_published_traveler_ad_returns_to_pending_review(): void
    {
        $owner = $this->makeUser();
        $advertisement = Advertisement::factory()->for($owner)->traveler()->published()->create(['title' => 'Traveler Ad']);
        $this->assertSame(Advertisement::STATUS_PUBLISHED, $advertisement->status);

        Livewire::actingAs($owner)->test(Edit::class, ['advertisement' => $advertisement])
            ->set('title', 'Updated Traveler Title')
            ->call('save');

        $this->assertSame(Advertisement::STATUS_PENDING_REVIEW, $advertisement->fresh()->status);
    }

    public function test_editing_published_cargo_ad_stays_published(): void
    {
        $owner = $this->makeUser();
        $advertisement = Advertisement::factory()->for($owner)->cargo()->published()->create();

        Livewire::actingAs($owner)->test(Edit::class, ['advertisement' => $advertisement])
            ->set('title', 'Updated Cargo Title')
            ->call('save');

        $this->assertSame(Advertisement::STATUS_PUBLISHED, $advertisement->fresh()->status);
    }

    public function test_editing_published_companion_ad_stays_published(): void
    {
        $owner = $this->makeUser();
        $advertisement = Advertisement::factory()->for($owner)->companion()->published()->create();

        Livewire::actingAs($owner)->test(Edit::class, ['advertisement' => $advertisement])
            ->set('description', 'Updated companion description')
            ->call('save');

        $this->assertSame(Advertisement::STATUS_PUBLISHED, $advertisement->fresh()->status);
    }

    // -----------------------------------------------------------------
    // اعتبارسنجی
    // -----------------------------------------------------------------

    public function test_validation_requires_title(): void
    {
        $owner = $this->makeUser();
        $advertisement = Advertisement::factory()->for($owner)->cargo()->published()->create();

        Livewire::actingAs($owner)->test(Edit::class, ['advertisement' => $advertisement])
            ->set('title', '')
            ->call('save')
            ->assertHasErrors(['title' => 'required']);
    }

    public function test_validation_requires_a_valid_type(): void
    {
        $owner = $this->makeUser();
        $advertisement = Advertisement::factory()->for($owner)->cargo()->published()->create();

        Livewire::actingAs($owner)->test(Edit::class, ['advertisement' => $advertisement])
            ->set('type', 'not_a_real_type')
            ->call('save')
            ->assertHasErrors(['type']);
    }

    // -----------------------------------------------------------------
    // چندکشوری
    // -----------------------------------------------------------------

    public function test_supports_multi_country_edit(): void
    {
        $owner = $this->makeUser();
        $advertisement = Advertisement::factory()->for($owner)->cargo()->published()->create([
            'origin_country' => 'CA', 'origin_city' => 'Vancouver',
            'destination_country' => 'IR', 'destination_city' => 'Tehran',
        ]);

        Livewire::actingAs($owner)->test(Edit::class, ['advertisement' => $advertisement])
            ->set('origin_country', 'AU')
            ->set('origin_city', 'Sydney')
            ->set('destination_country', 'AU')
            ->set('destination_city', 'Melbourne')
            ->call('save');

        $fresh = $advertisement->fresh();
        $this->assertSame('AU', $fresh->origin_country);
        $this->assertSame('Sydney', $fresh->origin_city);
        $this->assertSame('AU', $fresh->destination_country);
        $this->assertSame('Melbourne', $fresh->destination_city);
    }

    // -----------------------------------------------------------------
    // محافظت در برابر دستکاری
    // -----------------------------------------------------------------

    public function test_manipulated_user_id_and_status_properties_have_no_effect_on_the_updated_advertisement(): void
    {
        $owner = $this->makeUser();
        $other = $this->makeUser();
        $advertisement = Advertisement::factory()->for($owner)->traveler()->published()->create();

        $component = Livewire::actingAs($owner)->test(Edit::class, ['advertisement' => $advertisement])
            ->set('title', 'Manipulation attempt');

        // Component ندارد Property عمومی user_id یا status — این تلاش صرفاً
        // یک Property پویا/بی‌اثر می‌سازد که save() هرگز از آن نمی‌خواند
        // (رجوع به docblock Edit).
        try {
            $component->set('user_id', $other->id);
            $component->set('status', Advertisement::STATUS_ARCHIVED);
        } catch (\Throwable) {
            // انتظار می‌رود: Livewire ممکن است این Property های ناموجود را رد کند.
        }

        $component->call('save')->assertRedirect(route('advertisements.mine'));

        $fresh = $advertisement->fresh();
        $this->assertSame($owner->id, $fresh->user_id);
        // ویرایش فیلد عمومی روی آگهی مسافر منتشرشده باید طبق قاعده موجود
        // مدل به pending_review برگردد — نه به مقدار دستکاری‌شده archived.
        $this->assertSame(Advertisement::STATUS_PENDING_REVIEW, $fresh->status);
    }

    // -----------------------------------------------------------------
    // محافظت در برابر ارسال تکراری
    // -----------------------------------------------------------------

    public function test_submit_button_has_duplicate_submission_protection(): void
    {
        $owner = $this->makeUser();
        $advertisement = Advertisement::factory()->for($owner)->cargo()->published()->create();

        $response = $this->actingAs($owner)->get("/advertisements/{$advertisement->id}/edit");

        $response->assertOk();
        $response->assertSee('wire:loading.attr="disabled"', false);
        $response->assertSee('wire:target="save"', false);
    }

    // -----------------------------------------------------------------
    // پیوند ویرایش در «آگهی‌های من»
    // -----------------------------------------------------------------

    public function test_edit_link_appears_on_my_advertisements_page_for_own_advertisement(): void
    {
        $owner = $this->makeUser();
        $advertisement = Advertisement::factory()->for($owner)->cargo()->published()->create();

        $response = $this->actingAs($owner)->get('/my-advertisements');

        $response->assertOk();
        $response->assertSee(route('advertisements.edit', $advertisement), false);
    }

    public function test_my_advertisements_view_gates_the_edit_link_behind_the_update_policy(): void
    {
        $source = file_get_contents(resource_path('views/livewire/advertisements/my-advertisements.blade.php'));

        $this->assertStringContainsString("@can('update', \$advertisement)", $source);
    }

    // -----------------------------------------------------------------
    // معماری — بدون تکرار قانون کسب‌وکار در لایه UI
    // -----------------------------------------------------------------

    public function test_edit_component_does_not_mutate_the_model_directly(): void
    {
        $source = file_get_contents(app_path('Http/Livewire/Advertisements/Edit.php'));

        $this->assertStringNotContainsString('Advertisement::create(', $source);
        $this->assertStringNotContainsString('new Advertisement(', $source);
        $this->assertStringNotContainsString('$advertisement->save(', $source);
        $this->assertStringNotContainsString('$advertisement->update(', $source);
        $this->assertStringNotContainsString('$advertisement->status =', $source);
        $this->assertStringContainsString('$advertisementService->update(', $source);
    }

    public function test_edit_component_has_no_meta_json_property(): void
    {
        $source = file_get_contents(app_path('Http/Livewire/Advertisements/Edit.php'));

        $this->assertStringNotContainsString('$meta_json', $source);
    }
}
