@props(['items' => []])

@if(count($items) > 0)
    <nav aria-label="{{ __('common.breadcrumbs_label') }}" class="mb-4 text-small text-text-muted">
        <ol class="flex flex-wrap items-center gap-1.5">
            @foreach($items as $index => $item)
                <li class="flex items-center gap-1.5">
                    @if($index > 0)
                        <span aria-hidden="true">/</span>
                    @endif
                    @if(!empty($item['route']) && $index < count($items) - 1)
                        <a href="{{ $item['route'] }}" class="hover:text-brand-red" wire:navigate>{{ $item['label'] }}</a>
                    @else
                        <span class="text-text" aria-current="page">{{ $item['label'] }}</span>
                    @endif
                </li>
            @endforeach
        </ol>
    </nav>
@endif
