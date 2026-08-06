<div>
    <h1 class="text-xl font-bold mb-4">{{ __('admin.audit_log_title') }}</h1>

    <div class="mb-4 max-w-md">
        <label for="audit-log-action-filter" class="sr-only">{{ __('admin.filter_action_label') }}</label>
        <input
            id="audit-log-action-filter"
            type="text"
            wire:model.live.debounce.400ms="actionFilter"
            placeholder="{{ __('admin.filter_action_placeholder') }}"
            class="border rounded p-2 w-full"
        >
    </div>

    {{-- رفع اشکال Revision 3 مورد ۱۴: جدول با Scroll افقی امن روی موبایل
    (بدون شکستن چیدمان صفحه)؛ این جدول فقط‌خواندنی است (بدون دکمه عملیات)
    پس Scroll افقی ساده کافی است و نیازی به بازطراحی Card مثل جدول
    کاربران ندارد. --}}
    <div class="overflow-x-auto">
        <table class="w-full text-sm bg-white border rounded min-w-[640px]">
            <thead>
                <tr class="border-b bg-gray-50">
                    <th scope="col" class="p-2 text-right">{{ __('admin.time') }}</th>
                    <th scope="col" class="p-2 text-right">{{ __('admin.actor') }}</th>
                    <th scope="col" class="p-2 text-right">{{ __('admin.action') }}</th>
                    <th scope="col" class="p-2 text-right">{{ __('admin.subject') }}</th>
                    <th scope="col" class="p-2 text-right">{{ __('admin.ip') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($logs as $log)
                    <tr class="border-b align-top" wire:key="audit-log-{{ $log->id }}">
                        <td class="p-2 whitespace-nowrap">{{ $log->created_at }}</td>
                        <td class="p-2">{{ $log->actor?->name ?? __('admin.system') }}</td>
                        <td class="p-2">{{ $log->action }}</td>
                        <td class="p-2">{{ $log->subject_type }} #{{ $log->subject_id }}</td>
                        <td class="p-2">{{ $log->ip_address }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $logs->links() }}</div>
</div>
