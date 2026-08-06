<div>
    <h1 class="text-xl font-bold mb-4">{{ __('advertisements.browse_title') }}</h1>

    <form class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-2 mb-6" wire:submit.prevent>
        <div>
            <label for="ad-type" class="sr-only">{{ __('advertisements.filter_type') }}</label>
            <select id="ad-type" wire:model.live="type" class="border rounded p-2 w-full">
                <option value="">{{ __('advertisements.filter_all_types') }}</option>
                <option value="cargo">{{ __('advertisements.type_cargo') }}</option>
                <option value="traveler">{{ __('advertisements.type_traveler') }}</option>
                <option value="companion">{{ __('advertisements.type_companion') }}</option>
            </select>
        </div>
        <div>
            <label for="ad-origin-city" class="sr-only">{{ __('advertisements.filter_origin_city') }}</label>
            <input
                id="ad-origin-city"
                type="text"
                wire:model.live.debounce.400ms="originCity"
                placeholder="{{ __('advertisements.filter_origin_city') }}"
                class="border rounded p-2 w-full"
            >
        </div>
        <div>
            <label for="ad-destination-city" class="sr-only">{{ __('advertisements.filter_destination_city') }}</label>
            <input
                id="ad-destination-city"
                type="text"
                wire:model.live.debounce.400ms="destinationCity"
                placeholder="{{ __('advertisements.filter_destination_city') }}"
                class="border rounded p-2 w-full"
            >
        </div>
        <div>
            <label for="ad-keyword" class="sr-only">{{ __('advertisements.filter_keyword') }}</label>
            <input
                id="ad-keyword"
                type="text"
                wire:model.live.debounce.400ms="keyword"
                placeholder="{{ __('advertisements.filter_keyword') }}"
                class="border rounded p-2 w-full"
            >
        </div>
    </form>

    {{-- Phase 18E — search banner sponsor placement slot; renders nothing when no ad is currently eligible --}}
    <div class="mb-6">
        <livewire:commercial-advertisements.placement-slot placement="search_banner" />
    </div>

    <div wire:loading class="mb-4" wire:target="type, originCity, destinationCity, keyword">
        <x-skeleton variant="cards" :count="3" />
    </div>

    @if($advertisements->isEmpty())
        <x-empty-state icon="magnifying-glass" :title="__('advertisements.no_results')" />
    @else
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach($advertisements as $advertisement)
                <a
                    href="{{ route('advertisements.show', $advertisement) }}"
                    class="block border rounded-lg p-4 bg-white hover:shadow-sm"
                    wire:key="ad-{{ $advertisement->id }}"
                >
                    <div class="text-xs text-brand-red font-bold mb-1">
                        {{ __('advertisements.type_'.$advertisement->type) }}
                    </div>
                    <h2 class="font-bold mb-1">{{ $advertisement->title }}</h2>
                    <p class="text-sm text-gray-600 mb-2">
                        {{ __('advertisements.route_line', [
                            'from' => $advertisement->origin_city ?? $advertisement->origin_country ?? '-',
                            'to' => $advertisement->destination_city ?? $advertisement->destination_country ?? '-',
                        ]) }}
                    </p>
                    @if($advertisement->travel_date)
                        <p class="text-xs text-gray-500 mb-1">
                            {{ __('advertisements.travel_date_label') }}: {{ $advertisement->travel_date->format('Y-m-d') }}
                        </p>
                    @endif
                    @if($advertisement->price)
                        <p class="text-sm font-semibold">{{ $advertisement->price }} {{ $advertisement->currency }}</p>
                    @endif
                </a>
            @endforeach
        </div>

        <div class="mt-4">{{ $advertisements->links() }}</div>
    @endif
</div>
