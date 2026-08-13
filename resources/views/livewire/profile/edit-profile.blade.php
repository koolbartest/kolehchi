{{-- بازطراحی سوم — قرارداد محصول تازه (تأییدشده):
     - email/phone فیلدهای امنیتی/هویتی قفل‌شده‌اند، نه ورودی قابل‌ویرایش
       (رجوع به #[Locked] در EditProfile).
     - نام کاربری/شناسه عددی تلگرام دیگر اصلاً در این فرم دیده/ویرایش
       نمی‌شوند — فقط یک وضعیت فشرده «متصل/غیرمتصل» + پیوند به همان
       Route موجود profile.telegram.
     - «روش تماس ترجیحی» و Checkbox «نمایش تلگرام» به‌طور کامل از UI
       حذف شده‌اند (ستون‌های show_telegram/contact_preference دیتابیس
       دست‌نخورده و صرفاً غیرفعال باقی مانده‌اند).
     - Checkbox جدید «نمایش ایمیل».

     همان تکنیک Full-bleed تأییدشدهٔ Hero/Footer صفحهٔ Landing برای هویت
     تیره/طلایی سراسری این صفحه (بدون دست‌زدن به layouts/app.blade.php یا
     x-card مشترک — رجوع به دور اول بازطراحی برای توضیح کامل چرا). --}}
@php
    $currentUser = auth()->user();
    $currentAvatarPath = $currentUser->profile?->avatar_path;
    // تعریف واحد «آگهی معتبر/منتشرشده» — دقیقاً همان Scope موجود
    // Advertisement::scopePubliclyVisible() که AdvertisementQueryService
    // هم برای «قابل‌مشاهده برای عموم» استفاده می‌کند (status=published و
    // منقضی‌نشده)؛ هیچ وضعیت تازه‌ای اینجا حدس زده نشده.
    $publishedAdCount = \App\Models\Advertisement::ownedBy($currentUser->id)->publiclyVisible()->count();
    // فرمت ماه+سال خوانا و هماهنگ با زبان فعلی برنامه (نه عدد خام
    // «۰۷-۲۰۲۶») — از همان قابلیت ترجمهٔ محلی خودِ Carbon استفاده شده
    // (locale()->translatedFormat())، بدون افزودن هیچ Dependency تازه‌ای
    // برای تقویم جلالی (این پروژه هیچ‌جا از تقویم جلالی استفاده نمی‌کند).
    $joinDate = $currentUser->created_at->locale(app()->getLocale())->translatedFormat('F Y');
    // نشان‌های سیستمی — هرگز توسط کاربر انتخاب/ویرایش نمی‌شوند، فقط از
    // App\Services\UserBadgeService (منبع حقیقت واحد، قابل بازاستفاده
    // توسط وب/API/تلگرام/اپ آینده) خوانده می‌شوند. حداکثر همین سه شناسه
    // فعلاً وجود دارند، پس محدودیت «حداکثر ۳ نشان» به‌طور طبیعی برقرار است.
    $badges = app(\App\Services\UserBadgeService::class)->badgesFor($currentUser);
    $badgeMeta = [
        \App\Services\UserBadgeService::TRIP_APPROVED_TRAVELER => ['label' => __('profile.badge_trip_approved_traveler'), 'icon' => 'shield-check'],
        \App\Services\UserBadgeService::VETERAN_MEMBER => ['label' => __('profile.badge_veteran_member'), 'icon' => 'calendar'],
        \App\Services\UserBadgeService::ACTIVE_MEMBER => ['label' => __('profile.badge_active_member'), 'icon' => 'archive-box'],
    ];
@endphp
<div
    x-data="{ fileName: null }"
    class="-mt-4 -mb-[calc(4rem+6px+env(safe-area-inset-bottom)+1.5rem)] md:-mb-4 [margin-inline:calc(50%_-_50vw)] bg-gradient-to-br from-navy-surface via-void to-void pb-[calc(4rem+6px+env(safe-area-inset-bottom)+1.5rem)] md:pb-4"
>
    <div class="max-w-[800px] mx-auto px-4 md:px-6 pt-6 md:pt-8">
        {{-- Mini-hero — آواتار + نام، سپس سه کارت آماری فشرده (وضعیت
             حساب/تعداد آگهی منتشرشده/تاریخ عضویت) به‌جای متن درون‌خطی
             ریز قبلی — همان الگوی بصری Hero صفحهٔ اصلی در ابعاد کوچک‌تر. --}}
        <div class="flex items-center gap-4 mb-4">
            <div class="w-16 h-16 rounded-full overflow-hidden bg-navy-surface-2 border-2 border-gold/40 shrink-0 flex items-center justify-center">
                @if($currentAvatarPath)
                    <img src="{{ asset('storage/'.$currentAvatarPath) }}" alt="" class="w-full h-full object-cover">
                @else
                    <x-heroicon-o-user class="w-8 h-8 text-gold" aria-hidden="true" />
                @endif
            </div>
            <div class="min-w-0">
                <h1 class="text-h2 font-bold text-cream truncate">{{ $currentUser->name }}</h1>
                @if(count($badges))
                    <div class="flex flex-wrap items-center gap-1.5 mt-1.5">
                        @foreach($badges as $badge)
                            <span class="inline-flex items-center gap-1 rounded-full bg-navy-surface-2 border border-gold/30 text-gold px-2 py-0.5 text-caption font-medium">
                                <x-dynamic-component :component="'heroicon-o-'.$badgeMeta[$badge]['icon']" class="w-3 h-3 shrink-0" aria-hidden="true" />
                                {{ $badgeMeta[$badge]['label'] }}
                            </span>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        <div class="grid grid-cols-3 gap-2 sm:gap-3 mb-6">
            <div class="flex flex-col items-center gap-1 rounded-xl bg-navy-surface-2 border border-navy-border px-2 py-3 text-center">
                <x-heroicon-o-shield-check class="w-4 h-4 text-gold" aria-hidden="true" />
                <span class="text-small font-semibold text-cream truncate w-full">{{ __('common.status_'.$currentUser->status) }}</span>
                <span class="text-caption text-cream-muted">{{ __('profile.stat_status_label') }}</span>
            </div>
            <div class="flex flex-col items-center gap-1 rounded-xl bg-navy-surface-2 border border-navy-border px-2 py-3 text-center">
                <x-heroicon-o-archive-box class="w-4 h-4 text-gold" aria-hidden="true" />
                <span class="text-small font-semibold text-cream">{{ $publishedAdCount }}</span>
                <span class="text-caption text-cream-muted">{{ __('profile.stat_ads_label') }}</span>
            </div>
            <div class="flex flex-col items-center gap-1 rounded-xl bg-navy-surface-2 border border-navy-border px-2 py-3 text-center">
                <x-heroicon-o-calendar class="w-4 h-4 text-gold" aria-hidden="true" />
                <span class="text-small font-semibold text-cream truncate w-full">{{ $joinDate }}</span>
                <span class="text-caption text-cream-muted">{{ __('profile.stat_joined_label') }}</span>
            </div>
        </div>

        {{-- پیام موفقیت — همان رویداد profile-saved بدون تغییر از
             EditProfile::save() ارسال می‌شود. --}}
        <div
            x-data="{ show: false }"
            x-on:profile-saved.window="show = true; setTimeout(() => show = false, 3000)"
            x-show="show"
            x-transition
            x-cloak
            role="status"
            class="mb-4 flex items-center gap-2 rounded-lg bg-navy-surface-2 border border-gold/30 text-gold px-4 py-3 text-small font-medium"
        >
            <x-heroicon-o-check-circle class="w-4 h-4 shrink-0" aria-hidden="true" />
            {{ __('profile.saved_message') }}
        </div>

        {{-- اقدامات حساب — رمز عبور و وضعیت اتصال تلگرام. هر دو Route از
             قبل ثبت‌شده‌اند (profile.password / profile.telegram). کارت
             تلگرام دیگر نام‌کاربری/شناسه را نشان نمی‌دهد — فقط وضعیت
             فشردهٔ متصل/غیرمتصل، چون نقش تلگرام در Kolehchi فقط ورود/
             اتصال حساب/اعلان است، نه بخشی از «اطلاعات تماس». --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-6">
            <a
                href="{{ route('profile.password') }}"
                wire:navigate
                class="flex items-center gap-3 rounded-xl bg-navy-surface border border-navy-border p-3 hover:border-gold transition-colors"
            >
                <span class="flex items-center justify-center w-9 h-9 rounded-full bg-navy-surface-2 text-gold shrink-0">
                    <x-heroicon-o-lock-closed class="w-4 h-4" aria-hidden="true" />
                </span>
                <span class="text-small font-medium text-cream">{{ __('profile.change_password_title') }}</span>
            </a>
            <a
                href="{{ route('profile.telegram') }}"
                wire:navigate
                class="flex items-center gap-3 rounded-xl bg-navy-surface border border-navy-border p-3 hover:border-gold transition-colors"
            >
                <span class="flex items-center justify-center w-9 h-9 rounded-full bg-navy-surface-2 text-gold shrink-0">
                    <x-heroicon-o-paper-airplane class="w-4 h-4" aria-hidden="true" />
                </span>
                <span class="min-w-0">
                    <span class="block text-small font-medium text-cream">
                        {{ $telegramConnected ? __('profile.telegram_connected_status') : __('profile.telegram_connect_button') }}
                    </span>
                    @if($telegramConnected)
                        <span class="block text-caption text-cream-muted">{{ __('profile.telegram_manage_action') }}</span>
                    @endif
                </span>
            </a>
        </div>

        <form wire:submit="save">
            <div class="rounded-2xl bg-navy-surface border border-navy-border shadow-elevated p-4 md:p-6 space-y-5">
                {{-- عکس پروفایل — کنترل بومی <input type=file> با
                     <label for="..."> پنهان‌شده (sr-only) پوشانده شده تا
                     متن انگلیسی مرورگر هرگز دیده نشود، بدون تغییر در
                     wire:model="avatar". --}}
                <div>
                    <div class="flex items-center gap-3 flex-wrap">
                        <label
                            for="profile-avatar"
                            class="cursor-pointer inline-flex items-center gap-2 rounded-lg border border-gold/50 text-gold px-4 py-2.5 text-small font-medium hover:bg-gold hover:text-void hover:border-gold transition-colors"
                        >
                            <x-heroicon-o-camera class="w-4 h-4" aria-hidden="true" />
                            {{ __('profile.avatar') }}
                        </label>
                        <span x-show="fileName" x-text="fileName" x-cloak class="text-caption text-cream-muted truncate max-w-[10rem]"></span>
                        <input
                            id="profile-avatar"
                            type="file"
                            wire:model="avatar"
                            accept="image/jpeg,image/png,image/webp"
                            class="sr-only"
                            @change="fileName = $event.target.files[0]?.name ?? null"
                        >
                    </div>
                    <div wire:loading wire:target="avatar" class="text-caption text-cream-muted mt-2">{{ __('profile.uploading') }}</div>
                    @error('avatar') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                </div>

                <div class="border-t border-navy-border"></div>

                {{-- اطلاعات شخصی --}}
                <div class="space-y-4">
                    <x-heroicon-o-user class="w-4 h-4 text-gold" aria-hidden="true" />

                    <div>
                        <label for="profile-display-name" class="block text-small font-medium text-cream-muted mb-1.5">{{ __('profile.display_name') }}</label>
                        <input
                            id="profile-display-name"
                            type="text"
                            wire:model="display_name"
                            class="w-full rounded-lg border {{ $errors->has('display_name') ? 'border-danger' : 'border-navy-border' }} bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                        >
                        @error('display_name') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="profile-bio" class="block text-small font-medium text-cream-muted mb-1.5">{{ __('profile.bio') }}</label>
                        <textarea
                            id="profile-bio"
                            wire:model="bio"
                            rows="3"
                            class="w-full rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                        ></textarea>
                        @error('bio') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="profile-country-code" class="block text-small font-medium text-cream-muted mb-1.5">{{ __('profile.country') }}</label>
                            <input
                                id="profile-country-code"
                                type="text"
                                wire:model="country_code"
                                maxlength="2"
                                class="w-full rounded-lg border {{ $errors->has('country_code') ? 'border-danger' : 'border-navy-border' }} bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                            >
                            @error('country_code') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="profile-city" class="block text-small font-medium text-cream-muted mb-1.5">{{ __('profile.city') }}</label>
                            <input
                                id="profile-city"
                                type="text"
                                wire:model="city"
                                class="w-full rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                            >
                            @error('city') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    {{-- آدرس — اختیاری، فقط اطلاعات خصوصی حساب؛ هرگز به
                         دیگران یا از طریق افشای درخواست تماس نمایش داده
                         نمی‌شود (App\Services\ContactRequestService::
                         releasedContact() اصلاً این ستون را نمی‌خواند). --}}
                    <div>
                        <label for="profile-address" class="block text-small font-medium text-cream-muted mb-1.5">{{ __('profile.address') }}</label>
                        <input
                            id="profile-address"
                            type="text"
                            wire:model="address"
                            class="w-full rounded-lg border {{ $errors->has('address') ? 'border-danger' : 'border-navy-border' }} bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                        >
                        <p class="mt-1.5 text-caption text-cream-muted">{{ __('profile.address_private_note') }}</p>
                        @error('address') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="border-t border-navy-border"></div>

                {{-- هویت حساب — email/phone فقط نمایشی/قفل‌شده. هیچ
                     wire:model روی این دو نیست: مقدارشان مستقیماً از
                     Public Property های #[Locked] در EditProfile می‌آید و
                     هرگز در این فرم Submit نمی‌شود. --}}
                <div class="space-y-3">
                    <x-heroicon-o-identification class="w-4 h-4 text-gold" aria-hidden="true" />

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-small font-medium text-cream-muted mb-1.5">{{ __('profile.email') }}</label>
                            <div class="flex items-center justify-between gap-2 rounded-lg border border-navy-border bg-navy-surface-2/60 px-3 py-2.5 text-body text-cream-muted">
                                <span class="truncate">{{ $email }}</span>
                                <x-heroicon-o-lock-closed class="w-4 h-4 shrink-0" aria-hidden="true" />
                            </div>
                        </div>
                        <div>
                            <label class="block text-small font-medium text-cream-muted mb-1.5">{{ __('profile.phone') }}</label>
                            <div class="flex items-center justify-between gap-2 rounded-lg border border-navy-border bg-navy-surface-2/60 px-3 py-2.5 text-body text-cream-muted">
                                <span class="truncate">{{ $phone ?: '—' }}</span>
                                <x-heroicon-o-lock-closed class="w-4 h-4 shrink-0" aria-hidden="true" />
                            </div>
                        </div>
                    </div>

                    <p class="text-caption text-cream-muted">{{ __('profile.identity_locked_note') }}</p>
                </div>

                <div class="border-t border-navy-border"></div>

                {{-- حریم خصوصی تماس — فقط دو Toggle مستقل (نمایش تلفن/
                     ایمیل پس از پذیرش درخواست تماس). نه Checkbox تلگرام،
                     نه روش تماس ترجیحی. --}}
                <div class="space-y-3">
                    <div class="flex items-center gap-2 text-gold">
                        <x-heroicon-o-shield-check class="w-4 h-4" aria-hidden="true" />
                        <span class="text-small font-semibold text-cream-muted uppercase tracking-wide">{{ __('profile.privacy_legend') }}</span>
                    </div>

                    <label for="profile-show-phone" class="flex items-start gap-2.5 text-small text-cream cursor-pointer">
                        <input id="profile-show-phone" type="checkbox" wire:model="show_phone" class="mt-0.5 w-4 h-4 rounded border-navy-border bg-navy-surface-2 accent-gold focus:ring-gold">
                        <span>{{ __('profile.show_phone') }}</span>
                    </label>
                    <label for="profile-show-email" class="flex items-start gap-2.5 text-small text-cream cursor-pointer">
                        <input id="profile-show-email" type="checkbox" wire:model="show_email" class="mt-0.5 w-4 h-4 rounded border-navy-border bg-navy-surface-2 accent-gold focus:ring-gold">
                        <span>{{ __('profile.show_email') }}</span>
                    </label>
                </div>

                {{-- دکمهٔ ذخیره — داخل همان کارت، متصل به فرم. --}}
                <div class="border-t border-navy-border pt-4 flex justify-end">
                    <button
                        type="submit"
                        class="w-full sm:w-auto min-h-11 bg-gold text-void rounded-lg px-6 py-2.5 font-medium hover:bg-gold-dark transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
                        wire:loading.attr="disabled"
                        wire:target="save"
                    >
                        <span wire:loading.remove wire:target="save">{{ __('profile.save') }}</span>
                        <span wire:loading wire:target="save">...</span>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
