<?php

namespace Tests\Feature\TravelerVerification;

use App\Http\Livewire\TravelerVerifications\Show;
use App\Models\TravelerVerification;
use App\Models\TravelerVerificationDocument;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Kolehchi traveler-review — owner-facing "مدارک سفر" section on
 * TravelerVerifications\Show: the admin's latest message must be visible
 * to the owner, the four upload cards must work end-to-end through
 * TravelerVerificationDocumentService, and a document-review message
 * belonging to a different user's verification must never leak.
 */
class TravelerVerificationDocumentUploadUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('local');
    }

    private function makeUser(): User
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
    }

    public function test_owner_sees_the_latest_admin_message(): void
    {
        $user = $this->makeUser();
        $verification = TravelerVerification::factory()->for($user)->create([
            'document_status' => TravelerVerification::DOCUMENT_STATUS_AWAITING_DOCUMENTS,
            'document_admin_message' => 'Please upload your travel documents.',
        ]);

        Livewire::actingAs($user)->test(Show::class, ['travelerVerification' => $verification])
            ->assertSee('Please upload your travel documents.');
    }

    public function test_owner_can_upload_a_required_document_through_the_show_page(): void
    {
        $user = $this->makeUser();
        $verification = TravelerVerification::factory()->for($user)->create([
            'document_status' => TravelerVerification::DOCUMENT_STATUS_AWAITING_DOCUMENTS,
        ]);

        Livewire::actingAs($user)->test(Show::class, ['travelerVerification' => $verification])
            ->set('documentUploads.identity_card_1', UploadedFile::fake()->image('id1.jpg'))
            ->call('uploadDocument', TravelerVerificationDocument::TYPE_IDENTITY_CARD_1)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('traveler_verification_documents', [
            'traveler_verification_id' => $verification->id,
            'document_type' => TravelerVerificationDocument::TYPE_IDENTITY_CARD_1,
        ]);
    }

    public function test_a_document_review_message_is_not_shown_for_a_verification_with_no_message(): void
    {
        $user = $this->makeUser();
        $ownVerification = TravelerVerification::factory()->for($user)->create([
            'document_status' => TravelerVerification::DOCUMENT_STATUS_AWAITING_DOCUMENTS,
            'document_admin_message' => null,
        ]);

        $someoneElsesSecretMessage = 'Confidential note about a different traveler.';
        TravelerVerification::factory()->create([
            'document_status' => TravelerVerification::DOCUMENT_STATUS_REJECTED,
            'document_admin_message' => $someoneElsesSecretMessage,
        ]);

        Livewire::actingAs($user)->test(Show::class, ['travelerVerification' => $ownVerification])
            ->assertDontSee($someoneElsesSecretMessage);
    }

    public function test_resubmission_requested_document_is_flagged_on_the_owner_page(): void
    {
        $user = $this->makeUser();
        $verification = TravelerVerification::factory()->for($user)->create([
            'document_status' => TravelerVerification::DOCUMENT_STATUS_RESUBMISSION_REQUESTED,
            'document_types_requested' => [TravelerVerificationDocument::TYPE_PASSPORT_BIO_PAGE],
        ]);

        Livewire::actingAs($user)->test(Show::class, ['travelerVerification' => $verification])
            ->assertSeeText(__('traveler_verifications.document_needs_resubmission'));
    }
}
