<?php

namespace App\Enums;

/**
 * Phase 15B-A — backed enum for UserBlock status. Backed by `string` so it
 * casts transparently to/from the plain `status` string column on
 * `user_blocks` via Eloquent's native enum casting —
 * App\Models\UserBlock::casts() declares 'status' => self::class.
 *
 * Only two values exist because a UserBlock row is a single toggling
 * relationship record (see that migration's docblock), not a
 * multi-stage workflow: `Active` (currently blocking) and `Lifted`
 * (previously blocked, since unblocked). App\Services\UserBlockService::
 * block()/unblock() are the only two places either value is ever written.
 */
enum UserBlockStatus: string
{
    case Active = 'active';
    case Lifted = 'lifted';
}
