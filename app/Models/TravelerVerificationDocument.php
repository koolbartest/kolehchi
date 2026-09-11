<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kolehchi traveler-review — one row per required document per
 * TravelerVerification (see the migration docblock for why there is no
 * `is_current` flag: this table's unique index on
 * (traveler_verification_id, document_type) makes "at most one current
 * document per type" true by construction).
 *
 * `storage_path` is deliberately kept out of $hidden's usual purpose here
 * — it is never serialized at all in practice because no Controller/
 * Resource in this app ever calls ->toArray()/->toJson() on this model;
 * the only read path (TravelerVerificationDocumentController) reads the
 * column directly from the model instance, never through serialization.
 * It is still added to $hidden as defense in depth, in case a future
 * caller serializes this model without realizing the implication.
 */
class TravelerVerificationDocument extends Model
{
    /** @use HasFactory<\Database\Factories\TravelerVerificationDocumentFactory> */
    use HasFactory;

    public const TYPE_IDENTITY_CARD_1 = 'identity_card_1';

    public const TYPE_IDENTITY_CARD_2 = 'identity_card_2';

    public const TYPE_PASSPORT_BIO_PAGE = 'passport_bio_page';

    public const TYPE_CONFIRMED_TICKET = 'confirmed_ticket';

    public const TYPES = [
        self::TYPE_IDENTITY_CARD_1,
        self::TYPE_IDENTITY_CARD_2,
        self::TYPE_PASSPORT_BIO_PAGE,
        self::TYPE_CONFIRMED_TICKET,
    ];

    protected $fillable = [
        'traveler_verification_id',
        'document_type',
        'disk',
        'storage_path',
        'original_filename',
        'mime_type',
        'size_bytes',
        'uploaded_by',
    ];

    protected $hidden = [
        'storage_path',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
        ];
    }

    public function travelerVerification(): BelongsTo
    {
        return $this->belongsTo(TravelerVerification::class);
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
