{{-- بازطراحی بصری داشبورد مدیریت — همان سیستم تیره/طلایی Kolehchi، اما
     بدون تصویر Hero پرحجم پشت کارت‌های متراکم آماری (خوانایی اولویت دارد
     — رجوع به دستور بصری این مرحله). تمام مقادیر همان $stats موجود از
     Dashboard::render() هستند؛ هیچ عدد/آماری اختراع نشده. کارت‌هایی که به
     یک صفحهٔ مدیریتی دیگر اشاره می‌کنند فقط وقتی واقعاً Link می‌شوند که
     کاربر جاری همان Permission را دارد که آن صفحهٔ مقصد خودش با @can
     بررسی می‌کند (دقیقاً همان شرط‌های موجود در layouts/admin.blade.php) —
     هیچ Route/Policy تازه‌ای معرفی نشده. --}}
<div>
    <h1 class="text-h2 md:text-h1 font-bold text-cream mb-6 md:mb-8">{{ __('admin.dashboard_title') }}</h1>

    <section class="mb-8">
        <h2 class="text-caption font-semibold text-cream/75 uppercase tracking-wide mb-3">{{ __('admin.nav_users') }}</h2>
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 md:gap-4">
            @can('viewAny', \App\Models\User::class)
                <a href="{{ route('admin.users') }}" wire:navigate class="flex items-center gap-3 rounded-xl bg-navy-surface border border-navy-border p-4 hover:border-gold transition-colors">
            @else
                <div class="flex items-center gap-3 rounded-xl bg-navy-surface border border-navy-border p-4">
            @endcan
                <span class="flex items-center justify-center w-10 h-10 rounded-full bg-navy-surface-2 text-gold shrink-0">
                    <x-heroicon-o-users class="w-5 h-5" aria-hidden="true" />
                </span>
                <span class="min-w-0">
                    <span class="block text-caption text-cream/75 truncate">{{ __('admin.total_users') }}</span>
                    <span class="block text-h3 font-bold text-cream">{{ $stats['total_users'] }}</span>
                </span>
            @can('viewAny', \App\Models\User::class)
                </a>
            @else
                </div>
            @endcan

            @can('viewAny', \App\Models\User::class)
                <a href="{{ route('admin.users') }}" wire:navigate class="flex items-center gap-3 rounded-xl bg-navy-surface border border-navy-border p-4 hover:border-gold transition-colors">
            @else
                <div class="flex items-center gap-3 rounded-xl bg-navy-surface border border-navy-border p-4">
            @endcan
                <span class="flex items-center justify-center w-10 h-10 rounded-full bg-navy-surface-2 text-gold shrink-0">
                    <x-heroicon-o-check-circle class="w-5 h-5" aria-hidden="true" />
                </span>
                <span class="min-w-0">
                    <span class="block text-caption text-cream/75 truncate">{{ __('admin.active_users') }}</span>
                    <span class="block text-h3 font-bold text-cream">{{ $stats['active_users'] }}</span>
                </span>
            @can('viewAny', \App\Models\User::class)
                </a>
            @else
                </div>
            @endcan

            @can('viewAny', \App\Models\User::class)
                <a href="{{ route('admin.users') }}" wire:navigate class="flex items-center gap-3 rounded-xl bg-navy-surface border border-navy-border p-4 hover:border-gold transition-colors">
            @else
                <div class="flex items-center gap-3 rounded-xl bg-navy-surface border border-navy-border p-4">
            @endcan
                <span class="flex items-center justify-center w-10 h-10 rounded-full bg-navy-surface-2 text-gold shrink-0">
                    <x-heroicon-o-clock class="w-5 h-5" aria-hidden="true" />
                </span>
                <span class="min-w-0">
                    <span class="block text-caption text-cream/75 truncate">{{ __('admin.suspended_users') }}</span>
                    <span class="block text-h3 font-bold text-cream">{{ $stats['suspended_users'] }}</span>
                </span>
            @can('viewAny', \App\Models\User::class)
                </a>
            @else
                </div>
            @endcan

            @can('viewAny', \App\Models\User::class)
                <a href="{{ route('admin.users') }}" wire:navigate class="flex items-center gap-3 rounded-xl bg-navy-surface border border-navy-border p-4 hover:border-gold transition-colors">
            @else
                <div class="flex items-center gap-3 rounded-xl bg-navy-surface border border-navy-border p-4">
            @endcan
                <span class="flex items-center justify-center w-10 h-10 rounded-full bg-navy-surface-2 text-gold shrink-0">
                    <x-heroicon-o-no-symbol class="w-5 h-5" aria-hidden="true" />
                </span>
                <span class="min-w-0">
                    <span class="block text-caption text-cream/75 truncate">{{ __('admin.banned_users') }}</span>
                    <span class="block text-h3 font-bold text-cream">{{ $stats['banned_users'] }}</span>
                </span>
            @can('viewAny', \App\Models\User::class)
                </a>
            @else
                </div>
            @endcan
        </div>
    </section>

    <section>
        <h2 class="text-caption font-semibold text-cream/75 uppercase tracking-wide mb-3">{{ __('admin.dashboard_oversight_group') }}</h2>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 md:gap-4">
            @can('viewAnyStatus', \App\Models\Advertisement::class)
                <a href="{{ route('admin.advertisements') }}" wire:navigate class="flex items-center gap-3 rounded-xl bg-navy-surface border border-navy-border p-4 hover:border-gold transition-colors">
            @else
                <div class="flex items-center gap-3 rounded-xl bg-navy-surface border border-navy-border p-4">
            @endcan
                <span class="flex items-center justify-center w-10 h-10 rounded-full bg-navy-surface-2 text-gold shrink-0">
                    <x-heroicon-o-rectangle-stack class="w-5 h-5" aria-hidden="true" />
                </span>
                <span class="min-w-0">
                    <span class="block text-caption text-cream/75 truncate">{{ __('admin.pending_listings') }}</span>
                    <span class="block text-h3 font-bold {{ $stats['pending_listings'] > 0 ? 'text-gold' : 'text-cream' }}">{{ $stats['pending_listings'] }}</span>
                </span>
            @can('viewAnyStatus', \App\Models\Advertisement::class)
                </a>
            @else
                </div>
            @endcan

            @can('viewAnyStatus', \App\Models\TravelerVerification::class)
                <a href="{{ route('admin.traveler-verifications') }}" wire:navigate class="flex items-center gap-3 rounded-xl bg-navy-surface border border-navy-border p-4 hover:border-gold transition-colors">
            @else
                <div class="flex items-center gap-3 rounded-xl bg-navy-surface border border-navy-border p-4">
            @endcan
                <span class="flex items-center justify-center w-10 h-10 rounded-full bg-navy-surface-2 text-gold shrink-0">
                    <x-heroicon-o-shield-check class="w-5 h-5" aria-hidden="true" />
                </span>
                <span class="min-w-0">
                    <span class="block text-caption text-cream/75 truncate">{{ __('admin.pending_verifications') }}</span>
                    <span class="block text-h3 font-bold {{ $stats['pending_verifications'] > 0 ? 'text-gold' : 'text-cream' }}">{{ $stats['pending_verifications'] }}</span>
                </span>
            @can('viewAnyStatus', \App\Models\TravelerVerification::class)
                </a>
            @else
                </div>
            @endcan

            @can('viewAny', \App\Models\Report::class)
                <a href="{{ route('admin.reports') }}" wire:navigate class="flex items-center gap-3 rounded-xl bg-navy-surface border border-navy-border p-4 hover:border-gold transition-colors">
            @else
                <div class="flex items-center gap-3 rounded-xl bg-navy-surface border border-navy-border p-4">
            @endcan
                <span class="flex items-center justify-center w-10 h-10 rounded-full bg-navy-surface-2 text-gold shrink-0">
                    <x-heroicon-o-flag class="w-5 h-5" aria-hidden="true" />
                </span>
                <span class="min-w-0">
                    <span class="block text-caption text-cream/75 truncate">{{ __('admin.open_reports') }}</span>
                    <span class="block text-h3 font-bold {{ $stats['open_reports'] > 0 ? 'text-gold' : 'text-cream' }}">{{ $stats['open_reports'] }}</span>
                </span>
            @can('viewAny', \App\Models\Report::class)
                </a>
            @else
                </div>
            @endcan
        </div>
    </section>
</div>
