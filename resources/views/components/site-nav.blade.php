@php
    $mainLinks = [];

    if (auth()->check()) {
        $mainLinks[] = ['route' => 'dashboard', 'label' => __('common.nav_dashboard'), 'icon' => 'home'];
    }

    $mainLinks[] = ['route' => 'advertisements.index', 'label' => __('common.nav_advertisements'), 'icon' => 'rectangle-stack'];
    $mainLinks[] = ['route' => 'traveler-verifications.index', 'label' => __('common.nav_traveler_verifications_directory'), 'icon' => 'shield-check'];

    $accountLinks = [
        ['route' => 'profile.edit', 'label' => __('common.nav_profile'), 'icon' => 'user-circle'],
        ['route' => 'advertisements.mine', 'label' => __('common.nav_my_advertisements'), 'icon' => 'archive-box'],
        ['route' => 'traveler-verifications.mine', 'label' => __('common.nav_my_traveler_verifications'), 'icon' => 'identification'],
        ['route' => 'contact-requests.received', 'label' => __('common.nav_received_contact_requests'), 'icon' => 'inbox-arrow-down'],
        ['route' => 'contact-requests.sent', 'label' => __('common.nav_sent_contact_requests'), 'icon' => 'paper-airplane'],
        ['route' => 'interactions.mine', 'label' => __('common.nav_my_interactions'), 'icon' => 'chat-bubble-left-right'],
    ];

    $isStaff = auth()->check() && auth()->user()->hasAnyRole(['owner', 'super_admin', 'admin', 'verification_admin', 'moderator']);

    $isActive = fn (string $pattern) => request()->routeIs($pattern);
@endphp

<header
    class="bg-brand-red text-text-inverse"
    x-data="{ mobileOpen: false, userMenuOpen: false }"
    @keydown.escape.window="mobileOpen = false; userMenuOpen = false"
