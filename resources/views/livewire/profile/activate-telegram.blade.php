{{-- Kolehchi registration redesign Slice 4 — reachable only once Telegram
     is already connected (see ActivateTelegram::mount(), which redirects
     otherwise), so the connected badge here is always true — shown anyway
     so the page still reads clearly on its own, matching link-telegram's
     existing status-badge pattern. Same navy/gold authenticated shell as
     link-telegram.blade.php/complete-profile.blade.php — no new layout. --}}
<div class="-mt-4 -mb-[calc(4rem+6px+env(safe-area-inset-bottom)+1.5rem)] md:-mb-4 [margin-inline:calc(50%_-_50vw)] pb-[calc(4rem+6px+env(safe-area-inset-bottom)+1.5rem)] md:pb-4">
    <div class="max-w-[480px] mx-auto px-4 md:px-6 pt-6 md:pt-8">
        <div class="text-center mb-6">
            <h1 class="text-xl font-bold text-cream mb-2">{{ __('telegram.activation_page_title') }}</h1>
            <p class="text-small text-cream-muted">{{ __('telegram.activation_intro') }}</p>
        </div>

        <x-onboarding-gate-notice />

        <div class="rounded-2xl bg-navy-surface border border-navy-border shadow-elevated p-4 md:p-6 space-y-5">
            <span class="inline-flex items-center gap-1.5 rounded-full bg-navy-surface-2 border border-gold/30 text-gold px-3 py-1 text-caption font-medium">
                <x-heroicon-o-check-circle class="w-3.5 h-3.5" aria-hidden="true" />
                {{ __('telegram.status_connected') }}
            </span>

            @error('rate_limit')
                <p role="alert" class="text-caption text-danger">{{ $message }}</p>
            @enderror

            @if(! $codeSent)
                @error('code')
                    <p role="alert" class="text-caption text-danger">{{ $message }}</p>
                @enderror

                <button
                    type="button"
                    wire:click="sendCode"
                    wire:loading.attr="disabled"
                    wire:target="sendCode"
                    class="w-full min-h-11 bg-gold text-void rounded-lg px-6 py-2.5 font-medium hover:bg-gold-dark transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
                >
                    <span wire:loading.remove wire:target="sendCode">{{ __('telegram.activation_send_button') }}</span>
                    <span wire:loading wire:target="sendCode">...</span>
                </button>
            @else
                <p class="text-small text-cream-muted">{{ __('telegram.activation_code_sent') }}</p>

                <form wire:submit="verify" class="space-y-4">
                    <div>
                        <label for="activation-code" class="block text-small font-medium text-cream-muted mb-1.5">{{ __('telegram.activation_code_label') }}</label>
                        <input
                            id="activation-code"
                            type="text"
                            inputmode="numeric"
                            autocomplete="one-time-code"
                            maxlength="6"
                            wire:model="code"
                            class="w-full rounded-lg border {{ $errors->has('code') ? 'border-danger' : 'border-navy-border' }} bg-navy-surface-2 px-3 py-2.5 text-body text-cream text-center tracking-[0.3em] focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                        >
                        @error('code') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                    </div>

                    <button
                        type="submit"
                        wire:loading.attr="disabled"
                        wire:target="verify"
                        class="w-full min-h-11 bg-gold text-void rounded-lg px-6 py-2.5 font-medium hover:bg-gold-dark transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <span wire:loading.remove wire:target="verify">{{ __('telegram.activation_verify_button') }}</span>
                        <span wire:loading wire:target="verify">...</span>
                    </button>
                </form>

                @php($cooldown = $this->resendCooldownSeconds())
                <div class="text-center">
                    @if($cooldown > 0)
                        <p class="text-caption text-cream-muted">{{ __('telegram.activation_resend_cooldown', ['seconds' => $cooldown]) }}</p>
                    @else
                        <button
                            type="button"
                            wire:click="sendCode"
                            wire:loading.attr="disabled"
                            wire:target="sendCode"
                            class="text-small text-gold underline hover:text-gold-dark transition-colors"
                        >
                            {{ __('telegram.activation_resend_button') }}
                        </button>
                    @endif
                </div>
            @endif
        </div>
    </div>
</div>
