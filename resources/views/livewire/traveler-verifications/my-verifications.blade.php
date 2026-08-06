<div>
    <div class="flex items-center justify-between mb-4 gap-2">
        <h1 class="text-xl font-bold">{{ __('traveler_verifications.my_requests_title') }}</h1>
        <a href="{{ route('traveler-verifications.create') }}" class="text-sm bg-brand-red text-white rounded px-3 py-2">
            {{ __('traveler_verifications.create_link_label') }}
        </a>
    </div>

    @if(session('traveler_verification_created'))
        <p class="text-green-700 bg-green-50 border border-green-200 rounded p-3 mb-4">
            {{ __('traveler_verifications.create_success') }}
        </p>
    @endif

    @if($verifications->isEmpty())
        <x-empty-state icon="identification" :title="__('traveler_verifications.my_requests_empty')">
            <a href="{{ route('traveler-verifications.create') }}" class="inline-flex items-center justify-center min-h-11 bg-brand-red text-white rounded px-4 py-2 text-sm font-semibold" wire:navigate>
                {{ __('traveler_verifications.create_link_label') }}
            </a>
        </x-empty-state>
    @else
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach($verifications as $verification)
                <div class="border rounded-lg p-4 bg-white" wire:key="my-tv-{{ $verification->id }}">
                    <div class="flex items-center justify-between mb-2 gap-2">
                        <span class="text-xs font-semibold px-2 py-1 rounded bg-gray-100">
                            {{ __('traveler_verifications.status_'.$verification->status) }}
                        </span>
                    </div>

                    <p class="text-sm text-gray-700">
                        <span class="font-semibold">{{ __('advertisements.origin_label') }}:</span>
                        {{ $verification->origin_country ?? '—' }} / {{ $verification->origin_city ?? '—' }}
                    </p>
                    <p class="text-sm text-gray-700 mb-1">
                        <span class="font-semibold">{{ __('advertisements.destination_label') }}:</span>
                        {{ $verification->destination_country ?? '—' }} / {{ $verification->destination_city ?? '—' }}
                    </p>

                    @if($verification->flight_date)
                        <p class="text-xs text-gray-500 mb-1">
                            {{ __('traveler_verifications.field_flight_date') }}: {{ $verification->flight_date->toDateString() }}
                        </p>
                    @endif

                    <p class="text-xs text-gray-500 mb-1">
                        {{ __('traveler_verifications.field_created_at') }}: {{ $verification->created_at->format('Y-m-d') }}
                    </p>

                    @if($verification->advertisement)
                        <p class="text-xs text-gray-500 mb-1">
                            {{ __('traveler_verifications.field_advertisement') }}: {{ $verification->advertisement->title }}
                        </p>
                    @endif

                    @if($verification->isRejected() && $verification->rejection_reason)
                        <p class="text-xs text-red-600 mt-2">
                            <span class="font-semibold">{{ __('traveler_verifications.field_rejection_reason') }}:</span>
                            {{ $verification->rejection_reason }}
                        </p>
                    @endif

                    <div class="mt-3 flex items-center gap-3 text-sm">
                        <a href="{{ route('traveler-verifications.show', $verification) }}" class="inline-flex items-center min-h-11 text-brand-red">
                            {{ __('traveler_verifications.view_detail_link') }}
                        </a>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mt-4">{{ $verifications->links() }}</div>
    @endif
</div>
