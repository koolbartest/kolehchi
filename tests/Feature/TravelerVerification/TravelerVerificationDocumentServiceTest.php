<?php

namespace Tests\Feature\TravelerVerification;

use App\Models\AdminAuditLog;
use App\Models\TravelerVerification;
use App\Models\TravelerVerificationDocument;
use App\Models\User;
use App\Services\TravelerVerificationDocumentService;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/**
 * Kolehchi traveler-review — coverage for TravelerVerificationDocumentService:
 * admin document-request messaging, resubmission requests for specific
 * document types, upload/replace semantics, IDOR protection on upload, and
 * file-validation (type/size).
 */
class TravelerVerificationDocumentServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('local');
    }

    private function service(): TravelerVerificationDocumentService
    {
        return app(TravelerVerificationDocumentService::class);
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

    private function makeVerification(User $owner): TravelerVerification
    {
        return TravelerVerification::factory()->for($owner)->create([
            'document_status' => TravelerVerification::DOCUMENT_STATUS_AWAITING_DOCUMENTS,
        ]);
    }

    // -----------------------------------------------------------------
    // Admin messaging / resubmission requests
    // -----------------------------------------------------------------

    public function test_admin_can_send_a_document_request_message(): void
    {
        $owner = $this->makeUser();
        $moderator = $this->makeModerator();
        $verification = $this->makeVerification($owner);

        $updated = $this->service()->requestDocuments($moderator, $verification, 'Please upload your travel documents.');

        $this->assertSame('Please upload your travel documents.', $updated->document_admin_message);
        $this->assertSame(TravelerVerification::DOCUMENT_STATUS_AWAITING_DOCUMENTS, $updated->document_status);
        $this->assertSame($moderator->id, $updated->document_reviewed_by);
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'traveler_verification.documents_requested',
            'subject_id' => $verification->id,
        ]);
    }

    public function test_admin_can_request_resubmission_of_specific_documents(): void
    {
        $owner = $this->makeUser();
        $moderator = $this->makeModerator();
        $verification = $this->makeVerification($owner);

        $updated = $this->service()->requestResubmission(
            $moderator,
            $verification,
            'The identity card photo is blurry.',
            [TravelerVerificationDocument::TYPE_IDENTITY_CARD_1],
        );

        $this->assertSame(TravelerVerification::DOCUMENT_STATUS_RESUBMISSION_REQUESTED, $updated->document_status);
        $this->assertSame([TravelerVerificationDocument::TYPE_IDENTITY_CARD_1], $updated->document_types_requested);
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'traveler_verification.resubmission_requested',
            'subject_id' => $verification->id,
        ]);
    }

    public function test_request_resubmission_rejects_an_invalid_document_type(): void
    {
        $owner = $this->makeUser();
        $moderator = $this->makeModerator();
        $verification = $this->makeVerification($owner);

        $this->expectException(RuntimeException::class);

        $this->service()->requestResubmission($moderator, $verification, 'x', ['not-a-real-type']);
    }

    public function test_non_moderator_cannot_send_a_document_request(): void
    {
        $owner = $this->makeUser();
        $otherUser = $this->makeUser();
        $verification = $this->makeVerification($owner);

        $this->expectException(AuthorizationException::class);

        $this->service()->requestDocuments($otherUser, $verification, 'hello');
    }

    // -----------------------------------------------------------------
    // Upload / replace / IDOR
    // -----------------------------------------------------------------

    public function test_owner_can_upload_a_document(): void
    {
        $owner = $this->makeUser();
        $verification = $this->makeVerification($owner);

        $document = $this->service()->upload(
            $owner,
            $verification,
            TravelerVerificationDocument::TYPE_IDENTITY_CARD_1,
            UploadedFile::fake()->image('id1.jpg'),
        );

        $this->assertDatabaseHas('traveler_verification_documents', [
            'id' => $document->id,
            'traveler_verification_id' => $verification->id,
            'document_type' => TravelerVerificationDocument::TYPE_IDENTITY_CARD_1,
        ]);
        Storage::disk('local')->assertExists($document->storage_path);
    }

    public function test_non_owner_cannot_upload_to_another_users_verification(): void
    {
        $owner = $this->makeUser();
        $stranger = $this->makeUser();
        $verification = $this->makeVerification($owner);

        $this->expectException(AuthorizationException::class);

        $this->service()->upload(
            $stranger,
            $verification,
            TravelerVerificationDocument::TYPE_IDENTITY_CARD_1,
            UploadedFile::fake()->image('id1.jpg'),
        );
    }

    public function test_uploading_the_same_document_type_twice_replaces_the_previous_file(): void
    {
        $owner = $this->makeUser();
        $verification = $this->makeVerification($owner);

        $first = $this->service()->upload(
            $owner,
            $verification,
            TravelerVerificationDocument::TYPE_IDENTITY_CARD_1,
            UploadedFile::fake()->image('id1-first.jpg'),
        );
        $firstPath = $first->storage_path;

        $second = $this->service()->upload(
            $owner,
            $verification,
            TravelerVerificationDocument::TYPE_IDENTITY_CARD_1,
            UploadedFile::fake()->image('id1-second.jpg'),
        );

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, TravelerVerificationDocument::where('traveler_verification_id', $verification->id)->count());
        Storage::disk('local')->assertMissing($firstPath);
        Storage::disk('local')->assertExists($second->storage_path);
    }

    public function test_uploading_all_four_documents_advances_status_to_documents_submitted(): void
    {
        $owner = $this->makeUser();
        $verification = $this->makeVerification($owner);

        foreach (TravelerVerificationDocument::TYPES as $type) {
            $this->service()->upload($owner, $verification, $type, UploadedFile::fake()->image("{$type}.jpg"));
        }

        $this->assertSame(TravelerVerification::DOCUMENT_STATUS_DOCUMENTS_SUBMITTED, $verification->fresh()->document_status);
    }

    public function test_invalid_file_type_is_rejected(): void
    {
        $owner = $this->makeUser();
        $verification = $this->makeVerification($owner);

        $this->expectException(RuntimeException::class);

        $this->service()->upload(
            $owner,
            $verification,
            TravelerVerificationDocument::TYPE_IDENTITY_CARD_1,
            UploadedFile::fake()->create('malware.exe', 10, 'application/x-msdownload'),
        );
    }

    public function test_oversized_file_is_rejected(): void
    {
        $owner = $this->makeUser();
        $verification = $this->makeVerification($owner);
        $maxSizeKb = (int) config('koolbar.traveler_documents.max_size_kb', 8192);

        $this->expectException(RuntimeException::class);

        $this->service()->upload(
            $owner,
            $verification,
            TravelerVerificationDocument::TYPE_IDENTITY_CARD_1,
            UploadedFile::fake()->create('big.pdf', $maxSizeKb + 1024, 'application/pdf'),
        );
    }

    // -----------------------------------------------------------------
    // Approve / reject document review
    // -----------------------------------------------------------------

    public function test_approve_document_review_requires_all_four_documents(): void
    {
        $owner = $this->makeUser();
        $moderator = $this->makeModerator();
        $verification = $this->makeVerification($owner);

        $this->expectException(RuntimeException::class);

        $this->service()->approveDocumentReview($moderator, $verification);
    }

    public function test_reject_document_review_stores_the_reason(): void
    {
        $owner = $this->makeUser();
        $moderator = $this->makeModerator();
        $verification = $this->makeVerification($owner);

        $updated = $this->service()->rejectDocumentReview($moderator, $verification, 'The passport photo is not legible.');

        $this->assertSame(TravelerVerification::DOCUMENT_STATUS_REJECTED, $updated->document_status);
        $this->assertSame('The passport photo is not legible.', $updated->document_admin_message);
    }
}
