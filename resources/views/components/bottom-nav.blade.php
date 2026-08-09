@php
    $isActive = fn (string $pattern) => request()->routeIs($pattern);
@endphp

{{--
    نوار ناوبری پایین موبایل (فقط md:hidden) — بازبینی بصری چهارم: طبق
    درخواست صریح («Keep bottom navigation but visually align it with the
    new premium dark/warm design»)، پس‌زمینه از سفید به Navy تیره و لهجهٔ
    فعال از قرمز به طلایی تغییر کرد. فقط از Route های واقعاً موجود در
    routes/web.php استفاده می‌شود — هیچ Route تازه‌ای ساخته نشده. «پیام‌ها»
    به contact-requests.received نگاشت شده چون نزدیک‌ترین معادل صندوق
    دریافتی در این محصول است. برای مهمان‌ها فقط لینک‌های عمومی/ورود و
    ثبت‌نام نمایش داده می‌شود.
--}}
<nav
    class="md:hidden fixed inset-x-0 bottom-0 z-40 bg-void border-t border-navy-border"
    style="padding-bottom: calc(6px + env(safe-area-inset-bottom, 0px));"
    aria-label="{{ __('common.bottom_nav_label') }}"
>
    @auth
        <div class="grid grid-cols-5 h-16">
            <a
                href="{{ route('home') }}"
                wire:navigate
                aria-current="{{ $isActive('home') ? 'page' : 'false' }}"
                class="relative flex flex-col items-center justify-center gap-1 text-caption leading-none font-medium {{ $isActive('home') ? 'text-gold' : 'text-cream-muted hover:text-cream' }}"
            >
                @if($isActive('home'))
                    <span class="absolute top-0 inset-x-1/2 -translate-x-1/2 w-8 h-0.5 rounded-full bg-gold" aria-hidden="true"></span>
                @endif
                <x-heroicon-o-home class="w-5 h-5" aria-hidden="true" />
                <span>{{ __('common.nav_home') }}</span>
            </a>

            <a
                href="{{ route('advertisements.index') }}"
                wire:navigate
                aria-current="{{ $isActive('advertisements.index') ? 'page' : 'false' }}"
                class="relative flex flex-col items-center justify-center gap-1 text-caption leading-none font-medium {{ $isActive('advertisements.index') ? 'text-gold' : 'text-cream-muted hover:text-cream' }}"
            >
                @if($isActive('advertisements.index'))
                    <span class="absolute top-0 inset-x-1/2 -translate-x-1/2 w-8 h-0.5 rounded-full bg-gold" aria-hidden="true"></span>
                @endif
                <x-heroicon-o-rectangle-stack class="w-5 h-5" aria-hidden="true" />
                <span>{{ __('common.nav_advertisements') }}</span>
            </a>

            <a
                href="{{ route('advertisements.create') }}"
                wire:navigate
                class="flex flex-col items-center justify-center gap-1 text-caption leading-none font-medium text-cream-muted"
            >
                <span class="flex items-center justify-center w-12 h-12 -mt-7 rounded-full bg-gold text-void shadow-elevated ring-4 ring-void">
                    <x-heroicon-o-plus class="w-6 h-6" aria-hidden="true" />
                </span>
                <span class="-mt-0.5">{{ __('common.nav_create_advertisement') }}</span>
            </a>

            <a
                href="{{ route('contact-requests.received') }}"
                wire:navigate
                aria-current="{{ $isActive('contact-requests.received') ? 'page' : 'false' }}"
                class="relative flex flex-col items-center justify-center gap-1 text-caption leading-none font-medium {{ $isActive('contact-requests.received') ? 'text-gold' : 'text-cream-muted hover:text-cream' }}"
            >
                @if($isActive('contact-requests.received'))
                    <span class="absolute top-0 inset-x-1/2 -translate-x-1/2 w-8 h-0.5 rounded-full bg-gold" aria-hidden="true"></span>
                @endif
                <x-heroicon-o-inbox-arrow-down class="w-5 h-5" aria-hidden="true" />
                <span>{{ __('common.nav_messages') }}</span>
            </a>

            <a
                href="{{ route('profile.edit') }}"
                wire:navigate
                aria-current="{{ $isActive('profile.edit') ? 'page' : 'false' }}"
                class="relative flex flex-col items-center justify-center gap-1 text-caption leading-none font-medium {{ $isActive('profile.edit') ? 'text-gold' : 'text-cream-muted hover:text-cream' }}"
            >
                @if($isActive('profile.edit'))
                    <span class="absolute top-0 inset-x-1/2 -translate-x-1/2 w-8 h-0.5 rounded-full bg-gold" aria-hidden="true"></span>
                @endif
                <x-heroicon-o-user-circle class="w-5 h-5" aria-hidden="true" />
                <span>{{ __('common.nav_profile') }}</span>
            </a>
        </div>
    @else
        <div class="grid grid-cols-4 h-16">
            <a
                href="{{ route('home') }}"
                wire:navigate
                aria-current="{{ $isActive('home') ? 'page' : 'false' }}"
                class="relative flex flex-col items-center justify-center gap-1 text-caption leading-none font-medium {{ $isActive('home') ? 'text-gold' : 'text-cream-muted hover:text-cream' }}"
            >
                @if($isActive('home'))
                    <span class="absolute top-0 inset-x-1/2 -translate-x-1/2 w-8 h-0.5 rounded-full bg-gold" aria-hidden="true"></span>
                @endif
                <x-heroicon-o-home class="w-5 h-5" aria-hidden="true" />
                <span>{{ __('common.nav_home') }}</span>
            </a>

            <a
                href="{{ route('advertisements.index') }}"
                wire:navigate
                aria-current="{{ $isActive('advertisements.index') ? 'page' : 'false' }}"
                class="relative flex flex-col items-center justify-center gap-1 text-caption leading-none font-medium {{ $isActive('advertisements.index') ? 'text-gold' : 'text-cream-muted hover:text-cream' }}"
            >
                @if($isActive('advertisements.index'))
                    <span class="absolute top-0 inset-x-1/2 -translate-x-1/2 w-8 h-0.5 rounded-full bg-gold" aria-hidden="true"></span>
                @endif
                <x-heroicon-o-rectangle-stack class="w-5 h-5" aria-hidden="true" />
                <span>{{ __('common.nav_advertisements') }}</span>
            </a>

            <a
                href="{{ route('login') }}"
                wire:navigate
                aria-current="{{ $isActive('login') ? 'page' : 'false' }}"
                class="relative flex flex-col items-center justify-center gap-1 text-caption leading-none font-medium {{ $isActive('login') ? 'text-gold' : 'text-cream-muted hover:text-cream' }}"
            >
                @if($isActive('login'))
                    <span class="absolute top-0 inset-x-1/2 -translate-x-1/2 w-8 h-0.5 rounded-full bg-gold" aria-hidden="true"></span>
                @endif
                <x-heroicon-o-arrow-right-on-rectangle class="w-5 h-5" aria-hidden="true" />
                <span>{{ __('common.login_button') }}</span>
            </a>

            <a
                href="{{ route('register') }}"
                wire:navigate
                aria-current="{{ $isActive('register') ? 'page' : 'false' }}"
                class="relative flex flex-col items-center justify-center gap-1 text-caption leading-none font-medium {{ $isActive('register') ? 'text-gold' : 'text-cream-muted hover:text-cream' }}"
            >
                @if($isActive('register'))
                    <span class="absolute top-0 inset-x-1/2 -translate-x-1/2 w-8 h-0.5 rounded-full bg-gold" aria-hidden="true"></span>
                @endif
                <x-heroicon-o-user-plus class="w-5 h-5" aria-hidden="true" />
                <span>{{ __('common.register_button') }}</span>
            </a>
        </div>
    @endauth
</nav>
