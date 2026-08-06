<div class="max-w-xl">
    <h1 class="text-xl font-bold mb-4">{{ __('admin.settings_title') }}</h1>

    <form wire:submit="save" class="space-y-4 bg-white border rounded p-6">
        <div>
            <label for="settings-support-email" class="block text-sm mb-1">{{ __('admin.support_email') }}</label>
            <input id="settings-support-email" type="email" wire:model="support_email" class="w-full border rounded p-2">
            @error('support_email') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="settings-support-telegram-username" class="block text-sm mb-1">{{ __('admin.support_telegram_username') }}</label>
            <input id="settings-support-telegram-username" type="text" wire:model="support_telegram_username" class="w-full border rounded p-2">
            @error('support_telegram_username') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>
        <label for="settings-maintenance-mode" class="flex items-center gap-2 text-sm">
            <input id="settings-maintenance-mode" type="checkbox" wire:model="maintenance_mode"> {{ __('admin.maintenance_mode') }}
        </label>

        <button
            type="submit"
            class="w-full min-h-11 bg-brand-red text-white rounded p-2 disabled:opacity-50 disabled:cursor-not-allowed"
            wire:loading.attr="disabled"
            wire:target="save"
        >
            <span wire:loading.remove wire:target="save">{{ __('admin.save') }}</span>
            <span wire:loading wire:target="save">...</span>
        </button>

        <p class="text-xs text-gray-500">
            {{ __('admin.settings_future_note') }}
        </p>
    </form>
</div>
