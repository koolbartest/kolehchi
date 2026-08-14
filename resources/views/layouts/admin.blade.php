<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('admin.panel_title') }} — {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
{{--
    بازطراحی بصری پنل مدیریت — همان سیستم تیره/طلایی تأییدشدهٔ Landing/
    Dashboard/Profile/Password/Telegram (توکن‌های navy-surface/void/gold/
    cream در resources/css/app.css)، بهینه‌شده برای کار متراکم اداری —
    نه بازتولید کامل جلوهٔ بصری صفحات کاربر (بدون تصویر Hero پرحجم پشت
    جدول‌های متراکم؛ رجوع به دستور بصری). ساختار/Route/Alpine state سایدبار
    موبایل (رفع اشکال Revision 3 مورد ۱۴) کاملاً حفظ شده — فقط کلاس‌های
    ظاهری/آیکون/برند تغییر کرده‌اند.
--}}
<body
    class="bg-void text-cream font-sans min-h-screen"
    x-data="{ sidebarOpen: false }"
    @keydown.escape.window="sidebarOpen = false"
>
    <a
        href="#admin-main-content"
        class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:bg-navy-surface focus:text-gold focus:rounded-lg focus:px-4 focus:py-2 focus:shadow-elevated"
    >
        {{ __('common.skip_to_content') }}
    </a>

    {{-- یک لایهٔ پس‌زمینهٔ واحد و قطعی: به‌جای دو Div جدا (تصویر + Overlay
         گرادیانی جدا) که ترکیب/شدت نهایی‌شان وابسته به Stacking دو عنصر
         بود، اینجا یک background-image چندلایهٔ CSS خالص است — یک
         linear-gradient تیرهٔ ناوی/Void مستقیماً روی خودِ تصویر، هر دو در
         یک Layer واحد. دیگر هیچ ابهامی دربارهٔ این‌که Overlay واقعاً روی
         تصویر رسم می‌شود یا نه وجود ندارد؛ مرورگر آن را یک تصویر ترکیبی
         از پیش تیره‌شده می‌بیند. --}}
    <div class="relative isolate min-h-screen bg-void">
        <div
            class="fixed inset-0 z-0"
            style="background-image: linear-gradient(rgba(240, 244, 248, 0.05), rgba(240, 244, 248, 0.07)), linear-gradient(rgba(7, 11, 20, 0.74), rgba(7, 11, 20, 0.78)), url('{{ asset('images/landing/reference/hero-composite.jpg') }}'); background-size: cover; background-position: center; background-repeat: no-repeat;"
            aria-hidden="true"
        ></div>

    <div class="relative z-10 flex min-h-screen">
        {{-- نوار بالای موبایل — جایگزین دکمهٔ شناور قبلی با یک نوار ثابت
             هم‌خانواده با Header سایت (bg-navy-surface + border-navy-border)
             تا حس یک محصول واحد بدهد، نه یک ابزار جداگانه. --}}
        <div class="md:hidden fixed top-0 inset-x-0 z-30 flex items-center justify-between gap-3 bg-navy-surface border-b border-navy-border px-4 py-3">
            <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-2 min-w-0" wire:navigate>
                <img
                    src="{{ asset('images/brand/kolehchi-logo.png') }}"
                    alt="{{ __('common.brand_name') }}"
                    width="28"
                    height="28"
                    class="shrink-0 object-contain"
                >
                <span class="text-small font-semibold text-cream truncate">{{ __('admin.panel_title') }}</span>
            </a>
            <button
                type="button"
                @click="sidebarOpen = !sidebarOpen"
                class="shrink-0 bg-navy-surface-2 border border-navy-border text-gold rounded-lg p-2 w-10 h-10 flex items-center justify-center hover:border-gold transition-colors"
                :aria-expanded="sidebarOpen.toString()"
                aria-controls="admin-sidebar"
                aria-label="{{ __('admin.toggle_sidebar') }}"
            >
                <x-heroicon-o-bars-3 class="w-5 h-5" x-show="!sidebarOpen" aria-hidden="true" />
                <x-heroicon-o-x-mark class="w-5 h-5" x-show="sidebarOpen" x-cloak aria-hidden="true" />
            </button>
        </div>

        <div
            x-show="sidebarOpen"
            x-cloak
            @click="sidebarOpen = false"
            class="fixed inset-0 bg-void/70 z-20 md:hidden"
        ></div>

        <aside
            id="admin-sidebar"
            class="w-64 max-w-[80vw] bg-navy-surface border-l border-navy-border text-cream flex flex-col fixed inset-y-0 right-0 z-20 overflow-y-auto transform transition-transform duration-200 ease-in-out md:static md:w-60 md:max-w-none md:translate-x-0 md:z-auto"
            :class="sidebarOpen ? 'translate-x-0' : 'translate-x-full'"
        >
            <a href="{{ route('admin.dashboard') }}" class="hidden md:flex items-center gap-2.5 px-5 py-5 border-b border-navy-border min-w-0" wire:navigate>
                <img
                    src="{{ asset('images/brand/kolehchi-logo.png') }}"
                    alt="{{ __('common.brand_name') }}"
                    width="32"
                    height="32"
                    class="shrink-0 object-contain"
                >
                <span class="min-w-0">
                    <span class="block text-small font-semibold text-cream truncate">{{ __('common.brand_name') }}</span>
                    <span class="block text-caption text-cream/75 truncate">{{ __('admin.panel_title') }}</span>
                </span>
            </a>

            @php
                $isActive = fn (string $pattern) => request()->routeIs($pattern);
                $navLinkClass = fn (string $pattern) => 'flex items-center gap-2.5 px-4 py-2.5 rounded-lg text-small transition-colors '
                    .($isActive($pattern)
                        ? 'bg-navy-surface-2 text-gold font-medium'
                        : 'text-cream/75 hover:bg-navy-surface-2 hover:text-cream');
            @endphp

            <nav aria-label="{{ __('admin.sidebar_nav_label') }}" class="flex-1 px-3 py-4 space-y-1 pt-20 md:pt-4">
                <a href="{{ route('admin.dashboard') }}" @click="sidebarOpen = false" wire:navigate class="{{ $navLinkClass('admin.dashboard') }}">
                    <x-heroicon-o-squares-2x2 class="w-4 h-4 shrink-0" aria-hidden="true" />
                    {{ __('admin.nav_dashboard') }}
                </a>
                <a href="{{ route('admin.users') }}" @click="sidebarOpen = false" wire:navigate class="{{ $navLinkClass('admin.users') }}">
                    <x-heroicon-o-users class="w-4 h-4 shrink-0" aria-hidden="true" />
                    {{ __('admin.nav_users') }}
                </a>
                @can('viewAnyStatus', \App\Models\Advertisement::class)
                    <a href="{{ route('admin.advertisements') }}" @click="sidebarOpen = false" wire:navigate class="{{ $navLinkClass('admin.advertisements') }}">
                        <x-heroicon-o-rectangle-stack class="w-4 h-4 shrink-0" aria-hidden="true" />
                        {{ __('admin.nav_advertisements') }}
                    </a>
                @endcan
                @can('viewAnyStatus', \App\Models\TravelerVerification::class)
                    <a href="{{ route('admin.traveler-verifications') }}" @click="sidebarOpen = false" wire:navigate class="{{ $navLinkClass('admin.traveler-verifications*') }}">
                        <x-heroicon-o-shield-check class="w-4 h-4 shrink-0" aria-hidden="true" />
                        {{ __('admin.nav_traveler_verifications') }}
                    </a>
                @endcan
                @can('viewDisputes', \App\Models\Interaction::class)
                    <a href="{{ route('admin.interaction-disputes') }}" @click="sidebarOpen = false" wire:navigate class="{{ $navLinkClass('admin.interaction-disputes*') }}">
                        <x-heroicon-o-scale class="w-4 h-4 shrink-0" aria-hidden="true" />
                        {{ __('admin.nav_interaction_disputes') }}
                    </a>
                @endcan
                @can('viewAny', \App\Models\Report::class)
                    <a href="{{ route('admin.reports') }}" @click="sidebarOpen = false" wire:navigate class="{{ $navLinkClass('admin.reports*') }}">
                        <x-heroicon-o-flag class="w-4 h-4 shrink-0" aria-hidden="true" />
                        {{ __('admin.nav_reports') }}
                    </a>
                @endcan
                @can('viewAny', \App\Models\Review::class)
                    <a href="{{ route('admin.reviews') }}" @click="sidebarOpen = false" wire:navigate class="{{ $navLinkClass('admin.reviews*') }}">
                        <x-heroicon-o-star class="w-4 h-4 shrink-0" aria-hidden="true" />
                        {{ __('admin.nav_reviews') }}
                    </a>
                @endcan
                @can('viewAny', \App\Models\CommercialAdvertisement::class)
                    <a href="{{ route('admin.commercial-advertisements') }}" @click="sidebarOpen = false" wire:navigate class="{{ $navLinkClass('admin.commercial-advertisements*') }}">
                        <x-heroicon-o-megaphone class="w-4 h-4 shrink-0" aria-hidden="true" />
                        {{ __('admin.nav_commercial_advertisements') }}
                    </a>
                @endcan

                <div class="pt-3 mt-3 border-t border-navy-border space-y-1">
                    <a href="{{ route('admin.settings') }}" @click="sidebarOpen = false" wire:navigate class="{{ $navLinkClass('admin.settings') }}">
                        <x-heroicon-o-cog-6-tooth class="w-4 h-4 shrink-0" aria-hidden="true" />
                        {{ __('admin.nav_settings') }}
                    </a>
                    <a href="{{ route('admin.audit-log') }}" @click="sidebarOpen = false" wire:navigate class="{{ $navLinkClass('admin.audit-log') }}">
                        <x-heroicon-o-clipboard-document-list class="w-4 h-4 shrink-0" aria-hidden="true" />
                        {{ __('admin.nav_audit_log') }}
                    </a>
                </div>
            </nav>

            <div class="border-t border-navy-border p-3 space-y-1">
                <a
                    href="{{ route('dashboard') }}"
                    @click="sidebarOpen = false"
                    wire:navigate
                    class="flex items-center gap-2.5 px-4 py-2.5 rounded-lg text-small text-cream/75 hover:bg-navy-surface-2 hover:text-cream transition-colors"
                >
                    <x-heroicon-o-arrow-uturn-right class="w-4 h-4 shrink-0" aria-hidden="true" />
                    {{ __('admin.nav_back_to_site') }}
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button
                        type="submit"
                        class="w-full flex items-center gap-2.5 px-4 py-2.5 rounded-lg text-small text-cream/75 hover:bg-navy-surface-2 hover:text-cream transition-colors"
                    >
                        <x-heroicon-o-arrow-left-on-rectangle class="w-4 h-4 shrink-0" aria-hidden="true" />
                        {{ __('common.logout') }}
                    </button>
                </form>
            </div>
        </aside>

        <main id="admin-main-content" class="flex-1 min-w-0 pt-16 md:pt-0">
            <div class="max-w-7xl mx-auto p-4 md:p-8">
                {{ $slot }}
            </div>
        </main>
    </div>
    </div>
    @livewireScripts
</body>
</html>
