<?php

namespace App\Services;

use App\Models\Advertisement;
use App\Models\TravelerVerification;
use App\Models\TravelerVerificationDocument;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Kolehchi traveler-review — single entry point for the admin
 * document-request workflow layered on top of the existing
 * TravelerVerification domain (see that model's docblock for the new
 * document_status/document_admin_message/document_types_requested/
 * document_reviewed_by/document_reviewed_at columns this Service owns).
 * Follows the exact same architecture as TravelerVerificationService and
 * AdvertisementService: every method takes an explicit $actor, authorizes
 * via Gate::forUser($actor), independently re-checks the actor is active
 * (guardActorIsActive()), and logs every mutation through AuditLogService —
 * never log file content or original filenames, only document_type/
 * mime_type/size_bytes metadata.
 *
 * This Service never calls AdvertisementService::approve() or
 * TravelerVerificationService::approve()/reject() itself — "approve the
 * document review" only means "mark document_status=approved on this
 * TravelerVerification"; the actual advertisement publish/verification
 * decision stays entirely on those two existing Services, exactly as
 * required ("Do NOT bypass AdvertisementService::approve()").
 */
class TravelerVerificationDocumentService
{
    public function __construct(private readonly AuditLogService $auditLog)
    {
    }

    /**
     * Staff-only bootstrap: finds the TravelerVerification already linked
     * to this advertisement, or creates one owned by the advertisement's
     * owner (never the staff actor) if none exists yet. This is the one
     * and only path that ever sets an initial, non-null document_status —
     * see the migration docblock for why that specific moment matters.
     * Gated on the same class-level `viewAnyStatus` ability the
     * TravelerVerificationModeration admin page itself requires (owner/
     * super_admin, or a moderator with the explicit
     * approve-traveler-verifications permission) — deliberately NOT
     * Advertisement's own `approve` ability: every other document-review
     * action in this Service is gated on TravelerVerificationPolicy::
     * manageDocumentReview(), which requires that same permission, so
     * gating this bootstrap step on a *different* (Advertisement-scoped)
     * permission could let someone start a review they are then unable to
     * act on at all.
     */
    public function ensureVerificationForAdvertisement(User $actor, Advertisement $advertisement): TravelerVerification
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('viewAnyStatus', TravelerVerification::class);

        if ($advertisement->type !== Advertisement::TYPE_TRAVELER) {
            throw new RuntimeException('Document review only applies to traveler advertisements.');
        }

