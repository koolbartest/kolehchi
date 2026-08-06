<div>
    <h1 class="text-xl font-bold mb-4">{{ __('advertisements.my_ads_title') }}</h1>

    @if(session('advertisement_created_status'))
        <p class="text-green-700 bg-green-50 border border-green-200 rounded p-3 mb-4">
            {{ __('advertisements.create_success', ['status' => __('advertisements.status_'.session('advertisement_created_status'))]) }}
        </p>
    @endif

    @if(session('advertisement_updated_status'))
        <p class="text-green-700 bg-green-50 border border-green-200 rounded p-3 mb-4">
            {{ __('advertisements.update_success', ['status' => __('advertisements.status_'.session('advertisement_updated_status'))]) }}
        </p>
    @endif

    @if($advertisements->isEmpty())
        <x-empty-state icon="archive-box" :title="__('advertisements.my_ads_empty')">
            <a href="{{ route('advertisements.create') }}" class="inline-flex items-center justify-center min-h-11 bg-brand-red text-white rounded px-4 py-2 text-sm font-semibold" wire:navigate>
                {{ __('common.nav_create_advertisement') }}
            </a>
        </x-empty-state>
    @else
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach($advertisements as $advertisement)
                <div class="border rounded-lg p-4 bg-white" wire:key="my-ad-{{ $advertisement->id }}">
                    <div class="flex items-center justify-between mb-2 gap-2">
                        <span class="text-xs text-brand-red font-bold">{{ __('advertisements.type_'.$advertisement->type) }}</span>
                        <span class="text-xs font-semibold px-2 py-1 rounded bg-gray-100">
                            {{ __('advertisements.status_'.$advertisement->status) }}
                        </span>
                    </div>

                    <h2 class="font-bold mb-2">{{ $advertisement->title }}</h2>

                    <p class="text-sm text-gray-700">
                        <span class="font-semibold">{{ __('advertisements.origin_label') }}:</span>
                        {{ $advertisement->origin_country ?? '—' }} / {{ $advertisement->origin_city ?? '—' }}
                    </p>
                    <p class="text-sm text-gray-700 mb-1">
                        <span class="font-semibold">{{ __('advertisements.destination_label') }}:</span>
                        {{ $advertisement->destination_country ?? '—' }} / {{ $advertisement->destination_city ?? '—' }}
                    </p>

                    @if($advertisement->travel_date)
                        <p class="text-xs text-gray-500 mb-1">
                            {{ __('advertisements.travel_date_label') }}: {{ $advertisement->travel_date->format('Y-m-d') }}
                        </p>
                    @endif

                    <p class="text-xs text-gray-500 mb-1">
                        {{ __('advertisements.created_at_label') }}: {{ $advertisement->created_at->format('Y-m-d') }}
                    </p>

                    @if($advertisement->published_at)
                        <p class="text-xs text-gray-500 mb-1">
                            {{ __('advertisements.published_at_label') }}: {{ $advertisement->published_at->format('Y-m-d') }}
                        </p>
                    @endif

                    @if($advertisement->isDueForExpiration())
                        <p class="text-xs text-amber-600 font-semibold mb-1">
                            {{ __('advertisements.expiration_notice_due') }}
                        </p>
                    @elseif($advertisement->status === 'published' && $advertisement->expires_at)
                        <p class="text-xs text-gray-500 mb-1">
                            {{ __('advertisements.expires_at_label') }}: {{ $advertisement->expires_at->format('Y-m-d') }}
                        </p>
                    @endif

                    @if($advertisement->status === 'rejected' && $advertisement->rejection_reason)
                        <p class="text-xs text-red-600 mt-2">
                            <span class="font-semibold">{{ __('advertisements.rejection_reason_label') }}:</span>
                            {{ $advertisement->rejection_reason }}
                        </p>
                    @elseif($advertisement->status === 'suspended' && $advertisement->rejection_reason)
                        <p class="text-xs text-red-600 mt-2">
                            <span class="font-semibold">{{ __('advertisements.suspension_reason_label') }}:</span>
                            {{ $advertisement->rejection_reason }}
                        </p>
                    @endif

                    <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2 text-sm">
                        @if($advertisement->isPubliclyVisible())
                            <a href="{{ route('advertisements.show', $advertisement) }}" class="inline-flex items-center min-h-11 text-brand-red">
                                {{ __('advertisements.view_public_link') }}
                            </a>
                        @endif
                        @can('update', $advertisement)
                            <a href="{{ route('advertisements.edit', $advertisement) }}" class="inline-flex items-center min-h-11 text-brand-red">
                                {{ __('advertisements.edit_link_label') }}
                            </a>
                        @endcan
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mt-4">{{ $advertisements->links() }}</div>
    @endif
</div>
