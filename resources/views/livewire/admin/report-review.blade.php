{{--
    Phase 15B-C — staff report detail/review page. Renders the report's own
    safe fields (category/explanation/status/timestamps) plus a type-safe
    target summary:
      - Advertisement: title + route, and a link to the public detail page
        ONLY when it is still publicly visible (staff has no dedicated
        non-public advertisement detail route to link to instead — see
        App\Http\Livewire\Admin\ReportReview's own docblock).
      - Interaction: status + counterpart names + advertisement title —
        never phone/Telegram (Interaction has no such column at all).
      - User: name + email + status — the exact same fields already shown
        to staff on the User Management page (resources/views/livewire/
        admin/user-management.blade.php), never phone/Telegram (both
        $hidden on the User model) or any identity document.
      - Missing/deleted target: a single safe placeholder message, no error.
    resolution_notes is never echoed anywhere except the staff-authored
    field itself — this page is staff-only.
--}}
<div>
    <a href="{{ route('admin.reports') }}" class="inline-flex items-center min-h-11 text-brand-red text-sm">
        &rarr; {{ __('admin.reports_back_to_list') }}
    </a>

    <h1 class="text-xl font-bold mt-2 mb-4">{{ __('admin.reports_detail_title') }} #{{ $report->id }}</h1>

    @if(session('report_moderation_status'))
        <p class="text-green-700 bg-green-50 border border-green-200 rounded p-3 mb-4">
            {{ __('admin.reports_'.session('report_moderation_status').'_success') }}
        </p>
    @endif

    @error('report_moderation')
        <p role="alert" class="text-red-600 text-sm mb-4">{{ $message }}</p>
    @enderror

    @php($target = $report->reportable)

    <div class="bg-white border rounded p-4 space-y-4">
        <div class="flex justify-between items-start gap-2">
            <div>
                <p class="text-gray-500 text-xs">{{ __('admin.reports_field_category') }}</p>
                <p class="font-bold">{{ __('reports.category_'.$report->category->value) }}</p>
            </div>
            <span class="text-xs font-semibold px-2 py-1 rounded bg-gray-100 whitespace-nowrap">{{ __('admin.reports_status_'.$report->status->value) }}</span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
            <div>
                <p class="text-gray-500 text-xs">{{ __('admin.reports_field_reporter') }}</p>
                <p>{{ $report->reporter?->name ?? __('interactions.unknown_user') }}</p>
            </div>
            <div>
                <p class="text-gray-500 text-xs">{{ __('admin.reports_field_created_at') }}</p>
                <p>{{ $report->created_at->toDateString() }}</p>
            </div>
        </div>

        @if($report->explanation)
            <div>
                <p class="text-gray-500 text-xs">{{ __('admin.reports_field_explanation') }}</p>
                <p class="text-sm whitespace-pre-line">{{ $report->explanation }}</p>
            </div>
        @endif

        <div class="border-t pt-4">
            <p class="text-gray-500 text-xs mb-2">{{ __('admin.reports_field_target') }}</p>

            @if($target instanceof \App\Models\Advertisement)
                <p class="text-sm font-semibold">{{ $target->title }}</p>
                <p class="text-xs text-gray-600">
                    {{ __('advertisements.type_'.$target->type) }} —
                    {{ $target->origin_city ?? $target->origin_country ?? '-' }}
                    &rarr;
                    {{ $target->destination_city ?? $target->destination_country ?? '-' }}
                </p>
                @if($target->isPubliclyVisible())
                    <a href="{{ route('advertisements.show', $target) }}" class="text-brand-red text-xs" target="_blank" rel="noopener">
                        {{ __('admin.reports_view_target') }}
                    </a>
                @endif
            @elseif($target instanceof \App\Models\Interaction)
                <p class="text-sm font-semibold">
                    {{ $target->contactRequest?->advertisement?->title ?? __('interactions.advertisement_unavailable') }}
                </p>
                <p class="text-xs text-gray-600">{{ __('interactions.status_'.$target->status->value) }}</p>
                <p class="text-xs text-gray-600 mt-1">
                    {{ __('admin.interaction_disputes_col_owner') }}: {{ $target->owner?->name ?? __('interactions.unknown_user') }}
                </p>
                <p class="text-xs text-gray-600">
                    {{ __('admin.interaction_disputes_col_requester') }}: {{ $target->requester?->name ?? __('interactions.unknown_user') }}
                </p>
            @elseif($target instanceof \App\Models\User)
                <p class="text-sm font-semibold">{{ $target->name }}</p>
                <p class="text-xs text-gray-600 break-all">{{ $target->email }}</p>
                <p class="text-xs text-gray-600">{{ __('admin.status') }}: {{ $target->status }}</p>
            @else
                <p class="text-sm text-gray-500">{{ __('admin.reports_target_missing') }}</p>
            @endif
        </div>

        @if($report->resolved_at)
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm border-t pt-4">
                <div>
                    <p class="text-gray-500 text-xs">{{ __('admin.reports_field_resolved_by') }}</p>
                    <p>{{ $report->resolvedBy?->name ?? __('interactions.unknown_user') }}</p>
                </div>
                <div>
                    <p class="text-gray-500 text-xs">{{ __('admin.reports_field_resolved_at') }}</p>
                    <p>{{ $report->resolved_at->toDateString() }}</p>
                </div>
                @if($report->resolution_notes)
                    <div class="sm:col-span-2">
                        <p class="text-gray-500 text-xs">{{ __('admin.reports_field_resolution_notes') }}</p>
                        <p class="text-sm whitespace-pre-line">{{ $report->resolution_notes }}</p>
                    </div>
                @endif
            </div>
        @endif

        @if($report->isOpen() || $report->isUnderReview())
            <div class="pt-3 border-t">
                <label for="report-resolution-notes" class="block text-sm font-medium mb-1">
                    {{ __('admin.reports_resolution_notes_label') }}
                </label>
                <textarea
                    id="report-resolution-notes"
                    wire:model="resolutionNotes"
                    rows="3"
                    maxlength="1000"
                    class="border rounded p-2 w-full text-sm"
                    placeholder="{{ __('admin.reports_resolution_notes_placeholder') }}"
                ></textarea>
                @error('resolutionNotes') <p role="alert" class="text-brand-red text-xs mt-1">{{ $message }}</p> @enderror

                <div class="flex flex-wrap gap-2 items-center mt-3">
                    @if($report->isOpen())
                        <button
                            type="button"
                            wire:click="markUnderReview"
                            wire:loading.attr="disabled"
                            wire:target="markUnderReview"
                            class="min-h-11 border rounded px-3 py-2 text-brand-red text-sm disabled:opacity-50 disabled:cursor-not-allowed"
                        >
                            <span wire:loading.remove wire:target="markUnderReview">{{ __('admin.reports_mark_under_review') }}</span>
                            <span wire:loading wire:target="markUnderReview">...</span>
                        </button>
                    @endif

                    <button
                        type="button"
                        wire:click="resolve"
                        wire:loading.attr="disabled"
                        wire:target="resolve"
                        onclick="return confirm('{{ __('admin.reports_confirm_resolve') }}')"
                        class="min-h-11 bg-brand-red text-white rounded px-3 py-2 text-sm disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <span wire:loading.remove wire:target="resolve">{{ __('admin.reports_resolve') }}</span>
                        <span wire:loading wire:target="resolve">...</span>
                    </button>

                    <button
                        type="button"
                        wire:click="dismiss"
                        wire:loading.attr="disabled"
                        wire:target="dismiss"
                        onclick="return confirm('{{ __('admin.reports_confirm_dismiss') }}')"
                        class="min-h-11 border rounded px-3 py-2 text-sm disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <span wire:loading.remove wire:target="dismiss">{{ __('admin.reports_dismiss') }}</span>
                        <span wire:loading wire:target="dismiss">...</span>
                    </button>
                </div>
            </div>
        @endif
    </div>
</div>
