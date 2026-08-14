<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @php
        /**
         * عنوان تب مرورگر مستقل از APP_NAME/.env ثابت شده («Kolehchi | کوله‌چی»)
         * چون APP_NAME تنظیم نشده بود و مرورگر پیش‌فرض Laravel پکیج را نشان
         * می‌داد؛ بدون تغییر .env یا config/app.php، فقط در لایهٔ Layout.
         *
         * <title> یک متن ساده (بدون CSS/HTML) است که برخی مرورگرها/سیستم‌عامل‌ها
         * جهت آن را به‌جای الگوریتم استاندارد Bidi (UAX #9)، از جهت سند
         * (اینجا dir="rtl") می‌گیرند؛ نتیجه، نمایش وارونهٔ بخش فارسی («یچه‌لوک»
         * به‌جای «کوله‌چی») بود، نه خرابی متن. برای رفع این مشکل، رشته با
         * نویسه‌های استاندارد یونیکد FSI/PDI (U+2068 / U+2069) ایزوله شده تا
         * جهت آن مستقل از سند و بر اساس اولین نویسهٔ قوی (K لاتین ⇒ چپ‌به‌راست)
         * تعیین شود — بدون هیچ وارونه‌سازی یا Reshape دستی نویسه‌های فارسی.
         */
        $brandTitle = "\u{2068}".'Kolehchi | کوله‌چی'."\u{2069}";
    @endphp
    <title>{{ isset($title) ? $title.' — '.$brandTitle : $brandTitle }}</title>
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <link rel="icon" type="image/png" href="{{ asset('icons/icon-192.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('icons/icon-192.png') }}">
    <meta name="theme-color" content="#C8102E">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="{{ __('common.brand_name') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
{{--
    پوشش سراسری «White Overlay» — یک لایهٔ پس‌زمینهٔ مشترک واحد (همان
    تصویر ترکیبی Hero + یک وش تیرهٔ ناوی/Void + یک حجاب بسیار کم‌رنگ سفید
    روی آن، هر سه در یک background-image واحد، دقیقاً همان تکنیک
    قطعی/بدون ابهام Stacking که برای layouts/admin.blade.php تأیید شد) در
    این Layout مشترک تعریف شده تا دیگر هر صفحهٔ کاربر جداگانه‌ای (Dashboard/
    Profile/Password/Telegram) مجبور نباشد خودش این تصویر/گرادیان را
    تکرار کند. صفحهٔ اصلی/Landing («home») عمداً از این پوشش مستثنا شده —
    آن صفحه هم از همین Layout استفاده می‌کند (Landing.php -> layout('layouts.app'))
    اما بخش‌های خودش (Hero و بقیه) از قبل کاملاً Full-bleed و مستقل‌اند و
    باید کاملاً دست‌نخورده بمانند؛ ایمن‌ترین راه تضمین «هیچ تغییری در
    Landing» فقط رد کردن کامل این پوشش برای همان یک Route است، نه تکیه بر
    این‌که لایه‌های خودِ Landing حتماً همه‌جا آن را می‌پوشانند.

    عمداً فقط پس‌زمینه/تصویر تغییر کرده — رنگ متن پیش‌فرض body (text-text)
    دست‌نخورده مانده. تغییر آن به یک رنگ روشن می‌توانست متن‌های بدون کلاس
    رنگ صریح که همین الان داخل کارت‌های bg-white صفحات هنوز بازطراحی‌نشده
    (مثلاً بسیاری از صفحات Admin/Advertisements/Contact-Requests) روی
    پس‌زمینهٔ سفید همان کارت نامرئی کند (چون Preflight تیلویند
    background-color عناصر فرم را transparent می‌کند، نه رنگ متن را) —
    این دقیقاً همان ریسکی است که دستور صریح این مرحله («با احتیاط») از آن
    نگران بود.
--}}
@php
    $isLandingPage = request()->routeIs('home');
@endphp
<body class="{{ $isLandingPage ? 'bg-surface-alt' : 'bg-void' }} text-text font-sans min-h-screen overflow-x-hidden">
    @unless($isLandingPage)
        <div
            class="fixed inset-0 z-0"
            style="background-image: linear-gradient(rgba(240, 244, 248, 0.06), rgba(240, 244, 248, 0.10)), linear-gradient(135deg, rgba(18, 21, 31, 0.72), rgba(10, 12, 19, 0.60), rgba(10, 12, 19, 0.72)), url('{{ asset('images/landing/reference/hero-composite.jpg') }}'); background-size: cover; background-position: center; background-repeat: no-repeat;"
            aria-hidden="true"
        ></div>
    @endunless

    <div class="relative z-10">
        <a
            href="#main-content"
            class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:bg-white focus:text-brand-red focus:rounded focus:px-4 focus:py-2 focus:shadow-lg"
        >
            {{ __('common.skip_to_content') }}
        </a>

        <x-site-nav />

        {{-- pb قبلی (pb-28) یک عدد ثابت حدسی بود که env(safe-area-inset-bottom)
             واقعی دستگاه را در نظر نمی‌گرفت؛ اکنون پویا محاسبه می‌شود: ارتفاع
             واقعی Bottom-nav (h-16 = ۴rem) + Padding داخلی آن (۶px) + ناحیهٔ
             امن دستگاه + فاصلهٔ تنفس اضافه، تا محتوا (خصوصاً کارت‌های خدمات/
             اعتماد/فوتر) هرگز پشت نوار ثابت پنهان نشود. --}}
        <main id="main-content" class="max-w-6xl mx-auto p-4 pb-[calc(4rem+6px+env(safe-area-inset-bottom)+1.5rem)] md:pb-4">
            @isset($breadcrumbs)
                <x-breadcrumbs :items="$breadcrumbs" />
            @endisset

            {{ $slot }}
        </main>

        <x-bottom-nav />
    </div>

    @livewireScripts
</body>
</html>
