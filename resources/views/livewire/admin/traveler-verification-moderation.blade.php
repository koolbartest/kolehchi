<div>
    <h1 class="text-xl font-bold mb-4">{{ __('admin.traveler_verifications_title') }}</h1>

    <div class="flex flex-col gap-2 mb-4">
        <div class="flex flex-col sm:flex-row gap-2">
            <div class="flex-1">
                <label for="tv-mod-owner-search" class="sr-only">{{ __('admin.traveler_verifications_owner_search_label') }}</label>
                <input
                    id="tv-mod-owner-search"
                    type="text"
                    wire:model.live.debounce.400ms="ownerSearch"
                    placeholder="{{ __('admin.traveler_verifications_owner_search_placeholder') }}"
                    class="border rounded p-2 w-full"
                >
            </div>
            <div>
                <label for="tv-mod-status" class="sr-only">{{ __('admin.traveler_verifications_status_filter_label') }}</label>
                <select id="tv-mod-status" wire:model.live="status" class="border rounded p-2 w-full sm:w-auto">
                    <option value="">{{ __('admin.traveler_verifications_all_statuses') }}</option>
                    <option value="pending">{{ __('traveler_verifications.status_pending') }}</option>
                    <option value="approved">{{ __('traveler_verifications.status_approved') }}</option>
                    <option value="rejected">{{ __('traveler_verifications.status_rejected') }}</option>
                    <option value="expired">{{ __('traveler_verifications.status_expired') }}</option>
                    <option value="cancelled">{{ __('traveler_verifications.status_cancelled') }}</option>
                </select>
            </div>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
            <div>
                <label for="tv-mod-origin-country" class="sr-only">{{ __('traveler_verifications.field_origin_country') }}</label>
                <input id="tv-mod-origin-country" type="text" wire:model.live.debounce.400ms="originCountry" maxlength="2" placeholder="{{ __('traveler_verifications.field_origin_country') }}" class="border rounded p-2 w-full">
            </div>
            <div>
                <label for="tv-mod-origin-city" class="sr-only">{{ __('traveler_verifications.field_origin_city') }}</label>
                <input id="tv-mod-origin-city" type="text" wire:model.live.debounce.400ms="originCity" placeholder="{{ __('traveler_verifications.field_origin_city') }}" class="border rounded p-2 w-full">
            </div>
            <div>
                <label for="tv-mod-destination-country" class="sr-only">{{ __('traveler_verifications.field_destination_country') }}</label>
                <input id="tv-mod-destination-country" type="text" wire:model.live.debounce.400ms="destinationCountry" maxlength="2" placeholder="{{ __('traveler_verifications.field_destination_country') }}" class="border rounded p-2 w-full">
            </div>
            <div>
                <label for="tv-mod-destination-city" class="sr-only">{{ __('traveler_verifications.field_destination_city') }}</label>
                <input id="tv-mod-destination-city" type="text" wire:model.live.debounce.400ms="destinationCity" placeholder="{{ __('traveler_verifications.field_destination_city') }}" class="border rounded p-2 w-full">
            </div>
        </div>

        <div class="grid grid-cols-2 gap-2 sm:w-1/2">
            <div>
                <label for="tv-mod-flight-date-from" class="sr-only">{{ __('admin.traveler_verifications_flight_date_from_label') }}</label>
                <input id="tv-mod-flight-date-from" type="date" wire:model.live="flightDateFrom" class="border rounded p-2 w-full">
            </div>
            <div>
                <label for="tv-mod-flight-date-to" class="sr-only">{{ __('admin.traveler_verifications_flight_date_to_label') }}</label>
                <input id="tv-mod-flight-date-to" type="date" wire:model.live="flightDateTo" class="border rounded p-2 w-full">
            </div>
        </div>
    </div>

    @if($verifications->isEmpty())
        <p class="text-gray-500">{{ __('traveler_verifications.no_results') }}</p>
    @else
        {{-- نمای دسکتاپ: جدول کامل (فقط md به بالا) --}}
        <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-sm bg-white border rounded">
                <thead>
                    <tr class="border-b bg-gray-50">
                        <th scope="col" class="p-2 text-right">{{ __('admin.traveler_verifications_col_owner') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.traveler_verifications_col_route') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.traveler_verifications_col_flight_date') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.traveler_verifications_col_status') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($verifications as $verification)
                        <tr class="border-b align-top" wire:key="tv-mod-row-{{ $verification->id }}">
                            <td class="p-2">
                                <div>{{ $verification->user?->name ?? __('traveler_verifications.unknown_owner') }}</div>
                                <div class="text-xs text-gray-500 break-all">{{ $verification->user?->email }}</div>
                            </td>
                            <td class="p-2">
                                {{ $verification->origin_country ?? '—' }}/{{ $verification->origin_city ?? '—' }}
                                →
                                {{ $verification->destination_country ?? '—' }}/{{ $verification->destination_city ?? '—' }}
                            </td>
                            <td class="p-2">{{ $verification->flight_date?->toDateString() }}</td>
                            <td class="p-2">
                                <span class="text-xs font-semibold px-2 py-1 rounded bg-gray-100">{{ __('traveler_verifications.status_'.$verification->status) }}</span>
                            </td>
                            <td class="p-2">
                                <a href="{{ route('admin.traveler-verifications.show', $verification) }}" class="inline-flex items-center min-h-11 text-brand-red text-sm">
                                    {{ __('admin.traveler_verifications_view_detail') }}
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- نمای موبایل: Card به‌جای جدول --}}
        <div class="md:hidden space-y-3">
            @foreach($verifications as $verification)
                <div class="border rounded bg-white p-3" wire:key="tv-mod-card-{{ $verification->id }}">
                    <div class="flex justify-between items-start gap-2">
                        <div>
                            <p class="font-bold">{{ $verification->user?->name ?? __('traveler_verifications.unknown_owner') }}</p>
                            <p class="text-xs text-gray-600 break-all">{{ $verification->user?->email }}</p>
                        </div>
                        <span class="text-xs rounded px-2 py-1 bg-gray-100 whitespace-nowrap">{{ __('traveler_verifications.status_'.$verification->status) }}</span>
                    </div>

                    <p class="text-xs text-gray-600 mt-2">
                        {{ $verification->origin_country ?? '—' }}/{{ $verification->origin_city ?? '—' }}
                        →
                        {{ $verification->destination_country ?? '—' }}/{{ $verification->destination_city ?? '—' }}
                    </p>

                    <p class="text-xs text-gray-600 mt-1">{{ $verification->flight_date?->toDateString() }}</p>

                    <div class="mt-3 pt-3 border-t">
                        <a href="{{ route('admin.traveler-verifications.show', $verification) }}" class="inline-flex items-center min-h-11 text-brand-red text-sm">
                            {{ __('admin.traveler_verifications_view_detail') }}
                        </a>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mt-4">{{ $verifications->links() }}</div>
    @endif
</div>
