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
    </div>
</div>
