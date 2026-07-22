<?php

namespace App\Exceptions\Advertisement;

use RuntimeException;

/**
 * Thrown by App\Services\AdvertisementEligibilityService::ensureEligible().
 * $reason is a stable string used directly as an `advertisements.*`
 * translation key by the catching caller (API Controller, Livewire Create
 * component, and the future Telegram command handler in Slice 11C-B) —
 * never rendered to the user as-is. See AdvertisementEligibilityService's
 * docblock for why a typed reason exists instead of a plain boolean
 * (mirrors App\Exceptions\Telegram\TelegramLinkException's exact pattern).
 */
class AdvertisementEligibilityException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
