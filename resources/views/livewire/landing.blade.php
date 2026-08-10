<div>
    {{-- Hero — بازتولید مستقیم از تصویر مرجع تأییدشدهٔ نهایی
         (D:\kolehchi-final-reference.png)، نه بازطراحی. ترکیب بصری غنی
         (کرهٔ زمین + مسیر پرواز + لپ‌تاپ + موبایل + چمدان + سپر تیک قرمز)
         دیگر با Tailwind/SVG بازسازی نشده — طبق دستور صریح («Do NOT
         substitute rich visuals with Heroicons/simple SVGs»)، مستقیماً از
         خودِ تصویر مرجع (با Pillow) برش خورده و در
         public/images/landing/reference/hero-composite.jpg ذخیره شده. کادر
         برش عمداً کارت شناور «ظرفیت بار/30KG» و نقاط Pagination را کنار
         گذاشته چون متن آن‌ها باید HTML واقعی/تأییدشده باشد، نه پیکسل ثابت.
         کارت‌های شناور (مسافر/مسیر/بار) اکنون HTML واقعی‌اند: عکس آواتار
         مسافر هم از همان تصویر مرجع برش خورده
         (avatar-traveler.jpg)، اما متن‌ها (مسافر/مسیر نمونهٔ تبریز↔میلان/
         ارسال بار) از کلیدهای ترجمهٔ تأییدشدهٔ موجود می‌آیند، نه متن نمایشی
         مرجع (YVR/IKA/۳۰KG که ساختگی/غیرتأییدشده بودند). چیدمان متن/تصویر
         طبق مرجع معکوس است: متن سمت چپ (md:col-start-2)، تصویر سمت راست
         (md:col-start-1). امشب فقط دسکتاپ کامل شد (طبق محدودهٔ درخواستی)،
         برای همین تصویر ترکیبی فعلاً hidden md:block است. --}}
    {{-- نکتهٔ رفع اشکال «نوار سفید زیر هدر»: علت واقعی، Padding بالای خودِ
         main (layouts/app.blade.php: class="... p-4 pb-28 md:pb-4") بود —
         p-4 مقدار بالا/چپ/راست را در همهٔ Breakpoint ها ثابت نگه می‌دارد
         (فقط pb با pb-28/md:pb-4 بازنویسی می‌شود)، پس هیرو با وجود
         margin-inline کامل (Full-bleed افقی) هنوز ۱rem از بالای main
         (که پس‌زمینهٔ bg-surface-alt روشن body از پشتش دیده می‌شود) فاصله
         داشت. -mt-4 دقیقاً همان ۱rem را خنثی می‌کند (نه یک Margin منفی
         حدسی) — چون خودِ main این مقدار را همیشه اعمال می‌کند، این اصلاح
         روی هر دو حالت موبایل/دسکتاپ درست است. --}}
    <section aria-labelledby="hero-heading" class="-mt-4 [margin-inline:calc(50%_-_50vw)] bg-gradient-to-br from-navy-surface via-void to-void">
        {{-- pb کاهش‌یافته (نسبت به pt که دست‌نخورده) — طبق فیدبک صریح
             («فاصلهٔ خالی زیاد بین کارت‌های شناور هیرو و عنوان خدمات»)،
             فقط پایین هیرو جمع‌تر شده؛ متن/دکمه/تصویر/کارت‌های شناور خودِ
             هیرو (که بالای همین Grid‌اند) هیچ تغییری نکرده‌اند. --}}
        <div class="max-w-6xl mx-auto px-4 md:px-10 pt-8 md:pt-10 pb-4 md:pb-5">
            {{-- ستون‌ها دیگر ۵۰/۵۰ نیستند — طبق فیدبک صریح («تصویر مثل یک عکس
                 کوچک مستطیلی به‌نظر می‌رسد»)، ستون تصویر اکنون سهم بیشتری
                 دارد (۱٫۱۵fr در برابر ۰٫۸۵fr متن) تا در همان تناسب طبیعی
                 عکس منبع (بدون کش‌آمدن/برش تازه) بزرگ‌تر دیده شود. Gap افقی
                 نیز کم شده تا متن و تصویر به هم نزدیک‌تر باشند. --}}
            <div class="grid grid-cols-1 md:grid-cols-[1.15fr_0.85fr] gap-y-6 gap-x-6 md:gap-x-10 items-center">
                {{-- ستون متن — طبق تصویر مرجع سمت چپ (md:col-start-2). --}}
                <div class="order-1 md:col-start-2 md:row-start-1 text-center md:text-start">
                    <div class="inline-flex items-center gap-1.5 border border-gold/40 rounded-full px-3 py-1.5 text-gold text-caption font-medium tracking-wide mb-4 md:mb-5">
                        <x-heroicon-o-shield-check class="w-3.5 h-3.5" aria-hidden="true" />
                        {{ __('landing.hero_badge') }}
                    </div>

                    <h1 id="hero-heading" class="text-3xl sm:text-4xl md:text-[2.75rem] font-normal leading-[1.3] text-cream whitespace-pre-line mb-4">
                        {{ __('landing.hero_heading') }}
                    </h1>
                    <p class="text-small md:text-lg text-cream-muted leading-snug md:leading-relaxed max-w-md mx-auto md:mx-0 mb-6 md:mb-7">
                        {{ __('landing.hero_subheading') }}
                    </p>

                    {{-- CTA — طبق تصویر مرجع، ثانویه اکنون یک دکمهٔ Outline
                         است (نه صرفاً لینک متنی)، اصلی توپر طلایی با فلش. --}}
                    <div class="flex flex-wrap items-center justify-center md:justify-start gap-3">
                        @auth
                            <a
                                href="{{ route('advertisements.create') }}"
                                class="inline-flex items-center gap-1.5 bg-gold text-void px-6 py-3 rounded-lg font-medium hover:bg-gold-dark transition-colors"
                                wire:navigate
                            >
                                {{ __('landing.cta_post_ad') }}
                                <x-heroicon-o-arrow-left class="w-4 h-4" aria-hidden="true" />
                            </a>
                            <a
                                href="{{ route('dashboard') }}"
                                class="inline-flex items-center gap-1.5 border-2 border-gold/60 text-gold px-6 py-3 rounded-lg font-medium hover:bg-gold hover:text-void hover:border-gold transition-colors"
                                wire:navigate
                            >
                                {{ __('landing.cta_dashboard') }}
                            </a>
                        @else
                            <a
                                href="{{ route('register') }}"
                                class="inline-flex items-center gap-1.5 bg-gold text-void px-6 py-3 rounded-lg font-medium hover:bg-gold-dark transition-colors"
                                wire:navigate
                            >
                                {{ __('landing.cta_register') }}
                                <x-heroicon-o-arrow-left class="w-4 h-4" aria-hidden="true" />
                            </a>
                            <a
                                href="{{ route('advertisements.index') }}"
                                class="inline-flex items-center gap-1.5 border-2 border-gold/60 text-gold px-6 py-3 rounded-lg font-medium hover:bg-gold hover:text-void hover:border-gold transition-colors"
                                wire:navigate
                            >
                                {{ __('landing.cta_browse') }}
                            </a>
                        @endauth
                    </div>

                    {{-- تصویر ترکیبی هیرو — نسخهٔ موبایل. فیدبک صریح: «تصویر
                         غنی تأییدشده از هیروی موبایل ناپدید شده». همان Asset
                         برش‌خوردهٔ دسکتاپ (نه تصویر/طرح تازه) اینجا با ارتفاع
                         محدود (max-h-56) و object-cover دوباره اضافه شده تا
                         موبایل هم بدون بیش‌ازحد بلندشدن هیرو، همان کره/پرواز/
                         لپ‌تاپ/موبایل/چمدان/سپر را ببیند. --}}
                    <div class="md:hidden mt-6 -mx-4">
                        <img
                            src="{{ asset('images/landing/reference/hero-composite.jpg') }}"
                            alt=""
                            class="w-full max-h-56 object-cover"
                            aria-hidden="true"
                        >
                    </div>

                    {{-- Phase 18E — home banner sponsor placement slot; renders nothing when no ad is currently eligible. Unchanged. --}}
                    <div class="max-w-md mx-auto md:mx-0 mt-6">
                        <livewire:commercial-advertisements.placement-slot placement="home_banner" />
                    </div>

                    {{-- کارت‌های شناور (مسافر/مسیر/بار) — طبق تصویر مرجع، زیر
                         CTA در ستون متن. عکس آواتار از تصویر مرجع برش خورده؛
                         متن‌ها از کلیدهای تأییدشدهٔ موجود (مسیر نمونهٔ
                         تبریز↔میلان، نه YVR/IKA ساختگی مرجع). --}}
                    <div class="flex flex-wrap justify-center md:justify-start gap-3 mt-6">
                        <div class="flex items-center gap-3 rounded-2xl bg-navy-surface border border-navy-border shadow-elevated p-3.5">
                            <span class="relative shrink-0">
                                <img src="{{ asset('images/landing/reference/avatar-traveler.jpg') }}" alt="" class="w-11 h-11 rounded-full object-cover" aria-hidden="true">
                                <span class="absolute -bottom-1 -end-1 flex items-center justify-center w-5 h-5 rounded-full bg-brand-red ring-2 ring-navy-surface">
                                    <x-heroicon-o-shield-check class="w-2.5 h-2.5 text-text-inverse" aria-hidden="true" />
                                </span>
                            </span>
                            <div>
                                <p class="text-small font-medium text-cream">{{ __('advertisements.type_traveler') }}</p>
                                <p class="text-caption text-gold">{{ __('landing.trust_verification_title') }}</p>
                            </div>
                        </div>

                        <div class="rounded-2xl bg-navy-surface border border-navy-border shadow-elevated p-3.5">
                            <p class="text-caption text-cream-muted mb-1.5">{{ __('landing.example_route_label') }}</p>
                            <div class="flex items-center gap-2 text-cream">
                                <span class="text-small font-medium">{{ __('landing.example_destination_label') }}</span>
                                <x-heroicon-o-paper-airplane class="w-4 h-4 text-gold rotate-180 shrink-0" aria-hidden="true" />
                                <span class="text-small font-medium">{{ __('landing.example_origin_label') }}</span>
                            </div>
                        </div>

                        <div class="rounded-2xl bg-navy-surface border border-navy-border shadow-elevated p-3.5 w-40">
                            <div class="flex items-center gap-2 mb-2">
                                <x-heroicon-o-archive-box class="w-4 h-4 text-gold" aria-hidden="true" />
                                <span class="text-small font-medium text-cream">{{ __('advertisements.type_cargo') }}</span>
                            </div>
                            <div class="h-1.5 rounded-full bg-navy-surface-2 overflow-hidden">
                                <div class="h-full w-2/3 rounded-full bg-gold"></div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ستون تصویر — طبق تصویر مرجع سمت راست (md:col-start-1)، فقط
                     دسکتاپ (طبق محدودهٔ امشب). ترکیب کره/پرواز/لپ‌تاپ/موبایل/
                     چمدان/سپر مستقیماً از تصویر مرجع برش خورده، نه بازسازی. --}}
                <div class="hidden md:block order-2 md:col-start-1 md:row-start-1" aria-hidden="true">
                    {{-- لبهٔ پایینی تصویر برش‌خورده قبلاً یک خط مستطیلی سخت
                         داشت. به‌جای تصویر/طرح تازه، همان Asset تأییدشده با
                         یک Mask گرادیانی محو می‌شود تا ~۱۸٪ پایینی به‌تدریج
                         در پس‌زمینهٔ Navy پشت سر خودش حل شود — کره/پرواز/
                         لپ‌تاپ/موبایل/چمدان/سپر (که در بخش بالا/میانی برش
                         هستند) دست‌نخورده و کامل باقی می‌مانند. --}}
                    <img
                        src="{{ asset('images/landing/reference/hero-composite.jpg') }}"
                        alt=""
                        class="w-full h-auto rounded-2xl"
                        style="-webkit-mask-image: linear-gradient(to bottom, black 82%, transparent 100%); mask-image: linear-gradient(to bottom, black 82%, transparent 100%);"
                    >
                </div>
            </div>
        </div>

        {{-- گذر پایانی — تنها خط طلایی مرز هیرو/خدمات. طبق فیدبک صریح («دو
             خط/نشان طلایی کوچک در این گذر»)، نوار تزئینی کوچک بالای عنوان
             خدمات (که پیش‌تر بلافاصله بعد از همین خط می‌آمد) حذف شده — این
             تنها یکی از آن دو بود که به‌عنوان مرز بخش‌ها در کل صفحه نگه
             داشته می‌شود (هم‌سو با الگوی هر مرز بخش دیگر). pb هم کاهش
             یافته تا فاصلهٔ کل تا عنوان خدمات جمع‌تر شود. --}}
        <div class="flex justify-center pb-3 md:pb-4" aria-hidden="true">
            <span class="w-24 md:w-32 h-px bg-gold/50"></span>
        </div>
    </section>

    {{-- خدمات و ماژول‌های آینده — طبق تصویر مرجع: شش کارت عکس‌دار با حاشیهٔ
         طلایی روی زمینهٔ تیرهٔ Navy تمام‌عرض. عکس‌های بالای هر کارت مستقیماً
         از تصویر مرجع برش خورده (نه Heroicons/عکس Stock)، در
         public/images/landing/reference/service-*.jpg.

         نکتهٔ مهم برای بازبینی: از شش ماژول تصویر مرجع، فقط سه‌ی اول (ارسال
         بار/مسافر/همسفر) متن تأییدشدهٔ کامل (عنوان+توضیح) در پروژه دارند.
         سه ماژول آینده (خرید از سایت‌های خارجی/رویدادها/تبلیغات هدفمند)
         هیچ کلید ترجمهٔ تأییدشده‌ای در lang/*/landing.php ندارند — طبق
         قاعدهٔ صریح «TEXT = approved existing project translations/copy،
         do NOT invent copy»، برای آن‌ها فقط عکس+عنوان (همان نامی که خودتان
         بارها در دستورالعمل‌ها تایپ کرده‌اید) اضافه شده، بدون توضیح ساختگی.
         اگر توضیح تأییدشده برای این سه بخواهید، لازم است کلیدهای تازه به
         lang اضافه شود (نیاز به تأیید شما دارد).

         ترتیب DOM: چون اولین فرزند Grid در سند RTL راست‌ترین ستون را
         می‌گیرد (نه چپ‌ترین)، و تصویر مرجع از چپ به راست چنین است: ارسال
         بار، مسافر، همسفر، خرید خارجی، رویدادها، تبلیغات — DOM باید
         برعکس این باشد تا در RTL درست بنشیند: [تبلیغات، رویدادها، خرید
         خارجی، همسفر، مسافر، ارسال بار]. (این اصلاح یک اشتباه دور قبل است:
         نسخهٔ سه‌کارتی قبلی این ترتیب را برعکس داشت.) --}}
    <section aria-labelledby="value-heading" class="[margin-inline:calc(50%_-_50vw)] bg-void">
        {{-- pt کاهش‌یافته (نسبت به pb که دست‌نخورده) — همراه با حذف نوار
             تزئینی کوچک بالای عنوان (رجوع به یادداشت گذر پایانی هیرو)، فاصلهٔ
             کل بین کارت‌های شناور هیرو و این عنوان اکنون در محدودهٔ
             ~۴۰-۶۰px هدف قرار می‌گیرد؛ pb (مرز خدمات/روند-کار) دست‌نخورده
             مانده چون خارج از محدودهٔ همین اصلاح است. --}}
        <div class="max-w-6xl mx-auto px-4 md:px-10 pt-4 md:pt-5 pb-8 md:pb-10">
            <h2 id="value-heading" class="text-h2 font-normal text-center text-cream mb-6 md:mb-8">
                {{ __('landing.value_heading') }}
            </h2>
            {{-- flex flex-col h-full روی هر کارت + mt-auto روی لینک: چون سه
                 ماژول آینده فقط عنوان دارند (بدون توضیح/لینک تأییدشده) و سه
                 سرویس واقعی عنوان+توضیح+لینک دارند، بدون این کار ارتفاع
                 کارت‌ها در یک ردیف نامساوی می‌شد — طبق فیدبک صریح «consistent
                 card heights». Grid به‌طور پیش‌فرض همهٔ آیتم‌ها را هم‌ارتفاعِ
                 بلندترین ردیف می‌کند؛ h-full داخل هر کارت از آن استفاده
                 می‌کند. --}}
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4 md:gap-5">
                {{-- تبلیغات هدفمند — ماژول آینده، بدون کلید ترجمهٔ تأییدشده. --}}
                <div class="flex flex-col h-full rounded-2xl border border-gold/25 bg-navy-surface overflow-hidden">
                    <img src="{{ asset('images/landing/reference/service-advertising.jpg') }}" alt="" class="w-full h-28 md:h-32 object-cover shrink-0" aria-hidden="true">
                    <div class="flex-1 p-3.5">
                        <div class="flex items-center gap-1.5">
                            <x-heroicon-o-megaphone class="w-4 h-4 text-gold shrink-0" aria-hidden="true" />
                            <h3 class="text-small font-medium text-cream">تبلیغات هدفمند</h3>
                        </div>
                    </div>
                </div>

                {{-- رویدادها — ماژول آینده، بدون کلید ترجمهٔ تأییدشده. --}}
                <div class="flex flex-col h-full rounded-2xl border border-gold/25 bg-navy-surface overflow-hidden">
                    <img src="{{ asset('images/landing/reference/service-events.jpg') }}" alt="" class="w-full h-28 md:h-32 object-cover shrink-0" aria-hidden="true">
                    <div class="flex-1 p-3.5">
                        <div class="flex items-center gap-1.5">
                            <x-heroicon-o-star class="w-4 h-4 text-gold shrink-0" aria-hidden="true" />
                            <h3 class="text-small font-medium text-cream">رویدادها</h3>
                        </div>
                    </div>
                </div>

                {{-- خرید از سایت‌های خارجی — ماژول آینده، بدون کلید ترجمهٔ تأییدشده. --}}
                <div class="flex flex-col h-full rounded-2xl border border-gold/25 bg-navy-surface overflow-hidden">
                    <img src="{{ asset('images/landing/reference/service-shopping.jpg') }}" alt="" class="w-full h-28 md:h-32 object-cover shrink-0" aria-hidden="true">
                    <div class="flex-1 p-3.5">
                        <div class="flex items-center gap-1.5">
                            <x-heroicon-o-shopping-cart class="w-4 h-4 text-gold shrink-0" aria-hidden="true" />
                            <h3 class="text-small font-medium text-cream">خرید از سایت‌های خارجی</h3>
                        </div>
                    </div>
                </div>

                <div class="flex flex-col h-full rounded-2xl border border-gold/25 bg-navy-surface overflow-hidden">
                    <img src="{{ asset('images/landing/reference/service-companion.jpg') }}" alt="" class="w-full h-28 md:h-32 object-cover shrink-0" aria-hidden="true">
                    <div class="flex flex-col flex-1 p-3.5">
                        <h3 class="text-small font-medium text-cream mb-1">{{ __('advertisements.type_companion') }}</h3>
                        <p class="text-caption text-cream-muted line-clamp-2 mb-2">{{ __('landing.value_companion_body') }}</p>
                        <span class="inline-flex items-center gap-1 text-caption text-gold font-medium mt-auto" aria-hidden="true">
                            {{ __('landing.recent_view_all') }}
                            <x-heroicon-o-arrow-left class="w-3 h-3" />
                        </span>
                    </div>
                </div>

                <div class="flex flex-col h-full rounded-2xl border border-gold/25 bg-navy-surface overflow-hidden">
                    <img src="{{ asset('images/landing/reference/service-traveler.jpg') }}" alt="" class="w-full h-28 md:h-32 object-cover shrink-0" aria-hidden="true">
                    <div class="flex flex-col flex-1 p-3.5">
                        <h3 class="text-small font-medium text-cream mb-1">{{ __('advertisements.type_traveler') }}</h3>
                        <p class="text-caption text-cream-muted line-clamp-2 mb-2">{{ __('landing.value_traveler_body') }}</p>
                        <span class="inline-flex items-center gap-1 text-caption text-gold font-medium mt-auto" aria-hidden="true">
                            {{ __('landing.recent_view_all') }}
                            <x-heroicon-o-arrow-left class="w-3 h-3" />
                        </span>
                    </div>
                </div>

                <div class="flex flex-col h-full rounded-2xl border border-gold/25 bg-navy-surface overflow-hidden">
                    <img src="{{ asset('images/landing/reference/service-cargo.jpg') }}" alt="" class="w-full h-28 md:h-32 object-cover shrink-0" aria-hidden="true">
                    <div class="flex flex-col flex-1 p-3.5">
                        <h3 class="text-small font-medium text-cream mb-1">{{ __('advertisements.type_cargo') }}</h3>
                        <p class="text-caption text-cream-muted line-clamp-2 mb-2">{{ __('landing.value_cargo_body') }}</p>
                        <span class="inline-flex items-center gap-1 text-caption text-gold font-medium mt-auto" aria-hidden="true">
                            {{ __('landing.recent_view_all') }}
                            <x-heroicon-o-arrow-left class="w-3 h-3" />
                        </span>
                    </div>
                </div>
            </div>
        </div>

        {{-- گذر پایانی این بخش — تنها خط طلایی مرز خدمات/روند-کار. طبق فیدبک
             صریح («duplicate gold divider lines»)، بخش روند-کار دیگر خط
             بالای خودش را ندارد؛ همین یک خط، تنها نشانگر این مرز است. --}}
        <div class="flex justify-center pb-4 md:pb-6" aria-hidden="true">
            <span class="w-24 md:w-32 h-px bg-gold/50"></span>
        </div>
    </section>

    {{-- روند کار — طبق فیدبک صریح («How-it-works must not be white»)، اکنون
         روی همان زمینهٔ تیرهٔ Navy تمام‌عرض بقیهٔ صفحه است (نه فقط دسکتاپ؛
         این Markup مشترک است، پس تبدیل رنگ روی هر دو اندازه اعمال می‌شود).
         جریان آیکونی فشرده، بدون جعبهٔ بیرونی؛ دایرهٔ آیکون توخالی
         (Border/متن gold — نسخهٔ روشن‌تر gold-deep قبلی روی زمینهٔ تیره
         کنتراست کافی نداشت). عنوان/متن کامل هر مرحله همچنان sr-only.

         خط طلایی بالای این بخش عمداً حذف شده (نه صرفاً کوچک‌شده): بخش قبلی
         (خدمات) همین مرز را با خط پایانی خودش نشان می‌دهد؛ وجود هر دو خط
         پشت‌سرهم دقیقاً همان «duplicate gold divider lines» گزارش‌شده بود. --}}
    <section aria-labelledby="how-it-works-heading" class="[margin-inline:calc(50%_-_50vw)] bg-void">
        <div class="max-w-6xl mx-auto px-4 md:px-10 py-8 md:py-10">
            <h2 id="how-it-works-heading" class="text-h2 font-normal text-center text-cream mb-6 md:mb-8">
                {{ __('landing.how_it_works_heading') }}
            </h2>

            {{-- ریشهٔ واقعی اسکرول عمودی ناخواسته: افزودن قبلی overflow-y-visible
                 کافی نبود، چون طبق مشخصات CSS Overflow، ترکیب visible روی یک
                 محور با مقداری غیر از visible (اینجا auto) روی محور دیگر
                 نامعتبر است — مرورگر مقدار visible را هم به auto تبدیل
                 می‌کند؛ یعنی overflow-x-auto + overflow-y-visible در عمل
                 دقیقاً همان overflow-x-auto + overflow-y-auto قبلی محاسبه
                 می‌شد، همان باگ را دوباره تولید می‌کرد. در دسکتاپ، چهار مرحله
                 به‌راحتی در max-w-6xl جا می‌شوند و اصلاً نیازی به اسکرول
                 افقی نیست؛ overflow-x-auto فقط برای موبایل لازم است. با
                 md:overflow-visible کل ظرف اسکرول‌شونده در دسکتاپ حذف می‌شود
                 (نه صرفاً یک محور آن)، نه پنهان‌سازی با CSS اسکرول‌بار. --}}
            <ol class="flex items-start justify-center gap-1 sm:gap-4 md:gap-8 overflow-x-auto md:overflow-visible">
                @foreach([
                    ['icon' => 'magnifying-glass', 'caption' => __('landing.how_step_1_caption'), 'title' => __('landing.how_step_1_title'), 'body' => __('landing.how_step_1_body')],
                    ['icon' => 'paper-airplane', 'caption' => __('landing.how_step_2_caption'), 'title' => __('landing.how_step_2_title'), 'body' => __('landing.how_step_2_body')],
                    ['icon' => 'check-circle', 'caption' => __('landing.how_step_3_caption'), 'title' => __('landing.how_step_3_title'), 'body' => __('landing.how_step_3_body')],
                    ['icon' => 'chat-bubble-left-right', 'caption' => __('landing.how_step_4_caption'), 'title' => __('landing.how_step_4_title'), 'body' => __('landing.how_step_4_body')],
                ] as $index => $step)
                    <li class="flex items-start shrink-0">
                        <div class="flex flex-col items-center text-center gap-2 w-16 sm:w-20 md:w-24">
                            <span class="text-caption text-cream-muted/70">{{ sprintf('%02d', $index + 1) }}</span>
                            <span class="flex items-center justify-center w-11 h-11 md:w-12 md:h-12 rounded-full border border-gold/40 text-gold">
                                <x-dynamic-component :component="'heroicon-o-'.$step['icon']" class="w-5 h-5 md:w-6 md:h-6" aria-hidden="true" />
                            </span>
                            <span class="text-caption md:text-small font-medium leading-tight text-cream">{{ $step['caption'] }}</span>
                            <span class="sr-only">{{ $step['title'] }}. {{ $step['body'] }}</span>
                        </div>

                        @unless($loop->last)
                            <span class="flex items-center justify-center w-4 sm:w-6 md:w-10 pt-8 md:pt-9 text-navy-border shrink-0" aria-hidden="true">
                                <x-heroicon-o-arrow-left class="w-4 h-4" />
                            </span>
                        @endunless
                    </li>
                @endforeach
            </ol>
        </div>

        <div class="flex justify-center pb-4 md:pb-6" aria-hidden="true">
            <span class="w-24 md:w-32 h-px bg-gold/50"></span>
        </div>
    </section>

    {{-- اعتماد و امنیت — بازگشت به زمینهٔ تیرهٔ Void (هم‌آهنگ با هیرو، دو
         «Bookend» غنی در صفحه) — Full-bleed مثل هیرو. حریم‌خصوصی/نظارت gold
         هستند (کنتراست gold روی void ≈۷.۸:۱)؛ فقط آیکون احرازهویت
         brand-red است — امضای اختصاصی تیک‌های احرازهویت کوله‌چی (کنتراست
         برابر با ≈۳.۳:۱ روی Void، بالای حداقل ۳:۱ WCAG برای عناصر گرافیکی،
         بررسی و تأیید شد؛ کل بخش اعتماد قرمز نشده، فقط همین یک نشان). متن
         هر سه مورد تغییر نکرده — فقط قالب‌بندی. معنای الزامی احراز هویت
         (اجباری‌بودن برای مسافران، بررسی مدارک پیش از انتشار، نشان برای
         تأییدشده‌ها) دست‌نخورده است.

         خط طلایی بالای این بخش هم حذف شده (همان دلیل روند-کار): خط پایانی
         بخش روند-کار همین مرز را قبلاً نشان می‌دهد. --}}
    <section aria-labelledby="trust-heading" class="[margin-inline:calc(50%_-_50vw)] bg-void">
        <div class="max-w-6xl mx-auto px-4 md:px-10 py-6 md:py-8">
            <h2 id="trust-heading" class="text-h2 font-normal text-center text-cream mb-6 md:mb-8">
                {{ __('landing.trust_heading') }}
            </h2>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-8 sm:gap-4 divide-y sm:divide-y-0 sm:divide-x divide-navy-border">
                <div class="first:pt-0 flex flex-col items-center text-center gap-2 pt-8 sm:pt-0 sm:px-6">
                    {{-- آیکون از shield-check عمومی به identification (کارت
                         هویت/سفر) تغییر کرد تا صریحاً «بررسی مدارک سفر» را
                         نشان دهد، نه یک نماد امنیتی مبهم؛ رنگ آن brand-red
                         است چون این دقیقاً همان نشان تیک احرازهویت کوله‌چی
                         است (طبق فیدبک، امضای قرمز مخصوص تیک‌های احرازهویت). --}}
                    <x-heroicon-o-identification class="w-6 h-6 text-brand-red" aria-hidden="true" />
                    <h3 class="text-small font-medium text-cream">{{ __('landing.trust_verification_title') }}</h3>
                    <p class="text-caption text-cream-muted max-w-[14rem]">{{ __('landing.trust_verification_body') }}</p>
                </div>
                <div class="flex flex-col items-center text-center gap-2 pt-8 sm:pt-0 sm:px-6">
                    <x-heroicon-o-lock-closed class="w-6 h-6 text-gold" aria-hidden="true" />
                    <h3 class="text-small font-medium text-cream">{{ __('landing.trust_privacy_title') }}</h3>
                    <p class="text-caption text-cream-muted max-w-[14rem]">{{ __('landing.trust_privacy_body') }}</p>
                </div>
                <div class="flex flex-col items-center text-center gap-2 pt-8 sm:pt-0 sm:px-6">
                    {{-- از flag (تداعی «گزارش» تنها) به eye تغییر کرد — نظارت/
                         حفاظت پلتفرم را نشان می‌دهد، مدرن و بدون تداعی
                         انتظامی/تهاجمی، طبق فیدبک صریح. --}}
                    <x-heroicon-o-eye class="w-6 h-6 text-gold" aria-hidden="true" />
                    <h3 class="text-small font-medium text-cream">{{ __('landing.trust_moderation_title') }}</h3>
                    <p class="text-caption text-cream-muted max-w-[14rem]">{{ __('landing.trust_moderation_body') }}</p>
                </div>
            </div>
        </div>

        {{-- گذر پایین — تنها خط مرز اعتماد/جدیدترین‌آگهی‌ها. --}}
        <div class="flex justify-center pb-3 md:pb-5" aria-hidden="true">
            <span class="w-24 md:w-32 h-px bg-gold/50"></span>
        </div>
    </section>

    {{-- پیش‌نمایش جدیدترین آگهی‌های عمومی — فقط از طریق
         AdvertisementQueryService::publicQuery() موجود (بدون Query/منطق تازه).
         طبق فیدبک صریح («Latest advertisements... must never be hidden/white»)
         اکنون همان زمینهٔ تیرهٔ Navy تمام‌عرض؛ فقط قالب‌بندی رنگ تغییر کرده،
         Query/داده دست‌نخورده است. خط طلایی بالای این بخش هم حذف شده —
         خط پایانی بخش اعتماد همین مرز را قبلاً نشان می‌دهد. --}}
    {{-- طبق فیدبک صریح («Empty Latest ads section... too tall»)، Padding
         بیرونی و فاصلهٔ عنوان اکنون به حالت خالی/پر مشروط است: منطق و
         Query (publicQuery()) دست‌نخورده، فقط وقتی آگهی‌ای نیست، فاصله‌ها
         جمع‌تر می‌شوند تا عنوان + پیام خالی + لینک «مشاهده همه» بدون فضای
         خالی بزرگ زیرشان، متعادل به‌نظر برسند. حالت واقعی/پر (که در Production
         رخ می‌دهد) دقیقاً همان Padding قبلی را حفظ کرده است. --}}
    <section aria-labelledby="recent-heading" class="[margin-inline:calc(50%_-_50vw)] bg-void">
        <div class="max-w-6xl mx-auto px-4 md:px-10 py-6 md:py-8">
            <div class="flex items-center justify-between {{ $recentListings->isEmpty() ? 'mb-3' : 'mb-6' }}">
                <h2 id="recent-heading" class="text-h2 font-normal text-cream">{{ __('landing.recent_heading') }}</h2>
                <a href="{{ route('advertisements.index') }}" class="text-small text-gold font-medium hover:underline" wire:navigate>
                    {{ __('landing.recent_view_all') }}
                </a>
            </div>

            @if($recentListings->isEmpty())
                <p class="text-small text-cream-muted">{{ __('landing.recent_empty') }}</p>
            @else
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 md:gap-5">
                    @foreach($recentListings as $advertisement)
                        <a href="{{ route('advertisements.show', $advertisement) }}" wire:navigate wire:key="recent-ad-{{ $advertisement->id }}" class="block h-full rounded-lg border border-navy-border bg-navy-surface hover:border-gold/50 transition-colors p-4 md:p-5">
                            <div class="text-caption text-gold font-medium mb-1">
                                {{ __('advertisements.type_'.$advertisement->type) }}
                            </div>
                            <h3 class="font-medium mb-1 text-cream">{{ $advertisement->title }}</h3>
                            <p class="text-small text-cream-muted">
                                {{ __('advertisements.route_line', [
                                    'from' => $advertisement->origin_city ?? $advertisement->origin_country ?? '-',
                                    'to' => $advertisement->destination_city ?? $advertisement->destination_country ?? '-',
                                ]) }}
                            </p>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    {{-- پانوشت — طبق فیدبک صریح، همان زمینهٔ تیرهٔ Navy تا انتهای صفحه ادامه دارد. --}}
    <footer class="[margin-inline:calc(50%_-_50vw)] bg-void">
        <div class="flex justify-center pt-4 md:pt-6" aria-hidden="true">
            <span class="w-24 md:w-32 h-px bg-gold/50"></span>
        </div>
        <div class="max-w-6xl mx-auto px-4 py-6 text-center text-small text-cream-muted">
            <div class="font-medium text-gold tracking-wide mb-3">{{ __('common.brand_name') }}</div>
            <div class="flex flex-wrap justify-center gap-4 mb-3">
                <a href="{{ route('privacy') }}" class="hover:text-gold" wire:navigate>{{ __('landing.privacy_title') }}</a>
                <a href="{{ route('terms') }}" class="hover:text-gold" wire:navigate>{{ __('landing.terms_title') }}</a>
            </div>
            <p>{{ __('landing.footer_rights', ['year' => now()->format('Y')]) }}</p>
        </div>
    </footer>
</div>
