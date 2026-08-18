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

    /**
     * محاسبهٔ محلی و مستقل — دقیقاً همان شرط $isLandingPage در
     * layouts/app.blade.php (request()->routeIs('home'))، اما بدون هیچ
     * Prop ای از آن Layout. این بازبینی عمداً app.blade.php را دست‌نخورده
     * می‌گذارد (بازبینی قبلی، جابه‌جایی خودِ Wrapper در همان فایل، باعث
     * مشکل شد) — همهٔ منطق/CSS تازه فقط همین یک Component را لمس می‌کند.
     */
    $isLandingPage = request()->routeIs('home');
@endphp

{{--
    بازبینی مطابق تصویر مرجع تأییدشده — سه‌ناحیه‌ای: نشان/وردمارک (شروع،
    راست در RTL) ← پیوندهای اصلی (مرکز، با فاصلهٔ سخاوتمندانه) ← اقدام
    (پایان، چپ). دکمهٔ «ثبت‌نام» اکنون Outline (طبق تصویر مرجع) به‌جای
    پرشده. هیچ Route، شرط auth/guest یا ساختار منو تغییر نکرده — فقط
    کلاس‌های ظاهری.

    لوگوی واقعی — Monogram موقت دایرهٔ CSS «K» جایگزین شده با Asset واقعی
    تأییدشدهٔ کوله‌چی (public/images/brand/kolehchi-logo.png، مستقیماً از
    فایل تأمین‌شدهٔ کاربر کپی شده، بدون بازطراحی/بازتولید). چون این تصویر
    خودش یک نشان کامل (K طلایی + تیک قرمز روی پس‌زمینهٔ تیره) است، هیچ
    Border/دایرهٔ CSS اضافه دورش کشیده نشده — object-contain به‌تنهایی
    نسبت طبیعی تصویر را حفظ می‌کند. کپشن انگلیسی «KOLEHCHI» (ردیف دوم
    زیر نام فارسی) که صرفاً تکرار تزئینی همان نام بود حذف شد چون کنار
    لوگوی واقعی افزونه/تکراری به‌نظر می‌رسید؛ خودِ نام فارسی
    (common.brand_name — متن تأییدشدهٔ واقعی، نه Placeholder) نگه داشته
    شده چون نقش عملکردی/خوانایی دارد.
--}}
<header
    class="bg-gradient-to-b from-navy-surface to-void border-b border-navy-border sticky top-0 z-40 {{ $isLandingPage ? '' : 'ad-header-navy' }}"
    x-data="{ mobileOpen: false, userMenuOpen: false }"
    @keydown.escape.window="mobileOpen = false; userMenuOpen = false"