>
    <nav class="max-w-5xl mx-auto flex items-center justify-between p-4 gap-4" aria-label="{{ __('common.nav_dashboard') }}">
        <a href="{{ route('home') }}" class="font-bold shrink-0" wire:navigate>{{ __('common.brand_name') }}</a>

        {{-- دسکتاپ --}}
        <div class="hidden md:flex items-center gap-4 text-sm">
            @foreach($mainLinks as $link)
                <a
                    href="{{ route($link['route']) }}"
                    class="flex items-center gap-1.5 py-1 {{ $isActive($link['route']) ? 'font-semibold border-b-2 border-white' : 'opacity-90 hover:opacity-100' }}"
                    wire:navigate
                >
                    <x-dynamic-component :component="'heroicon-o-'.$link['icon']" class="w-4 h-4" aria-hidden="true" />
                    {{ $link['label'] }}
                </a>
            @endforeach

            @auth
                <a
                    href="{{ route('advertisements.create') }}"
                    class="flex items-center gap-1.5 bg-white text-brand-red rounded px-3 py-1.5 font-semibold hover:opacity-90"
                    wire:navigate
                >
                    <x-heroicon-o-plus-circle class="w-4 h-4" aria-hidden="true" />
                    {{ __('common.nav_create_advertisement') }}
                </a>

                <div class="relative" @click.outside="userMenuOpen = false">
                    <button
                        type="button"
                        @click="userMenuOpen = !userMenuOpen"
                        class="flex items-center gap-1 py-1"
                        :aria-expanded="userMenuOpen.toString()"
                        aria-haspopup="true"
                        aria-label="{{ __('common.user_menu') }}"
                    >
                        <x-heroicon-o-user-circle class="w-5 h-5" aria-hidden="true" />
                    </button>

                    <div
                        x-show="userMenuOpen"
                        x-cloak
                        x-transition
                        class="absolute left-0 mt-2 w-64 bg-surface text-text border border-border rounded-lg shadow-lg py-2 z-30"
                    >
                        @foreach($accountLinks as $link)
                            <a
                                href="{{ route($link['route']) }}"
                                class="flex items-center gap-2 px-4 py-2 text-sm hover:bg-surface-alt {{ $isActive($link['route']) ? 'font-semibold text-brand-red' : '' }}"
                                wire:navigate
                                @click="userMenuOpen = false"
                            >
                                <x-dynamic-component :component="'heroicon-o-'.$link['icon']" class="w-4 h-4" aria-hidden="true" />
                                {{ $link['label'] }}
                            </a>
                        @endforeach

                        @if($isStaff)
                            <a
                                href="{{ route('admin.dashboard') }}"
                                class="flex items-center gap-2 px-4 py-2 text-sm border-t border-border hover:bg-surface-alt {{ $isActive('admin.*') ? 'font-semibold text-brand-red' : '' }}"
                                wire:navigate
                            >
                                <x-heroicon-o-cog-6-tooth class="w-4 h-4" aria-hidden="true" />
                                {{ __('common.nav_admin_panel') }}
                            </a>
                        @endif

                        <form method="POST" action="{{ route('logout') }}" class="border-t border-border">
                            @csrf
                            <button type="submit" class="flex items-center gap-2 w-full text-right px-4 py-2 text-sm hover:bg-surface-alt">
                                <x-heroicon-o-arrow-left-on-rectangle class="w-4 h-4" aria-hidden="true" />
                                {{ __('common.logout') }}
                            </button>
                        </form>
                    </div>
                </div>
            @else
                <a href="{{ route('login') }}" class="flex items-center gap-1.5 opacity-90 hover:opacity-100" wire:navigate>
                    <x-heroicon-o-arrow-right-on-rectangle class="w-4 h-4" aria-hidden="true" />
                    {{ __('common.login_button') }}
                </a>
                <a href="{{ route('register') }}" class="flex items-center gap-1.5 bg-white text-brand-red rounded px-3 py-1.5 font-semibold hover:opacity-90" wire:navigate>
                    <x-heroicon-o-user-plus class="w-4 h-4" aria-hidden="true" />
                    {{ __('common.register_button') }}
                </a>
            @endauth
        </div>

        {{-- دکمه Toggle موبایل --}}
        <button
            type="button"
            @click="mobileOpen = !mobileOpen"
            class="md:hidden rounded p-2 w-10 h-10 flex items-center justify-center"
            :aria-expanded="mobileOpen.toString()"
            aria-controls="site-nav-drawer"
            aria-label="{{ __('common.toggle_navigation') }}"
        >
            <x-heroicon-o-bars-3 class="w-6 h-6" x-show="!mobileOpen" aria-hidden="true" />
            <x-heroicon-o-x-mark class="w-6 h-6" x-show="mobileOpen" x-cloak aria-hidden="true" />
        </button>
    </nav>

    {{-- Backdrop موبایل --}}
    <div
        x-show="mobileOpen"
        x-cloak
        @click="mobileOpen = false"
        class="fixed inset-0 bg-black/50 z-20 md:hidden"
    ></div>

    {{-- کشوی موبایل --}}
    <aside
        id="site-nav-drawer"
        x-show="mobileOpen"
        x-cloak
        class="fixed inset-y-0 right-0 z-30 w-72 max-w-[85vw] bg-surface text-text p-4 overflow-y-auto transform transition-transform duration-200 ease-in-out md:hidden"
        :class="mobileOpen ? 'translate-x-0' : 'translate-x-full'"
    >
        <div class="flex items-center justify-between mb-4">
            <span class="font-bold">{{ __('common.brand_name') }}</span>
            <button type="button" @click="mobileOpen = false" aria-label="{{ __('common.toggle_navigation') }}">
                <x-heroicon-o-x-mark class="w-5 h-5" aria-hidden="true" />
            </button>
        </div>

        <div class="space-y-1">
            @foreach($mainLinks as $link)
                <a
                    href="{{ route($link['route']) }}"
                    class="flex items-center gap-2 rounded px-3 py-2 text-sm {{ $isActive($link['route']) ? 'bg-surface-alt font-semibold text-brand-red' : 'hover:bg-surface-alt' }}"
                    wire:navigate
                    @click="mobileOpen = false"
                >
                    <x-dynamic-component :component="'heroicon-o-'.$link['icon']" class="w-4 h-4" aria-hidden="true" />
                    {{ $link['label'] }}
                </a>
            @endforeach

            @auth
                <a
                    href="{{ route('advertisements.create') }}"
                    class="flex items-center gap-2 rounded px-3 py-2 text-sm {{ $isActive('advertisements.create') ? 'bg-surface-alt font-semibold text-brand-red' : 'hover:bg-surface-alt' }}"
                    wire:navigate
                    @click="mobileOpen = false"
                >
                    <x-heroicon-o-plus-circle class="w-4 h-4" aria-hidden="true" />
                    {{ __('common.nav_create_advertisement') }}
                </a>

                <div class="border-t border-border my-2"></div>

                @foreach($accountLinks as $link)
                    <a
                        href="{{ route($link['route']) }}"
                        class="flex items-center gap-2 rounded px-3 py-2 text-sm {{ $isActive($link['route']) ? 'bg-surface-alt font-semibold text-brand-red' : 'hover:bg-surface-alt' }}"
                        wire:navigate
                        @click="mobileOpen = false"
                    >
                        <x-dynamic-component :component="'heroicon-o-'.$link['icon']" class="w-4 h-4" aria-hidden="true" />
                        {{ $link['label'] }}
                    </a>
                @endforeach

                @if($isStaff)
                    <a
                        href="{{ route('admin.dashboard') }}"
                        class="flex items-center gap-2 rounded px-3 py-2 text-sm {{ $isActive('admin.*') ? 'bg-surface-alt font-semibold text-brand-red' : 'hover:bg-surface-alt' }}"
                        wire:navigate
                        @click="mobileOpen = false"
                    >
                        <x-heroicon-o-cog-6-tooth class="w-4 h-4" aria-hidden="true" />
                        {{ __('common.nav_admin_panel') }}
                    </a>
                @endif

                <div class="border-t border-border my-2"></div>

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="flex items-center gap-2 w-full text-right rounded px-3 py-2 text-sm hover:bg-surface-alt">
                        <x-heroicon-o-arrow-left-on-rectangle class="w-4 h-4" aria-hidden="true" />
                        {{ __('common.logout') }}
                    </button>
                </form>
            @else
                <div class="border-t border-border my-2"></div>

                <a href="{{ route('login') }}" class="flex items-center gap-2 rounded px-3 py-2 text-sm hover:bg-surface-alt" wire:navigate @click="mobileOpen = false">
                    <x-heroicon-o-arrow-right-on-rectangle class="w-4 h-4" aria-hidden="true" />
                    {{ __('common.login_button') }}
                </a>
                <a href="{{ route('register') }}" class="flex items-center gap-2 rounded px-3 py-2 text-sm hover:bg-surface-alt" wire:navigate @click="mobileOpen = false">
                    <x-heroicon-o-user-plus class="w-4 h-4" aria-hidden="true" />
                    {{ __('common.register_button') }}
                </a>
            @endauth
        </div>
    </aside>
</header>
