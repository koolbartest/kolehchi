{{--
    Phase 15C — Review Staff Moderation queue. Only ever renders rating/
    reviewer display name/reviewee display name/a light Interaction summary
    (id + status)/moderation status/creation time — never phone, Telegram
    username, identity document, or released contact detail, and never the
    Review's own free-text `body` (detail-page-only field, see
    App\Http\Livewire\Admin\ReviewReview's own docblock).
--}}
<div>
    <h1 class="text-xl font-bold mb-4">{{ __('admin.reviews_title') }}</h1>

    <div class="flex flex-col sm:flex-row gap-2 mb-4">
        <div>
            <label for="review-mod-status" class="sr-only">{{ __('admin.reviews_status_filter_label') }}</label>
            <select id="review-mod-status" wire:model.live="status" class="border rounded p-2 w-full sm:w-auto">
                <option value="">{{ __('admin.reviews_all_statuses') }}</option>
                @foreach(\App\Enums\ReviewStatus::cases() as $case)
                    <option value="{{ $case->value }}">{{ __('admin.reviews_status_'.$case->value) }}</option>
                @endforeach
            </select>
        </div>
    </div>

    @if($reviews->isEmpty())
        <p class="text-gray-500">{{ __('admin.reviews_empty') }}</p>
    @else
        {{-- نمای دسکتاپ: جدول کامل (فقط md به بالا) --}}
        <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-sm bg-white border rounded">
                <thead>
                    <tr class="border-b bg-gray-50">
                        <th scope="col" class="p-2 text-right">{{ __('admin.reviews_col_id') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.reviews_col_rating') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.reviews_col_reviewer') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.reviews_col_reviewee') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.reviews_col_interaction') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.reviews_col_status') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.reviews_col_created_at') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($reviews as $review)
                        <tr class="border-b align-top" wire:key="review-mod-row-{{ $review->id }}">
                            <td class="p-2">#{{ $review->id }}</td>
                            <td class="p-2">{{ $review->rating }}/5</td>
                            <td class="p-2">{{ $review->reviewer?->name ?? __('interactions.unknown_user') }}</td>
                            <td class="p-2">{{ $review->reviewee?->name ?? __('interactions.unknown_user') }}</td>
                            <td class="p-2">
                                @if($review->interaction)
                                    <div class="text-xs text-gray-500">#{{ $review->interaction->id }}</div>
                                    <div>{{ __('interactions.status_'.$review->interaction->status->value) }}</div>
                                @else
                                    <span class="text-xs text-gray-500">{{ __('admin.reviews_interaction_missing') }}</span>
                                @endif
                            </td>
                            <td class="p-2">
                                <span class="text-xs font-semibold px-2 py-1 rounded bg-gray-100">{{ __('admin.reviews_status_'.$review->status->value) }}</span>
                            </td>
                            <td class="p-2">{{ $review->created_at->toDateString() }}</td>
                            <td class="p-2">
                                <a href="{{ route('admin.reviews.show', $review) }}" class="inline-flex items-center min-h-11 text-brand-red text-sm">
                                    {{ __('admin.reviews_view_detail') }}
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- نمای موبایل: Card به‌جای جدول --}}
        <div class="md:hidden space-y-3">
            @foreach($reviews as $review)
                <div class="border rounded bg-white p-3" wire:key="review-mod-card-{{ $review->id }}">
                    <div class="flex justify-between items-start gap-2">
                        <p class="font-bold">#{{ $review->id }} — {{ $review->rating }}/5</p>
                        <span class="text-xs rounded px-2 py-1 bg-gray-100 whitespace-nowrap">{{ __('admin.reviews_status_'.$review->status->value) }}</span>
                    </div>

                    <p class="text-xs text-gray-600 mt-2">{{ __('admin.reviews_col_reviewer') }}: {{ $review->reviewer?->name ?? __('interactions.unknown_user') }}</p>
                    <p class="text-xs text-gray-600 mt-1">{{ __('admin.reviews_col_reviewee') }}: {{ $review->reviewee?->name ?? __('interactions.unknown_user') }}</p>
                    <p class="text-xs text-gray-600 mt-1">{{ $review->created_at->toDateString() }}</p>

                    <div class="mt-3 pt-3 border-t">
                        <a href="{{ route('admin.reviews.show', $review) }}" class="inline-flex items-center min-h-11 text-brand-red text-sm">
                            {{ __('admin.reviews_view_detail') }}
                        </a>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mt-4">{{ $reviews->links() }}</div>
    @endif
</div>
