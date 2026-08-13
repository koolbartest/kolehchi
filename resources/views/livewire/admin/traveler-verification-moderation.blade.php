{{-- بازطراحی بصری صف بررسی مسافر ثبت‌نام‌شده — همان سیستم تیره/طلایی
     Admin Shell/Dashboard تأییدشده. هیچ Filter/Action/Route ای تغییر
     نکرده — فقط Markup/کلاس‌ها. --}}
<div>
    <h1 class="text-h2 md:text-h1 font-bold text-cream mb-6">{{ __('admin.traveler_verifications_title') }}</h1>

    <div class="bg-navy-surface border border-navy-border rounded-xl p-4 mb-6 space-y-3">
        <div class="flex flex-col sm:flex-row gap-3">
            <div class="flex-1">
                <label for="tv-mod-owner-search" class="sr-only">{{ __('admin.traveler_verifications_owner_search_label') }}</label>
                <input
                    id="tv-mod-owner-search"
                    type="text"
                    wire:model.live.debounce.400ms="ownerSearch"
                    placeholder="{{ __('admin.traveler_verifications_owner_search_placeholder') }}"
                    class="w-full rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2.5 text-body text-cream placeholder:text-cream/50 focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                >
            </div>
            <div>
                <label for="tv-mod-status" class="sr-only">{{ __('admin.traveler_verifications_status_filter_label') }}</label>
                <select
                    id="tv-mod-status"
                    wire:model.live="status"
                    class="w-full sm:w-auto rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                >
                    <option value="">{{ __('admin.traveler_verifications_all_statuses') }}</option>
                    <option value="pending">{{ __('traveler_verifications.status_pending') }}</option>
                    <option value="approved">{{ __('traveler_verifications.status_approved') }}</option>
                    <option value="rejected">{{ __('traveler_verifications.status_rejected') }}</option>
                    <option value="expired">{{ __('traveler_verifications.status_expired') }}</option>
                    <option value="cancelled">{{ __('traveler_verifications.status_cancelled') }}</option>
                </select>
            </div>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
            <div>
                <label for="tv-mod-origin-country" class="sr-only">{{ __('traveler_verifications.field_origin_country') }}</label>
                <input id="tv-mod-origin-country" type="text" wire:model.live.debounce.400ms="originCountry" maxlength="2" placeholder="{{ __('traveler_verifications.field_origin_country') }}" class="w-full rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2.5 text-small text-cream placeholder:text-cream/50 focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors">
            </div>
            <div>
                <label for="tv-mod-origin-city" class="sr-only">{{ __('traveler_verifications.field_origin_city') }}</label>
                <input id="tv-mod-origin-city" type="text" wire:model.live.debounce.400ms="originCity" placeholder="{{ __('traveler_verifications.field_origin_city') }}" class="w-full rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2.5 text-small text-cream placeholder:text-cream/50 focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors">
            </div>
            <div>
                <label for="tv-mod-destination-country" class="sr-only">{{ __('traveler_verifications.field_destination_country') }}</label>
                <input id="tv-mod-destination-country" type="text" wire:model.live.debounce.400ms="destinationCountry" maxlength="2" placeholder="{{ __('traveler_verifications.field_destination_country') }}" class="w-full rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2.5 text-small text-cream placeholder:text-cream/50 focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors">
            </div>
            <div>
                <label for="tv-mod-destination-city" class="sr-only">{{ __('traveler_verifications.field_destination_city') }}</label>
                <input id="tv-mod-destination-city" type="text" wire:model.live.debounce.400ms="destinationCity" placeholder="{{ __('traveler_verifications.field_destination_city') }}" class="w-full rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2.5 text-small text-cream placeholder:text-cream/50 focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors">
            </div>
        </div>

        <div class="grid grid-cols-2 gap-3 sm:w-1/2">
            <div>
                <label for="tv-mod-flight-date-from" class="sr-only">{{ __('admin.traveler_verifications_flight_date_from_label') }}</label>
                <input id="tv-mod-flight-date-from" type="date" wire:model.live="flightDateFrom" class="w-full rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2.5 text-small text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors">
            </div>
            <div>
                <label for="tv-mod-flight-date-to" class="sr-only">{{ __('admin.traveler_verifications_flight_date_to_label') }}</label>
                <input id="tv-mod-flight-date-to" type="date" wire:model.live="flightDateTo" class="w-full rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2.5 text-small text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors">
            </div>
        </div>
    </div>

    @php
        $statusBadge = function (string $status) {
            $map = [
                'pending' => ['icon' => 'clock', 'class' => 'bg-navy-surface-2 border border-gold/30 text-gold'],
                'approved' => ['icon' => 'check-circle', 'class' => 'bg-navy-surface-2 border border-navy-border text-cream'],
                'rejected' => ['icon' => 'x-circle', 'class' => 'bg-navy-surface-2 border border-navy-border text-cream/75'],
                'expired' => ['icon' => 'no-symbol', 'class' => 'bg-navy-surface-2 border border-navy-border text-cream/75'],
                'cancelled' => ['icon' => 'minus-circle', 'class' => 'bg-navy-surface-2 border border-navy-border text-cream/75'],
            ];

            return $map[$status] ?? ['icon' => 'clock', 'class' => 'bg-navy-surface-2 border border-navy-border text-cream/75'];
        };
    @endphp

    @if($verifications->isEmpty())
        <div class="bg-navy-surface border border-navy-border rounded-xl p-8 text-center text-cream/75">
            {{ __('traveler_verifications.no_results') }}
        </div>
    @else
        {{-- نمای دسکتاپ: جدول کامل (فقط md به بالا) --}}
        <div class="hidden md:block bg-navy-surface border border-navy-border rounded-xl overflow-hidden">
            <table class="w-full text-small">
                <thead>
                    <tr class="bg-navy-surface-2 text-caption text-cream/75 uppercase tracking-wide">
                        <th scope="col" class="p-3 text-right font-medium">{{ __('admin.traveler_verifications_col_owner') }}</th>
                        <th scope="col" class="p-3 text-right font-medium">{{ __('admin.traveler_verifications_col_route') }}</th>
                        <th scope="col" class="p-3 text-right font-medium">{{ __('admin.traveler_verifications_col_flight_date') }}</th>
                        <th scope="col" class="p-3 text-right font-medium">{{ __('admin.traveler_verifications_col_status') }}</th>
                        <th scope="col" class="p-3 text-right font-medium">{{ __('admin.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-navy-border">
                    @foreach($verifications as $verification)
                        @php($badge = $statusBadge($verification->status))
                        <tr class="align-top hover:bg-navy-surface-2/50 transition-colors" wire:key="tv-mod-row-{{ $verification->id }}">
                            <td class="p-3">
                                <div class="text-cream font-medium">{{ $verification->user?->name ?? __('traveler_verifications.unknown_owner') }}</div>
                                <div class="text-caption text-cream/75 break-all">{{ $verification->user?->email }}</div>
                            </td>
                            <td class="p-3 text-cream/90">
                                {{ $verification->origin_country ?? '—' }}/{{ $verification->origin_city ?? '—' }}
                                ←
                                {{ $verification->destination_country ?? '—' }}/{{ $verification->destination_city ?? '—' }}
                            </td>
                            <td class="p-3 text-cream/90">{{ $verification->flight_date?->toDateString() ?? '—' }}</td>
                            <td class="p-3">
                                <span class="inline-flex items-center gap-1.5 text-caption font-medium px-2.5 py-1 rounded-full {{ $badge['class'] }}">
                                    <x-dynamic-component :component="'heroicon-o-'.$badge['icon']" class="w-3.5 h-3.5" aria-hidden="true" />
                                    {{ __('traveler_verifications.status_'.$verification->status) }}
                                </span>
                            </td>
                            <td class="p-3">
                                <a href="{{ route('admin.traveler-verifications.show', $verification) }}" class="inline-flex items-center gap-1 min-h-11 text-gold hover:text-gold-light font-medium transition-colors">
                                    {{ __('admin.traveler_verifications_view_detail') }}
                                    <x-heroicon-o-arrow-left class="w-3.5 h-3.5" aria-hidden="true" />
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
                @php($badge = $statusBadge($verification->status))
                <div class="bg-navy-surface border border-navy-border rounded-xl p-4" wire:key="tv-mod-card-{{ $verification->id }}">
                    <div class="flex justify-between items-start gap-2">
                        <div class="min-w-0">
                            <p class="font-bold text-cream truncate">{{ $verification->user?->name ?? __('traveler_verifications.unknown_owner') }}</p>
                            <p class="text-caption text-cream/75 break-all">{{ $verification->user?->email }}</p>
                        </div>
                        <span class="inline-flex items-center gap-1.5 text-caption font-medium px-2.5 py-1 rounded-full whitespace-nowrap {{ $badge['class'] }}">
                            <x-dynamic-component :component="'heroicon-o-'.$badge['icon']" class="w-3.5 h-3.5" aria-hidden="true" />
                            {{ __('traveler_verifications.status_'.$verification->status) }}
                        </span>
                    </div>

                    <p class="flex items-center gap-1.5 text-small text-cream/90 mt-3">
                        <x-heroicon-o-map-pin class="w-4 h-4 text-cream/50 shrink-0" aria-hidden="true" />
                        {{ $verification->origin_country ?? '—' }}/{{ $verification->origin_city ?? '—' }}
                        ←
                        {{ $verification->destination_country ?? '—' }}/{{ $verification->destination_city ?? '—' }}
                    </p>

                    <p class="flex items-center gap-1.5 text-small text-cream/90 mt-1.5">
                        <x-heroicon-o-calendar class="w-4 h-4 text-cream/50 shrink-0" aria-hidden="true" />
                        {{ $verification->flight_date?->toDateString() ?? '—' }}
                    </p>

                    <div class="mt-3 pt-3 border-t border-navy-border">
                        <a href="{{ route('admin.traveler-verifications.show', $verification) }}" class="inline-flex items-center gap-1 min-h-11 text-gold hover:text-gold-light font-medium transition-colors">
                            {{ __('admin.traveler_verifications_view_detail') }}
                            <x-heroicon-o-arrow-left class="w-3.5 h-3.5" aria-hidden="true" />
                        </a>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mt-6">{{ $verifications->links() }}</div>
    @endif
</div>
