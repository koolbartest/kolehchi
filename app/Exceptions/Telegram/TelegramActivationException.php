<?php

namespace App\Exceptions\Telegram;

use RuntimeException;

/**
 * Thrown by App\Services\Telegram\TelegramActivationService. $reason is a
 * stable string used directly as a `telegram.activation_*` translation key
 * by the catching Livewire component — never rendered to the user as-is.
 *
 * - 'already_activated': the account is already Telegram-activated.
 * - 'not_eligible': email not verified or profile not complete yet.
 * - 'not_linked': no Telegram account linked yet.
 * - 'cooldown_active': a code was sent too recently to send another.
 * - 'invalid_or_expired': no matching unconsumed/unexpired code exists, or
 *   the linked Telegram identity changed since the code was issued.
 * - 'invalid_code': a pending code exists but the value entered is wrong.
 * - 'max_attempts_exceeded': the pending code's wrong-attempt cap was hit
 *   (either by this attempt or a previous one).
 */
class TelegramActivationException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
