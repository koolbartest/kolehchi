<?php

namespace App\Enums;

/**
 * Phase 15B-A — backed enum for Report status. Backed by `string` so it
 * casts transparently to/from the plain `status` string column on `reports`
 * via Eloquent's native enum casting — App\Models\Report::casts() declares
 * 'status' => self::class.
 *
 * All four values exist now so the schema/model are ready for the full
 * staff moderation lifecycle, but App\Services\ReportService::submit() —
 * the only write path this Phase builds — ever writes only `Open`.
 * `UnderReview`/`Resolved`/`Dismissed` have no transition method anywhere
 * yet; that is explicitly deferred to Phase 15B-C (staff moderation UI).
 */
enum ReportStatus: string
{
    case Open = 'open';
    case UnderReview = 'under_review';
    case Resolved = 'resolved';
    case Dismissed = 'dismissed';
}
