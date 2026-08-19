<?php

namespace App\Http\Livewire\Profile;

use App\Exceptions\Telegram\TelegramActivationException;
use App\Http\Concerns\RateLimitsSensitiveActions;
use App\Http\Livewire\Concerns\BlocksDuringMaintenance;
use App\Services\Telegram\TelegramActivationService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Kolehchi registration redesign Slice 4 — the "request code" / "enter
 * code" website step of Telegram activation. Reachable only once profile
 * completion (Slice 3) and Telegram linking (Phase 2 Slice 11A) are both
 * already done — mount() below redirects to whichever of those two is
 * still missing, and to the dashboard if activation is already complete,
 * the same "nothing to do here, send them onward" pattern
 * App\Http\Livewire\Profile\CompleteProfile already uses.
 *
 * All actual OTP logic (generation, hashing, expiry, attempts, resend
 * cooldown, the one-user-cannot-activate-another guarantee) lives in
 * App\Services\Telegram\TelegramActivationService — this component only
 * translates its TelegramActivationException reasons into
 * `telegram.activation_*` error messages and drives the two-step UI.
 */
class ActivateTelegram extends Component
{
    use BlocksDuringMaintenance, RateLimitsSensitiveActions;

    public string $code = '';

    public bool $codeSent = false;

    public function mount(): void
    {
        $user = Auth::user();

        if ($user->isTelegramActivated()) {
            $this->redirect(route('dashboard'), navigate: true);

            return;
        }

        if (! $user->hasCompletedProfile()) {
            $this->redirect(route('profile.complete'), navigate: true);

            return;
        }

        if (! filled($user->telegram_user_id)) {
            $this->redirect(route('profile.telegram'), navigate: true);

            return;
        }

        $this->codeSent = app(TelegramActivationService::class)->hasPendingCode($user);
    }

    public function sendCode(): void
    {
        $this->resetErrorBag();

        $this->ensureActionIsNotRateLimited('telegram-activation-send:'.Auth::id(), 5, 3600);

        try {
            app(TelegramActivationService::class)->issueCode(Auth::user());
        } catch (TelegramActivationException $e) {
            $this->addError('code', __('telegram.activation_'.$e->reason));

            return;
        }

        $this->codeSent = true;
    }

    public function verify(): void
    {
        $this->validate(['code' => ['required', 'digits:6']]);

        $this->ensureActionIsNotRateLimited('telegram-activation-verify:'.Auth::id(), 10, 600);

        try {
            app(TelegramActivationService::class)->verifyCode(Auth::user(), $this->code);
        } catch (TelegramActivationException $e) {
            $this->addError('code', __('telegram.activation_'.$e->reason));

            return;
        }

        $this->redirect(route('dashboard'), navigate: true);
    }

    public function resendCooldownSeconds(): int
    {
        return app(TelegramActivationService::class)->secondsUntilResendAvailable(Auth::user());
    }

    public function render()
    {
        return view('livewire.profile.activate-telegram')->layout('layouts.app');
    }
}