        return DB::transaction(function () use ($actor, $advertisement) {
            $existing = TravelerVerification::query()
                ->where('advertisement_id', $advertisement->id)
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return $existing;
            }

            $verification = TravelerVerification::create([
                'user_id' => $advertisement->user_id,
                'advertisement_id' => $advertisement->id,
                'status' => TravelerVerification::STATUS_PENDING,
                'origin_country' => $advertisement->origin_country,
                'origin_city' => $advertisement->origin_city,
                'destination_country' => $advertisement->destination_country,
                'destination_city' => $advertisement->destination_city,
                'flight_date' => $advertisement->travel_date ?? now()->addDays(14)->toDateString(),
                'document_status' => TravelerVerification::DOCUMENT_STATUS_AWAITING_DOCUMENTS,
            ]);

            $this->auditLog->log(
                $actor,
                'traveler_verification.created_for_document_review',
                TravelerVerification::class,
                $verification->id,
                null,
                ['advertisement_id' => $advertisement->id],
            );

            return $verification;
        });
    }

    public function requestDocuments(User $actor, TravelerVerification $verification, string $message): TravelerVerification
    {
        return $this->transitionDocumentReview(
            $actor,
            $verification,
            'traveler_verification.documents_requested',
            [
                'document_status' => TravelerVerification::DOCUMENT_STATUS_AWAITING_DOCUMENTS,
                'document_admin_message' => $message,
                'document_types_requested' => null,
            ],
        );
    }

    /**
     * @param  array<int, string>  $documentTypes  one or more of
     *                                              TravelerVerificationDocument::TYPES — the specific documents the
     *                                              admin wants re-uploaded.
     */
    public function requestResubmission(User $actor, TravelerVerification $verification, string $message, array $documentTypes): TravelerVerification
    {
        $documentTypes = array_values(array_unique($documentTypes));

        if ($documentTypes === [] || array_diff($documentTypes, TravelerVerificationDocument::TYPES) !== []) {
            throw new RuntimeException('At least one valid document type must be selected for resubmission.');
        }

        return $this->transitionDocumentReview(
            $actor,
            $verification,
            'traveler_verification.resubmission_requested',
            [
                'document_status' => TravelerVerification::DOCUMENT_STATUS_RESUBMISSION_REQUESTED,
                'document_admin_message' => $message,
                'document_types_requested' => $documentTypes,
            ],
        );
    }

    /**
     * Marks the document review itself approved — distinct from, and never
     * a substitute for, AdvertisementService::approve()/
     * TravelerVerificationService::approve(). Requires all 4 required
     * documents to already be on file, the same precondition
     * AdvertisementService::approve() independently re-checks for itself.
     */
    public function approveDocumentReview(User $actor, TravelerVerification $verification): TravelerVerification
    {
        if (! $verification->hasAllRequiredDocuments()) {
            throw new RuntimeException('All 4 required documents must be uploaded before the document review can be approved.');
        }

        return $this->transitionDocumentReview(
            $actor,
            $verification,
            'traveler_verification.documents_approved',
            [
                'document_status' => TravelerVerification::DOCUMENT_STATUS_APPROVED,
                'document_types_requested' => null,
            ],
        );
    }

    public function rejectDocumentReview(User $actor, TravelerVerification $verification, string $reason): TravelerVerification
    {
        return $this->transitionDocumentReview(
            $actor,
            $verification,
            'traveler_verification.documents_rejected',
            [
                'document_status' => TravelerVerification::DOCUMENT_STATUS_REJECTED,
                'document_admin_message' => $reason,
            ],
        );
    }

    public function markUnderReview(User $actor, TravelerVerification $verification): TravelerVerification
    {
        return $this->transitionDocumentReview(
            $actor,
            $verification,
            'traveler_verification.documents_under_review',
            [
                'document_status' => TravelerVerification::DOCUMENT_STATUS_UNDER_REVIEW,
            ],
        );
    }

    /**
     * Owner-only upload/replace. Validates document_type against the fixed
     * enum and the file itself (extension + real detected MIME type +
     * size) independently of any caller-side validation (Livewire's own
     * rules are only a fast-feedback UX layer, never trusted alone — same
     * "never trust the caller" convention as every other Service in this
     * app). Storage name is always server-generated
     * (Str::random(40).extension) — the original filename is preserved
     * only as metadata, never used to build a path.
     *
     * Replacing an existing document for the same type updates that same
     * row in place and deletes the old physical file — this table's unique
     * index on (traveler_verification_id, document_type) is what makes
     * "at most one current document per type" true; there is deliberately
     * no separate history of retired rows.
     */
    public function upload(User $actor, TravelerVerification $verification, string $documentType, UploadedFile $file): TravelerVerificationDocument
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('uploadDocument', $verification);

        if (! in_array($documentType, TravelerVerificationDocument::TYPES, true)) {
            throw new RuntimeException('Invalid document type.');
        }

        $this->validateFile($file);

        return DB::transaction(function () use ($actor, $verification, $documentType, $file) {
            $locked = TravelerVerification::query()->whereKey($verification->id)->lockForUpdate()->first();

            if (! $locked) {
                throw new RuntimeException('Traveler verification no longer exists.');
            }

            $extension = strtolower($file->getClientOriginalExtension());
            $storedName = Str::random(40).'.'.$extension;
            $directory = "traveler-documents/{$locked->id}";
            $disk = 'local';

            $path = $file->storeAs($directory, $storedName, $disk);

            if ($path === false) {
                throw new RuntimeException('Unable to store the uploaded document.');
            }

            $existing = TravelerVerificationDocument::query()
                ->where('traveler_verification_id', $locked->id)
                ->where('document_type', $documentType)
                ->first();

            $attributes = [
                'disk' => $disk,
                'storage_path' => $path,
                'original_filename' => $this->sanitizeFilename($file->getClientOriginalName()),
                'mime_type' => $file->getMimeType(),
                'size_bytes' => $file->getSize(),
                'uploaded_by' => $actor->id,
            ];

            if ($existing) {
                $oldDisk = $existing->disk;
                $oldPath = $existing->storage_path;

                $existing->forceFill($attributes)->save();
                $document = $existing;

                if ($oldPath && $oldPath !== $path) {
                    Storage::disk($oldDisk)->delete($oldPath);
                }
            } else {
                $document = TravelerVerificationDocument::create($attributes + [
                    'traveler_verification_id' => $locked->id,
                    'document_type' => $documentType,
                ]);
            }

            $this->auditLog->log(
                $actor,
                'traveler_verification.document_uploaded',
                TravelerVerification::class,
                $locked->id,
                null,
                ['document_type' => $documentType],
            );

            $this->recomputeStatusAfterUpload($locked, $documentType);

            return $document;
        });
    }

    private function transitionDocumentReview(User $actor, TravelerVerification $verification, string $action, array $attributes): TravelerVerification
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('manageDocumentReview', $verification);

        return DB::transaction(function () use ($actor, $verification, $action, $attributes) {
            $locked = TravelerVerification::query()->whereKey($verification->id)->lockForUpdate()->first();

            if (! $locked) {
                throw new RuntimeException('Traveler verification no longer exists.');
            }

            $trackedKeys = array_merge(array_keys($attributes), ['document_reviewed_by', 'document_reviewed_at']);
            $before = $locked->only($trackedKeys);

            $locked->forceFill($attributes + [
                'document_reviewed_by' => $actor->id,
                'document_reviewed_at' => now(),
            ])->save();

            $after = $locked->only($trackedKeys);

            $this->auditLog->log($actor, $action, TravelerVerification::class, $locked->id, $before, $after);

            return $locked;
        });
    }

    /**
     * Only ever moves document_status forward automatically when it was
     * awaiting a submission (awaiting_documents/resubmission_requested) and
     * this upload just completed the full set of 4 — never silently
     * reopens/overwrites an admin's own approved/rejected/under_review
     * decision just because the owner replaced a document afterwards; that
     * always requires a fresh explicit admin action.
     */
    private function recomputeStatusAfterUpload(TravelerVerification $verification, string $uploadedType): void
    {
        $typesRequested = $verification->document_types_requested ?? [];

        if (in_array($uploadedType, $typesRequested, true)) {
            $typesRequested = array_values(array_diff($typesRequested, [$uploadedType]));
        }

        $attributes = ['document_types_requested' => $typesRequested === [] ? null : $typesRequested];

        $advanceableStatuses = [
            TravelerVerification::DOCUMENT_STATUS_AWAITING_DOCUMENTS,
            TravelerVerification::DOCUMENT_STATUS_RESUBMISSION_REQUESTED,
        ];

        if (in_array($verification->document_status, $advanceableStatuses, true) && $verification->hasAllRequiredDocuments()) {
            $attributes['document_status'] = TravelerVerification::DOCUMENT_STATUS_DOCUMENTS_SUBMITTED;
        }

        $verification->forceFill($attributes)->save();
    }

    private function validateFile(UploadedFile $file): void
    {
        $allowedExtensions = config('koolbar.traveler_documents.allowed_extensions', []);
        $allowedMimeTypes = config('koolbar.traveler_documents.allowed_mime_types', []);
        $maxSizeKb = (int) config('koolbar.traveler_documents.max_size_kb', 8192);

        $extension = strtolower((string) $file->getClientOriginalExtension());

        if (! in_array($extension, $allowedExtensions, true)) {
            throw new RuntimeException('This file type is not allowed. Allowed types: PDF, JPG, JPEG, PNG.');
        }

        if (! in_array($file->getMimeType(), $allowedMimeTypes, true)) {
            throw new RuntimeException('This file type is not allowed. Allowed types: PDF, JPG, JPEG, PNG.');
        }

        if ($file->getSize() === false || $file->getSize() > $maxSizeKb * 1024) {
            throw new RuntimeException("The file is too large. Maximum size is {$maxSizeKb} KB.");
        }
    }

    /**
     * Metadata-only — never used to build a filesystem path (the real
     * storage name is always Str::random(40).extension). Strips path
     * separators/control characters defensively so this value is always
     * safe to later render as plain text (e.g. in a Content-Disposition
     * header or the admin UI) even though it is never trusted for
     * anything structural.
     */
    private function sanitizeFilename(?string $filename): ?string
    {
        if ($filename === null || $filename === '') {
            return null;
        }

        $filename = basename($filename);
        $filename = preg_replace('/[\x00-\x1F\x7F]/', '', $filename) ?? $filename;

        return mb_substr($filename, 0, 255);
    }

    private function guardActorIsActive(User $actor): void
    {
        if (! $actor->isActive()) {
            throw new AuthorizationException('Suspended or banned users cannot manage traveler document review.');
        }
    }
}
