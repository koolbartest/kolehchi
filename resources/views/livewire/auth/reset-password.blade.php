<div>
    <h1 class="text-xl font-bold mb-4 text-center">{{ __('auth.reset_password_title') }}</h1>

    <form wire:submit="resetPassword" class="space-y-4">
        @error('rate_limit') <p role="alert" class="text-brand-red text-sm">{{ $message }}</p> @enderror
        <div>
            <label for="reset-password-new" class="block text-sm mb-1">{{ __('auth.new_password') }}</label>
            <input id="reset-password-new" type="password" wire:model="password" class="w-full border rounded p-2">
            @error('password') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="reset-password-confirmation" class="block text-sm mb-1">{{ __('auth.password_confirmation') }}</label>
            <input id="reset-password-confirmation" type="password" wire:model="password_confirmation" class="w-full border rounded p-2">
        </div>
        @error('email') <p role="alert" class="text-brand-red text-sm">{{ $message }}</p> @enderror
        <button
            type="submit"
            class="w-full bg-brand-red text-white rounded p-2 disabled:opacity-50 disabled:cursor-not-allowed"
            wire:loading.attr="disabled"
            wire:target="resetPassword"
        >
            <span wire:loading.remove wire:target="resetPassword">{{ __('auth.submit_new_password') }}</span>
            <span wire:loading wire:target="resetPassword">...</span>
        </button>
    </form>
</div>
