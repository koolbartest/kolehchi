@component('layouts.app', ['title' => __('common.nav_dashboard')])
    @php
        $user = auth()->user();

        $statusStyles = match ($user->status) {
            \App\Models\User::STATUS_ACTIVE => 'bg-success-surface text-success',
            \App\Models\User::STATUS_SUSPENDED => 'bg-warning-surface text-warning',
            \App\Models\User::STATUS_BANNED => 'bg-danger-surface text-danger',
            default => 'bg-info-surface text-info',
        };

        $quickLinks = [
            ['route' => 'advertisements.mine', 'label' => __('common.nav_my_advertisements'), 'icon' => 'archive-box'],
            ['route' => 'traveler-verifications.mine', 'label' => __('common.nav_my_traveler_verifications'), 'icon' => 'identification'],
            ['route' => 'contact-requests.received', 'label' => __('common.nav_received_contact_requests'), 'icon' => 'inbox-arrow-down'],
            ['route' => 'contact-requests.sent', 'label' => __('common.nav_sent_contact_requests'), 'icon' => 'paper-airplane'],
            ['route' => 'interactions.mine', 'label' => __('common.nav_my_interactions'), 'icon' => 'chat-bubble-left-right'],
            ['route' => 'profile.edit', 'label' => __('common.nav_profile'), 'icon' => 'user-circle'],
        ];
    @endphp

    <h1 class="text-h2 font-bold mb-6">{{ __('common.welcome', ['name' => $user->name]) }}</h1>

    <div class="space-y-6">
        <x-card>
            <x-slot:header>
                <h2 class="text-small font-semibold text-text-muted uppercase tracking-wide">
                    {{ __('common.dashboard_account_heading') }}
                </h2>
            </x-slot:header>

            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <dt class="text-caption text-text-muted">{{ __('common.account_status_label') }}</dt>
                    <dd class="mt-1">
                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-small font-medium {{ $statusStyles }}">
                            {{ __('common.status_'.$user->status) }}
                        </span>
                    </dd>
                </div>
                <div>
                    <dt class="text-caption text-text-muted">{{ __('common.email_verified_label') }}</dt>
                    <dd class="mt-1 text-body font-medium text-text">
                        {{ $user->hasVerifiedEmail() ? __('common.yes') : __('common.no') }}
                    </dd>
                </div>
            </dl>
        </x-card>

        <section aria-labelledby="dashboard-quick-actions-heading">
            <h2 id="dashboard-quick-actions-heading" class="text-small font-semibold text-text-muted uppercase tracking-wide mb-3">
                {{ __('common.dashboard_quick_actions_heading') }}
            </h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                @foreach ($quickLinks as $link)
                    <a
                        href="{{ route($link['route']) }}"
                        wire:navigate
                        class="block rounded-lg focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-red"
                    >
                        <x-card padding="sm" class="h-full flex items-center gap-3 hover:border-brand-red transition-colors">
                            <span class="shrink-0 flex items-center justify-center w-10 h-10 rounded-full bg-surface-alt text-brand-red">
                                <x-dynamic-component :component="'heroicon-o-'.$link['icon']" class="w-5 h-5" aria-hidden="true" />
                            </span>
                            <span class="text-small font-medium text-text">{{ $link['label'] }}</span>
                        </x-card>
                    </a>
                @endforeach
            </div>
        </section>
    </div>
@endcomponent
