<div>
    <h1 class="text-xl font-bold mb-4">{{ __('admin.users_title') }}</h1>

    <div class="flex flex-col sm:flex-row gap-2 mb-4">
        <div class="flex-1">
            <label for="user-search" class="sr-only">{{ __('admin.search_label') }}</label>
            <input
                id="user-search"
                type="text"
                wire:model.live.debounce.400ms="search"
                placeholder="{{ __('admin.search_placeholder') }}"
                class="border rounded p-2 w-full"
            >
        </div>
        <div>
            <label for="user-status-filter" class="sr-only">{{ __('admin.status_filter_label') }}</label>
            <select id="user-status-filter" wire:model.live="statusFilter" class="border rounded p-2 w-full sm:w-auto">
                <option value="">{{ __('admin.all_statuses') }}</option>
                <option value="active">active</option>
                <option value="suspended">suspended</option>
                <option value="banned">banned</option>
            </select>
        </div>
    </div>

    {{-- نمای دسکتاپ: جدول کامل (فقط md به بالا) --}}
    <div class="hidden md:block overflow-x-auto">
        <table class="w-full text-sm bg-white border rounded">
            <thead>
                <tr class="border-b bg-gray-50">
                    <th scope="col" class="p-2 text-right">{{ __('admin.name') }}</th>
                    <th scope="col" class="p-2 text-right">{{ __('admin.email') }}</th>
                    <th scope="col" class="p-2 text-right">{{ __('admin.status') }}</th>
                    <th scope="col" class="p-2 text-right">{{ __('admin.roles') }}</th>
                    <th scope="col" class="p-2 text-right">{{ __('admin.actions') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($users as $user)
                    <tr class="border-b" wire:key="user-row-{{ $user->id }}">
                        <td class="p-2">{{ $user->name }}</td>
                        <td class="p-2">{{ $user->email }}</td>
                        <td class="p-2">{{ $user->status }}</td>
                        <td class="p-2">{{ $user->getRoleNames()->implode(', ') }}</td>
                        <td class="p-2">
                            @include('livewire.admin.partials.user-row-actions', ['user' => $user, 'grantableRoles' => $this->grantableRolesFor($user)])
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- نمای موبایل: Card به‌جای جدول (رفع اشکال Revision 3 مورد ۱۴: جدول
    عریض روی صفحه کوچک قابل استفاده نیست و Scroll افقی ساده هم تجربه خوبی
    نمی‌دهد؛ در عوض هر کاربر یک کارت مستقل با چیدمان عمودی می‌شود). --}}
    <div class="md:hidden space-y-3">
        @foreach($users as $user)
            <div class="border rounded bg-white p-3" wire:key="user-card-{{ $user->id }}">
                <div class="flex justify-between items-start">
                    <div>
                        <p class="font-bold">{{ $user->name }}</p>
                        <p class="text-xs text-gray-600 break-all">{{ $user->email }}</p>
                    </div>
                    <span class="text-xs rounded px-2 py-1 bg-gray-100">{{ $user->status }}</span>
                </div>
                <p class="text-xs text-gray-600 mt-2">{{ __('admin.roles') }}: {{ $user->getRoleNames()->implode(', ') }}</p>
                <div class="mt-3 pt-3 border-t">
                    @include('livewire.admin.partials.user-row-actions', ['user' => $user, 'grantableRoles' => $this->grantableRolesFor($user)])
                </div>
            </div>
        @endforeach
    </div>

    <div class="mt-4">{{ $users->links() }}</div>
</div>
