<div>
    <h1 class="text-xl font-bold mb-4">{{ __('admin.interaction_disputes_title') }}</h1>

    @if($interactions->isEmpty())
        <p class="text-gray-500">{{ __('admin.interaction_disputes_empty') }}</p>
    @else
        {{-- نمای دسکتاپ: جدول کامل (فقط md به بالا) --}}
        <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-sm bg-white border rounded">
                <thead>
                    <tr class="border-b bg-gray-50">
                        <th scope="col" class="p-2 text-right">{{ __('admin.interaction_disputes_col_id') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.interaction_disputes_col_advertisement') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.interaction_disputes_col_owner') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.interaction_disputes_col_requester') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.interaction_disputes_col_disputed_at') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($interactions as $interaction)
                        <tr class="border-b align-top" wire:key="disp-mod-row-{{ $interaction->id }}">
                            <td class="p-2">#{{ $interaction->id }}</td>
                            <td class="p-2">
                                {{ $interaction->contactRequest?->advertisement?->title ?? __('interactions.advertisement_unavailable') }}
                            </td>
                            <td class="p-2">{{ $interaction->owner?->name ?? __('interactions.unknown_user') }}</td>
                            <td class="p-2">{{ $interaction->requester?->name ?? __('interactions.unknown_user') }}</td>
                            <td class="p-2">{{ $interaction->disputed_at?->toDateString() }}</td>
                            <td class="p-2">
                                <a href="{{ route('admin.interaction-disputes.show', $interaction) }}" class="inline-flex items-center min-h-11 text-brand-red text-sm">
                                    {{ __('admin.interaction_disputes_view_detail') }}
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- نمای موبایل: Card به‌جای جدول --}}
        <div class="md:hidden space-y-3">
            @foreach($interactions as $interaction)
                <div class="border rounded bg-white p-3" wire:key="disp-mod-card-{{ $interaction->id }}">
                    <div class="flex justify-between items-start gap-2">
                        <p class="font-bold">#{{ $interaction->id }} — {{ $interaction->contactRequest?->advertisement?->title ?? __('interactions.advertisement_unavailable') }}</p>
                        <span class="text-xs rounded px-2 py-1 bg-gray-100 whitespace-nowrap">{{ __('interactions.status_disputed') }}</span>
                    </div>

                    <p class="text-xs text-gray-600 mt-2">
                        {{ __('admin.interaction_disputes_col_owner') }}: {{ $interaction->owner?->name ?? __('interactions.unknown_user') }}
                    </p>
                    <p class="text-xs text-gray-600 mt-1">
                        {{ __('admin.interaction_disputes_col_requester') }}: {{ $interaction->requester?->name ?? __('interactions.unknown_user') }}
                    </p>
                    <p class="text-xs text-gray-600 mt-1">{{ $interaction->disputed_at?->toDateString() }}</p>

                    <div class="mt-3 pt-3 border-t">
                        <a href="{{ route('admin.interaction-disputes.show', $interaction) }}" class="inline-flex items-center min-h-11 text-brand-red text-sm">
                            {{ __('admin.interaction_disputes_view_detail') }}
                        </a>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mt-4">{{ $interactions->links() }}</div>
    @endif
</div>
