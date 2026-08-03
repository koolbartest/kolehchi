<div>
    <h1 class="text-xl font-bold mb-4">{{ __('admin.dashboard_title') }}</h1>

    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <div class="bg-white border rounded p-4">
            <div class="text-sm text-gray-500">{{ __('admin.total_users') }}</div>
            <div class="text-2xl font-bold">{{ $stats['total_users'] }}</div>
        </div>
        <div class="bg-white border rounded p-4">
            <div class="text-sm text-gray-500">{{ __('admin.active_users') }}</div>
            <div class="text-2xl font-bold">{{ $stats['active_users'] }}</div>
        </div>
        <div class="bg-white border rounded p-4">
            <div class="text-sm text-gray-500">{{ __('admin.suspended_users') }}</div>
            <div class="text-2xl font-bold">{{ $stats['suspended_users'] }}</div>
        </div>
        <div class="bg-white border rounded p-4">
            <div class="text-sm text-gray-500">{{ __('admin.banned_users') }}</div>
            <div class="text-2xl font-bold">{{ $stats['banned_users'] }}</div>
        </div>

        <div class="bg-white border rounded p-4">
            <div class="text-sm text-gray-500">{{ __('admin.pending_listings') }}</div>
            <div class="text-2xl font-bold">{{ $stats['pending_listings'] }}</div>
        </div>
        <div class="bg-white border rounded p-4">
            <div class="text-sm text-gray-500">{{ __('admin.pending_verifications') }}</div>
            <div class="text-2xl font-bold">{{ $stats['pending_verifications'] }}</div>
        </div>
        <div class="bg-white border rounded p-4">
            <div class="text-sm text-gray-500">{{ __('admin.open_reports') }}</div>
            <div class="text-2xl font-bold">{{ $stats['open_reports'] }}</div>
        </div>
    </div>
</div>
