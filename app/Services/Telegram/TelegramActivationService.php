<?php

namespace App\Services\Telegram;

use App\Exceptions\Telegram\TelegramActivationException;
use App\Models\TelegramActivationCode;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Kolehchi registration redesign Slice 4 — Telegram OTP account
 * activation. Reuses the exact hash-not-raw-value / single-active-token /
 * invalidate-previous-on-reissue pattern established by
 * App\Services\Telegram\TelegramLinkService (see that class's docblock),
 * adapted for a code the user enters back on the *website* rather than one
 * redeemed from an inbound Telegram message:
 *
 * 1) issueCode() is only ever called from an authenticated web request
 *    whose actor already has a verified email, a complete profile (Slice
 *    3), and a linked Telegram identity — a fresh, cryptographically
 *    secure 6-digit code (random_int, not Str::random — needs a uniform
 *    numeric value, not an alphanumeric one) is generated, only its hash
 *    is persisted, and it is sent via TelegramClient to the actor's own
 *    linked telegram_user_id. The raw code is never logged (see
 *    issueCode()'s docblock) and never appears in any exception message.
 * 2) verifyCode() is only ever called from that same authenticated web
 *    request with the value the user typed. Lookup is scoped to
 *    `where('user_id', $actor->id)` up front — unlike TelegramLinkService's
 *    necessarily-global scan (a link token has no owner to scope by until
 *    it's matched), this means one user's code can never even be
 *    considered for another user's verifyCode() call, structurally, not
 *    just by policy.
 *
 * telegram_user_id is the identity boundary throughout — telegram_username
 * is never read or written here.
 */
class TelegramActivationService
{
    public const CODE_TTL_MINUTES = 10;

    public const RESEND_COOLDOWN_SECONDS = 60;

    public const MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly TelegramClient $telegram,
        private readonly AuditLogService $auditLog,
    ) {
    }

    /**
     * @throws TelegramActivationException
     */
    public function issueCode(User $actor): void
    {
        if ($actor->isTelegramActivated()) {
            throw new TelegramActivationException('already_activated');
        }

        if (! $actor->hasVerifiedEmail() || ! $actor->hasCompletedProfile()) {
            throw new TelegramActivationException('not_eligible');
        }

        if (! filled($actor->telegram_user_id)) {
            throw new TelegramActivationException('not_linked');
        }

        if ($this->secondsUntilResendAvailable($actor) > 0) {
            throw new TelegramActivationException('cooldown_active');
        }

        // Cryptographically secure, uniformly distributed 6-digit numeric
        // code — random_int() is CSPRNG-backed (unlike mt_rand()/rand()),
        // and zero-padded so e.g. 000451 is a valid, full-length code.
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        DB::transaction(function () use ($actor, $code) {
            // Same "at most one active code per user" invariant as
            // TelegramLinkService::generateLinkToken() — a fresh request
            // invalidates any previous unconsumed code for this user.
            TelegramActivationCode::query()
                ->where('user_id', $actor->id)
                ->whereNull('used_at')
                ->delete();

            TelegramActivationCode::create([
                'user_id' => $actor->id,
                'telegram_user_id' => $actor->telegram_user_id,
                'code_hash' => Hash::make($code),
                'expires_at' => now()->addMinutes(self::CODE_TTL_MINUTES),
                'sent_at' => now(),
            ]);
        });

        // $code is passed only as far as this one outbound message — never
        // to Log::*, never into the TelegramActivationException reason, and
        // never persisted anywhere except as its Hash::make() above.
        $this->telegram->sendMessage((int) $actor->telegram_user_id, __('telegram.activation_code_message', [
            'code' => $code,
            'minutes' => self::CODE_TTL_MINUTES,
        ]));
    }

    /**
     * @throws TelegramActivationException
     */
    public function verifyCode(User $actor, string $rawCode): void
    {
        // Every branch below returns a string instead of throwing *inside*
        // the transaction — a wrong-code attempt must still durably
        // increment `attempts` even though verification failed, which a
        // throw-and-rollback here would silently undo. The exception (if
        // any) is thrown only after this transaction has already committed.
        $outcome = DB::transaction(function () use ($actor, $rawCode) {
            $candidate = TelegramActivationCode::query()
                ->where('user_id', $actor->id)
                ->whereNull('used_at')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (! $candidate || $candidate->expires_at->isPast()) {
                return 'invalid_or_expired';
            }

            if ($candidate->attempts >= self::MAX_ATTEMPTS) {
                return 'max_attempts_exceeded';
            }

            // Defense in depth: the linked Telegram identity must not have
            // changed since this code was issued (e.g. the user relinked
            // to a different Telegram account mid-flow) — see the
            // migration docblock for why telegram_user_id is a snapshot.
            if ((int) $candidate->telegram_user_id !== (int) $actor->telegram_user_id) {
                return 'invalid_or_expired';
            }

            if (! Hash::check($rawCode, $candidate->code_hash)) {
                $candidate->increment('attempts');

                return $candidate->attempts >= self::MAX_ATTEMPTS ? 'max_attempts_exceeded' : 'invalid_code';
            }

            $candidate->forceFill(['used_at' => now()])->save();

            $before = ['telegram_activated_at' => $actor->telegram_activated_at?->toIso8601String()];
            $actor->forceFill(['telegram_activated_at' => now()])->save();
            $after = ['telegram_activated_at' => $actor->telegram_activated_at->toIso8601String()];

            // Reuses the existing Staff-action audit log for a self-service
            // event on purpose (approved scope decision for Slice 4, not a
            // new audit subsystem): actor and subject are both the
            // activating user, and only a timestamp is recorded — no OTP
            // value, no token, nothing AuditLogService's own redaction
            // would need to catch.
            $this->auditLog->log($actor, 'telegram_activation.activated', User::class, $actor->id, $before, $after);

            return 'success';
        });

        if ($outcome !== 'success') {
            throw new TelegramActivationException($outcome);
        }
    }

    public function hasPendingCode(User $actor): bool
    {
        return TelegramActivationCode::query()
            ->where('user_id', $actor->id)
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->exists();
    }

    public function secondsUntilResendAvailable(User $actor): int
    {
        $latest = TelegramActivationCode::query()
            ->where('user_id', $actor->id)
            ->whereNull('used_at')
            ->latest('id')
            ->first();

        if (! $latest || ! $latest->sent_at) {
            return 0;
        }

        $availableAt = $latest->sent_at->copy()->addSeconds(self::RESEND_COOLDOWN_SECONDS);

        return $availableAt->isFuture() ? now()->diffInSeconds($availableAt) : 0;
    }
}
