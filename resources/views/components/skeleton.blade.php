@props([
    'variant' => 'cards',
    'count' => 3,
])

@if($variant === 'cards')
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4" role="status" aria-label="{{ __('common.loading_label') }}">
        @for($i = 0; $i < $count; $i++)
            <div class="border border-border rounded-lg p-4 bg-surface animate-pulse space-y-3">
                <div class="h-3 w-16 bg-surface-alt rounded"></div>
                <div class="h-4 w-3/4 bg-surface-alt rounded"></div>
                <div class="h-3 w-full bg-surface-alt rounded"></div>
                <div class="h-3 w-2/3 bg-surface-alt rounded"></div>
            </div>
        @endfor
    </div>
@else
    <div class="space-y-3" role="status" aria-label="{{ __('common.loading_label') }}">
        @for($i = 0; $i < $count; $i++)
            <div class="border border-border rounded-lg p-4 bg-surface animate-pulse space-y-3">
                <div class="h-4 w-1/2 bg-surface-alt rounded"></div>
                <div class="h-3 w-full bg-surface-alt rounded"></div>
                <div class="h-3 w-1/3 bg-surface-alt rounded"></div>
            </div>
        @endfor
    </div>
@endif
