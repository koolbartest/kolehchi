{{-- نمای فشردهٔ کاربر — آواتار + نام + نشان‌های سیستمی + وضعیت اتصال
     تلگرام + سه کارت آماری (وضعیت حساب/تعداد آگهی منتشرشده/تاریخ عضویت).
     توسط هم صفحهٔ پروفایل (livewire/profile/edit-profile.blade.php) و هم
     داشبورد (dashboard.blade.php) include می‌شود تا این دو صفحه دقیقاً یک
     منبع واحد برای نمایش خلاصهٔ کاربر داشته باشند و هرگز از هم واگرا
     نشوند — هیچ Query/محاسبه‌ای دوبار نوشته نشده.

     کاملاً خودکفا: هیچ Prop ای نیاز ندارد، مستقیماً از auth()->user()
     می‌خواند (همان الگویی که خودِ dashboard.blade.php قبلاً با
     $user = auth()->user() استفاده می‌کرد). نام‌های متغیر عمداً با پیشوند
     miniHero پیشوند شده‌اند تا با متغیرهای صفحهٔ میزبان (که همین فایل را
     include می‌کند) هرگز تداخل نکنند — @include اسکوپ متغیر را با والد
     مشترک می‌کند.

     تعریف «آگهی معتبر/منتشرشده» دقیقاً همان Advertisement::scopePubliclyVisible()
     موجود است؛ نشان‌ها فقط از App\Services\UserBadgeService خوانده
     می‌شوند (هرگز کاربر-قابل‌ویرایش)؛ فرمت تاریخ عضویت از قابلیت ترجمهٔ
     محلی خودِ Carbon می‌آید (بدون هیچ Dependency تقویم جلالی تازه). --}}
@php
    $miniHeroUser = auth()->user();
    $miniHeroAvatarPath = $miniHeroUser->profile?->avatar_path;
    $miniHeroPublishedAdCount = \App\Models\Advertisement::ownedBy($miniHeroUser->id)->publiclyVisible()->count();
    $miniHeroJoinDate = $miniHeroUser->created_at->locale(app()->getLocale())->translatedFormat('F Y');
    $miniHeroBadges = app(\App\Services\UserBadgeService::class)->badgesFor($miniHeroUser);
    $miniHeroBadgeMeta = [
        \App\Services\UserBadgeService::TRIP_APPROVED_TRAVELER => ['label' => __('profile.badge_trip_approved_traveler'), 'icon' => 'shield-check'],
        \App\Services\UserBadgeService::VETERAN_MEMBER => ['label' => __('profile.badge_veteran_member'), 'icon' => 'calendar'],
        \App\Services\UserBadgeService::ACTIVE_MEMBER => ['label' => __('profile.badge_active_member'), 'icon' => 'archive-box'],
    ];
    $miniHeroTelegramConnected = filled($miniHeroUser->telegram_user_id);
@endphp
<div class="flex items-center gap-4 mb-4">
    <div class="w-16 h-16 rounded-full overflow-hidden bg-navy-surface-2 border-2 border-gold/40 shrink-0 flex items-center justify-center">
        @if($miniHeroAvatarPath)
            <img src="{{ asset('storage/'.$miniHeroAvatarPath) }}" alt="" class="w-full h-full object-cover">
        @else
            <x-heroicon-o-user class="w-8 h-8 text-gold" aria-hidden="true" />
        @endif
    </div>
    <div class="min-w-0">
        <h1 class="text-h2 font-bold text-cream truncate">{{ $miniHeroUser->name }}</h1>
        <div class="flex flex-wrap items-center gap-1.5 mt-1.5">
            @foreach($miniHeroBadges as $badge)
                <span class="inline-flex items-center gap-1 rounded-full bg-navy-surface-2 border border-gold/30 text-gold px-2 py-0.5 text-caption font-medium">
                    <x-dynamic-component :component="'heroicon-o-'.$miniHeroBadgeMeta[$badge]['icon']" class="w-3 h-3 shrink-0" aria-hidden="true" />
                    {{ $miniHeroBadgeMeta[$badge]['label'] }}
                </span>
            @endforeach
            <span class="inline-flex items-center gap-1 rounded-full bg-navy-surface-2 border border-navy-border text-cream-muted px-2 py-0.5 text-caption font-medium">
                <x-heroicon-o-paper-airplane class="w-3 h-3 shrink-0" aria-hidden="true" />
                {{ $miniHeroTelegramConnected ? __('profile.telegram_connected_status') : __('profile.telegram_connect_button') }}
            </span>
        </div>
    </div>
</div>

<div class="grid grid-cols-3 gap-2 sm:gap-3 mb-6">
    <div class="flex flex-col items-center gap-1 rounded-xl bg-navy-surface-2 border border-navy-border px-2 py-3 text-center">
        <x-heroicon-o-shield-check class="w-4 h-4 text-gold" aria-hidden="true" />
        <span class="text-small font-semibold text-cream truncate w-full">{{ __('common.status_'.$miniHeroUser->status) }}</span>
        <span class="text-caption text-cream-muted">{{ __('profile.stat_status_label') }}</span>
    </div>
    <div class="flex flex-col items-center gap-1 rounded-xl bg-navy-surface-2 border border-navy-border px-2 py-3 text-center">
        <x-heroicon-o-archive-box class="w-4 h-4 text-gold" aria-hidden="true" />
        <span class="text-small font-semibold text-cream">{{ $miniHeroPublishedAdCount }}</span>
        <span class="text-caption text-cream-muted">{{ __('profile.stat_ads_label') }}</span>
    </div>
    <div class="flex flex-col items-center gap-1 rounded-xl bg-navy-surface-2 border border-navy-border px-2 py-3 text-center">
        <x-heroicon-o-calendar class="w-4 h-4 text-gold" aria-hidden="true" />
        <span class="text-small font-semibold text-cream truncate w-full">{{ $miniHeroJoinDate }}</span>
        <span class="text-caption text-cream-muted">{{ __('profile.stat_joined_label') }}</span>
    </div>
</div>
