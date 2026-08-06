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
    رفع اشکال Revision 3 مورد ۱۴: سایدبار قبلاً روی موبایل هم به‌صورت
    ثابت و کامل (w-56) رندر می‌شد و فضای محتوای اصلی را روی صفحه کوچک
    اشغال می‌کرد. اکنون روی موبایل به‌صورت پیش‌فرض بسته است (خارج از
    صفحه، با Transform)، با یک دکمه Toggle باز/بسته می‌شود، پشت آن یک
    Backdrop نمایش داده می‌شود، و از md به بالا دوباره به حالت ثابت و
    همیشه‌قابل‌مشاهده برمی‌گردد (رفتار دسکتاپ بدون تغییر).
--}}
<body
    class="bg-gray-50 text-gray-900 font-sans min-h-screen"
    x-data="{ sidebarOpen: false }"
    @keydown.escape.window="sidebarOpen = false"
>
    <a
        href="#admin-main-content"
        class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:bg-white focus:text-brand-red focus:rounded focus:px-4 focus:py-2 focus:shadow-lg"
    >
        {{ __('common.skip_to_content') }}
    </a>

    <div class="flex min-h-screen relative">
        <button
            type="button"
            @click="sidebarOpen = !sidebarOpen"
            class="md:hidden fixed top-3 right-3 z-30 bg-gray-900 text-white rounded p-2 w-10 h-10 flex items-center justify-center"
            :aria-expanded="sidebarOpen.toString()"
            aria-controls="admin-sidebar"
            aria-label="{{ __('admin.toggle_sidebar') }}"
        >
            <span x-show="!sidebarOpen" aria-hidden="true">&#9776;</span>
            <span x-show="sidebarOpen" aria-hidden="true" x-cloak>&#10005;</span>
        </button>

        <div
            x-show="sidebarOpen"
            x-cloak
            @click="sidebarOpen = false"
            class="fixed inset-0 bg-black/50 z-20 md:hidden"
        ></div>

        <aside
            id="admin-sidebar"
            class="w-64 max-w-[80vw] bg-gray-900 text-white p-4 space-y-2 fixed inset-y-0 right-0 z-20 overflow-y-auto transform transition-transform duration-200 ease-in-out md:static md:w-56 md:max-w-none md:translate-x-0 md:z-auto"
            :class="sidebarOpen ? 'translate-x-0' : 'translate-x-full'"
        >
            <div class="font-bold mb-4 pt-8 md:pt-0">{{ __('admin.panel_title') }}</div>
            <nav aria-label="{{ __('admin.sidebar_nav_label') }}" class="space-y-1">
                <a class="block py-1" href="{{ route('admin.dashboard') }}" @click="sidebarOpen = false">{{ __('admin.nav_dashboard') }}</a>
                <a class="block py-1" href="{{ route('admin.users') }}" @click="sidebarOpen = false">{{ __('admin.nav_users') }}</a>
                @can('viewAnyStatus', \App\Models\Advertisement::class)
                    <a class="block py-1" href="{{ route('admin.advertisements') }}" @click="sidebarOpen = false">{{ __('admin.nav_advertisements') }}</a>
                @endcan
                @can('viewAnyStatus', \App\Models\TravelerVerification::class)
                    <a class="block py-1" href="{{ route('admin.traveler-verifications') }}" @click="sidebarOpen = false">{{ __('admin.nav_traveler_verifications') }}</a>
                @endcan
                @can('viewDisputes', \App\Models\Interaction::class)
                    <a class="block py-1" href="{{ route('admin.interaction-disputes') }}" @click="sidebarOpen = false">{{ __('admin.nav_interaction_disputes') }}</a>
                @endcan
                @can('viewAny', \App\Models\Report::class)
                    <a class="block py-1" href="{{ route('admin.reports') }}" @click="sidebarOpen = false">{{ __('admin.nav_reports') }}</a>
                @endcan
                @can('viewAny', \App\Models\Review::class)
                    <a class="block py-1" href="{{ route('admin.reviews') }}" @click="sidebarOpen = false">{{ __('admin.nav_reviews') }}</a>
                @endcan
                @can('viewAny', \App\Models\CommercialAdvertisement::class)
                    <a class="block py-1" href="{{ route('admin.commercial-advertisements') }}" @click="sidebarOpen = false">{{ __('admin.nav_commercial_advertisements') }}</a>
                @endcan
                <a class="block py-1" href="{{ route('admin.settings') }}" @click="sidebarOpen = false">{{ __('admin.nav_settings') }}</a>
                <a class="block py-1" href="{{ route('admin.audit-log') }}" @click="sidebarOpen = false">{{ __('admin.nav_audit_log') }}</a>
                <a class="block py-1" href="{{ route('dashboard') }}" @click="sidebarOpen = false">{{ __('admin.nav_back_to_site') }}</a>
            </nav>
        </aside>

        <main id="admin-main-content" class="flex-1 p-4 pt-16 md:p-6 md:pt-6 w-full min-w-0">
            {{ $slot }}
        </main>
    </div>
    @livewireScripts
</body>
</html>