>
    {{-- gap-1.5 md:gap-4: فاصلهٔ نوار خودش هم کمی تنگ‌تر شده (نسبت به
         gap-2 دور قبل) تا بودجهٔ عرض بیشتری برای گروه نشان باقی بماند. --}}
    <nav class="max-w-6xl mx-auto flex items-center justify-between py-4 md:py-5 px-4 md:px-8 gap-1.5 md:gap-4" aria-label="{{ __('common.nav_dashboard') }}">
        {{-- گروه نشان — رفع اشکال ریشه‌ای (نه صرفاً تنظیم اندازه، که دور
             قبل هنوز در ۳۲۰-۴۳۰px واقعی کافی نبود): shrink-0 از خودِ <a>
             برداشته شده (اجازهٔ جمع‌شدن واقعی به گروه داده می‌شود)، اما
             shrink-0 روی خودِ <img> باقی مانده — یعنی این‌بار به‌جای حدس
             زدن دوبارهٔ عدد Gap/Font، لوگو صریحاً محافظت‌شده است و هرگز
             خودش جمع/برش نمی‌خورد؛ min-w-0 روی <a> این اجازه را به Flexbox
             می‌دهد که فرزند دیگر (متن نام) در صورت نیاز واقعی جمع شود،
             truncate (overflow-hidden + text-overflow:ellipsis +
             whitespace-nowrap) روی خودِ <span> نام باعث می‌شود در بدترین
             حالت فقط متن با «…» کوتاه شود، نه اینکه لوگو از Viewport بیرون
             برود یا برش بخورد. عملاً چون «کوله‌چی» کوتاه است و Gap/اندازهٔ
             لوگو هم کمی کاهش یافته، در عمل این Truncate تقریباً هرگز واقعاً
             فعال نمی‌شود — فقط یک تضمین ساختاری است، نه تغییر ظاهری قابل
             مشاهده در حالت عادی. width/height صریح روی <img> فضای لوگو را
             همان لحظهٔ Parse اولیهٔ HTML رزرو می‌کند. --}}
        <a href="{{ route('home') }}" class="flex items-center gap-1.5 md:gap-3 min-w-0" wire:navigate>
            <img
                src="{{ asset('images/brand/kolehchi-logo.png') }}"
                alt="{{ __('common.brand_name') }}"
                width="36"
                height="36"
                class="h-9 w-9 md:h-12 md:w-12 object-contain shrink-0"
            >
            <span class="font-semibold text-base md:text-xl text-gold tracking-tight truncate">{{ __('common.brand_name') }}</span>
        </a>

        {{-- پیوندهای اصلی — دسکتاپ، در مرکز نوار --}}
        <div class="hidden md:flex flex-1 items-center justify-center gap-8 text-base font-medium">
            @foreach($mainLinks as $link)
                <a
                    href="{{ route($link['route']) }}"
                    class="flex items-center gap-1.5 py-1 border-b-2 {{ $isActive($link['route']) ? 'font-semibold text-gold border-gold' : 'text-cream-muted border-transparent hover:text-gold hover:border-navy-border' }}"
                    wire:navigate
                >
                    <x-dynamic-component :component="'heroicon-o-'.$link['icon']" class="w-4 h-4" aria-hidden="true" />
                    {{ $link['label'] }}
                </a>
            @endforeach
        </div>

        {{-- اقدام — دسکتاپ، پایان نوار --}}
        <div class="hidden md:flex items-center gap-4 shrink-0">
            @auth
                <a
                    href="{{ route('advertisements.create') }}"
                    class="flex items-center gap-1.5 bg-gold text-void rounded-lg px-5 py-2.5 font-medium hover:bg-gold-dark transition-colors"
                    wire:navigate
                >
                    <x-heroicon-o-plus-circle class="w-4 h-4" aria-hidden="true" />
                    {{ __('common.nav_create_advertisement') }}
                </a>

                <div class="relative" @click.outside="userMenuOpen = false">
                    <button
                        type="button"
                        @click="userMenuOpen = !userMenuOpen"
                        class="flex items-center gap-1 py-1 rounded-full text-cream-muted hover:text-gold"
                        :aria-expanded="userMenuOpen.toString()"
                        aria-haspopup="true"
                        aria-label="{{ __('common.user_menu') }}"
                    >
                        <x-heroicon-o-user-circle class="w-6 h-6" aria-hidden="true" />
                    </button>

                    <div
                        x-show="userMenuOpen"
                        x-cloak
                        x-transition
                        class="absolute left-0 mt-2 w-64 bg-navy-surface-2 text-cream border border-navy-border rounded-lg shadow-elevated py-2 z-30"
                    >
                        @foreach($accountLinks as $link)
                            <a
                                href="{{ route($link['route']) }}"
                                class="flex items-center gap-2 px-4 py-2 text-sm hover:bg-navy-surface {{ $isActive($link['route']) ? 'font-semibold text-gold' : '' }}"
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
                                class="flex items-center gap-2 px-4 py-2 text-sm border-t border-navy-border hover:bg-navy-surface {{ $isActive('admin.*') ? 'font-semibold text-gold' : '' }}"
                                wire:navigate
                            >
                                <x-heroicon-o-cog-6-tooth class="w-4 h-4" aria-hidden="true" />
                                {{ __('common.nav_admin_panel') }}
                            </a>
                        @endif

                        <form method="POST" action="{{ route('logout') }}" class="border-t border-navy-border">
                            @csrf
                            <button type="submit" class="flex items-center gap-2 w-full text-right px-4 py-2 text-sm hover:bg-navy-surface">
                                <x-heroicon-o-arrow-left-on-rectangle class="w-4 h-4" aria-hidden="true" />
                                {{ __('common.logout') }}
                            </button>
                        </form>
                    </div>
                </div>
            @else
                <a href="{{ route('login') }}" class="flex items-center gap-1.5 text-base text-cream-muted hover:text-gold" wire:navigate>
                    <x-heroicon-o-arrow-right-on-rectangle class="w-4 h-4" aria-hidden="true" />
                    {{ __('common.login_button') }}
                </a>
                <a href="{{ route('register') }}" class="flex items-center gap-1.5 bg-gold text-void rounded-lg px-5 py-2.5 font-medium hover:bg-gold-dark transition-colors" wire:navigate>
                    <x-heroicon-o-user-plus class="w-4 h-4" aria-hidden="true" />
                    {{ __('common.register_button') }}
                </a>
            @endauth
        </div>

        {{-- دکمه Toggle موبایل --}}
        <button
            type="button"
            @click="mobileOpen = !mobileOpen"
            class="md:hidden shrink-0 rounded p-2 w-10 h-10 flex items-center justify-center text-cream hover:text-gold"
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
        class="fixed inset-0 bg-black/60 z-20 md:hidden"
    ></div>

    {{-- کشوی موبایل --}}
    <aside
        id="site-nav-drawer"
        x-show="mobileOpen"
        x-cloak
        class="fixed inset-y-0 right-0 z-30 w-72 max-w-[85vw] bg-navy-surface text-cream p-4 overflow-y-auto shadow-elevated transform transition-transform duration-200 ease-in-out md:hidden"
        :class="mobileOpen ? 'translate-x-0' : 'translate-x-full'"
    >
        <div class="flex items-center justify-between mb-4">
            <span class="flex items-center gap-2">
                <img
                    src="{{ asset('images/brand/kolehchi-logo.png') }}"
                    alt="{{ __('common.brand_name') }}"
                    class="h-8 w-8 object-contain shrink-0"
                >
                <span class="font-semibold text-gold">{{ __('common.brand_name') }}</span>
            </span>
            <button type="button" @click="mobileOpen = false" aria-label="{{ __('common.toggle_navigation') }}" class="text-cream-muted hover:text-gold">
                <x-heroicon-o-x-mark class="w-5 h-5" aria-hidden="true" />
            </button>
        </div>

        <div class="space-y-1">
            @foreach($mainLinks as $link)
                <a
                    href="{{ route($link['route']) }}"
                    class="flex items-center gap-2 rounded px-3 py-2 text-sm {{ $isActive($link['route']) ? 'bg-navy-surface-2 font-semibold text-gold' : 'hover:bg-navy-surface-2' }}"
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
                    class="flex items-center gap-2 rounded px-3 py-2 text-sm {{ $isActive('advertisements.create') ? 'bg-navy-surface-2 font-semibold text-gold' : 'hover:bg-navy-surface-2' }}"
                    wire:navigate
                    @click="mobileOpen = false"
                >
                    <x-heroicon-o-plus-circle class="w-4 h-4" aria-hidden="true" />
                    {{ __('common.nav_create_advertisement') }}
                </a>

                <div class="border-t border-navy-border my-2"></div>

                @foreach($accountLinks as $link)
                    <a
                        href="{{ route($link['route']) }}"
                        class="flex items-center gap-2 rounded px-3 py-2 text-sm {{ $isActive($link['route']) ? 'bg-navy-surface-2 font-semibold text-gold' : 'hover:bg-navy-surface-2' }}"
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
                        class="flex items-center gap-2 rounded px-3 py-2 text-sm {{ $isActive('admin.*') ? 'bg-navy-surface-2 font-semibold text-gold' : 'hover:bg-navy-surface-2' }}"
                        wire:navigate
                        @click="mobileOpen = false"
                    >
                        <x-heroicon-o-cog-6-tooth class="w-4 h-4" aria-hidden="true" />
                        {{ __('common.nav_admin_panel') }}
                    </a>
                @endif

                <div class="border-t border-navy-border my-2"></div>

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="flex items-center gap-2 w-full text-right rounded px-3 py-2 text-sm hover:bg-navy-surface-2">
                        <x-heroicon-o-arrow-left-on-rectangle class="w-4 h-4" aria-hidden="true" />
                        {{ __('common.logout') }}
                    </button>
                </form>
            @else
                <div class="border-t border-navy-border my-2"></div>

                <a href="{{ route('login') }}" class="flex items-center gap-2 rounded px-3 py-2 text-sm hover:bg-navy-surface-2" wire:navigate @click="mobileOpen = false">
                    <x-heroicon-o-arrow-right-on-rectangle class="w-4 h-4" aria-hidden="true" />
                    {{ __('common.login_button') }}
                </a>
                <a href="{{ route('register') }}" class="flex items-center gap-2 rounded px-3 py-2 text-sm hover:bg-navy-surface-2" wire:navigate @click="mobileOpen = false">
                    <x-heroicon-o-user-plus class="w-4 h-4" aria-hidden="true" />
                    {{ __('common.register_button') }}
                </a>
            @endauth
        </div>
    </aside>

    {{--
        بازبینی پیوستگی تصویر (این مرحله — فقط CSS، بدون تغییر Structure در
        app.blade.php) — به‌جای شفاف‌کردن Header روی یک Wrapper مشترک (که
        بازبینی قبلی با جابه‌جایی خودِ Wrapper در app.blade.php باعث مشکل
        در Browse شد)، این‌جا مستقیماً همان یک تصویر پس‌زمینهٔ صفحه
        (images/landing/reference/hero-composite.jpg، دقیقاً همان
        Asset/Path که در آن Div پس‌زمینهٔ layouts/app.blade.php استفاده
        می‌شود؛ نه یک کپی/تصویر دوم) روی خودِ Header هم گذاشته شده —
        background-attachment: fixed یعنی محل/اندازهٔ این تصویر (cover،
        center، بدون تکرار) نسبت به Viewport محاسبه می‌شود، دقیقاً همان
        مرجعی که Div پس‌زمینهٔ Position:Fixed صفحه هم استفاده می‌کند، پس دو
        لایه (Header نیمه‌شفاف از بالا، خودِ صفحه از پایین) روی هم دقیقاً
        Align می‌شوند و مرز دیده نمی‌شود. یک Gradient تخت (همان رنگ دو سر)
        به‌عنوان لایهٔ اول روی همان url() یک Tint ناوی نیمه‌شفاف می‌دهد؛
        Landing هرگز کلاس ad-header-navy را نمی‌گیرد، پس این قانون هیچ اثری
        روی آن ندارد و Gradient/تصویر قبلی‌اش دست‌نخورده می‌ماند.
        border-bottom-color صریحاً transparent شده (نه فقط بسیار کم‌رنگ) تا
        هیچ خط مرزی قابل‌مشاهده‌ای باقی نماند؛ ارتفاع Header عوض نشده چون
        عرض Border (نه رنگش) دست‌نخورده مانده. backdrop-filter بسیار خفیف
        (4px، نه 8px نسخهٔ قبلی) نگه داشته شده تا تصویر واقعاً محسوس بماند.
    --}}
    <style>
        .ad-header-navy {
            background-image: linear-gradient(rgba(15, 25, 40, 0.82), rgba(15, 25, 40, 0.82)), url('{{ asset('images/landing/reference/hero-composite.jpg') }}') !important;
            background-size: cover !important;
            background-position: center !important;
            background-repeat: no-repeat !important;
            background-attachment: fixed !important;
            border-bottom-color: transparent !important;
            backdrop-filter: blur(4px);
            -webkit-backdrop-filter: blur(4px);
        }
    </style>
</header>
