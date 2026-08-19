<?php

namespace Tests\Feature\Profile;

use App\Http\Livewire\Profile\CompleteProfile;
use App\Models\Profile;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Nnjeim\World\Models\City as WorldCity;
use Nnjeim\World\Models\Country as WorldCountry;
use Tests\TestCase;

/**
 * Kolehchi registration redesign Slice 3 — post-verification profile
 * completion (phone + country required; name/city/address optional).
 *
 * World fixture mirrors Tests\Feature\Advertisement\AdvertisementCreateUiTest
 * exactly (same minimal-country/city dataset, same reason: RefreshDatabase
 * only runs migrations, never the real ~150k-row World seeder).
 */
class CompleteProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seedWorldFixtureData();
    }

    private function seedWorldFixtureData(): void
    {
        $canada = WorldCountry::create([
            'iso2' => 'CA',
            'name' => 'Canada',
            'status' => 1,
            'phone_code' => '1',
            'iso3' => 'CAN',
            'region' => 'Americas',
            'subregion' => 'Northern America',
        ]);

        $iran = WorldCountry::create([
            'iso2' => 'IR',
            'name' => 'Iran',
            'status' => 1,
            'phone_code' => '98',
            'iso3' => 'IRN',
            'region' => 'Asia',
            'subregion' => 'Southern Asia',
        ]);

        WorldCity::create([
            'country_id' => $canada->id,
            'state_id' => 0,
            'name' => 'Vancouver',
            'country_code' => 'CA',
        ]);

        WorldCity::create([
            'country_id' => $iran->id,
            'state_id' => 0,
            'name' => 'Tehran',
            'country_code' => 'IR',
        ]);
    }

    private function makeVerifiedUser(array $overrides = []): User
    {
        $user = User::factory()->create($overrides);
        $user->assignRole('user');

        return $user;
    }

    // -----------------------------------------------------------------
    // Access control.
    // -----------------------------------------------------------------

    public function test_verified_user_can_access_profile_completion(): void
    {
        $user = $this->makeVerifiedUser();

        $this->actingAs($user)->get(route('profile.complete'))->assertOk();
    }

    public function test_unverified_user_is_blocked_from_profile_completion(): void
    {
        $user = User::factory()->unverified()->create();
        $user->assignRole('user');

        $this->actingAs($user)
            ->get(route('profile.complete'))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_already_complete_user_is_redirected_away_from_profile_complete(): void
    {
        $user = $this->makeVerifiedUser(['phone' => '+16045550100']);
        Profile::factory()->create(['user_id' => $user->id, 'country_code' => 'CA']);

        Livewire::actingAs($user)
            ->test(CompleteProfile::class)
            ->assertRedirect(route('dashboard'));
    }

    /**
     * Direct unit coverage of User::hasCompletedProfile() itself, separate
     * from the redirect-behaviour test above.
     */
    public function test_existing_user_with_phone_and_country_is_recognized_as_complete(): void
    {
        $user = $this->makeVerifiedUser(['phone' => '+16045550100']);
        Profile::factory()->create(['user_id' => $user->id, 'country_code' => 'CA']);

        $this->assertTrue($user->fresh()->hasCompletedProfile());
    }

    public function test_user_without_phone_or_country_is_not_recognized_as_complete(): void
    {
        $user = $this->makeVerifiedUser();

        $this->assertFalse($user->hasCompletedProfile());
    }

    // -----------------------------------------------------------------
    // Required vs. optional fields.
    // -----------------------------------------------------------------

    public function test_phone_is_required(): void
    {
        $user = $this->makeVerifiedUser();

        Livewire::actingAs($user)
            ->test(CompleteProfile::class)
            ->set('phone', '')
            ->set('country_code', 'CA')
            ->call('save')
            ->assertHasErrors(['phone' => 'required']);
    }

    public function test_country_is_required(): void
    {
        $user = $this->makeVerifiedUser();

        Livewire::actingAs($user)
            ->test(CompleteProfile::class)
            ->set('phone', '+16045550100')
            ->set('country_code', '')
            ->call('save')
            ->assertHasErrors(['country_code' => 'required']);
    }

    public function test_name_is_optional(): void
    {
        $user = $this->makeVerifiedUser(['name' => null]);

        Livewire::actingAs($user)
            ->test(CompleteProfile::class)
            ->set('phone', '+16045550100')
            ->set('country_code', 'CA')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNull($user->fresh()->name);
    }

    public function test_city_is_optional(): void
    {
        $user = $this->makeVerifiedUser();

        Livewire::actingAs($user)
            ->test(CompleteProfile::class)
            ->set('phone', '+16045550100')
            ->set('country_code', 'CA')
            ->set('city', '')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('profiles', ['user_id' => $user->id, 'city' => null]);
    }

    public function test_address_is_optional(): void
    {
        $user = $this->makeVerifiedUser();

        Livewire::actingAs($user)
            ->test(CompleteProfile::class)
            ->set('phone', '+16045550100')
            ->set('country_code', 'CA')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('profiles', ['user_id' => $user->id, 'address' => null]);
    }

    // -----------------------------------------------------------------
    // Country/city validation + normalization.
    // -----------------------------------------------------------------

    public function test_forged_country_code_is_rejected(): void
    {
        $user = $this->makeVerifiedUser();

        Livewire::actingAs($user)
            ->test(CompleteProfile::class)
            ->set('phone', '+16045550100')
            ->set('country_code', 'ZZ')
            ->call('save')
            ->assertHasErrors(['country_code']);
    }

    public function test_city_belonging_to_a_different_country_is_rejected(): void
    {
        $user = $this->makeVerifiedUser();

        Livewire::actingAs($user)
            ->test(CompleteProfile::class)
            ->set('phone', '+16045550100')
            ->set('country_code', 'CA')
            ->set('city', 'Tehran')
            ->call('save')
            ->assertHasErrors(['city']);
    }

    public function test_empty_city_is_accepted(): void
    {
        $user = $this->makeVerifiedUser();

        Livewire::actingAs($user)
            ->test(CompleteProfile::class)
            ->set('phone', '+16045550100')
            ->set('country_code', 'CA')
            ->set('city', '')
            ->call('save')
            ->assertHasNoErrors();
    }

    /**
     * World's countries.iso2/cities.country_code are always stored
     * uppercase with no case-insensitive collation on this connection —
     * lowercase or untrimmed input must still resolve correctly rather
     * than silently failing validation.
     */
    public function test_lowercase_and_untrimmed_country_code_is_normalized_before_validation(): void
    {
        $user = $this->makeVerifiedUser();

        Livewire::actingAs($user)
            ->test(CompleteProfile::class)
            ->set('phone', '+16045550100')
            ->set('country_code', ' ca ')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('profiles', ['user_id' => $user->id, 'country_code' => 'CA']);
    }

    public function test_untrimmed_city_is_normalized_before_validation(): void
    {
        $user = $this->makeVerifiedUser();

        Livewire::actingAs($user)
            ->test(CompleteProfile::class)
            ->set('phone', '+16045550100')
            ->set('country_code', 'CA')
            ->set('city', '  Vancouver  ')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('profiles', ['user_id' => $user->id, 'city' => 'Vancouver']);
    }

    // -----------------------------------------------------------------
    // Phone normalization + duplicate rejection (restores Slice 1's
    // skipped duplicate-phone coverage, now in the correct context: phone
    // is written at profile-completion time, not at registration).
    // -----------------------------------------------------------------

    public function test_phone_is_normalized_to_canonical_e164_format(): void
    {
        $user = $this->makeVerifiedUser();

        Livewire::actingAs($user)
            ->test(CompleteProfile::class)
            ->set('phone', '+1 (604) 555-0199')
            ->set('country_code', 'CA')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('+16045550199', $user->fresh()->phone);
    }

    public function test_duplicate_phone_is_rejected_at_profile_completion(): void
    {
        $existing = $this->makeVerifiedUser(['phone' => '+16045550188']);
        $newUser = $this->makeVerifiedUser();

        Livewire::actingAs($newUser)
            ->test(CompleteProfile::class)
            // Same real number as $existing, entered with different
            // formatting — must still collide via phone_hash after
            // normalization, not just on a raw-string comparison.
            ->set('phone', '1 (604) 555-0188')
            ->set('country_code', 'CA')
            ->call('save')
            ->assertHasErrors(['phone']);

        $this->assertNull($newUser->fresh()->phone);
    }

    // -----------------------------------------------------------------
    // Write-path safety (Profile row create-vs-update, privacy fields).
    // -----------------------------------------------------------------

    public function test_profile_row_is_created_when_missing(): void
    {
        $user = $this->makeVerifiedUser();
        $this->assertNull($user->profile);

        Livewire::actingAs($user)
            ->test(CompleteProfile::class)
            ->set('phone', '+16045550100')
            ->set('country_code', 'CA')
            ->set('city', 'Vancouver')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('profiles', [
            'user_id' => $user->id,
            'country_code' => 'CA',
            'city' => 'Vancouver',
            'display_name' => $user->username,
        ]);
    }

    public function test_existing_profile_row_is_updated_not_duplicated(): void
    {
        $user = $this->makeVerifiedUser();
        $profile = Profile::factory()->create([
            'user_id' => $user->id,
            'country_code' => null,
            'city' => null,
        ]);

        Livewire::actingAs($user)
            ->test(CompleteProfile::class)
            ->set('phone', '+16045550100')
            ->set('country_code', 'CA')
            ->set('city', 'Vancouver')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(1, Profile::where('user_id', $user->id)->count());
        $this->assertSame($profile->id, $user->fresh()->profile->id);
    }

    /**
     * ProfileService::completeProfile() only writes display_name/
     * country_code/city/address — an existing Profile's contact-privacy
     * columns (show_phone/show_telegram/show_email/contact_preference)
     * must survive untouched (Eloquent's updateOrCreate merges only the
     * given attributes, but this proves it, not just assumes it).
     */
    public function test_existing_profile_privacy_settings_are_not_altered(): void
    {
        $user = $this->makeVerifiedUser();
        Profile::factory()->create([
            'user_id' => $user->id,
            'country_code' => null,
            'show_phone' => true,
            'show_telegram' => false,
            'show_email' => true,
            'contact_preference' => 'phone',
        ]);

        Livewire::actingAs($user)
            ->test(CompleteProfile::class)
            ->set('phone', '+16045550100')
            ->set('country_code', 'CA')
            ->call('save')
            ->assertHasNoErrors();

        $fresh = $user->fresh()->profile;
        $this->assertTrue((bool) $fresh->show_phone);
        $this->assertFalse((bool) $fresh->show_telegram);
        $this->assertTrue((bool) $fresh->show_email);
        $this->assertSame('phone', $fresh->contact_preference);
    }

    public function test_completing_profile_does_not_alter_email(): void
    {
        $user = $this->makeVerifiedUser(['email' => 'unchanged@gmail.com']);

        Livewire::actingAs($user)
            ->test(CompleteProfile::class)
            ->set('phone', '+16045550100')
            ->set('country_code', 'CA')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('unchanged@gmail.com', $user->fresh()->email);
    }
}
