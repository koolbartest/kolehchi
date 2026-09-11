<?php

namespace Tests\Feature\TravelerVerification;

use App\Models\TravelerVerification;
use App\Models\TravelerVerificationDocument;
use App\Models\User;
use App\Services\TravelerVerificationDocumentService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Kolehchi traveler-review — App\Http\Controllers\
 * TravelerVerificationDocumentController is the ONLY read path for a
 * traveler document's bytes. This covers the full authorization matrix:
 * owner, authorized moderator, a completely unrelated user (IDOR), and an
 * unauthenticated guest.
 */
class TravelerVerificationDocumentControllerTest extends TestCase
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

    private function makeModerator(): User
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('approve-traveler-verifications');

        return $moderator;
    }

    private function verificationWithDocument(User $owner): array
    {
        $verification = TravelerVerification::factory()->for($owner)->create([
            'document_status' => TravelerVerification::DOCUMENT_STATUS_AWAITING_DOCUMENTS,
        ]);

        $document = app(TravelerVerificationDocumentService::class)->upload(
            $owner,
            $verification,
            TravelerVerificationDocument::TYPE_IDENTITY_CARD_1,
            UploadedFile::fake()->image('id1.jpg'),
        );

        return [$verification, $document];
    }

    private function documentUrl(TravelerVerification $verification): string
    {
        return route('traveler-verifications.documents.show', [$verification, TravelerVerificationDocument::TYPE_IDENTITY_CARD_1]);
    }

    public function test_owner_can_view_their_own_document(): void
    {
        $owner = $this->makeUser();
        [$verification] = $this->verificationWithDocument($owner);

        $response = $this->actingAs($owner)->get($this->documentUrl($verification));

        $response->assertOk();
        $this->assertSame('image/jpeg', $response->headers->get('Content-Type'));
    }

    public function test_authorized_moderator_can_view_a_document(): void
    {
        $owner = $this->makeUser();
        $moderator = $this->makeModerator();
        [$verification] = $this->verificationWithDocument($owner);

        $response = $this->actingAs($moderator)->get($this->documentUrl($verification));

        $response->assertOk();
    }

    public function test_non_owner_non_staff_user_cannot_view_another_users_document(): void
    {
        $owner = $this->makeUser();
        $stranger = $this->makeUser();
        [$verification] = $this->verificationWithDocument($owner);

        $response = $this->actingAs($stranger)->get($this->documentUrl($verification));

        $response->assertForbidden();
    }

    public function test_unauthenticated_guest_cannot_access_a_document(): void
    {
        $owner = $this->makeUser();
        [$verification] = $this->verificationWithDocument($owner);

        $response = $this->get($this->documentUrl($verification));

        $response->assertRedirect(route('login'));
    }

    public function test_admin_without_the_traveler_verification_permission_cannot_view_a_document(): void
    {
        $owner = $this->makeUser();
        $plainAdmin = User::factory()->create();
        $plainAdmin->assignRole('admin');
        [$verification] = $this->verificationWithDocument($owner);

        $response = $this->actingAs($plainAdmin)->get($this->documentUrl($verification));

        $response->assertForbidden();
    }

    public function test_missing_document_type_returns_not_found(): void
    {
        $owner = $this->makeUser();
        $verification = TravelerVerification::factory()->for($owner)->create([
            'document_status' => TravelerVerification::DOCUMENT_STATUS_AWAITING_DOCUMENTS,
        ]);

        $url = route('traveler-verifications.documents.show', [$verification, TravelerVerificationDocument::TYPE_CONFIRMED_TICKET]);

        $response = $this->actingAs($owner)->get($url);

        $response->assertNotFound();
    }
}
