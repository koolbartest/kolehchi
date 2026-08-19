{{-- بازطراحی صفحهٔ اتصال تلگرام — پس‌زمینه/تصویر Hero اکنون از
     layouts/app.blade.php (پوشش سراسری White Overlay) می‌آید، دیگر اینجا
     تکرار نشده. وضعیت متصل/غیرمتصل
     مستقیماً از auth()->user()->telegram_user_id در همین View خوانده
     می‌شود — دقیقاً همان الگویی که dashboard.blade.php از قبل استفاده
     می‌کند — بدون هیچ تغییری در LinkTelegram.php. تولید لینک جدید هرگز
     اتصال فعلی را فوراً جایگزین نمی‌کند (TelegramLinkService::
     generateLinkToken فقط جدول telegram_link_tokens را تغییر می‌دهد، نه
     users)؛ اتصال فعلی فقط زمانی جایگزین می‌شود که لینک جدید واقعاً در
     تلگرام تأیید/مصرف شود (consumeLinkToken، از طریق Webhook). به همین
     دلیل نمایش این پیام اطمینان‌بخش برای کاربر متصل، توصیف‌کنندهٔ رفتار
     واقعی Backend است، نه یک وعدهٔ UI بدون پشتوانه. هرگز telegram_username/
     telegram_user_id خام در این صفحه نمایش داده نمی‌شود — فقط وضعیت
     Boolean و لینک تازه‌ساخته‌شده (که فقط حاوی Token است، نه هویت
     تلگرام). --}}
@php
    $telegramConnected = filled(auth()->user()->telegram_user_id);
@endphp
<div class="relative isolate overflow-hidden min-h-screen -mt-4 -mb-[calc(4rem+6px+env(safe-area-inset-bottom)+1.5rem)] md:-mb-4 [margin-inline:calc(50%_-_50vw)] pb-[calc(4rem+6px+env(safe-area-inset-bottom)+1.5rem)] md:pb-4">
    <div class="relative max-w-md mx-auto px-4 md:px-6 pt-6 md:pt-8">
        <a
            href="{{ route('profile.edit') }}"
            wire:navigate
            class="inline-flex items-center gap-1.5 text-small text-cream-muted hover:text-gold transition-colors mb-4"
        >
            <x-heroicon-o-arrow-right class="w-4 h-4" aria-hidden="true" />
            {{ __('profile.title') }}
        </a>

        <x-onboarding-gate-notice />

        <div class="bg-navy-surface border border-navy-border rounded-2xl shadow-elevated p-5 md:p-6">
            <div class="flex items-center gap-3 mb-4">
                <span class="flex items-center justify-center w-9 h-9 rounded-full bg-navy-surface-2 text-gold shrink-0">
                    <x-heroicon-o-paper-airplane class="w-4 h-4" aria-hidden="true" />
                </span>
                <h1 class="text-lg font-bold text-cream">{{ __('telegram.link_page_title') }}</h1>
            </div>

            {{-- نشان وضعیت متصل/غیرمتصل — هرگز username/id خام نشان داده
                 نمی‌شود، فقط این وضعیت Boolean. --}}
            @if($telegramConnected)
                <span class="inline-flex items-center gap-1.5 rounded-full bg-navy-surface-2 border border-gold/30 text-gold px-3 py-1 text-caption font-medium mb-4">
                    <x-heroicon-o-check-circle class="w-3.5 h-3.5" aria-hidden="true" />
                    {{ __('telegram.status_connected') }}
                </span>
            @else
                <span class="inline-flex items-center gap-1.5 rounded-full bg-navy-surface-2 border border-navy-border text-cream-muted px-3 py-1 text-caption font-medium mb-4">
                    <span class="w-1.5 h-1.5 rounded-full bg-cream-muted/50" aria-hidden="true"></span>
                    {{ __('telegram.status_not_connected') }}
                </span>
            @endif

            @if(! $botConfigured)
                <div class="rounded-lg bg-navy-surface-2 border border-navy-border text-cream-muted px-4 py-3 text-small">
                    {{ __('telegram.link_unavailable') }}
                </div>
            @else
                <p class="text-small text-cream-muted mb-4">
                    {{ $telegramConnected ? __('telegram.reconnect_helper') : __('telegram.link_instructions') }}
                </p>

                <button
                    type="button"
                    wire:click="generate"
                    wire:loading.attr="disabled"
                    wire:target="generate"
                    class="w-full min-h-11 bg-gold text-void rounded-lg px-6 py-2.5 font-medium hover:bg-gold-dark transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
                >
                    <span wire:loading.remove wire:target="generate">
                        {{ $telegramConnected ? __('telegram.reconnect_cta') : __('telegram.connect_cta') }}
                    </span>
                    <span wire:loading wire:target="generate">...</span>
                </button>

                @if($linkUrl)
                    <div class="mt-4 rounded-lg bg-navy-surface-2 border border-gold/30 p-3">
                        <a href="{{ $linkUrl }}" target="_blank" rel="noopener" class="text-small text-gold break-all underline">{{ $linkUrl }}</a>
                        <p class="mt-2 text-caption text-cream-muted">{{ __('telegram.link_expires_note') }}</p>
                    </div>
                @endif
            @endif

            {{-- Kolehchi registration redesign Slice 4 — forward into
                 activation once connected. Not shown for an already-active
                 user; ActivateTelegram::mount() redirects them onward anyway,
                 this just avoids offering a dead-end link. --}}
            @if($telegramConnected && ! auth()->user()->isTelegramActivated())
                <a
                    href="{{ route('profile.telegram.activate') }}"
                    wire:navigate
                    class="mt-4 inline-flex items-center gap-1.5 text-small text-gold hover:text-gold-dark transition-colors"
                >
                    {{ __('telegram.activate_cta') }}
                    <x-heroicon-o-arrow-left class="w-3.5 h-3.5" aria-hidden="true" />
                </a>
            @endif
        </div>
    </div>
</div>
