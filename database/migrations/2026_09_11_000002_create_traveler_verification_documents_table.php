<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolehchi traveler-review — dedicated document table (per the task's own
 * stated preference over four nullable file-path columns on
 * traveler_verifications). One row per (traveler_verification_id,
 * document_type) — the unique index below is exactly what makes "at most
 * one CURRENT document of each required type" true by construction: there
 * is no separate `is_current` flag and no history of retired rows, because
 * App\Services\TravelerVerificationDocumentService::upload() always
 * replaces (deletes the old physical file, updates this same row) instead
 * of inserting a second row for the same type.
 *
 * `storage_path` is a server-generated name under the private `local`
 * disk (storage/app/private — never the public disk, never
 * symlinked/served directly). `original_filename` is metadata only, never
 * used to build a filesystem path. No column here is ever exposed through
 * TravelerVerificationResource or any other public API resource — the only
 * read path is App\Http\Controllers\TravelerVerificationDocumentController,
 * which is Gate-authorized per request (owner or moderator only).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('traveler_verification_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('traveler_verification_id')->constrained()->cascadeOnDelete();
            $table->string('document_type', 30);

            $table->string('disk', 20)->default('local');
            $table->string('storage_path');
            $table->string('original_filename')->nullable();
            $table->string('mime_type', 100);
            $table->unsignedInteger('size_bytes');

            $table->foreignId('uploaded_by')->constrained('users')->cascadeOnDelete();

            $table->timestamps();

            $table->unique(['traveler_verification_id', 'document_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('traveler_verification_documents');
    }
};
