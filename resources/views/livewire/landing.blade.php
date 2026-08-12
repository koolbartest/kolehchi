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
        {{-- pt موبایل کاهش‌یافته (نسبت به md:pt-10 که دست‌نخورده) — طبق
             فیدبک صریح («فاصلهٔ هدر تا بج کاهش یابد»)؛ هیچ تغییری روی
             دسکتاپ. pb اکنون در هر دو اندازه کاهش یافته — طبق فیدبک صریح
             («بعد از حذف کارت مسیر، فاصلهٔ پایین هیرو تا خدمات هم در
             دسکتاپ جمع‌تر شود تا عنوان زودتر دیده شود»). --}}
        <div class="max-w-6xl mx-auto px-4 md:px-10 pt-5 md:pt-10 lg:pt-0 pb-2 md:pb-3">
            {{-- ستون‌ها دیگر ۵۰/۵۰ نیستند — طبق فیدبک صریح («تصویر مثل یک عکس
                 کوچک مستطیلی به‌نظر می‌رسد»)، ستون تصویر اکنون سهم بیشتری
                 دارد (۱٫۱۵fr در برابر ۰٫۸۵fr متن) تا در همان تناسب طبیعی
                 عکس منبع (بدون کش‌آمدن/برش تازه) بزرگ‌تر دیده شود. Gap افقی
                 نیز کم شده تا متن و تصویر به هم نزدیک‌تر باشند. --}}
            <div class="grid grid-cols-1 md:grid-cols-[1.15fr_0.85fr] gap-y-6 gap-x-6 md:gap-x-10 items-center">
                {{-- ستون متن — طبق تصویر مرجع سمت چپ (md:col-start-2). --}}
                <div class="order-1 md:col-start-2 md:row-start-1 text-center md:text-start">
                    {{-- بج «ارتباط بدون مرز» طبق تصمیم نهایی صریح («بعد از
                         چند تلاش ساختاری، موقعیت آن روی هر دو اندازه هنوز
                         نادرست است») به‌طور کامل از Hero حذف شد — نه فقط
                         Margin/Gap اطرافش، بلکه خودِ Wrapper/آیکون/متنش هم.
                         چیزی جایگزین آن نشده و هیچ فضای خالی/ردیف خالی به
                         جایش باقی نمانده؛ H1 اکنون اولین عنصر واقعی ستون
                         متن است، بدون Wrapper اضافه دورش (چون دیگر فرزند
                         دومی برای گروه‌بندی با آن وجود ندارد). کلید ترجمهٔ
                         landing.hero_badge عمداً در lang/*/landing.php
                         دست‌نخورده باقی مانده (طبق دستور صریح «کوچک‌ترین
                         تغییر امن»)، فقط مصرف آن در همین View حذف شده.
                         تایپوگرافی هیرو — بازبینی دوم طبق فیدبک صریح: Estedad
                         همچنان در پروژه نصب نیست (رجوع به یادداشت
                         resources/css/app.css — عمداً حذف شده؛ بدون افزودن
                         Dependency تازه)؛ با سیستم فونت موجود (IBM Plex Sans
                         Arabic)، عنوان font-medium (۵۰۰) با leading-[1.45]
                         است — دست‌نخورده نسبت به دور قبل. --}}
                    <h1 id="hero-heading" class="text-3xl sm:text-4xl md:text-[2.75rem] font-medium leading-[1.45] tracking-normal text-cream whitespace-pre-line mb-4">
                        {{ __('landing.hero_heading') }}
                    </h1>
                    <p class="text-small md:text-lg text-cream-muted leading-relaxed max-w-md mx-auto md:mx-0 mb-6 md:mb-7">
                        {{ __('landing.hero_subheading') }}
                    </p>

                    {{-- CTA + کارت‌های شناور — طبق فیدبک صریح، در دسکتاپ این
                         چهار عضو (دو دکمهٔ CTA + دو کارت مسافر/بار) عضو
                         مستقیم یک Grid ۲×۲ یکپارچه‌اند (عرض/ارتفاع مساوی،
                         Gap متوازن). دو Wrapper داخلی (دکمه‌ها، کارت‌ها) در
                         موبایل رفتار قبلی خودشان (Flex-wrap مرکزچین برای
                         دکمه‌ها، Grid دوستونه برای کارت‌ها) را دقیقاً حفظ
                         می‌کنند؛ در دسکتاپ با md:contents بدون‌جعبه می‌شوند
                         تا فرزندان واقعی‌شان (۲دکمه+۲کارت) مستقیماً عضو
                         همین Grid بیرونی شوند. md:auto-rows-fr هر دو ردیف
                         Grid را هم‌ارتفاع می‌کند — همان ترازبندی ۲×۲
                         تأییدشده. Slot اسپانسر (که معمولاً چون آگهی فعالی
                         ندارد چیزی رندر نمی‌کند) بعد از این بلوک منتقل شده —
                         بدون اثر بصری روی چیدمان موبایل تأییدشده یا محتوای/
                         رفتار خودِ Slot. --}}
                    <div class="md:grid md:grid-cols-2 md:auto-rows-fr md:gap-3">
                        {{-- دکمه‌های CTA — طبق تصویر مرجع، ثانویه Outline
                             است، اصلی توپر طلایی با فلش. --}}
                        <div class="flex flex-wrap items-center justify-center md:justify-start gap-3 md:contents">
                            @auth
                                <a
                                    href="{{ route('advertisements.create') }}"
                                    class="inline-flex items-center justify-center gap-1.5 bg-gold text-void px-6 py-3 rounded-lg font-medium hover:bg-gold-dark transition-colors md:w-full md:h-full"
                                    wire:navigate
                                >
                                    {{ __('landing.cta_post_ad') }}
                                    <x-heroicon-o-arrow-left class="w-4 h-4" aria-hidden="true" />
                                </a>
                                <a
                                    href="{{ route('dashboard') }}"
                                    class="inline-flex items-center justify-center gap-1.5 border-2 border-gold/60 text-gold px-6 py-3 rounded-lg font-medium hover:bg-gold hover:text-void hover:border-gold transition-colors md:w-full md:h-full"
                                    wire:navigate
                                >
                                    {{ __('landing.cta_dashboard') }}
                                </a>
                            @else
                                <a
                                    href="{{ route('register') }}"
                                    class="inline-flex items-center justify-center gap-1.5 bg-gold text-void px-6 py-3 rounded-lg font-medium hover:bg-gold-dark transition-colors md:w-full md:h-full"
                                    wire:navigate
                                >
                                    {{ __('landing.cta_register') }}
                                    <x-heroicon-o-arrow-left class="w-4 h-4" aria-hidden="true" />
                                </a>
                                <a
                                    href="{{ route('advertisements.index') }}"
                                    class="inline-flex items-center justify-center gap-1.5 border-2 border-gold/60 text-gold px-6 py-3 rounded-lg font-medium hover:bg-gold hover:text-void hover:border-gold transition-colors md:w-full md:h-full"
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
                             لپ‌تاپ/موبایل/چمدان/سپر را ببیند. md:hidden یعنی این
                             عنصر در دسکتاپ اصلاً رندر نمی‌شود، پس در Grid ۲×۲
                             دسکتاپ هیچ سلولی اشغال نمی‌کند. --}}
                        <div class="md:hidden mt-4 -mx-4">
                            <img
                                src="{{ asset('images/landing/reference/hero-composite.jpg') }}"
                                alt=""
                                class="w-full max-h-56 object-cover"
                                aria-hidden="true"
                            >
                        </div>

                        {{-- کارت‌های شناور (مسافر/بار) — عکس آواتار از تصویر
                             مرجع برش خورده؛ متن‌ها از کلیدهای تأییدشدهٔ
                             موجود. کارت «مسیرهای نمونه» طبق فیدبک صریح
                             به‌طور کامل حذف شد (نه فقط مخفی در موبایل) — هم
                             چون در موبایل اضافه بود، هم چون در دسکتاپ باعث
                             می‌شد کارت «ارسال بار» به ردیف دوم Wrap شود.
                             چیزی جایگزین آن نشده. --}}
                        <div class="grid grid-cols-2 gap-2 mt-4 md:mt-0 md:contents">
                            {{-- پدینگ/آواتار/Gap موبایل کمی کوچک‌تر (فقط برای
                                 جاگیری متوازن در Grid دو‌ستونه ۳۲۰px)، دسکتاپ
                                 عرض/ارتفاع کامل سلول خودش را پر می‌کند (طبق
                                 الزام «عرض/ارتفاع مساوی» Grid ۲×۲). سپر تیک
                                 قرمز (نشان احرازهویت) اندازهٔ ثابت خودش را
                                 حفظ کرده. طبق فیدبک تایپوگرافی، برچسب
                                 برجستهٔ «مسافر» و کپشن «احراز هویت مسافران»
                                 font-medium (۵۰۰) با leading بازتر دارند. --}}
                            <div class="flex items-center gap-2 md:gap-3 rounded-2xl bg-navy-surface border border-navy-border shadow-elevated p-2.5 md:p-3.5 w-full md:w-full md:h-full">
                                <span class="relative shrink-0">
                                    <img src="{{ asset('images/landing/reference/avatar-traveler.jpg') }}" alt="" class="w-9 h-9 md:w-11 md:h-11 rounded-full object-cover" aria-hidden="true">
                                    <span class="absolute -bottom-1 -end-1 flex items-center justify-center w-5 h-5 rounded-full bg-brand-red ring-2 ring-navy-surface">
                                        <x-heroicon-o-shield-check class="w-2.5 h-2.5 text-text-inverse" aria-hidden="true" />
                                    </span>
                                </span>
                                <div>
                                    <p class="text-small font-medium leading-snug text-cream">{{ __('advertisements.type_traveler') }}</p>
                                    <p class="text-caption font-medium leading-snug text-gold">{{ __('landing.trust_verification_title') }}</p>
                                </div>
                            </div>

                            <div class="rounded-2xl bg-navy-surface border border-navy-border shadow-elevated p-2.5 md:p-3.5 w-full md:w-full md:h-full flex flex-col md:justify-center">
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

                    {{-- Phase 18E — home banner sponsor placement slot; renders nothing when no ad is currently eligible. --}}
                    <div class="max-w-md mx-auto md:mx-0 mt-4 md:mt-6">
                        <livewire:commercial-advertisements.placement-slot placement="home_banner" />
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

        {{-- گذر پایانی — طبق فیدبک صریح («در موبایل یک خط تیره/سیاه اضافه
             بین کارت‌های شناور و عنوان خدمات دیده می‌شود») این خط اکنون
             فقط در دسکتاپ نمایش داده می‌شود (hidden md:flex) — همان خط
             نازک طلایی (bg-gold/50) که روی پس‌زمینهٔ تیرهٔ Navy در اندازهٔ
             کوچک موبایل کم‌کنتراست/تیره به‌نظر می‌رسید، نه یک المان سیاه
             جداگانه. بدون جایگزین برای موبایل — گذر هیرو به خدمات اکنون
             در موبایل بدون هیچ خط تزئینی است. --}}
        <div class="hidden md:flex justify-center md:pb-3" aria-hidden="true">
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
        <div class="max-w-6xl mx-auto px-4 md:px-10 pt-3 md:pt-4 pb-4 md:pb-5">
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
                            <h3 class="text-small font-medium leading-snug text-cream">تبلیغات هدفمند</h3>
                        </div>
                    </div>
                </div>

                {{-- رویدادها — ماژول آینده، بدون کلید ترجمهٔ تأییدشده. --}}
                <div class="flex flex-col h-full rounded-2xl border border-gold/25 bg-navy-surface overflow-hidden">
                    <img src="{{ asset('images/landing/reference/service-events.jpg') }}" alt="" class="w-full h-28 md:h-32 object-cover shrink-0" aria-hidden="true">
                    <div class="flex-1 p-3.5">
                        <div class="flex items-center gap-1.5">
                            <x-heroicon-o-star class="w-4 h-4 text-gold shrink-0" aria-hidden="true" />
                            <h3 class="text-small font-medium leading-snug text-cream">رویدادها</h3>
                        </div>
                    </div>
                </div>

                {{-- خرید از سایت‌های خارجی — ماژول آینده، بدون کلید ترجمهٔ تأییدشده. --}}
                <div class="flex flex-col h-full rounded-2xl border border-gold/25 bg-navy-surface overflow-hidden">
                    <img src="{{ asset('images/landing/reference/service-shopping.jpg') }}" alt="" class="w-full h-28 md:h-32 object-cover shrink-0" aria-hidden="true">
                    <div class="flex-1 p-3.5">
                        <div class="flex items-center gap-1.5">
                            <x-heroicon-o-shopping-cart class="w-4 h-4 text-gold shrink-0" aria-hidden="true" />
                            <h3 class="text-small font-medium leading-snug text-cream">خرید از سایت‌های خارجی</h3>
                        </div>
                    </div>
                </div>

                <div class="flex flex-col h-full rounded-2xl border border-gold/25 bg-navy-surface overflow-hidden">
                    <img src="{{ asset('images/landing/reference/service-companion.jpg') }}" alt="" class="w-full h-28 md:h-32 object-cover shrink-0" aria-hidden="true">
                    <div class="flex flex-col flex-1 p-3.5">
                        <h3 class="text-small font-medium leading-snug text-cream mb-1">{{ __('advertisements.type_companion') }}</h3>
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
                        <h3 class="text-small font-medium leading-snug text-cream mb-1">{{ __('advertisements.type_traveler') }}</h3>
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
                        <h3 class="text-small font-medium leading-snug text-cream mb-1">{{ __('advertisements.type_cargo') }}</h3>
                        <p class="text-caption text-cream-muted line-clamp-2 mb-2">{{ __('landing.value_cargo_body') }}</p>
                        <span class="inline-flex items-center gap-1 text-caption text-gold font-medium mt-auto" aria-hidden="true">
                            {{ __('landing.recent_view_all') }}
                            <x-heroicon-o-arrow-left class="w-3 h-3" />
                        </span>
                    </div>
                </div>
            </div>
        </div>

    </section>

    {{-- روند کار — طبق فیدبک صریح («How-it-works must not be white»)، اکنون
         روی همان زمینهٔ تیرهٔ Navy تمام‌عرض بقیهٔ صفحه است (نه فقط دسکتاپ؛
         این Markup مشترک است، پس تبدیل رنگ روی هر دو اندازه اعمال می‌شود).
         جریان آیکونی فشرده، بدون جعبهٔ بیرونی؛ دایرهٔ آیکون توخالی
         (Border/متن gold — نسخهٔ روشن‌تر gold-deep قبلی روی زمینهٔ تیره
         کنتراست کافی نداشت). عنوان/متن کامل هر مرحله همچنان sr-only.

         طبق فیدبک صریح («فضای تزئینی غیرضروری قبل و بعد از روند-کار»)، خط
         طلایی مرز خدمات/روند-کار (که قبلاً انتهای بخش خدمات بود) به‌طور
         کامل حذف شده — نه فقط کوچک‌شده، هیچ جایگزینی هم اضافه نشده. گذار
         اکنون صرفاً با فاصلهٔ عمودی جمع‌تر (pt/pb هر دو بخش کاهش‌یافته)
         طبیعی به‌نظر می‌رسد. --}}
    <section aria-labelledby="how-it-works-heading" class="[margin-inline:calc(50%_-_50vw)] bg-void">
        <div class="max-w-6xl mx-auto px-4 md:px-10 pt-4 md:pt-5 pb-4 md:pb-5">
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

         طبق فیدبک صریح، خط طلایی بالای این بخش (مرز روند-کار/اعتماد) هم
         به‌طور کامل حذف شده — بدون جایگزین؛ pt بخش هم کاهش یافته تا این
         گذار هم مثل خدمات/روند-کار جمع‌تر و طبیعی‌تر به‌نظر برسد. --}}
    <section aria-labelledby="trust-heading" class="[margin-inline:calc(50%_-_50vw)] bg-void">
        <div class="max-w-6xl mx-auto px-4 md:px-10 pt-4 md:pt-5 pb-5 md:pb-6">
            <h2 id="trust-heading" class="text-h2 font-normal text-center text-cream mb-4 md:mb-8">
                {{ __('landing.trust_heading') }}
            </h2>
            {{-- فشرده‌سازی موبایل — طبق فیدبک صریح («بخش اعتماد در موبایل
                 خیلی طولانی است»): علت واقعی، جمع دو فاصلهٔ همزمان بین هر
                 دو آیتم پشت‌سرهم بود — هم gap-8 خودِ Grid (۳۲px) و هم pt-8
                 مستقل هر آیتم (۳۲px دیگر) با هم اعمال می‌شدند (۶۴px جمعِ
                 واقعی، نه ۳۲px). اکنون gap-3 (۱۲px) + pt-5 (۲۰px) = ۳۲px،
                 نصف مقدار قبلی، بدون تغییر خوانایی متن/آیکون‌ها. دسکتاپ
                 (sm:gap-4 / sm:pt-0) دست‌نخورده مانده. --}}
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-4 divide-y sm:divide-y-0 sm:divide-x divide-navy-border">
                <div class="first:pt-0 flex flex-col items-center text-center gap-2 pt-5 sm:pt-0 sm:px-6">
                    {{-- آیکون از shield-check عمومی به identification (کارت
                         هویت/سفر) تغییر کرد تا صریحاً «بررسی مدارک سفر» را
                         نشان دهد، نه یک نماد امنیتی مبهم؛ رنگ آن brand-red
                         است چون این دقیقاً همان نشان تیک احرازهویت کوله‌چی
                         است (طبق فیدبک، امضای قرمز مخصوص تیک‌های احرازهویت). --}}
                    <x-heroicon-o-identification class="w-6 h-6 text-brand-red" aria-hidden="true" />
                    <h3 class="text-small font-medium text-cream">{{ __('landing.trust_verification_title') }}</h3>
                    <p class="text-caption text-cream-muted max-w-[14rem]">{{ __('landing.trust_verification_body') }}</p>
                </div>
                <div class="flex flex-col items-center text-center gap-2 pt-5 sm:pt-0 sm:px-6">
                    <x-heroicon-o-lock-closed class="w-6 h-6 text-gold" aria-hidden="true" />
                    <h3 class="text-small font-medium text-cream">{{ __('landing.trust_privacy_title') }}</h3>
                    <p class="text-caption text-cream-muted max-w-[14rem]">{{ __('landing.trust_privacy_body') }}</p>
                </div>
                <div class="flex flex-col items-center text-center gap-2 pt-5 sm:pt-0 sm:px-6">
                    {{-- از flag (تداعی «گزارش» تنها) به eye تغییر کرد — نظارت/
                         حفاظت پلتفرم را نشان می‌دهد، مدرن و بدون تداعی
                         انتظامی/تهاجمی، طبق فیدبک صریح. --}}
                    <x-heroicon-o-eye class="w-6 h-6 text-gold" aria-hidden="true" />
                    <h3 class="text-small font-medium text-cream">{{ __('landing.trust_moderation_title') }}</h3>
                    <p class="text-caption text-cream-muted max-w-[14rem]">{{ __('landing.trust_moderation_body') }}</p>
                </div>
            </div>
        </div>

    </section>

    {{-- پانوشت — طبق فیدبک صریح («محتوای پانوشت هنوز چند ردیف است»)، هر
         چهار عضو (نام‌برند، حریم‌خصوصی، قوانین، کپی‌رایت) اکنون عضو مستقیم
         یک ردیف Flex واحدند (نه سه بلوک جدا با mb بین‌شان)، با جداکنندهٔ
         عمودی ظریف (خط ۱px، نه کاراکتر «|» متنی، تا مستقل از فونت/Bidi
         همیشه یکسان رندر شود) بین هر دو عضو. در دسکتاپ (max-w-6xl) این
         ردیف همیشه در یک خط جا می‌شود. flex-wrap حفظ شده تا در موبایل
         بسیار باریک (که متن کامل واقعاً جا نمی‌شود) به‌جای Overflow افقی،
         با ظرافت به دو خط بشکند — بدون هیچ Overflow. Padding عمودی هم
         کاهش یافته (py-5→py-3/py-4) طبق «کاهش Padding غیرضروری پانوشت».

         ریشهٔ واقعی «نوار سفید نزدیک پایین موبایل، بالای Bottom Nav» (دور
         قبل) و رفع اشکال آن: layouts/app.blade.php's <main> خودش
         pb-[calc(4rem+6px+env(safe-area-inset-bottom)+1.5rem)] دارد (فضای
         امن واقعی برای Bottom Nav ثابت، در همهٔ صفحات مشترک). <main>
         پس‌زمینه ندارد، پس این Padding خودش bg-surface-alt روشن body را
         نشان می‌داد. رفع دور قبل (-mb با همان مقدار روی پانوشت) درست همان
         نوار سفید را حذف کرد، اما چون -mb دقیقاً همان فضای امن main را هم
         خنثی می‌کرد، عملاً هیچ فاصلهٔ واقعی‌ای بین محتوای پانوشت/اعتماد و
         Bottom Nav باقی نمی‌ماند — دقیقاً همان اشکال «همپوشانی Bottom Nav
         با آخرین آیتم اعتماد» که این دور گزارش شد.

         رفع اشکال ریشه‌ای این دور: همان -mb حفظ شده (هنوز لازم است تا نوار
         سفید برنگردد)، اما اکنون یک pb با دقیقاً همان مقدار مستقیماً روی
         خودِ <footer> (نه main) هم اضافه شده. نتیجهٔ ترکیب این دو روی
         جعبهٔ پانوشت: ارتفاع واقعی (Border-box) پانوشت به‌اندازهٔ همان فضای
         امن بزرگ‌تر می‌شود (توسط pb تازه)، در حالی که margin-bottom منفی
         دقیقاً همان مقدار را از محاسبهٔ ارتفاع خودکار main کم می‌کند —
         نتیجهٔ خالص: کل همان فضای امن حفظ می‌شود (نه صفر، نه تکراری)، اما
         این‌بار به‌عنوان Padding داخلی خودِ پانوشت (پس‌زمینهٔ bg-void
         تیره‌اش این ناحیه را هم می‌پوشاند) نه Padding بی‌رنگ main. یعنی نه
         نوار سفید/خاکستری برمی‌گردد، نه محتوای واقعی زیر Bottom Nav
         پنهان می‌ماند — بدون Clip/Overflow-hidden، بدون Margin منفی حدسی
         (هر دو مقدار حتی-دقیق‌تر از main کپی شده‌اند، نه تخمینی). --}}
    <footer class="[margin-inline:calc(50%_-_50vw)] bg-void -mb-[calc(4rem+6px+env(safe-area-inset-bottom)+1.5rem)] md:-mb-4 pb-[calc(4rem+6px+env(safe-area-inset-bottom)+1.5rem)] md:pb-4">
        <div class="max-w-6xl mx-auto px-4 py-3 md:py-4 text-center text-small text-cream-muted">
            <div class="flex flex-wrap items-center justify-center gap-x-3 gap-y-1.5">
                <span class="font-medium text-gold tracking-wide">{{ __('common.brand_name') }}</span>
                <span class="w-px h-3 bg-navy-border" aria-hidden="true"></span>
                <a href="{{ route('privacy') }}" class="hover:text-gold" wire:navigate>{{ __('landing.privacy_title') }}</a>
                <span class="w-px h-3 bg-navy-border" aria-hidden="true"></span>
                <a href="{{ route('terms') }}" class="hover:text-gold" wire:navigate>{{ __('landing.terms_title') }}</a>
                <span class="w-px h-3 bg-navy-border" aria-hidden="true"></span>
                <span>{{ __('landing.footer_rights', ['year' => now()->format('Y')]) }}</span>
            </div>
        </div>
    </footer>
</div>
