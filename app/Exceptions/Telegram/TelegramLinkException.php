<?php

namespace App\Exceptions\Telegram;

use RuntimeException;

/**
 * Thrown by App\Services\Telegram\TelegramLinkService::consumeLinkToken().
 * $reason is a stable string used directly as a `telegram.*` translation
 * key by the catching Command handler — never rendered to the user as-is.
 * Only two reasons exist on purpose (see the service docblock for why they
 * are safe to distinguish, unlike the token value itself which must never
 * leak information about its validity beyond "invalid or expired"):
 * - 'invalid_or_expired': unknown/expired/already-consumed token, or the
 *   linking user no longer exists.
 * - 'already_linked': the token is valid, but the Telegram account trying
 *   to redeem it is already linked to a different platform user.
 */
class TelegramLinkException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
