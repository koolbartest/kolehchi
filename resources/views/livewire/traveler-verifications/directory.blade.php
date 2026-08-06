<div>
    <h1 class="text-xl font-bold mb-4">{{ __('traveler_verifications.directory_title') }}</h1>

    <form class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-2 mb-6" wire:submit.prevent>
        <div>
            <label for="tv-dir-origin-city" class="sr-only">{{ __('advertisements.filter_origin_city') }}</label>
            <input
                id="tv-dir-origin-city"
                type="text"
                wire:model.live.debounce.400ms="originCity"
                placeholder="{{ __('advertisements.filter_origin_city') }}"
                class="border rounded p-2 w-full"
            >
        </div>
        <div>
            <label for="tv-dir-destination-city" class="sr-only">{{ __('advertisements.filter_destination_city') }}</label>
            <input
                id="tv-dir-destination-city"
                type="text"
                wire:model.live.debounce.400ms="destinationCity"
                placeholder="{{ __('advertisements.filter_destination_city') }}"
                class="border rounded p-2 w-full"
            >
        </div>
        <div>
            <label for="tv-dir-flight-date-from" class="sr-only">{{ __('traveler_verifications.filter_flight_date_from') }}</label>
            <input
                id="tv-dir-flight-date-from"
                type="date"
                wire:model.live="flightDateFrom"
                placeholder="{{ __('traveler_verifications.filter_flight_date_from') }}"
                class="border rounded p-2 w-full"
            >
        </div>
        <div>
            <label for="tv-dir-flight-date-to" class="sr-only">{{ __('traveler_verifications.filter_flight_date_to') }}</label>
            <input
                id="tv-dir-flight-date-to"
                type="date"
                wire:model.live="flightDateTo"
                placeholder="{{ __('traveler_verifications.filter_flight_date_to') }}"
                class="border rounded p-2 w-full"
            >
        </div>
    </form>

    <div wire:loading class="mb-4" wire:target="originCity, destinationCity, flightDateFrom, flightDateTo">
        <x-skeleton variant="cards" :count="3" />
    </div>

    @if($verifications->isEmpty())
        <x-empty-state icon="magnifying-glass" :title="__('traveler_verifications.directory_no_results')" />
    @else
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach($verifications as $verification)
                <div class="border rounded-lg p-4 bg-white" wire:key="tv-dir-{{ $verification->id }}">
                    <h2 class="font-bold mb-1">
                        {{ $verification->user?->name ?? __('traveler_verifications.unknown_owner') }}
                    </h2>

                    <p class="text-sm text-gray-600 mb-2">
                        {{ __('advertisements.route_line', [
                            'from' => $verification->origin_city ?? $verification->origin_country ?? '—',
                            'to' => $verification->destination_city ?? $verification->destination_country ?? '—',
                        ]) }}
                    </p>

                    @if($verification->flight_date)
                        <p class="text-xs text-gray-500 mb-1">
                            {{ __('traveler_verifications.field_flight_date') }}: {{ $verification->flight_date->toDateString() }}
                        </p>
                        <p class="text-xs text-gray-500 mb-1">
                            {{ __('traveler_verifications.active_until_label') }}: {{ $verification->flight_date->copy()->addDay()->toDateString() }}
                        </p>
                    @endif

                    @if($verification->advertisement && $verification->advertisement->isPubliclyVisible())
                        <p class="text-xs mt-2">
                            <span class="text-gray-500">{{ __('traveler_verifications.field_advertisement') }}:</span>
                            <a href="{{ route('advertisements.show', $verification->advertisement) }}" class="text-brand-red">
                                {{ $verification->advertisement->title }}
                            </a>
                        </p>
                    @endif
                </div>
            @endforeach
        </div>

        <div class="mt-4">{{ $verifications->links() }}</div>
    @endif
</div>
