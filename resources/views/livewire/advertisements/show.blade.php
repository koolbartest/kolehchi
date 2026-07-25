<div>
    <a href="{{ route('advertisements.index') }}" class="text-sm text-brand-red">
        {{ __('advertisements.back_to_list') }}
    </a>

    <h1 class="text-xl font-bold my-4">{{ $advertisement->title }}</h1>

    <div class="bg-white border rounded-lg p-4 space-y-2">
        <div class="text-xs text-brand-red font-bold">
            {{ __('advertisements.type_'.$advertisement->type) }}
        </div>

        <p class="text-sm text-gray-700">
            {{ __('advertisements.route_line', [
                'from' => $advertisement->origin_city ?? $advertisement->origin_country ?? '-',
                'to' => $advertisement->destination_city ?? $advertisement->destination_country ?? '-',
            ]) }}
        </p>

        @if($advertisement->travel_date)
            <p class="text-sm text-gray-700">
                {{ __('advertisements.travel_date_label') }}: {{ $advertisement->travel_date->format('Y-m-d') }}
            </p>
        @endif

        @if($advertisement->description)
            <p class="text-gray-800 whitespace-pre-line">{{ $advertisement->description }}</p>
        @endif

        @if($advertisement->price)
            <p class="font-semibold">{{ $advertisement->price }} {{ $advertisement->currency }}</p>
        @endif

        <p class="text-sm text-gray-500 border-t pt-2 mt-2">
            {{ __('advertisements.posted_by', ['name' => $advertisement->user?->name ?? __('advertisements.unknown_owner')]) }}
        </p>

        @auth
            @if(auth()->user()->hasVerifiedEmail() && auth()->id() !== $advertisement->user_id)
                <div class="pt-3 border-t">
                    @if($contactRequestSubmitted)
                        <p class="text-green-700 bg-green-50 border border-green-200 rounded p-3">
                            {{ __('contact_requests.success') }}
                        </p>
                    @elseif($hasPendingRequest)
                        <p class="text-gray-600 bg-gray-50 border border-gray-200 rounded p-3 text-sm">
                            {{ __('contact_requests.already_pending') }}
                        </p>
                    @else
                        <button
                            type="button"
                            wire:click="requestContact"
                            wire:loading.attr="disabled"
                            wire:target="requestContact"
                            class="bg-brand-red text-white rounded p-2 px-4 disabled:opacity-50 disabled:cursor-not-allowed"
                        >
                            <span wire:loading.remove wire:target="requestContact">{{ __('contact_requests.request_button') }}</span>
                            <span wire:loading wire:target="requestContact">...</span>
                        </button>

                        @error('contact_request')
                            <p class="text-red-600 text-sm mt-2">{{ $message }}</p>
                        @enderror
                    @endif
                </div>
            @endif
        @else
            <div class="pt-3 border-t">
                <a href="{{ route('login') }}" class="text-sm text-brand-red">
                    {{ __('contact_requests.login_to_request') }}
                </a>
            </div>
        @endauth
    </div>
</div>
