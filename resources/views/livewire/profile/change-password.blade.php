<div class="bg-white border rounded-lg p-6 max-w-md">
    <h1 class="text-lg font-bold mb-4">{{ __('profile.change_password_title') }}</h1>

    <form wire:submit="update" class="space-y-4">
        <div>
            <label for="change-password-current" class="block text-sm mb-1">{{ __('profile.current_password') }}</label>
            <input id="change-password-current" type="password" wire:model="current_password" class="w-full border rounded p-2" autocomplete="current-password">
            @error('current_password') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="change-password-new" class="block text-sm mb-1">{{ __('profile.new_password') }}</label>
            <input id="change-password-new" type="password" wire:model="password" class="w-full border rounded p-2" autocomplete="new-password">
            @error('password') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="change-password-confirmation" class="block text-sm mb-1">{{ __('profile.new_password_confirmation') }}</label>
            <input id="change-password-confirmation" type="password" wire:model="password_confirmation" class="w-full border rounded p-2" autocomplete="new-password">
        </div>
        <button
            type="submit"
            class="w-full min-h-11 bg-brand-red text-white rounded p-2 disabled:opacity-50 disabled:cursor-not-allowed"
            wire:loading.attr="disabled"
            wire:target="update"
        >
            <span wire:loading.remove wire:target="update">{{ __('profile.update_password') }}</span>
            <span wire:loading wire:target="update">...</span>
        </button>
    </form>
</div>
