{{--
    Phase 18E — always exactly one root element (a Livewire requirement for
    the component's DOM hydration), even when nothing is eligible: the
    `<div>` itself carries no border/padding/background in that case, so an
    empty placement leaves no visible trace, only an empty container in the
    markup. `image_path` is rendered as a direct `src` value, not wrapped
    through Storage::url() — Phase 18C's admin form deliberately stores it
    as a plain text field (a full URL/path string the admin supplies), not
    a real file upload; see CommercialAdvertisementCreate's docblock for
    that scope decision. rel="sponsored" marks this as a paid/sponsored
    link per search-engine guidelines, distinct from the organic listing
    links elsewhere on these pages.
--}}
<div @if($commercialAdvertisement) class="border rounded-lg p-3 bg-gray-50" data-commercial-advertisement-id="{{ $commercialAdvertisement->id }}" @endif>
    @if($commercialAdvertisement)
        @if($commercialAdvertisement->type === \App\Enums\CommercialAdvertisementType::Banner && $commercialAdvertisement->image_path)
            <a href="{{ $commercialAdvertisement->link_url }}" target="_blank" rel="noopener sponsored">
                <img src="{{ $commercialAdvertisement->image_path }}" alt="{{ $commercialAdvertisement->title }}" class="w-full rounded" loading="lazy" decoding="async">
            </a>
        @else
            <a href="{{ $commercialAdvertisement->link_url }}" target="_blank" rel="noopener sponsored" class="block">
                <p class="font-bold text-sm">{{ $commercialAdvertisement->title }}</p>
                @if($commercialAdvertisement->body)
                    <p class="text-xs text-gray-600 mt-1">{{ $commercialAdvertisement->body }}</p>
                @endif
            </a>
        @endif
    @endif
</div>
