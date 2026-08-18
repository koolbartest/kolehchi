{{--
    Phase 18E / Beta Slice 1 — always exactly one root element (a Livewire
    requirement for the component's DOM hydration), even when nothing is
    eligible: the outer <div> carries no border/padding/background in that
    case, so an empty placement leaves no visible trace, only an empty
    container in the markup. `image_path` is rendered as a direct `src`
    value, not wrapped through Storage::url() — Phase 18C's admin form
    deliberately stores it as a plain text field (a full URL/path string the
    admin supplies), not a real file upload; see CommercialAdvertisementCreate's
    docblock for that scope decision. rel="sponsored" marks this as a
    paid/sponsored link per search-engine guidelines, distinct from the
    organic listing links elsewhere on these pages.

    Slice 1 restyle — moved off the generic bg-gray-50 placeholder onto the
    same navy/gold system as the rest of the public site (browse.blade.php),
    but deliberately does NOT reuse the organic advertisement card's exact
    look (bg-navy-surface + border-navy-border, hover-only gold border):
    a gold-tinted border/background is visible at rest, not just on hover,
    and a "تبلیغ / Sponsored" badge sits on every render — the goal is a
    sponsor placement that reads as related-but-distinct at a glance, never
    mistaken for an organic listing (see today's product decision doc).
    Padding/type scale stay small (p-3, text-caption body) on purpose to
    keep density low — this is one slot among many on a page, not a hero
    element.

    The badge label is built from two separate, single-language translation
    values — admin.commercial_advertisements_sponsored_badge holds only
    'تبلیغ' in lang/fa/admin.php and only 'Sponsored' in lang/en/admin.php,
    never a concatenated string in either file — read here with an explicit
    locale argument on each __() call (never the app's current locale) and
    each wrapped in its OWN Unicode FSI/PDI isolate (U+2068/U+2069), not one
    isolate around the whole "تبلیغ / Sponsored" compound. This is
    deliberately more defensive than a single shared isolate: each word's
    internal character order is resolved independently from its own first
    strong character, so neither word's glyph order can ever be influenced
    by the other word, the " / " separator, or the surrounding dir="rtl"
    document (this project's default, layouts/app.blade.php) — the same
    class of Bidi misresolution documented on that file's own $brandTitle
    (there: "کوله‌چی" rendering as "یچه‌لوک"; here: "تبلیغ" as "غیلبت").
--}}
<div @if($commercialAdvertisement) class="commercial-ad-slot" data-commercial-advertisement-id="{{ $commercialAdvertisement->id }}" @endif>
    @if($commercialAdvertisement)
        @php
            $isBanner = $commercialAdvertisement->type === \App\Enums\CommercialAdvertisementType::Banner && $commercialAdvertisement->image_path;
            $sponsoredFa = "\u{2068}".__('admin.commercial_advertisements_sponsored_badge', [], 'fa')."\u{2069}";
            $sponsoredEn = "\u{2068}".__('admin.commercial_advertisements_sponsored_badge', [], 'en')."\u{2069}";
        @endphp
        <a
            href="{{ $commercialAdvertisement->link_url }}"
            target="_blank"
            rel="noopener sponsored"
            class="relative flex {{ $isBanner ? 'flex-col sm:flex-row' : 'flex-col' }} items-start gap-3 rounded-xl border border-gold/40 bg-navy-surface-2 p-3 transition-colors hover:border-gold/70"
        >
            <span class="absolute top-2 end-2 rounded-full border border-gold/40 bg-navy-surface px-2 py-0.5 text-[0.6875rem] font-bold leading-none text-gold">
                {{ $sponsoredFa }} / {{ $sponsoredEn }}
            </span>

            @if($isBanner)
                <img
                    src="{{ $commercialAdvertisement->image_path }}"
                    alt="{{ $commercialAdvertisement->title }}"
                    class="w-full sm:w-32 shrink-0 rounded-lg object-cover"
                    loading="lazy"
                    decoding="async"
                >
            @endif

            <div class="min-w-0 pe-16 sm:self-center">
                <p class="text-small font-bold text-cream break-words">{{ $commercialAdvertisement->title }}</p>
                @if($commercialAdvertisement->body)
                    <p class="text-caption text-cream/75 mt-1 line-clamp-2">{{ $commercialAdvertisement->body }}</p>
                @endif
            </div>
        </a>
    @endif
</div>
