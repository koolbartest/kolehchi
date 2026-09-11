{{-- بازطراحی بصری صف مدیریت آگهی‌ها — همان سیستم تیره/طلایی Admin Shell
     تأییدشده. Filter همچنان همین‌جا و درون‌خطی است؛ اما هر عنوان آگهی اکنون
     به صفحهٔ Detail/Review جداگانه (admin.advertisements.show) لینک می‌شود —
     Kolehchi traveler-review، دقیقاً همان الگوی Traveler Verification
     (List + Detail) — بدون تغییر در خود اقدامات درون‌خطی این صف. --}}
<div>
    <h1 class="text-h2 md:text-h1 font-bold text-cream mb-6">{{ __('admin.advertisements_title') }}</h1>

    <div class="bg-navy-surface border border-navy-border rounded-xl p-4 mb-6 space-y-3">
        <div class="flex flex-col sm:flex-row gap-3">
            <div class="flex-1">
                <label for="ad-mod-keyword" class="sr-only">{{ __('admin.advertisements_keyword_label') }}</label>
                <input
                    id="ad-mod-keyword"
                    type="text"
                    wire:model.live.debounce.400ms="keyword"
                    placeholder="{{ __('admin.advertisements_keyword_placeholder') }}"
                    class="w-full rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2.5 text-body text-cream placeholder:text-cream/50 focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                >
            </div>
            <div>
                <label for="ad-mod-status" class="sr-only">{{ __('admin.advertisements_status_filter_label') }}</label>
                <select id="ad-mod-status" wire:model.live="status" class="w-full sm:w-auto rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors">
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
                <select id="ad-mod-type" wire:model.live="type" class="w-full sm:w-auto rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors">
                    <option value="">{{ __('advertisements.filter_all_types') }}</option>
                    <option value="cargo">{{ __('advertisements.type_cargo') }}</option>
                    <option value="traveler">{{ __('advertisements.type_traveler') }}</option>
                    <option value="companion">{{ __('advertisements.type_companion') }}</option>
                </select>
            </div>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
            <div>
                <label for="ad-mod-origin-country" class="sr-only">{{ __('advertisements.field_origin_country') }}</label>
                <input id="ad-mod-origin-country" type="text" wire:model.live.debounce.400ms="originCountry" maxlength="2" placeholder="{{ __('advertisements.field_origin_country') }}" class="w-full rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2.5 text-small text-cream placeholder:text-cream/50 focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors">
            </div>
            <div>
                <label for="ad-mod-origin-city" class="sr-only">{{ __('advertisements.filter_origin_city') }}</label>
                <input id="ad-mod-origin-city" type="text" wire:model.live.debounce.400ms="originCity" placeholder="{{ __('advertisements.filter_origin_city') }}" class="w-full rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2.5 text-small text-cream placeholder:text-cream/50 focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors">
            </div>
            <div>
                <label for="ad-mod-destination-country" class="sr-only">{{ __('advertisements.field_destination_country') }}</label>
                <input id="ad-mod-destination-country" type="text" wire:model.live.debounce.400ms="destinationCountry" maxlength="2" placeholder="{{ __('advertisements.field_destination_country') }}" class="w-full rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2.5 text-small text-cream placeholder:text-cream/50 focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors">
            </div>
            <div>
                <label for="ad-mod-destination-city" class="sr-only">{{ __('advertisements.filter_destination_city') }}</label>
                <input id="ad-mod-destination-city" type="text" wire:model.live.debounce.400ms="destinationCity" placeholder="{{ __('advertisements.filter_destination_city') }}" class="w-full rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2.5 text-small text-cream placeholder:text-cream/50 focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors">
            </div>
        </div>

        <div>
            <button type="button" wire:click="filterPendingTravelers" class="inline-flex items-center gap-1.5 text-caption font-medium border border-gold/30 rounded-lg px-3 py-1.5 text-gold hover:bg-navy-surface-2 transition-colors">
                <x-heroicon-o-shield-check class="w-3.5 h-3.5 shrink-0" width="14" height="14" aria-hidden="true" />
                {{ __('admin.advertisements_pending_travelers_quick_filter') }}
            </button>
        </div>
    </div>

    @php
        $typeBadge = [
            'cargo' => 'truck',
            'traveler' => 'paper-airplane',
            'companion' => 'heart',
        ];
        $statusBadge = [
            'pending_review' => ['icon' => 'clock', 'class' => 'bg-navy-surface-2 border border-gold/30 text-gold'],
            'published' => ['icon' => 'check-circle', 'class' => 'bg-navy-surface-2 border border-navy-border text-cream'],
            'rejected' => ['icon' => 'x-circle', 'class' => 'bg-navy-surface-2 border border-danger/40 text-danger'],
            'suspended' => ['icon' => 'exclamation-triangle', 'class' => 'bg-navy-surface-2 border border-gold/30 text-gold'],
            'expired' => ['icon' => 'no-symbol', 'class' => 'bg-navy-surface-2 border border-navy-border text-cream/75'],
            'archived' => ['icon' => 'archive-box', 'class' => 'bg-navy-surface-2 border border-navy-border text-cream/75'],
        ];
    @endphp

    @if($advertisements->isEmpty())
        <div class="bg-navy-surface border border-navy-border rounded-xl p-8 text-center text-cream/75">
            {{ __('advertisements.no_results') }}
        </div>
    @else
        {{-- نمای دسکتاپ: جدول کامل (فقط md به بالا) --}}
        <div class="hidden md:block bg-navy-surface border border-navy-border rounded-xl overflow-hidden">
            <table class="w-full text-small">
                <thead>
                    <tr class="bg-navy-surface-2 text-caption text-cream/75 uppercase tracking-wide">
                        <th scope="col" class="p-3 text-right font-medium">{{ __('admin.advertisements_col_title') }}</th>
                        <th scope="col" class="p-3 text-right font-medium">{{ __('admin.advertisements_col_type') }}</th>
                        <th scope="col" class="p-3 text-right font-medium">{{ __('admin.advertisements_col_status') }}</th>
                        <th scope="col" class="p-3 text-right font-medium">{{ __('admin.advertisements_col_route') }}</th>
                        <th scope="col" class="p-3 text-right font-medium">{{ __('admin.advertisements_col_owner') }}</th>
                        <th scope="col" class="p-3 text-right font-medium">{{ __('admin.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-navy-border">
                    @foreach($advertisements as $advertisement)
                        @php($badge = $statusBadge[$advertisement->status] ?? $statusBadge['pending_review'])
                        <tr class="align-top hover:bg-navy-surface-2/50 transition-colors" wire:key="ad-mod-row-{{ $advertisement->id }}">
                            <td class="p-3">
                                <a href="{{ route('admin.advertisements.show', $advertisement) }}" class="text-cream font-medium hover:text-gold transition-colors">{{ $advertisement->title }}</a>
                                @if($advertisement->travel_date)
                                    <div class="flex items-center gap-1 text-caption text-cream/75 mt-1">
                                        <x-heroicon-o-calendar class="w-3 h-3 shrink-0" width="12" height="12" aria-hidden="true" />
                                        {{ $advertisement->travel_date->toDateString() }}
                                    </div>
                                @endif
                                @if($advertisement->rejection_reason)
                                    <div class="text-caption text-danger mt-1">{{ $advertisement->rejection_reason }}</div>
                                @endif
                            </td>
                            <td class="p-3">
                                <span class="inline-flex items-center gap-1.5 text-cream/90">
                                    <x-dynamic-component :component="'heroicon-o-'.($typeBadge[$advertisement->type] ?? 'truck')" class="w-3.5 h-3.5 shrink-0" width="14" height="14" aria-hidden="true" />
                                    {{ __('advertisements.type_'.$advertisement->type) }}
                                </span>
                            </td>
                            <td class="p-3">
                                <span class="inline-flex items-center gap-1.5 text-caption font-medium px-2.5 py-1 rounded-full whitespace-nowrap {{ $badge['class'] }}">
                                    <x-dynamic-component :component="'heroicon-o-'.$badge['icon']" class="w-3.5 h-3.5 shrink-0" width="14" height="14" aria-hidden="true" />
                                    {{ __('advertisements.status_'.$advertisement->status) }}
                                </span>
                            </td>
                            <td class="p-3 text-cream/90">
                                {{ $advertisement->origin_country ?? '—' }}/{{ $advertisement->origin_city ?? '—' }}
                                ←
                                {{ $advertisement->destination_country ?? '—' }}/{{ $advertisement->destination_city ?? '—' }}
                            </td>
                            <td class="p-3">
                                <div class="text-cream">{{ $advertisement->user?->name ?? __('advertisements.unknown_owner') }}</div>
                                <div class="text-caption text-cream/75 break-all">{{ $advertisement->user?->email }}</div>
                            </td>
                            <td class="p-3">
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
                @php($badge = $statusBadge[$advertisement->status] ?? $statusBadge['pending_review'])
                <div class="bg-navy-surface border border-navy-border rounded-xl p-4" wire:key="ad-mod-card-{{ $advertisement->id }}">
                    <div class="flex justify-between items-start gap-2">
                        <div class="min-w-0">
                            <a href="{{ route('admin.advertisements.show', $advertisement) }}" class="font-bold text-cream truncate hover:text-gold transition-colors block">{{ $advertisement->title }}</a>
                            <p class="flex items-center gap-1.5 text-caption text-cream/75 mt-0.5">
                                <x-dynamic-component :component="'heroicon-o-'.($typeBadge[$advertisement->type] ?? 'truck')" class="w-3.5 h-3.5 shrink-0" width="14" height="14" aria-hidden="true" />
                                {{ __('advertisements.type_'.$advertisement->type) }}
                            </p>
                        </div>
                        <span class="inline-flex items-center gap-1.5 text-caption font-medium px-2.5 py-1 rounded-full whitespace-nowrap {{ $badge['class'] }}">
                            <x-dynamic-component :component="'heroicon-o-'.$badge['icon']" class="w-3.5 h-3.5 shrink-0" width="14" height="14" aria-hidden="true" />
                            {{ __('advertisements.status_'.$advertisement->status) }}
                        </span>
                    </div>

                    <p class="flex items-center gap-1.5 text-small text-cream/90 mt-3">
                        <x-heroicon-o-map-pin class="w-4 h-4 text-cream/50 shrink-0" width="16" height="16" aria-hidden="true" />
                        {{ $advertisement->origin_country ?? '—' }}/{{ $advertisement->origin_city ?? '—' }}
                        ←
                        {{ $advertisement->destination_country ?? '—' }}/{{ $advertisement->destination_city ?? '—' }}
                    </p>

                    @if($advertisement->travel_date)
                        <p class="flex items-center gap-1.5 text-small text-cream/90 mt-1.5">
                            <x-heroicon-o-calendar class="w-4 h-4 text-cream/50 shrink-0" width="16" height="16" aria-hidden="true" />
                            {{ $advertisement->travel_date->toDateString() }}
                        </p>
                    @endif

                    <p class="text-caption text-cream/75 mt-2">
                        {{ $advertisement->user?->name ?? __('advertisements.unknown_owner') }}
                        —
                        <span class="break-all">{{ $advertisement->user?->email }}</span>
                    </p>

                    @if($advertisement->rejection_reason)
                        <p class="text-caption text-danger mt-1">{{ $advertisement->rejection_reason }}</p>
                    @endif

                    <div class="mt-3 pt-3 border-t border-navy-border">
                        @include('livewire.admin.partials.advertisement-moderation-actions', ['advertisement' => $advertisement])
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mt-6">{{ $advertisements->links() }}</div>
    @endif
</div>
