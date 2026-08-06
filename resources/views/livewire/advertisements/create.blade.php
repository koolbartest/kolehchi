<div class="bg-white border rounded-lg p-6 max-w-xl">
    <h1 class="text-lg font-bold mb-4">{{ __('advertisements.create_title') }}</h1>

    @error('eligibility') <p role="alert" class="text-brand-red text-sm mb-4">{{ $message }}</p> @enderror

    <form wire:submit="save" class="space-y-4">
        <div>
            <label for="ad-create-type" class="block text-sm mb-1">{{ __('advertisements.field_type') }}</label>
            <select id="ad-create-type" wire:model="type" class="w-full border rounded p-2">
                <option value="">{{ __('advertisements.type_select_placeholder') }}</option>
                <option value="cargo">{{ __('advertisements.type_cargo') }}</option>
                <option value="traveler">{{ __('advertisements.type_traveler') }}</option>
                <option value="companion">{{ __('advertisements.type_companion') }}</option>
            </select>
            @error('type') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="ad-create-title" class="block text-sm mb-1">{{ __('advertisements.field_title') }}</label>
            <input id="ad-create-title" type="text" wire:model="title" class="w-full border rounded p-2">
            @error('title') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="ad-create-description" class="block text-sm mb-1">{{ __('advertisements.field_description') }}</label>
            <textarea id="ad-create-description" wire:model="description" class="w-full border rounded p-2" rows="4"></textarea>
            @error('description') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label for="ad-create-origin-country" class="block text-sm mb-1">{{ __('advertisements.field_origin_country') }}</label>
                <input id="ad-create-origin-country" type="text" wire:model="origin_country" maxlength="2" class="w-full border rounded p-2">
                @error('origin_country') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="ad-create-origin-city" class="block text-sm mb-1">{{ __('advertisements.field_origin_city') }}</label>
                <input id="ad-create-origin-city" type="text" wire:model="origin_city" class="w-full border rounded p-2">
                @error('origin_city') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label for="ad-create-destination-country" class="block text-sm mb-1">{{ __('advertisements.field_destination_country') }}</label>
                <input id="ad-create-destination-country" type="text" wire:model="destination_country" maxlength="2" class="w-full border rounded p-2">
                @error('destination_country') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="ad-create-destination-city" class="block text-sm mb-1">{{ __('advertisements.field_destination_city') }}</label>
                <input id="ad-create-destination-city" type="text" wire:model="destination_city" class="w-full border rounded p-2">
                @error('destination_city') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
            </div>
        </div>

        <div>
            <label for="ad-create-travel-date" class="block text-sm mb-1">{{ __('advertisements.field_travel_date') }}</label>
            <input id="ad-create-travel-date" type="date" wire:model="travel_date" class="w-full border rounded p-2">
            @error('travel_date') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label for="ad-create-price" class="block text-sm mb-1">{{ __('advertisements.field_price') }}</label>
                <input id="ad-create-price" type="number" step="0.01" min="0" wire:model="price" class="w-full border rounded p-2">
                @error('price') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="ad-create-currency" class="block text-sm mb-1">{{ __('advertisements.field_currency') }}</label>
                <input id="ad-create-currency" type="text" wire:model="currency" maxlength="3" class="w-full border rounded p-2">
                @error('currency') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-4">
            <button
                type="submit"
                class="min-h-11 bg-brand-red text-white rounded p-2 px-4 disabled:opacity-50 disabled:cursor-not-allowed"
                wire:loading.attr="disabled"
                wire:target="save"
            >
                <span wire:loading.remove wire:target="save">{{ __('advertisements.create_submit') }}</span>
                <span wire:loading wire:target="save">...</span>
            </button>
            <a href="{{ route('advertisements.mine') }}" class="inline-flex items-center min-h-11 text-sm text-gray-600">
                {{ __('advertisements.create_cancel') }}
            </a>
        </div>
    </form>
</div>
