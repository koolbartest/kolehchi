<div class="bg-white border rounded-lg p-6 max-w-xl" x-data="{}" x-on:profile-saved.window="alert('{{ __('profile.saved_message') }}')">
    <h1 class="text-lg font-bold mb-4">{{ __('profile.title') }}</h1>

    <form wire:submit="save" class="space-y-4">
        <div>
            <label for="profile-display-name" class="block text-sm mb-1">{{ __('profile.display_name') }}</label>
            <input id="profile-display-name" type="text" wire:model="display_name" class="w-full border rounded p-2">
            @error('display_name') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="profile-avatar" class="block text-sm mb-1">{{ __('profile.avatar') }}</label>
            <input id="profile-avatar" type="file" wire:model="avatar" class="w-full border rounded p-2" accept="image/jpeg,image/png,image/webp">
            <div wire:loading wire:target="avatar" class="text-xs text-gray-500 mt-1">{{ __('profile.uploading') }}</div>
            @error('avatar') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="profile-bio" class="block text-sm mb-1">{{ __('profile.bio') }}</label>
            <textarea id="profile-bio" wire:model="bio" class="w-full border rounded p-2" rows="3"></textarea>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label for="profile-country-code" class="block text-sm mb-1">{{ __('profile.country') }}</label>
                <input id="profile-country-code" type="text" wire:model="country_code" maxlength="2" class="w-full border rounded p-2">
            </div>
            <div>
                <label for="profile-city" class="block text-sm mb-1">{{ __('profile.city') }}</label>
                <input id="profile-city" type="text" wire:model="city" class="w-full border rounded p-2">
            </div>
        </div>

        <div>
            <label for="profile-phone" class="block text-sm mb-1">{{ __('profile.phone') }}</label>
            <input id="profile-phone" type="tel" wire:model="phone" class="w-full border rounded p-2">
            @error('phone') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="profile-telegram-username" class="block text-sm mb-1">{{ __('profile.telegram_username') }}</label>
            <input id="profile-telegram-username" type="text" wire:model="telegram_username" class="w-full border rounded p-2" placeholder="{{ __('profile.telegram_username_placeholder') }}">
            @error('telegram_username') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="profile-telegram-user-id" class="block text-sm mb-1">{{ __('profile.telegram_user_id') }}</label>
            <input id="profile-telegram-user-id" type="text" inputmode="numeric" wire:model="telegram_user_id" class="w-full border rounded p-2">
            @error('telegram_user_id') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>

        <fieldset class="border rounded p-3 space-y-2">
            <legend class="text-sm font-bold px-1">{{ __('profile.privacy_legend') }}</legend>
            <label for="profile-show-phone" class="flex items-center gap-2 text-sm">
                <input id="profile-show-phone" type="checkbox" wire:model="show_phone"> {{ __('profile.show_phone') }}
            </label>
            <label for="profile-show-telegram" class="flex items-center gap-2 text-sm">
                <input id="profile-show-telegram" type="checkbox" wire:model="show_telegram"> {{ __('profile.show_telegram') }}
            </label>
            <div>
                <label for="profile-contact-preference" class="block text-sm mb-1">{{ __('profile.contact_preference') }}</label>
                <select id="profile-contact-preference" wire:model="contact_preference" class="w-full border rounded p-2">
                    <option value="telegram">{{ __('profile.contact_preference_telegram') }}</option>
                    <option value="phone">{{ __('profile.contact_preference_phone') }}</option>
                    <option value="both">{{ __('profile.contact_preference_both') }}</option>
                </select>
            </div>
        </fieldset>

        <button
            type="submit"
            class="w-full min-h-11 bg-brand-red text-white rounded p-2 disabled:opacity-50 disabled:cursor-not-allowed"
            wire:loading.attr="disabled"
            wire:target="save"
        >
            <span wire:loading.remove wire:target="save">{{ __('profile.save') }}</span>
            <span wire:loading wire:target="save">...</span>
        </button>
    </form>
</div>
