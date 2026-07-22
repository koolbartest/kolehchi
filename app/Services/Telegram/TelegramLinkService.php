<?php

namespace App\Services\Telegram;

use App\Exceptions\Telegram\TelegramLinkException;
use App\Models\TelegramLinkToken;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Phase 2 Slice 11A — the only way `users.telegram_user_id`/
 * `telegram_username` are ever set from a value that actually originated
 * on Telegram (contrast with the pre-existing, self-reported, unverified
 * fields in App\Http\Livewire\Profile\EditProfile — this service does not
 * replace that path, it adds a cryptographically-verified one that simply
 * overwrites the same two columns once redeemed).
 *
 * A Telegram `telegram_user_id` is fully attacker-controlled by whoever
 * operates the client talking to our webhook, so it can never be trusted
 * as proof of identity by itself (see AGENTS/plan discussion for Slice
 * 11A). Instead:
 * 1) generateLinkToken() is only ever called from an authenticated
 *    web/API request (the actor is already proven) and returns a
 *    high-entropy, single-use token with a short TTL. Only its hash is
 *    persisted (App\Models\TelegramLinkToken — mirrors
 *    Illuminate\Auth\Passwords\DatabaseTokenRepository's own
 *    hash-not-raw-value pattern).
 * 2) consumeLinkToken() is only ever called from the Telegram webhook
 *    path (App\Services\Telegram\Commands\StartCommandHandler) with the
 *    raw token the user pasted/deep-linked with. Redeeming it is the only
 *    way `telegram_user_id` is written from Telegram-supplied input.
 *
 * Token lookup is a linear Hash::check() scan over currently
 * unconsumed/unexpired rows rather than an indexed hash lookup — same
 * trade-off Laravel's own DatabaseTokenRepository would make without a
 * natural lookup key (there is no "email" equivalent here scoped ahead of
 * time, since a link token is not yet associated with any Telegram
 * identity). This is acceptable because pending tokens are short-lived
 * (10 minutes) and rare (one per user awaiting linking), so the table
 * never grows large enough for this to matter.
 */
class TelegramLinkService
{
    private const TOKEN_TTL_MINUTES = 10;

    public function generateLinkToken(User $actor): string
    {
        $token = Str::random(40);

        DB::transaction(function () use ($actor, $token) {
            // یک کاربر بیش از یک Token در انتظار مصرف نداشته باشد — درخواست
            // تازه، هر Token قبلی مصرف‌نشده همان کاربر را بی‌اثر می‌کند.
            TelegramLinkToken::query()
                ->where('user_id', $actor->id)
                ->whereNull('consumed_at')
                ->delete();

            TelegramLinkToken::create([
                'user_id' => $actor->id,
                'token_hash' => Hash::make($token),
                'expires_at' => now()->addMinutes(self::TOKEN_TTL_MINUTES),
            ]);
        });

        return $token;
    }

    /**
     * @throws TelegramLinkException
     */
    public function consumeLinkToken(string $rawToken, int $telegramUserId, ?string $telegramUsername): User
    {
        $candidate = TelegramLinkToken::query()
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->get()
            ->first(fn (TelegramLinkToken $row) => Hash::check($rawToken, $row->token_hash));

        if (! $candidate) {
            throw new TelegramLinkException('invalid_or_expired');
        }

        return DB::transaction(function () use ($candidate, $telegramUserId, $telegramUsername) {
            // بازخوانی با Lock داخل Transaction: محافظت در برابر مصرف
            // هم‌زمان دوبار همان Token (مثلاً دو تحویل تکراری Webhook که به
            // هر دلیلی از Idempotency ledger هم عبور کرده باشند).
            $locked = TelegramLinkToken::query()->whereKey($candidate->id)->lockForUpdate()->first();

            if (! $locked || $locked->consumed_at !== null || $locked->expires_at->isPast()) {
                throw new TelegramLinkException('invalid_or_expired');
            }

            $conflict = User::query()
                ->where('telegram_user_id', $telegramUserId)
                ->where('id', '!=', $locked->user_id)
                ->exists();

            if ($conflict) {
                throw new TelegramLinkException('already_linked');
            }

            $locked->forceFill(['consumed_at' => now()])->save();

            $user = $locked->user;

            if (! $user) {
                throw new TelegramLinkException('invalid_or_expired');
            }

            $user->forceFill([
                'telegram_user_id' => $telegramUserId,
                'telegram_username' => $telegramUsername,
            ])->save();

            return $user;
        });
    }
}
