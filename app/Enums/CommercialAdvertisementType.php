<?php

namespace App\Enums;

/**
 * Phase 18A — backed enum for the content type of a Commercial Advertisement
 * (sponsor placement). Backed by `string` so it casts transparently to/from
 * the plain `type` string column on `commercial_advertisements` (see that
 * migration's docblock for why the column itself is a string, not a DB
 * enum) via Eloquent's native enum casting —
 * App\Models\CommercialAdvertisement::casts() declares 'type' => self::class.
 *
 * Deliberately unrelated to App\Models\Advertisement's own TYPE_* constants
 * (cargo/traveler/companion) — those describe a listing category, this
 * describes the rendering shape of a sponsor placement (free text vs. an
 * uploaded image). See App\Enums\CommercialAdvertisementPlacement for the
 * separate concept of *where* a placement of either type may appear.
 */
enum CommercialAdvertisementType: string
{
    case Text = 'text';
    case Banner = 'banner';
}
