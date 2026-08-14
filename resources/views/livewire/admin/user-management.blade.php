{{-- بازطراحی بصری مدیریت کاربران — همان سیستم تیره/طلایی Admin Shell
     تأییدشده. هیچ Filter/Action/Route/Policy ای تغییر نکرده — فقط
     Markup/کلاس‌ها، بعلاوهٔ سه ستون فقط‌خواندنی تازه (تاریخ عضویت، وضعیت
     Boolean اتصال تلگرام، تعداد آگهی منتشرشدهٔ کاربر) که از داده‌های از
     قبل موجود می‌آیند — هرگز telegram_user_id/telegram_username خام. --}}
<div>
    <h1 class="text-h2 md:text-h1 font-bold text-cream mb-6">{{ __('admin.users_title') }}</h1>

    <div class="bg-navy-surface border border-navy-border rounded-xl p-4 mb-6">
        <div class="flex flex-col sm:flex-row gap-3">
            <div class="flex-1">
                <label for="user-search" class="sr-only">{{ __('admin.search_label') }}</label>
                <input
                    id="user-search"
                    type="text"
                    wire:model.live.debounce.400ms="search"
                    placeholder="{{ __('admin.search_placeholder') }}"
                    class="w-full rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2.5 text-body text-cream placeholder:text-cream/50 focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                >
            </div>
            <div>
                <label for="user-status-filter" class="sr-only">{{ __('admin.status_filter_label') }}</label>
                <select
                    id="user-status-filter"
                    wire:model.live="statusFilter"
                    class="w-full sm:w-auto rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                >
                    <option value="">{{ __('admin.all_statuses') }}</option>
                    <option value="active">{{ __('admin.user_status_active') }}</option>
                    <option value="suspended">{{ __('admin.user_status_suspended') }}</option>
                    <option value="banned">{{ __('admin.user_status_banned') }}</option>
                </select>
            </div>
        </div>
    </div>

    @php
        $statusBadge = [
            'active' => ['icon' => 'check-circle', 'class' => 'bg-navy-surface-2 border border-navy-border text-cream'],
            'suspended' => ['icon' => 'clock', 'class' => 'bg-navy-surface-2 border border-gold/30 text-gold'],
            'banned' => ['icon' => 'no-symbol', 'class' => 'bg-navy-surface-2 border border-danger/40 text-danger'],
        ];
    @endphp

    {{-- نمای دسکتاپ: جدول کامل (فقط md به بالا) --}}
    <div class="hidden md:block bg-navy-surface border border-navy-border rounded-xl overflow-hidden">
        <table class="w-full text-small">
            <thead>
                <tr class="bg-navy-surface-2 text-caption text-cream/75 uppercase tracking-wide">
                    <th scope="col" class="p-3 text-right font-medium">{{ __('admin.name') }}</th>
                    <th scope="col" class="p-3 text-right font-medium">{{ __('admin.status') }}</th>
                    <th scope="col" class="p-3 text-right font-medium">{{ __('admin.col_joined') }}</th>
                    <th scope="col" class="p-3 text-right font-medium">{{ __('admin.col_telegram') }}</th>
                    <th scope="col" class="p-3 text-right font-medium">{{ __('admin.col_published_ads') }}</th>
                    <th scope="col" class="p-3 text-right font-medium">{{ __('admin.roles') }}</th>
                    <th scope="col" class="p-3 text-right font-medium">{{ __('admin.actions') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-navy-border">
                @foreach($users as $user)
                    @php($badge = $statusBadge[$user->status] ?? $statusBadge['active'])
                    @php($telegramConnected = filled($user->telegram_user_id))
                    <tr class="align-top hover:bg-navy-surface-2/50 transition-colors" wire:key="user-row-{{ $user->id }}">
                        <td class="p-3">
                            <div class="text-cream font-medium">{{ $user->name }}</div>
                            <div class="text-caption text-cream/75 break-all">{{ $user->email }}</div>
                        </td>
                        <td class="p-3">
                            <span class="inline-flex items-center gap-1.5 text-caption font-medium px-2.5 py-1 rounded-full whitespace-nowrap {{ $badge['class'] }}">
                                <x-dynamic-component :component="'heroicon-o-'.$badge['icon']" class="w-3.5 h-3.5 shrink-0" width="14" height="14" aria-hidden="true" />
                                {{ __('admin.user_status_'.$user->status) }}
                            </span>
                        </td>
                        <td class="p-3 text-cream/90">{{ $user->created_at?->format('Y-m-d') ?? '—' }}</td>
                        <td class="p-3">
                            @if($telegramConnected)
                                <span class="inline-flex items-center gap-1.5 text-caption font-medium px-2.5 py-1 rounded-full bg-navy-surface-2 border border-gold/30 text-gold whitespace-nowrap">
                                    <x-heroicon-o-paper-airplane class="w-3.5 h-3.5 shrink-0" width="14" height="14" aria-hidden="true" />
                                    {{ __('admin.telegram_connected') }}
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1.5 text-caption font-medium px-2.5 py-1 rounded-full bg-navy-surface-2 border border-navy-border text-cream/75 whitespace-nowrap">
                                    <span class="w-1.5 h-1.5 rounded-full bg-cream/40 shrink-0" aria-hidden="true"></span>
                                    {{ __('admin.telegram_not_connected') }}
                                </span>
                            @endif
                        </td>
                        <td class="p-3 text-cream/90">{{ $publishedAdvertisementCounts[$user->id] ?? 0 }}</td>
                        <td class="p-3 text-cream/90">{{ $user->getRoleNames()->implode(', ') ?: '—' }}</td>
                        <td class="p-3">
                            @include('livewire.admin.partials.user-row-actions', ['user' => $user, 'grantableRoles' => $this->grantableRolesFor($user)])
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- نمای موبایل: Card به‌جای جدول --}}
    <div class="md:hidden space-y-3">
        @foreach($users as $user)
            @php($badge = $statusBadge[$user->status] ?? $statusBadge['active'])
            @php($telegramConnected = filled($user->telegram_user_id))
            <div class="bg-navy-surface border border-navy-border rounded-xl p-4" wire:key="user-card-{{ $user->id }}">
                <div class="flex justify-between items-start gap-2">
                    <div class="min-w-0">
                        <p class="font-bold text-cream truncate">{{ $user->name }}</p>
                        <p class="text-caption text-cream/75 break-all">{{ $user->email }}</p>
                    </div>
                    <span class="inline-flex items-center gap-1.5 text-caption font-medium px-2.5 py-1 rounded-full whitespace-nowrap {{ $badge['class'] }}">
                        <x-dynamic-component :component="'heroicon-o-'.$badge['icon']" class="w-3.5 h-3.5 shrink-0" width="14" height="14" aria-hidden="true" />
                        {{ __('admin.user_status_'.$user->status) }}
                    </span>
                </div>

                <div class="flex flex-wrap items-center gap-2 mt-3">
                    <span class="inline-flex items-center gap-1.5 text-caption text-cream/75">
                        <x-heroicon-o-calendar class="w-3.5 h-3.5 shrink-0" width="14" height="14" aria-hidden="true" />
                        {{ $user->created_at?->format('Y-m-d') ?? '—' }}
                    </span>

                    @if($telegramConnected)
                        <span class="inline-flex items-center gap-1.5 text-caption font-medium px-2 py-0.5 rounded-full bg-navy-surface-2 border border-gold/30 text-gold">
                            <x-heroicon-o-paper-airplane class="w-3 h-3 shrink-0" width="12" height="12" aria-hidden="true" />
                            {{ __('admin.telegram_connected') }}
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1.5 text-caption font-medium px-2 py-0.5 rounded-full bg-navy-surface-2 border border-navy-border text-cream/75">
                            <span class="w-1.5 h-1.5 rounded-full bg-cream/40 shrink-0" aria-hidden="true"></span>
                            {{ __('admin.telegram_not_connected') }}
                        </span>
                    @endif

                    <span class="inline-flex items-center gap-1.5 text-caption text-cream/75">
                        <x-heroicon-o-rectangle-stack class="w-3.5 h-3.5 shrink-0" width="14" height="14" aria-hidden="true" />
                        {{ __('admin.col_published_ads') }}: {{ $publishedAdvertisementCounts[$user->id] ?? 0 }}
                    </span>
                </div>

                <p class="text-caption text-cream/75 mt-2">{{ __('admin.roles') }}: {{ $user->getRoleNames()->implode(', ') ?: '—' }}</p>

                <div class="mt-3 pt-3 border-t border-navy-border">
                    @include('livewire.admin.partials.user-row-actions', ['user' => $user, 'grantableRoles' => $this->grantableRolesFor($user)])
                </div>
            </div>
        @endforeach
    </div>

    <div class="mt-6">{{ $users->links() }}</div>
</div>
