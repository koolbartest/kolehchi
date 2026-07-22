<?php

namespace App\Services\Telegram;

use App\Models\User;

/**
 * Phase 2 Slice 11A — resolves the platform User linked to a given
 * Telegram user id, for every Slice 11B+ command handler to obtain a real
 * $actor before delegating to AdvertisementService/
 * AdvertisementQueryService/TravelerVerificationService/
 * TravelerVerificationQueryService (the same explicit-$actor Services the
 * web/API Controllers already use — see those classes' docblocks). No
 * command handler in this or any future Telegram slice is expected to
 * query User directly; this is the single place that mapping happens.
 */
class TelegramActorResolver
{
    public function resolve(int $telegramUserId): ?User
    {
        return User::query()->where('telegram_user_id', $telegramUserId)->first();
    }
}
