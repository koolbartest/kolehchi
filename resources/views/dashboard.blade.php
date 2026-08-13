{{-- بازطراحی داشبورد — همان زبان بصری تیره/طلایی Landing/صفحهٔ پروفایل،
     با دقیقاً همان تکنیک Full-bleed تأییدشده (بدون دست‌زدن به
     layouts/app.blade.php). نمای فشردهٔ کاربر (آواتار/نام/نشان‌ها/وضعیت
     تلگرام/آمار) از همان Partial مشترک صفحهٔ پروفایل می‌آید
     (resources/views/partials/profile-mini-hero.blade.php) تا این دو
     صفحه هرگز از هم واگرا نشوند — هیچ Query/محاسبه‌ای دوبار نوشته نشده.

     خط قبلی «ایمیل تأیید شده: بله» عمداً حذف شده — طبق درخواست صریح: این
     مسیر همیشه پشت Middleware «verified» است (routes/web.php)، پس آن
     مقدار همیشه «بله» بود و هیچ اطلاعات واقعی اضافه نمی‌کرد، فقط شلوغی
     بصری. خودِ جریان تأیید ایمیل/Middleware کاملاً دست‌نخورده باقی مانده؛
     فقط این خط نمایشی حذف شده — نه چیز دیگری. --}}
@component('layouts.app', ['title' => __('common.nav_dashboard')])
    @php
        $quickLinks = [
            ['route' => 'advertisements.mine', 'label' => __('common.nav_my_advertisements'), 'icon' => 'archive-box'],
            ['route' => 'traveler-verifications.mine', 'label' => __('common.nav_my_traveler_verifications'), 'icon' => 'identification'],
            ['route' => 'contact-requests.received', 'label' => __('common.nav_received_contact_requests'), 'icon' => 'inbox-arrow-down'],
            ['route' => 'contact-requests.sent', 'label' => __('common.nav_sent_contact_requests'), 'icon' => 'paper-airplane'],
            ['route' => 'interactions.mine', 'label' => __('common.nav_my_interactions'), 'icon' => 'chat-bubble-left-right'],
            ['route' => 'profile.edit', 'label' => __('common.nav_profile'), 'icon' => 'user-circle'],
        ];
    @endphp
    <div class="relative isolate overflow-hidden min-h-screen -mt-4 -mb-[calc(4rem+6px+env(safe-area-inset-bottom)+1.5rem)] md:-mb-4 [margin-inline:calc(50%_-_50vw)] bg-gradient-to-br from-navy-surface via-void to-void pb-[calc(4rem+6px+env(safe-area-inset-bottom)+1.5rem)] md:pb-4">
        {{-- پس‌زمینهٔ بسیار کم‌رنگ — همان تصویر ترکیبی تأییدشدهٔ Hero صفحهٔ
             اصلی (کره/مسیر پرواز/چمدان)، هیچ Asset تازه/Stock اضافه
             نشده. شدت تصویر (opacity-[0.34]) و کدورت لایهٔ گرادیان روی
             آن به‌گونه‌ای تنظیم شده‌اند که کره/هواپیما/چمدان در نگاه اول
             واقعاً قابل‌تشخیص باشند، با کاهش اشباع رنگ جزئی (نه grayscale
             کامل قبلی) تا رنگ‌های گرم طلایی کمی همچنان دیده شوند،
             نه این‌که خودش کانون توجه شود؛ یک لایهٔ گرادیان تیرهٔ همان
             پالت ناوی/Void روی آن (با کدورت بالا) خوانایی کارت‌ها/متن را
             تضمین می‌کند. aria-hidden چون کاملاً تزئینی است. --}}
        <div
            class="absolute inset-0 -z-10 bg-cover bg-center bg-no-repeat opacity-[0.34] grayscale-[60%]"
            style="background-image: url('{{ asset('images/landing/reference/hero-composite.jpg') }}')"
            aria-hidden="true"
        ></div>
        <div class="absolute inset-0 -z-10 bg-gradient-to-br from-navy-surface/76 via-void/64 to-void/76" aria-hidden="true"></div>

        <div class="relative max-w-[800px] mx-auto px-4 md:px-6 pt-6 md:pt-8">
            @include('partials.profile-mini-hero')

            {{-- اقدام اصلی — ثبت آگهی جدید، با همان استایل CTA طلایی
                 اصلی صفحهٔ Landing؛ محتمل‌ترین اقدام یک کاربر بازگشته،
                 پس وزن بصری مستقل خودش را دارد، نه فقط یک کاشی دیگر در
                 شبکه. --}}
            <a
                href="{{ route('advertisements.create') }}"
                wire:navigate
                class="flex items-center justify-center gap-2 w-full min-h-11 bg-gold text-void rounded-lg px-6 py-3 font-medium hover:bg-gold-dark transition-colors mb-6"
            >
                <x-heroicon-o-plus-circle class="w-4 h-4" aria-hidden="true" />
                {{ __('common.nav_create_advertisement') }}
            </a>

            {{-- حساب و امنیت — همان الگوی کارت‌های اقدام صفحهٔ پروفایل
                 (رمز عبور/تلگرام)، بدون تکرار منطق: filled() همان تک‌خط
                 ساده‌ای است که EditProfile::mount() هم برای تشخیص
                 اتصال تلگرام استفاده می‌کند. --}}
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
                    <span class="text-small font-medium text-cream">
                        {{ filled(auth()->user()->telegram_user_id) ? __('profile.telegram_manage_action') : __('profile.telegram_connect_button') }}
                    </span>
                </a>
            </div>

            {{-- شبکهٔ ویژگی‌های اصلی — همان شش مقصد قبلی، فقط بازطراحی
                 بصری؛ هیچ Route/رفتار تازه‌ای اضافه نشده. --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                @foreach ($quickLinks as $link)
                    <a
                        href="{{ route($link['route']) }}"
                        wire:navigate
                        class="flex items-center gap-3 rounded-xl bg-navy-surface-2 border border-navy-border p-3 hover:border-gold transition-colors"
                    >
                        <span class="flex items-center justify-center w-9 h-9 rounded-full bg-navy-surface text-gold shrink-0">
                            <x-dynamic-component :component="'heroicon-o-'.$link['icon']" class="w-4 h-4" aria-hidden="true" />
                        </span>
                        <span class="text-small font-medium text-cream">{{ $link['label'] }}</span>
                    </a>
                @endforeach
            </div>
        </div>
    </div>
@endcomponent
