<?php

namespace App\Http\Controllers;

use App\Models\TravelerVerification;
use App\Models\TravelerVerificationDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Kolehchi traveler-review — the ONLY read path for a traveler document's
 * actual bytes. Deliberately a single route reachable by both the
 * document's owner and staff (never a separate /admin/... duplicate): both
 * branches are already covered by TravelerVerificationPolicy::
 * viewDocument() (owner OR canModerate()), so one Gate check here is the
 * complete authorization boundary — this is what prevents IDOR (user A
 * requesting user B's document): the check is against the
 * TravelerVerification the document belongs to, not merely "is this user
 * logged in".
 *
 * There is no public URL for any document — the `local` filesystem disk's
 * root (storage/app/private, see config/filesystems.php) is never
 * symlinked or served directly; the only way to read a document's bytes is
 * through this authenticated, authorized controller action, which streams
 * the file straight from the private disk.
 *
 * $documentType is validated against the fixed enum before any query is
 * built — an invalid value is a plain 404, never a 500 or a Database error
 * that could hint at internal structure.
 */
class TravelerVerificationDocumentController extends Controller
{
    public function show(Request $request, TravelerVerification $travelerVerification, string $documentType): StreamedResponse
    {
        Gate::forUser($request->user())->authorize('viewDocument', $travelerVerification);

        abort_unless(in_array($documentType, TravelerVerificationDocument::TYPES, true), 404);

        $document = TravelerVerificationDocument::query()
            ->where('traveler_verification_id', $travelerVerification->id)
            ->where('document_type', $documentType)
            ->firstOrFail();

        $disk = Storage::disk($document->disk);

        abort_unless($disk->exists($document->storage_path), 404);

        return $disk->response(
            $document->storage_path,
            $document->original_filename ?: "{$documentType}.".pathinfo($document->storage_path, PATHINFO_EXTENSION),
            ['Content-Type' => $document->mime_type],
            'inline',
        );
    }
}
