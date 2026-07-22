<div>
    <a href="{{ route('traveler-verifications.mine') }}" class="text-brand-red text-sm">
        &rarr; {{ __('traveler_verifications.back_to_list') }}
    </a>

    <h1 class="text-xl font-bold mt-2 mb-4">{{ __('traveler_verifications.detail_title') }}</h1>

    <div class="bg-white border rounded p-4 space-y-4">
        <div class="flex justify-between items-start gap-2">
            <span class="text-xs font-semibold px-2 py-1 rounded bg-gray-100 whitespace-nowrap">
                {{ __('traveler_verifications.status_'.$verification->status) }}
            </span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
            <div>
                <p class="text-gray-500 text-xs">{{ __('traveler_verifications.field_advertisement') }}</p>
                @if($verification->advertisement)
                    <p>{{ $verification->advertisement->title }}</p>
                @else
                    <p class="text-gray-400">{{ __('traveler_verifications.field_no_advertisement') }}</p>
                @endif
            </div>

            <div>
                <p class="text-gray-500 text-xs">{{ __('traveler_verifications.field_flight_date') }}</p>
                <p>{{ $verification->flight_date?->toDateString() }}</p>
            </div>

            <div>
                <p class="text-gray-500 text-xs">{{ __('advertisements.field_origin_country') }} / {{ __('advertisements.field_origin_city') }}</p>
                <p>{{ $verification->origin_country ?? '—' }} / {{ $verification->origin_city ?? '—' }}</p>
            </div>

            <div>
                <p class="text-gray-500 text-xs">{{ __('advertisements.field_destination_country') }} / {{ __('advertisements.field_destination_city') }}</p>
                <p>{{ $verification->destination_country ?? '—' }} / {{ $verification->destination_city ?? '—' }}</p>
            </div>

            <div>
                <p class="text-gray-500 text-xs">{{ __('traveler_verifications.field_created_at') }}</p>
                <p>{{ $verification->created_at?->toDateString() }}</p>
            </div>

            @if($verification->reviewed_at)
                <div>
                    <p class="text-gray-500 text-xs">{{ __('traveler_verifications.field_reviewed_at') }}</p>
                    <p>{{ $verification->reviewed_at->toDateString() }}</p>
                </div>
            @endif

            @if($verification->isApproved())
                <div>
                    <p class="text-gray-500 text-xs">{{ __('traveler_verifications.field_due_for_expiration_from') }}</p>
                    <p class="text-amber-600">{{ $verification->flight_date->copy()->addDays(2)->toDateString() }}</p>
                </div>
            @endif
        </div>

        @if($verification->notes)
            <div>
                <p class="text-gray-500 text-xs">{{ __('traveler_verifications.field_notes') }}</p>
                <p class="text-sm">{{ $verification->notes }}</p>
            </div>
        @endif

        @if($verification->isRejected() && $verification->rejection_reason)
            <div>
                <p class="text-gray-500 text-xs">{{ __('traveler_verifications.field_rejection_reason') }}</p>
                <p class="text-sm text-red-600">{{ $verification->rejection_reason }}</p>
            </div>
        @endif
    </div>
</div>
