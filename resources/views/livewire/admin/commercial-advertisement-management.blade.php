<div>
    <div class="flex items-center justify-between mb-4">
        <h1 class="text-xl font-bold">{{ __('admin.commercial_advertisements_title') }}</h1>
        @can('create', \App\Models\CommercialAdvertisement::class)
            <a href="{{ route('admin.commercial-advertisements.create') }}" class="inline-flex items-center justify-center min-h-11 bg-brand-red text-white rounded p-2 px-4 text-sm">
                {{ __('admin.commercial_advertisements_create_link') }}
            </a>
        @endcan
    </div>

    <div class="flex flex-col sm:flex-row gap-2 mb-4">
        <div>
            <label for="ca-mgmt-status" class="sr-only">{{ __('admin.commercial_advertisements_status_filter_label') }}</label>
            <select id="ca-mgmt-status" wire:model.live="status" class="border rounded p-2 w-full sm:w-auto">
                <option value="">{{ __('admin.commercial_advertisements_all_statuses') }}</option>
                <option value="active">{{ __('admin.commercial_advertisements_status_active') }}</option>
                <option value="paused">{{ __('admin.commercial_advertisements_status_paused') }}</option>
                <option value="expired">{{ __('admin.commercial_advertisements_status_expired') }}</option>
            </select>
        </div>
        <div>
            <label for="ca-mgmt-placement" class="sr-only">{{ __('admin.commercial_advertisements_placement_filter_label') }}</label>
            <select id="ca-mgmt-placement" wire:model.live="placement" class="border rounded p-2 w-full sm:w-auto">
                <option value="">{{ __('admin.commercial_advertisements_all_placements') }}</option>
                <option value="home_banner">{{ __('admin.commercial_advertisements_placement_home_banner') }}</option>
                <option value="search_banner">{{ __('admin.commercial_advertisements_placement_search_banner') }}</option>
                <option value="cargo_listing">{{ __('admin.commercial_advertisements_placement_cargo_listing') }}</option>
                <option value="traveler_listing">{{ __('admin.commercial_advertisements_placement_traveler_listing') }}</option>
                <option value="companion_listing">{{ __('admin.commercial_advertisements_placement_companion_listing') }}</option>
            </select>
        </div>
        <div>
            <label for="ca-mgmt-type" class="sr-only">{{ __('admin.commercial_advertisements_type_filter_label') }}</label>
            <select id="ca-mgmt-type" wire:model.live="type" class="border rounded p-2 w-full sm:w-auto">
                <option value="">{{ __('admin.commercial_advertisements_all_types') }}</option>
                <option value="text">{{ __('admin.commercial_advertisements_type_text') }}</option>
                <option value="banner">{{ __('admin.commercial_advertisements_type_banner') }}</option>
            </select>
        </div>
    </div>

    @if($commercialAdvertisements->isEmpty())
        <p class="text-gray-500">{{ __('admin.commercial_advertisements_empty') }}</p>
    @else
        {{-- Desktop view: full table (md and up) --}}
        <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-sm bg-white border rounded">
                <thead>
                    <tr class="border-b bg-gray-50">
                        <th scope="col" class="p-2 text-right">{{ __('admin.commercial_advertisements_col_title') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.commercial_advertisements_col_type') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.commercial_advertisements_col_placement') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.commercial_advertisements_col_status') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.commercial_advertisements_col_window') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.commercial_advertisements_col_rotation_weight') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.commercial_advertisements_col_created_by') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($commercialAdvertisements as $commercialAdvertisement)
                        <tr class="border-b align-top" wire:key="ca-mgmt-row-{{ $commercialAdvertisement->id }}">
                            <td class="p-2 font-bold">{{ $commercialAdvertisement->title }}</td>
                            <td class="p-2">{{ __('admin.commercial_advertisements_type_'.$commercialAdvertisement->type->value) }}</td>
                            <td class="p-2">{{ __('admin.commercial_advertisements_placement_'.$commercialAdvertisement->placement->value) }}</td>
                            <td class="p-2">{{ __('admin.commercial_advertisements_status_'.$commercialAdvertisement->status->value) }}</td>
                            <td class="p-2">{{ $commercialAdvertisement->starts_at->toDateString() }} – {{ $commercialAdvertisement->ends_at->toDateString() }}</td>
                            <td class="p-2">{{ $commercialAdvertisement->rotation_weight }}</td>
                            <td class="p-2">{{ $commercialAdvertisement->creator?->name ?? '—' }}</td>
                            <td class="p-2">
                                <div class="flex flex-wrap gap-2 items-start">
                                    @can('update', $commercialAdvertisement)
                                        <a href="{{ route('admin.commercial-advertisements.edit', $commercialAdvertisement) }}" class="inline-flex items-center min-h-11 text-brand-red text-sm">
                                            {{ __('admin.commercial_advertisements_edit_link') }}
                                        </a>
                                    @endcan
                                    @include('livewire.admin.partials.commercial-advertisement-actions', ['commercialAdvertisement' => $commercialAdvertisement])
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- Mobile view: cards instead of a table --}}
        <div class="md:hidden space-y-3">
            @foreach($commercialAdvertisements as $commercialAdvertisement)
                <div class="border rounded bg-white p-3" wire:key="ca-mgmt-card-{{ $commercialAdvertisement->id }}">
                    <div class="flex justify-between items-start gap-2">
                        <div>
                            <p class="font-bold">{{ $commercialAdvertisement->title }}</p>
                            <p class="text-xs text-gray-600">
                                {{ __('admin.commercial_advertisements_type_'.$commercialAdvertisement->type->value) }}
                                —
                                {{ __('admin.commercial_advertisements_placement_'.$commercialAdvertisement->placement->value) }}
                            </p>
                        </div>
                        <span class="text-xs rounded px-2 py-1 bg-gray-100 whitespace-nowrap">{{ __('admin.commercial_advertisements_status_'.$commercialAdvertisement->status->value) }}</span>
                    </div>

                    <p class="text-xs text-gray-600 mt-2">
                        {{ $commercialAdvertisement->starts_at->toDateString() }} – {{ $commercialAdvertisement->ends_at->toDateString() }}
                    </p>

                    <p class="text-xs text-gray-600 mt-1">
                        {{ __('admin.commercial_advertisements_col_rotation_weight') }}: {{ $commercialAdvertisement->rotation_weight }}
                        —
                        {{ $commercialAdvertisement->creator?->name ?? '—' }}
                    </p>

                    <div class="mt-3 pt-3 border-t flex flex-wrap gap-2 items-start">
                        @can('update', $commercialAdvertisement)
                            <a href="{{ route('admin.commercial-advertisements.edit', $commercialAdvertisement) }}" class="inline-flex items-center min-h-11 text-brand-red text-sm">
                                {{ __('admin.commercial_advertisements_edit_link') }}
                            </a>
                        @endcan
                        @include('livewire.admin.partials.commercial-advertisement-actions', ['commercialAdvertisement' => $commercialAdvertisement])
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mt-4">{{ $commercialAdvertisements->links() }}</div>
    @endif
</div>
