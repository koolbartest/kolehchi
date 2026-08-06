{{--
    Phase 15B-C — staff report queue. Only ever renders category/status/
    reporter display name/target-type/safe target summary/creation time —
    never phone, Telegram username, identity document, or released contact
    detail. $report->reportable is polymorphic; the target-summary @@php
    block below only ever reads ->title (Advertisement), ->id
    (Interaction), or ->name (User) — never ->email/->phone/
    ->telegram_username, even though the User model itself would allow
    ->email to be read (see App\Http\Livewire\Admin\ReportReview's own
    docblock for why ->email IS shown on the detail page, matching
    UserManagement's existing convention — the list here stays name-only to
    keep each row compact).
--}}
<div>
    <h1 class="text-xl font-bold mb-4">{{ __('admin.reports_title') }}</h1>

    <div class="flex flex-col sm:flex-row gap-2 mb-4">
        <div>
            <label for="report-mod-status" class="sr-only">{{ __('admin.reports_status_filter_label') }}</label>
            <select id="report-mod-status" wire:model.live="status" class="border rounded p-2 w-full sm:w-auto">
                <option value="">{{ __('admin.reports_all_statuses') }}</option>
                @foreach(\App\Enums\ReportStatus::cases() as $case)
                    <option value="{{ $case->value }}">{{ __('admin.reports_status_'.$case->value) }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="report-mod-category" class="sr-only">{{ __('admin.reports_category_filter_label') }}</label>
            <select id="report-mod-category" wire:model.live="category" class="border rounded p-2 w-full sm:w-auto">
                <option value="">{{ __('admin.reports_all_categories') }}</option>
                @foreach(\App\Enums\ReportCategory::cases() as $case)
                    <option value="{{ $case->value }}">{{ __('reports.category_'.$case->value) }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="report-mod-target-type" class="sr-only">{{ __('admin.reports_target_type_filter_label') }}</label>
            <select id="report-mod-target-type" wire:model.live="targetType" class="border rounded p-2 w-full sm:w-auto">
                <option value="">{{ __('admin.reports_all_target_types') }}</option>
                <option value="user">{{ __('admin.reports_target_type_user') }}</option>
                <option value="advertisement">{{ __('admin.reports_target_type_advertisement') }}</option>
                <option value="interaction">{{ __('admin.reports_target_type_interaction') }}</option>
            </select>
        </div>
    </div>

    @if($reports->isEmpty())
        <p class="text-gray-500">{{ __('admin.reports_empty') }}</p>
    @else
        {{-- نمای دسکتاپ: جدول کامل (فقط md به بالا) --}}
        <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-sm bg-white border rounded">
                <thead>
                    <tr class="border-b bg-gray-50">
                        <th scope="col" class="p-2 text-right">{{ __('admin.reports_col_id') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.reports_col_category') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.reports_col_target') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.reports_col_reporter') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.reports_col_status') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.reports_col_created_at') }}</th>
                        <th scope="col" class="p-2 text-right">{{ __('admin.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($reports as $report)
                        @php
                            $target = $report->reportable;
                            $targetTypeLabel = match(true) {
                                $target instanceof \App\Models\Advertisement => __('admin.reports_target_type_advertisement'),
                                $target instanceof \App\Models\Interaction => __('admin.reports_target_type_interaction'),
                                $target instanceof \App\Models\User => __('admin.reports_target_type_user'),
                                default => __('admin.reports_target_missing'),
                            };
                            $targetSummary = match(true) {
                                $target instanceof \App\Models\Advertisement => $target->title,
                                $target instanceof \App\Models\Interaction => '#'.$target->id,
                                $target instanceof \App\Models\User => $target->name,
                                default => __('admin.reports_target_missing'),
                            };
                        @endphp
                        <tr class="border-b align-top" wire:key="report-mod-row-{{ $report->id }}">
                            <td class="p-2">#{{ $report->id }}</td>
                            <td class="p-2">{{ __('reports.category_'.$report->category->value) }}</td>
                            <td class="p-2">
                                <div class="text-xs text-gray-500">{{ $targetTypeLabel }}</div>
                                <div>{{ $targetSummary }}</div>
                            </td>
                            <td class="p-2">{{ $report->reporter?->name ?? __('interactions.unknown_user') }}</td>
                            <td class="p-2">
                                <span class="text-xs font-semibold px-2 py-1 rounded bg-gray-100">{{ __('admin.reports_status_'.$report->status->value) }}</span>
                            </td>
                            <td class="p-2">{{ $report->created_at->toDateString() }}</td>
                            <td class="p-2">
                                <a href="{{ route('admin.reports.show', $report) }}" class="inline-flex items-center min-h-11 text-brand-red text-sm">
                                    {{ __('admin.reports_view_detail') }}
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- نمای موبایل: Card به‌جای جدول --}}
        <div class="md:hidden space-y-3">
            @foreach($reports as $report)
                @php
                    $target = $report->reportable;
                    $targetSummary = match(true) {
                        $target instanceof \App\Models\Advertisement => $target->title,
                        $target instanceof \App\Models\Interaction => '#'.$target->id,
                        $target instanceof \App\Models\User => $target->name,
                        default => __('admin.reports_target_missing'),
                    };
                @endphp
                <div class="border rounded bg-white p-3" wire:key="report-mod-card-{{ $report->id }}">
                    <div class="flex justify-between items-start gap-2">
                        <p class="font-bold">#{{ $report->id }} — {{ __('reports.category_'.$report->category->value) }}</p>
                        <span class="text-xs rounded px-2 py-1 bg-gray-100 whitespace-nowrap">{{ __('admin.reports_status_'.$report->status->value) }}</span>
                    </div>

                    <p class="text-xs text-gray-600 mt-2">{{ __('admin.reports_col_target') }}: {{ $targetSummary }}</p>
                    <p class="text-xs text-gray-600 mt-1">{{ __('admin.reports_col_reporter') }}: {{ $report->reporter?->name ?? __('interactions.unknown_user') }}</p>
                    <p class="text-xs text-gray-600 mt-1">{{ $report->created_at->toDateString() }}</p>

                    <div class="mt-3 pt-3 border-t">
                        <a href="{{ route('admin.reports.show', $report) }}" class="inline-flex items-center min-h-11 text-brand-red text-sm">
                            {{ __('admin.reports_view_detail') }}
                        </a>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mt-4">{{ $reports->links() }}</div>
    @endif
</div>
