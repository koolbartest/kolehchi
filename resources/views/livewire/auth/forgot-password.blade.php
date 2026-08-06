<div>
    <h1 class="text-xl font-bold mb-4 text-center">{{ __('auth.forgot_password_title') }}</h1>

    @if($submitted)
        <p class="text-green-700 text-sm text-center">
            {{ __('auth.reset_link_sent') }}
        </p>
    @else
        <form wire:submit="sendResetLink" class="space-y-4">
            @error('rate_limit') <p role="alert" class="text-brand-red text-sm">{{ $message }}</p> @enderror
            <div>
                <label for="forgot-password-email" class="block text-sm mb-1">{{ __('auth.email') }}</label>
                <input id="forgot-password-email" type="email" wire:model="email" class="w-full border rounded p-2">
                @error('email') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
            </div>
            <button
                type="submit"
                class="w-full bg-brand-red text-white rounded p-2 disabled:opacity-50 disabled:cursor-not-allowed"
                wire:loading.attr="disabled"
                wire:target="sendResetLink"
            >
                <span wire:loading.remove wire:target="sendResetLink">{{ __('auth.send_reset_link') }}</span>
                <span wire:loading wire:target="sendResetLink">...</span>
            </button>
        </form>
    @endif
</div>
