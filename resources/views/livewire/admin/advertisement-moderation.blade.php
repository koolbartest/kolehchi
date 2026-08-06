<div>
    <h1 class="text-xl font-bold mb-4">{{ __('admin.advertisements_title') }}</h1>

    <div class="flex flex-col gap-2 mb-4">
        <div class="flex flex-col sm:flex-row gap-2">
            <div class="flex-1">
                <label for="ad-mod-keyword" class="sr-only">{{ __('admin.advertisements_keyword_label') }}</label>
                <input
                    id="ad-mod-keyword"
                    type="text"
                    wire:model.live.debounce.400ms="keyword"
                    placeholder="{{ __('admin.advertisements_keyword_placeholder') }}"
                    class="border rounded p-2 w-full"
                >
            </div>
            <div>
                <label for="ad-mod-status" class="sr-only">{{ __('admin.advertisements_status_filter_label') }}</label>
                <select id="ad-mod-status" wire:model.live="status" class="border rounded p-2 w-full sm:w-auto">
                    <option value="">{{ __('admin.advertisements_all_statuses') }}</option>
                    <option value="pending_review">{{ __('advertisements.status_pending_review') }}</option>
                    <option value="published">{{ __('advertisements.status_published') }}</option>
                    <option value="rejected">{{ __('advertisements.status_rejected') }}</option>
                    <option value="suspended">{{ __('advertisements.status_suspended') }}</option>
                    <option value="expired">{{ __('advertisements.status_expired') }}</option>
                    <option value="archived">{{ __('advertisements.status_archived') }}</option>
                </select>
            </div>
            <div>
                <label for="ad-mod-type" class="sr-only">{{ __('admin.advertisements_type_filter_label') }}</label>
                <select id="ad-mod-type" wire:model.live="type" class="border rounded p-2 w-full sm:w-auto">
                    <option value="">{{ __('advertisements.filter_all_types') }}</option>
                    <option value="cargo">{{ __('advertisements.type_cargo') }}</option>
                    <option value="traveler">{{ __('advertisements.type_traveler') }}</option>
                    <option value="companion">{{ __('advertisements.type_companion') }}</option>
                </select>
            </div>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
            <div>
                <label for="ad-mod-origin-country" class="sr-only">{{ __('advertisements.field_origin_country') }}</label>
                <input id="ad-mod-origin-country" type="text" wire:model.live.debounce.400ms="originCountry" maxlength="2" placeholder="{{ __('advertisements.field_origin_country') }}" class="border rounded p-2 w-full">
            </div>
            <div>
                <label for="ad-mod-origin-city" class="sr-only">{{ __('advertisements.filter_origin_city') }}</label>
                <input id="ad-mod-origin-city" type="text" wire:model.live.debounce.400ms="originCity" placeholder="{{ __('advertisements.filter_origin_city') }}" class="border rounded p-2 w-full">
            </div>
            <div>
                <label for="ad-mod-destination-country" class="sr-only">{{ __('advertisements.field_destination_country') }}</label>
                <input id="ad-mod-destination-country" type="text" wire:model.live.debounce.400ms="destinationCountry" maxlength="2" placeholder="{{ __('advertisements.field_destination_country') }}" class="border rounded p-2 w-full">
            </div>
            <div>
                <label for="ad-mod-destination-city" class="sr-only">{{ __('advertisements.filter_destination_city') }}</label>
                <input id="ad-mod-destination-city" type="text" wire:model.live.debounce.400ms="destinationCity" placeholder="{{ __('advertisements.filter_destination_city') }}" class="border rounded p-2 w-full">
            </div>
        </div>

        <div>
            <button type="button" wire:click="filterPendingTravelers" class="text-xs border rounded px-2 py-1 text-brand-red">
                {{ __('admin.advertisements_pending_travelers_quick_filter') }}
            </button>
        </div>
    </div>

    @if($advertisements->isEmpty())
        <p class="text-gray-500">{{ __('advertisements.no_results') }}</p>
    @else
        {{-- نمای دسکتاپ: جدول کامل (فقط md به بالا) --}}
        <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-sm bg-white border rounded">
                <thead>
                    <tr class="border-b bg-gray-50">
                        <th scope="col" class="p-2 text-right">{{ __('admin.advertisements_col_title') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.advertisements_col_type') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.advertisements_col_status') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.advertisements_col_route') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.advertisements_col_owner') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.advertisements_col_telegram') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($advertisements as $advertisement)
                        <tr class="border-b align-top" wire:key="ad-mod-row-{{ $advertisement->id }}">
                            <td class="p-2">
                                <div class="font-bold">{{ $advertisement->title }}</div>
                                @if($advertisement->rejection_reason)
                                    <div class="text-xs text-red-600 mt-1">{{ $advertisement->rejection_reason }}</div>
                                @endif
                            </td>
                            <td class="p-2">{{ __('advertisements.type_'.$advertisement->type) }}</td>
                            <td class="p-2">{{ __('advertisements.status_'.$advertisement->status) }}</td>
                            <td class="p-2">
                                {{ $advertisement->origin_country ?? '—' }}/{{ $advertisement->origin_city ?? '—' }}
                                →
                                {{ $advertisement->destination_country ?? '—' }}/{{ $advertisement->destination_city ?? '—' }}
                            </td>
                            <td class="p-2">
                                <div>{{ $advertisement->user?->name ?? __('advertisements.unknown_owner') }}</div>
                                <div class="text-xs text-gray-500 break-all">{{ $advertisement->user?->email }}</div>
                            </td>
                            <td class="p-2">
                                @include('livewire.admin.partials.advertisement-telegram-publications', ['advertisement' => $advertisement])
                            </td>
                            <td class="p-2">
                                @include('livewire.admin.partials.advertisement-moderation-actions', ['advertisement' => $advertisement])
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- نمای موبایل: Card به‌جای جدول --}}
        <div class="md:hidden space-y-3">
            @foreach($advertisements as $advertisement)
                <div class="border rounded bg-white p-3" wire:key="ad-mod-card-{{ $advertisement->id }}">
                    <div class="flex justify-between items-start gap-2">
                        <div>
                            <p class="font-bold">{{ $advertisement->title }}</p>
                            <p class="text-xs text-gray-600">{{ __('advertisements.type_'.$advertisement->type) }}</p>
                        </div>
                        <span class="text-xs rounded px-2 py-1 bg-gray-100 whitespace-nowrap">{{ __('advertisements.status_'.$advertisement->status) }}</span>
                    </div>

                    <p class="text-xs text-gray-600 mt-2">
                        {{ $advertisement->origin_country ?? '—' }}/{{ $advertisement->origin_city ?? '—' }}
                        →
                        {{ $advertisement->destination_country ?? '—' }}/{{ $advertisement->destination_city ?? '—' }}
                    </p>

                    <p class="text-xs text-gray-600 mt-1">
                        {{ $advertisement->user?->name ?? __('advertisements.unknown_owner') }}
                        —
                        <span class="break-all">{{ $advertisement->user?->email }}</span>
                    </p>

                    @if($advertisement->rejection_reason)
                        <p class="text-xs text-red-600 mt-1">{{ $advertisement->rejection_reason }}</p>
                    @endif

                    <div class="mt-3 pt-3 border-t">
                        <p class="text-xs font-semibold text-gray-600 mb-1">{{ __('admin.advertisements_col_telegram') }}</p>
                        @include('livewire.admin.partials.advertisement-telegram-publications', ['advertisement' => $advertisement])
                    </div>

                    <div class="mt-3 pt-3 border-t">
                        @include('livewire.admin.partials.advertisement-moderation-actions', ['advertisement' => $advertisement])
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mt-4">{{ $advertisements->links() }}</div>
    @endif
</div>
