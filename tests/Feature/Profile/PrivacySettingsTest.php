<?php

namespace Tests\Feature\Profile;

use App\Http\Livewire\Profile\EditProfile;
use App\Models\Profile;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * پوشش تنظیمات حریم خصوصی تماس (بخشی از PROF-001، Phase 1).
 * وضعیت اجرا: Not Executed — رجوع به TEST_PLAN.md.
 */
class PrivacySettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_user_can_toggle_contact_visibility(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        Profile::factory()->create(['user_id' => $user->id, 'show_phone' => false, 'show_email' => false]);

        Livewire::actingAs($user)
            ->test(EditProfile::class)
            ->set('display_name', $user->name)
            ->set('show_phone', true)
            ->set('show_email', true)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('profiles', [
            'user_id' => $user->id,
            'show_phone' => true,
            'show_email' => true,
        ]);
    }

    /**
     * قرارداد محصول تازه: show_phone/show_email مستقل از هم عمل می‌کنند —
     * روشن‌کردن یکی نباید دیگری را تحت تأثیر قرار دهد.
     */
    public function test_show_phone_and_show_email_are_independent(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        Profile::factory()->create(['user_id' => $user->id, 'show_phone' => false, 'show_email' => false]);

        Livewire::actingAs($user)
            ->test(EditProfile::class)
            ->set('display_name', $user->name)
            ->set('show_phone', true)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('profiles', [
            'user_id' => $user->id,
            'show_phone' => true,
            'show_email' => false,
        ]);
    }
}
