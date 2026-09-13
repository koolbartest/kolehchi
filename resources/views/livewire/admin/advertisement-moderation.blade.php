<div class="space-y-5 pt-4 md:pt-6">
    @php
        $statusBadge = [
            'pending_review' => ['icon' => 'clock', 'style' => 'background:#dc2626;color:#fff;border-color:#ef4444;'],
            'published' => ['icon' => 'check-circle', 'style' => 'background:#15803d;color:#fff;border-color:#22c55e;'],
            'rejected' => ['icon' => 'x-circle', 'style' => 'background:#7f1d1d;color:#fff;border-color:#ef4444;'],
            'suspended' => ['icon' => 'exclamation-triangle', 'style' => 'background:#92400e;color:#fff;border-color:#f59e0b;'],
            'expired' => ['icon' => 'no-symbol', 'style' => 'background:#334155;color:#fff;border-color:#64748b;'],
            'archived' => ['icon' => 'archive-box', 'style' => 'background:#334155;color:#fff;border-color:#64748b;'],
        ];

        $typeRowStyle = [
            'traveler' => 'background:linear-gradient(90deg,rgba(159,18,57,.22),rgba(10,26,46,.82) 32%);',
            'cargo' => 'background:linear-gradient(90deg,rgba(30,64,175,.20),rgba(10,26,46,.82) 32%);',
            'companion' => 'background:linear-gradient(90deg,rgba(6,95,70,.22),rgba(10,26,46,.82) 32%);',
        ];

        $typeBadgeStyle = [
            'traveler' => 'background:rgba(159,18,57,.58);border-color:rgba(244,114,182,.65);',
            'cargo' => 'background:rgba(15,39,71,.95);border-color:rgba(96,165,250,.50);',
            'companion' => 'background:rgba(6,78,59,.82);border-color:rgba(52,211,153,.52);',
        ];

        $typeIcon = [
            'traveler' => 'paper-airplane',
            'cargo' => 'truck',
            'companion' => 'heart',
        ];

        $sortArrow = function (string $column) use ($sortBy, $sortDirection): string {
            if ($sortBy !== $column) {
                return '↕';
            }

            return $sortDirection === 'asc' ? '↑' : '↓';
        };
    @endphp

    @if($advertisements->isEmpty())
        <div
            class="rounded-2xl border border-white/10 p-8 text-center text-base font-bold text-white/70"
            style="background:rgba(10,26,46,.78);"
        >
            {{ __('advertisements.no_results') }}
        </div>
    @else
        <div
            class="hidden md:block overflow-hidden rounded-2xl border border-white/10 shadow-xl shadow-black/10"
            style="background:rgba(10,26,46,.80); backdrop-filter:blur(18px); -webkit-backdrop-filter:blur(18px);"
        >
            <table class="w-full table-auto text-sm">
                <thead style="background:rgba(255,255,255,.10); border-bottom:1px solid rgba(255,255,255,.20);">
                    <tr class="text-white/90">
                        <th class="px-4 py-4 text-right">
                            <button
                                type="button"
                                wire:click="sort('user')"
                                class="inline-flex items-center gap-2.5 font-black text-white hover:text-violet-200 transition" style="font-size:18px;line-height:1.2;"
                            >
                                {{ __('admin.advertisements_col_owner') }}
                                <span class="font-black text-white/80" style="font-size:16px;line-height:1;">{{ $sortArrow('user') }}</span>
                            </button>
                        </th>

                        <th class="px-4 py-4 text-right">
                            <button
                                type="button"
                                wire:click="sort('route')"
                                class="inline-flex items-center gap-2.5 font-black text-white hover:text-violet-200 transition" style="font-size:18px;line-height:1.2;"
                            >
                                {{ __('admin.advertisements_col_route') }}
                                <span class="font-black text-white/80" style="font-size:16px;line-height:1;">{{ $sortArrow('route') }}</span>
                            </button>
                        </th>

                        <th class="px-4 py-4 text-right">
                            <button
                                type="button"
                                wire:click="sort('type')"
                                class="inline-flex items-center gap-2.5 font-black text-white hover:text-violet-200 transition" style="font-size:18px;line-height:1.2;"
                            >
                                {{ __('admin.advertisements_col_type') }}
                                <span class="font-black text-white/80" style="font-size:16px;line-height:1;">{{ $sortArrow('type') }}</span>
                            </button>
                        </th>

                        <th class="px-4 py-4 text-right">
                            <button
                                type="button"
                                wire:click="sort('status')"
                                class="inline-flex items-center gap-2.5 font-black text-white hover:text-violet-200 transition" style="font-size:18px;line-height:1.2;"
                            >
                                {{ __('admin.advertisements_col_status') }}
                                <span class="font-black text-white/80" style="font-size:16px;line-height:1;">{{ $sortArrow('status') }}</span>
                            </button>
                        </th>

                        <th class="px-4 py-4 text-right font-black text-white" style="font-size:18px;line-height:1.2;">
                            {{ __('admin.advertisements_col_title') }}
                        </th>

                        <th class="px-4 py-4 text-right font-black text-white" style="font-size:18px;line-height:1.2;">
                            {{ __('admin.actions') }}
                        </th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-white/10">
                    @foreach($advertisements as $advertisement)
                        @php
                            $badge = $statusBadge[$advertisement->status] ?? $statusBadge['pending_review'];
                        @endphp

                        <tr
                            wire:key="ad-mod-row-{{ $advertisement->id }}"
                            class="transition hover:brightness-110"
                            style="{{ $typeRowStyle[$advertisement->type] ?? 'background:rgba(10,26,46,.76);' }}"
                        >
                            <td class="px-3 py-2.5">
                                <div class="min-w-[150px]">
                                    <div class="text-sm font-black text-white leading-5">
                                        {{ $advertisement->user?->name ?? __('advertisements.unknown_owner') }}
                                    </div>

                                    @if($advertisement->user?->email)
                                        <div class="mt-0.5 max-w-[190px] truncate text-[11px] font-medium text-white/50">
                                            {{ $advertisement->user?->email }}
                                        </div>
                                    @endif
                                </div>
                            </td>

                            <td class="px-3 py-2.5">
                                <div dir="ltr" class="inline-flex items-center gap-1.5 whitespace-nowrap text-sm font-black text-white">
                                    <span>{{ $advertisement->origin_city ?? $advertisement->origin_country ?? '—' }}</span>
                                    <span class="text-white/40">→</span>
                                    <span>{{ $advertisement->destination_city ?? $advertisement->destination_country ?? '—' }}</span>
                                </div>

                                <div dir="ltr" class="mt-0.5 text-[10px] font-bold tracking-wide text-white/45">
                                    {{ $advertisement->origin_country ?? '—' }}
                                    →
                                    {{ $advertisement->destination_country ?? '—' }}
                                </div>
                            </td>

                            <td class="px-3 py-2.5">
                                <span
                                    class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-lg border px-2 py-1 text-xs font-black text-white"
                                    style="{{ $typeBadgeStyle[$advertisement->type] ?? 'background:rgba(15,30,50,.78);border-color:rgba(255,255,255,.12);' }}"
                                >
                                    <x-dynamic-component
                                        :component="'heroicon-o-'.($typeIcon[$advertisement->type] ?? 'truck')"
                                        class="w-4 h-4"
                                        aria-hidden="true"
                                    />
                                    {{ __('advertisements.type_'.$advertisement->type) }}
                                </span>
                            </td>

                            <td class="px-3 py-2.5">
                                <span
                                    class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2 py-1 text-[11px] font-black"
                                    style="{{ $badge['style'] }}"
                                >
                                    <x-dynamic-component
                                        :component="'heroicon-o-'.$badge['icon']"
                                        class="w-3.5 h-3.5"
                                        aria-hidden="true"
                                    />
                                    {{ __('advertisements.status_'.$advertisement->status) }}
                                </span>
                            </td>

                            <td class="px-3 py-2.5">
                                <a
                                    href="{{ route('admin.advertisements.show', $advertisement) }}"
                                    class="max-w-[210px] truncate text-xs font-semibold text-white/65"
                                    title="{{ $advertisement->title }}"
                                >
                                    {{ $advertisement->title }}
                                </a>
                            </td>

                            <td class="px-3 py-2">
                                @include(
                                    'livewire.admin.partials.advertisement-moderation-actions',
                                    ['advertisement' => $advertisement]
                                )
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="md:hidden space-y-2">
            @foreach($advertisements as $advertisement)
                @php
                    $badge = $statusBadge[$advertisement->status] ?? $statusBadge['pending_review'];
                @endphp

                <div
                    wire:key="ad-mod-card-{{ $advertisement->id }}"
                    class="rounded-xl border border-white/10 px-3 py-3"
                    style="{{ $typeRowStyle[$advertisement->type] ?? 'background:rgba(10,26,46,.80);' }}"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="truncate text-sm font-black text-white">
                                {{ $advertisement->user?->name ?? __('advertisements.unknown_owner') }}
                            </div>

                            @if($advertisement->user?->email)
                                <div class="mt-0.5 truncate text-[11px] font-medium text-white/45">
                                    {{ $advertisement->user?->email }}
                                </div>
                            @endif
                        </div>

                        <span
                            class="inline-flex shrink-0 items-center gap-1 whitespace-nowrap rounded-full border px-2 py-1 text-[10px] font-black"
                            style="{{ $badge['style'] }}"
                        >
                            {{ __('advertisements.status_'.$advertisement->status) }}
                        </span>
                    </div>

                    <div class="mt-2.5 flex items-center justify-between gap-3">
                        <div dir="ltr" class="min-w-0 truncate text-sm font-black text-white">
                            {{ $advertisement->origin_city ?? $advertisement->origin_country ?? '—' }}
                            <span class="mx-1 text-white/40">→</span>
                            {{ $advertisement->destination_city ?? $advertisement->destination_country ?? '—' }}
                        </div>

                        <span
                            class="inline-flex shrink-0 items-center gap-1 rounded-lg border px-2 py-1 text-[10px] font-black text-white"
                            style="{{ $typeBadgeStyle[$advertisement->type] ?? 'background:rgba(15,30,50,.78);border-color:rgba(255,255,255,.12);' }}"
                        >
                            {{ __('advertisements.type_'.$advertisement->type) }}
                        </span>
                    </div>

                    @if($advertisement->title)
                        <a href="{{ route('admin.advertisements.show', $advertisement) }}" class="mt-2 block truncate text-[11px] font-semibold text-white/50">
                            {{ $advertisement->title }}
                        </a>
                    @endif

                    <div class="mt-2.5 border-t border-white/10 pt-2.5">
                        @include(
                            'livewire.admin.partials.advertisement-moderation-actions',
                            ['advertisement' => $advertisement]
                        )
                    </div>
                </div>
            @endforeach
        </div>

        @if($advertisements->hasPages())
            <nav class="mt-7 flex justify-center" aria-label="Pagination">
                <div class="inline-flex items-center gap-1.5 rounded-2xl border border-white/10 bg-[#0a1a2e]/90 px-3 py-2 shadow-lg">
                    {{-- Previous --}}
                    @if($advertisements->onFirstPage())
                        <span
                            class="inline-flex h-9 w-9 items-center justify-center rounded-full text-sm font-black text-white/25"
                            aria-disabled="true"
                        >
                            ‹
                        </span>
                    @else
                        <button
                            type="button"
                            wire:click="previousPage"
                            wire:loading.attr="disabled"
                            class="inline-flex h-9 w-9 items-center justify-center rounded-full text-sm font-black text-white/70 transition hover:bg-white/10 hover:text-white disabled:opacity-40"
                            aria-label="صفحه قبل"
                        >
                            ‹
                        </button>
                    @endif

                    @php
                        $currentPage = $advertisements->currentPage();
                        $lastPage = $advertisements->lastPage();

                        $pages = collect([
                            1,
                            2,
                            $currentPage - 2,
                            $currentPage - 1,
                            $currentPage,
                            $currentPage + 1,
                            $currentPage + 2,
                            $lastPage - 1,
                            $lastPage,
                        ])
                            ->filter(fn ($page) => $page >= 1 && $page <= $lastPage)
                            ->unique()
                            ->sort()
                            ->values();

                        $previousRenderedPage = null;
                    @endphp

                    @foreach($pages as $page)
                        @if($previousRenderedPage !== null && $page - $previousRenderedPage > 1)
                            <span class="px-1 text-sm font-bold text-white/35">...</span>
                        @endif

                        @if($page === $currentPage)
                            <span
                                aria-current="page"
                                class="inline-flex h-9 min-w-9 items-center justify-center rounded-full bg-white px-3 text-sm font-black text-[#0a1a2e] shadow"
                            >
                                {{ $page }}
                            </span>
                        @else
                            <button
                                type="button"
                                wire:click="gotoPage({{ $page }})"
                                wire:loading.attr="disabled"
                                class="inline-flex h-9 min-w-9 items-center justify-center rounded-full px-3 text-sm font-black text-white/75 transition hover:bg-white/10 hover:text-white disabled:opacity-40"
                                aria-label="صفحه {{ $page }}"
                            >
                                {{ $page }}
                            </button>
                        @endif

                        @php
                            $previousRenderedPage = $page;
                        @endphp
                    @endforeach

                    {{-- Next --}}
                    @if($advertisements->hasMorePages())
                        <button
                            type="button"
                            wire:click="nextPage"
                            wire:loading.attr="disabled"
                            class="inline-flex h-9 w-9 items-center justify-center rounded-full text-sm font-black text-white/70 transition hover:bg-white/10 hover:text-white disabled:opacity-40"
                            aria-label="صفحه بعد"
                        >
                            ›
                        </button>
                    @else
                        <span
                            class="inline-flex h-9 w-9 items-center justify-center rounded-full text-sm font-black text-white/25"
                            aria-disabled="true"
                        >
                            ›
                        </span>
                    @endif
                </div>
            </nav>
        @endif
    @endif
</div>
