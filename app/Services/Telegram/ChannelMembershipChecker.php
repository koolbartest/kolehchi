<?php

namespace App\Services\Telegram;

use App\Models\TelegramDestination;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Phase 2 Slice 11C-A — the only place that decides "is this actor a
 * member of the platform's required Telegram channel". Consumed by
 * App\Services\AdvertisementEligibilityService; never called directly
 * from a Controller/Livewire/Telegram handler.
 *
 * Caching/failure policy (explicit product decision, Slice 11C-A):
 * - A definitive Telegram answer (member/administrator/creator, or
 *   left/kicked/never-joined) is cached for 15 minutes and preferred over
 *   calling Telegram again for that whole window — a cache hit is always
 *   used as-is, whether it says member or not.
 * - Only when there is genuinely no cached answer (first check, or the
 *   15-minute window has elapsed) does this call Telegram live. If that
 *   live call itself fails (timeout/connection error — not a valid
 *   "not a member" response, which is itself a normal, successful API
 *   answer), the check fails open (treated as a member) and a warning is
 *   logged. The fail-open result is deliberately NOT cached, so the very
 *   next check gets a real chance against Telegram again instead of being
 *   stuck on an assumed answer for 15 minutes.
 *
 * Phase 17E-B — the channel chat id is now resolved via
 * App\Models\TelegramDestination::resolveChatId('channel') instead of
 * reading config() directly; that method falls back to the exact same
 * TELEGRAM_CHAT_ID_CHANNEL config key when no seeded destination row (or no
 * channel value on that row) exists, so this change is provably
 * behavior-preserving for every environment, seeded or not.
 */
class ChannelMembershipChecker
{
    private const CACHE_TTL_MINUTES = 15;

    public function __construct(private readonly TelegramClient $telegram)
    {
    }

    public function isMember(User $actor): bool
    {
        if (! $actor->telegram_user_id) {
            return false;
        }

        // Phase 17E-B: resolves the seeded TelegramDestination default row
        // first, falling back to the same TELEGRAM_CHAT_ID_CHANNEL config
        // value only when no row (or no channel value on that row) exists
        // — see TelegramDestination::resolveChatId()'s own docblock.
        $chatId = TelegramDestination::resolveChatId('channel');

        if (! $chatId) {
            Log::warning('Channel membership check skipped: no channel chat id is configured (TelegramDestination default row or TELEGRAM_CHAT_ID_CHANNEL).');

            return true;
        }

        $cacheKey = $this->cacheKey($chatId, $actor->telegram_user_id);

        $cached = Cache::get($cacheKey);

        if ($cached !== null) {
            return (bool) $cached;
        }

        try {
            $isMember = $this->resolveMembership($chatId, $actor->telegram_user_id);

            Cache::put($cacheKey, $isMember, now()->addMinutes(self::CACHE_TTL_MINUTES));

            return $isMember;
        } catch (\Throwable $e) {
            Log::warning('Telegram channel membership check failed; failing open.', [
                'telegram_user_id' => $actor->telegram_user_id,
                'exception' => $e->getMessage(),
            ]);

            return true;
        }
    }

    private function resolveMembership(string $chatId, int $telegramUserId): bool
    {
        $result = $this->telegram->getChatMember($chatId, $telegramUserId);

        if (! ($result['ok'] ?? false)) {
            return false;
        }

        $status = $result['result']['status'] ?? null;

        return in_array($status, ['member', 'administrator', 'creator'], true);
    }

    private function cacheKey(string $chatId, int $telegramUserId): string
    {
        return "telegram_channel_membership:{$chatId}:{$telegramUserId}";
    }
}
