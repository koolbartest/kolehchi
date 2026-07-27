<?php

namespace App\Enums;

/**
 * Phase 14A — backed enum for Interaction status, matching
 * ContactRequestStatus's precedent (owner decision) rather than the
 * plain-constant convention used by Advertisement/TravelerVerification.
 * Backed by `string` so it casts transparently to/from the plain `status`
 * string column on `interactions` (see that migration's docblock for why
 * the column itself is a string, not a DB enum) via Eloquent's native enum
 * casting — App\Models\Interaction::casts() declares
 * 'status' => self::class.
 */
enum InteractionStatus: string
{
    case Active = 'active';
    case Completed = 'completed';
    case Disputed = 'disputed';
    case Cancelled = 'cancelled';
}
