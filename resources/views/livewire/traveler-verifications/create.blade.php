<div class="bg-white border rounded-lg p-6 max-w-xl">
    <h1 class="text-lg font-bold mb-4">{{ __('traveler_verifications.create_title') }}</h1>

    <form wire:submit="save" class="space-y-4">
        <div>
            <label for="tv-create-advertisement" class="block text-sm mb-1">{{ __('traveler_verifications.field_advertisement') }}</label>
            <select id="tv-create-advertisement" wire:model="advertisementId" class="w-full border rounded p-2">
                <option value="">{{ __('traveler_verifications.field_no_advertisement') }}</option>
                @foreach($eligibleAdvertisements as $advertisement)
                    <option value="{{ $advertisement->id }}">{{ $advertisement->title }}</option>
                @endforeach
            </select>
            @error('advertisementId') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label for="tv-create-origin-country" class="block text-sm mb-1">{{ __('advertisements.field_origin_country') }}</label>
                <input id="tv-create-origin-country" type="text" wire:model="originCountry" maxlength="2" class="w-full border rounded p-2">
                @error('originCountry') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="tv-create-origin-city" class="block text-sm mb-1">{{ __('advertisements.field_origin_city') }}</label>
                <input id="tv-create-origin-city" type="text" wire:model="originCity" class="w-full border rounded p-2">
                @error('originCity') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label for="tv-create-destination-country" class="block text-sm mb-1">{{ __('advertisements.field_destination_country') }}</label>
                <input id="tv-create-destination-country" type="text" wire:model="destinationCountry" maxlength="2" class="w-full border rounded p-2">
                @error('destinationCountry') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="tv-create-destination-city" class="block text-sm mb-1">{{ __('advertisements.field_destination_city') }}</label>
                <input id="tv-create-destination-city" type="text" wire:model="destinationCity" class="w-full border rounded p-2">
                @error('destinationCity') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
            </div>
        </div>

        <div>
            <label for="tv-create-flight-date" class="block text-sm mb-1">{{ __('traveler_verifications.field_flight_date') }}</label>
            <input id="tv-create-flight-date" type="date" wire:model="flightDate" class="w-full border rounded p-2">
            @error('flightDate') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="tv-create-contact-phone" class="block text-sm mb-1">{{ __('traveler_verifications.create_field_contact_phone') }}</label>
            <input id="tv-create-contact-phone" type="text" wire:model="contactPhone" maxlength="32" class="w-full border rounded p-2">
            @error('contactPhone') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="tv-create-notes" class="block text-sm mb-1">{{ __('traveler_verifications.field_notes') }}</label>
            <textarea id="tv-create-notes" wire:model="notes" class="w-full border rounded p-2" rows="3"></textarea>
            @error('notes') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>

        <div class="flex flex-wrap items-center gap-4">
            <button
                type="submit"
                class="min-h-11 bg-brand-red text-white rounded p-2 px-4 disabled:opacity-50 disabled:cursor-not-allowed"
                wire:loading.attr="disabled"
                wire:target="save"
            >
                <span wire:loading.remove wire:target="save">{{ __('traveler_verifications.create_submit') }}</span>
                <span wire:loading wire:target="save">...</span>
            </button>
            <a href="{{ route('traveler-verifications.mine') }}" class="inline-flex items-center min-h-11 text-sm text-gray-600">
                {{ __('traveler_verifications.create_cancel') }}
            </a>
        </div>
    </form>
</div>
