<?php

namespace App\Enums;

/**
 * Phase 15C-A — backed enum for Review moderation visibility. Backed by
 * `string` so it casts transparently to/from the plain `status` string
 * column on `reviews` (see that migration's docblock for why the column
 * itself is a string, not a DB enum) via Eloquent's native enum casting —
 * App\Models\Review::casts() declares 'status' => self::class.
 *
 * Deliberately not modeled after App\Enums\ReportStatus's four-value
 * lifecycle (open/under_review/resolved/dismissed) — a Review has no
 * multi-step staff workflow of its own, only a binary moderation
 * visibility toggle (approved requirement: "soft moderation visibility,
 * not permanent deletion"). `Hidden` is never a terminal state — staff can
 * restore a hidden Review back to `Visible` at any time (Phase 15C-C,
 * ReviewService::restore(), not built yet).
 */
enum ReviewStatus: string
{
    case Visible = 'visible';
    case Hidden = 'hidden';
}
