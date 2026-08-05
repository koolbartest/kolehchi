<div>
    {{-- Hero --}}
    <section aria-labelledby="hero-heading" class="text-center py-10 md:py-16">
        <h1 id="hero-heading" class="text-display font-bold text-brand-red mb-3">
            {{ __('landing.hero_heading') }}
        </h1>
        <p class="text-body text-text-muted max-w-2xl mx-auto mb-8">
            {{ __('landing.hero_subheading') }}
        </p>

        <div class="flex flex-wrap justify-center gap-3 mb-8">
            @auth
                <a
                    href="{{ route('advertisements.create') }}"
                    class="bg-brand-red text-text-inverse px-5 py-2.5 rounded font-semibold"
                    wire:navigate
                >
                    {{ __('landing.cta_post_ad') }}
                </a>
                <a
                    href="{{ route('dashboard') }}"
                    class="border border-brand-red text-brand-red px-5 py-2.5 rounded font-semibold"
                    wire:navigate
                >
                    {{ __('landing.cta_dashboard') }}
                </a>
            @else
                <a
                    href="{{ route('register') }}"
                    class="bg-brand-red text-text-inverse px-5 py-2.5 rounded font-semibold"
                    wire:navigate
                >
                    {{ __('landing.cta_register') }}
                </a>
                <a
                    href="{{ route('advertisements.index') }}"
                    class="border border-brand-red text-brand-red px-5 py-2.5 rounded font-semibold"
                    wire:navigate
                >
                    {{ __('landing.cta_browse') }}
                </a>
            @endauth
        </div>

        {{-- Phase 18E — home banner sponsor placement slot; renders nothing when no ad is currently eligible. Unchanged. --}}
        <div class="max-w-md mx-auto">
            <livewire:commercial-advertisements.placement-slot placement="home_banner" />
        </div>
    </section>

    {{-- ارزش‌های کولبار: بار / مسافر / همسفر --}}
    <section aria-labelledby="value-heading" class="py-10 border-t border-border">
        <h2 id="value-heading" class="text-h2 font-bold text-center mb-6">
            {{ __('landing.value_heading') }}
        </h2>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <x-card>
                <x-heroicon-o-archive-box class="w-8 h-8 text-brand-red mb-3" aria-hidden="true" />
                <h3 class="text-h3 font-semibold mb-2">{{ __('advertisements.type_cargo') }}</h3>
                <p class="text-small text-text-muted">{{ __('landing.value_cargo_body') }}</p>
            </x-card>
            <x-card>
                <x-heroicon-o-map-pin class="w-8 h-8 text-brand-red mb-3" aria-hidden="true" />
                <h3 class="text-h3 font-semibold mb-2">{{ __('advertisements.type_traveler') }}</h3>
                <p class="text-small text-text-muted">{{ __('landing.value_traveler_body') }}</p>
            </x-card>
            <x-card>
                <x-heroicon-o-user-group class="w-8 h-8 text-brand-red mb-3" aria-hidden="true" />
                <h3 class="text-h3 font-semibold mb-2">{{ __('advertisements.type_companion') }}</h3>
                <p class="text-small text-text-muted">{{ __('landing.value_companion_body') }}</p>
            </x-card>
        </div>
    </section>

    {{-- روند کار، مبتنی بر گردش واقعی درخواست تماس --}}
    <section aria-labelledby="how-it-works-heading" class="py-10 border-t border-border">
        <h2 id="how-it-works-heading" class="text-h2 font-bold text-center mb-6">
            {{ __('landing.how_it_works_heading') }}
        </h2>
        <ol class="grid grid-cols-1 md:grid-cols-4 gap-4">
            @foreach([
                ['icon' => 'magnifying-glass', 'title' => __('landing.how_step_1_title'), 'body' => __('landing.how_step_1_body')],
                ['icon' => 'paper-airplane', 'title' => __('landing.how_step_2_title'), 'body' => __('landing.how_step_2_body')],
                ['icon' => 'check-circle', 'title' => __('landing.how_step_3_title'), 'body' => __('landing.how_step_3_body')],
                ['icon' => 'chat-bubble-left-right', 'title' => __('landing.how_step_4_title'), 'body' => __('landing.how_step_4_body')],
            ] as $index => $step)
                <li>
                    <x-card padding="sm" class="h-full">
                        <div class="flex items-center gap-2 mb-2">
                            <span class="flex items-center justify-center w-7 h-7 rounded-full bg-brand-red text-text-inverse text-small font-bold shrink-0" aria-hidden="true">
                                {{ $index + 1 }}
                            </span>
                            <x-dynamic-component :component="'heroicon-o-'.$step['icon']" class="w-5 h-5 text-brand-red" aria-hidden="true" />
                        </div>
                        <h3 class="font-semibold mb-1">{{ $step['title'] }}</h3>
                        <p class="text-small text-text-muted">{{ $step['body'] }}</p>
                    </x-card>
                </li>
            @endforeach
        </ol>
    </section>

    {{-- اعتماد و امنیت --}}
    <section aria-labelledby="trust-heading" class="py-10 border-t border-border">
        <h2 id="trust-heading" class="text-h2 font-bold text-center mb-6">
            {{ __('landing.trust_heading') }}
        </h2>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <x-card>
                <x-heroicon-o-shield-check class="w-8 h-8 text-brand-red mb-3" aria-hidden="true" />
                <h3 class="font-semibold mb-2">{{ __('landing.trust_verification_title') }}</h3>
                <p class="text-small text-text-muted">{{ __('landing.trust_verification_body') }}</p>
            </x-card>
            <x-card>
                <x-heroicon-o-lock-closed class="w-8 h-8 text-brand-red mb-3" aria-hidden="true" />
                <h3 class="font-semibold mb-2">{{ __('landing.trust_privacy_title') }}</h3>
                <p class="text-small text-text-muted">{{ __('landing.trust_privacy_body') }}</p>
            </x-card>
            <x-card>
                <x-heroicon-o-flag class="w-8 h-8 text-brand-red mb-3" aria-hidden="true" />
                <h3 class="font-semibold mb-2">{{ __('landing.trust_moderation_title') }}</h3>
                <p class="text-small text-text-muted">{{ __('landing.trust_moderation_body') }}</p>
            </x-card>
        </div>
    </section>

    {{-- پیش‌نمایش جدیدترین آگهی‌های عمومی — فقط از طریق
         AdvertisementQueryService::publicQuery() موجود (بدون Query/منطق تازه) --}}
    <section aria-labelledby="recent-heading" class="py-10 border-t border-border">
        <div class="flex items-center justify-between mb-6">
            <h2 id="recent-heading" class="text-h2 font-bold">{{ __('landing.recent_heading') }}</h2>
            <a href="{{ route('advertisements.index') }}" class="text-small text-brand-red font-semibold hover:underline" wire:navigate>
                {{ __('landing.recent_view_all') }}
            </a>
        </div>

        @if($recentListings->isEmpty())
            <p class="text-small text-text-muted">{{ __('landing.recent_empty') }}</p>
        @else
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                @foreach($recentListings as $advertisement)
                    <a href="{{ route('advertisements.show', $advertisement) }}" wire:navigate wire:key="recent-ad-{{ $advertisement->id }}">
                        <x-card padding="sm" class="h-full hover:shadow-md transition-shadow">
                            <div class="text-caption text-brand-red font-bold mb-1">
                                {{ __('advertisements.type_'.$advertisement->type) }}
                            </div>
                            <h3 class="font-bold mb-1">{{ $advertisement->title }}</h3>
                            <p class="text-small text-text-muted">
                                {{ __('advertisements.route_line', [
                                    'from' => $advertisement->origin_city ?? $advertisement->origin_country ?? '-',
                                    'to' => $advertisement->destination_city ?? $advertisement->destination_country ?? '-',
                                ]) }}
                            </p>
                        </x-card>
                    </a>
                @endforeach
            </div>
        @endif
    </section>

    {{-- پانوشت --}}
    <footer class="border-t border-border py-8 mt-4 text-center text-small text-text-muted">
        <div class="flex flex-wrap justify-center gap-4 mb-3">
            <a href="{{ route('privacy') }}" class="hover:text-brand-red" wire:navigate>{{ __('landing.privacy_title') }}</a>
            <a href="{{ route('terms') }}" class="hover:text-brand-red" wire:navigate>{{ __('landing.terms_title') }}</a>
        </div>
        <p>{{ __('landing.footer_rights', ['year' => now()->format('Y')]) }}</p>
    </footer>
</div>
