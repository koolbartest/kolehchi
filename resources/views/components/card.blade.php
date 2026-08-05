@props([
    'padding' => 'md',
])

@php
    $paddingClasses = match ($padding) {
        'sm' => 'p-3',
        'lg' => 'p-6 md:p-8',
        default => 'p-4 md:p-6',
    };
@endphp

<div {{ $attributes->merge(['class' => "bg-surface border border-border rounded-lg shadow-sm $paddingClasses"]) }}>
    @isset($header)
        <div class="mb-4 border-b border-border pb-3">
            {{ $header }}
        </div>
    @endisset

    {{ $slot }}

    @isset($footer)
        <div class="mt-4 border-t border-border pt-3">
            {{ $footer }}
        </div>
    @endisset
</div>
