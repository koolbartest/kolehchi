<?php

namespace App\Exceptions\UserBlock;

use RuntimeException;

/**
 * Thrown by App\Services\UserBlockService's block()/unblock() for every
 * business-rule (not authorization) rejection. Mirrors
 * App\Exceptions\ContactRequest\ContactRequestException's exact pattern:
 * $reason is a stable string, intended to be used as a translation key by
 * whichever future caller catches this — never rendered to the user as-is.
 *
 * Reasons:
 *  - 'target_not_found': the target user row no longer exists by the time
 *    the lock was acquired — a genuine check-then-act race.
 *  - 'not_blocked': unblock() attempted for a pair with no UserBlock row at
 *    all — distinct from an already-`lifted` row, which is instead a safe,
 *    idempotent no-op (see UserBlockService::unblock()'s docblock).
 *
 * Self-block rejection is deliberately NOT one of these reasons — that is
 * an authorization decision (UserBlockPolicy), not a business-rule state
 * check, and throws Illuminate\Auth\Access\AuthorizationException instead,
 * consistent with how every other Policy in this project already draws
 * this same line.
 */
class UserBlockException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
