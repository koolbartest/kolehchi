@props([
    'icon' => 'inbox',
    'title',
    'message' => null,
])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center text-center py-10 px-4 sm:py-12']) }}>
    <span class="flex items-center justify-center w-14 h-14 rounded-full bg-surface-alt text-text-muted mb-4">
        <x-dynamic-component :component="'heroicon-o-'.$icon" class="w-7 h-7" aria-hidden="true" />
    </span>

    <p class="text-body font-semibold text-text">{{ $title }}</p>

    @if($message)
        <p class="text-small text-text-muted mt-1 max-w-sm">{{ $message }}</p>
    @endif

    @isset($slot)
        @if(trim($slot))
            <div class="mt-4">{{ $slot }}</div>
        @endif
    @endisset
</div>
