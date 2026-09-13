<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolehchi traveler-review — admin document-request workflow.
 *
 * `document_status` is deliberately nullable with NO default. It stays
 * NULL for every TravelerVerification row that predates this feature (and
 * for any created by the ordinary owner self-registration path, which
 * never touches it) — App\Services\AdvertisementService::approve()'s new
 * document-completeness gate only activates when this column is non-null,
 * i.e. only once an admin has actually started this workflow for that
 * specific advertisement via TravelerVerificationDocumentService::
 * requestDocuments(). This is what keeps every pre-existing test (which
 * never sets this column) passing unmodified, mirroring the exact
 * Setting-gated rollout idiom AdvertisementEligibilityService already
 * established for a different rule.
 *
 * `document_types_requested` stores a JSON array of the specific document
 * type slugs an admin asked to be resubmitted (App\Models\
 * TravelerVerificationDocument::TYPES) — display-only, consumed by the
 * owner-facing checklist to highlight exactly which card needs replacing.
 *
 * `document_reviewed_by`/`document_reviewed_at` are intentionally separate
 * from the existing `reviewed_by`/`reviewed_at` columns: those already mean
 * "last verification-level approve/reject/expire decision" (see
 * TravelerVerificationService::transitionAsStaff()) and must never be
 * touched by a document-review action, or existing tests asserting on them
 * would silently start observing document-review activity instead.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('traveler_verifications', function (Blueprint $table) {
            $table->string('document_status', 30)->nullable()->after('rejection_reason');
            $table->text('document_admin_message')->nullable()->after('document_status');
            $table->text('document_types_requested')->nullable()->after('document_admin_message');
            $table->foreignId('document_reviewed_by')->nullable()->after('document_types_requested')->constrained('users')->nullOnDelete();
            $table->timestamp('document_reviewed_at')->nullable()->after('document_reviewed_by');
        });
    }

    public function down(): void
    {
        Schema::table('traveler_verifications', function (Blueprint $table) {
            $table->dropConstrainedForeignId('document_reviewed_by');
            $table->dropColumn(['document_status', 'document_admin_message', 'document_types_requested', 'document_reviewed_at']);
        });
    }
};
