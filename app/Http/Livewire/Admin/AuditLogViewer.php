<?php

namespace App\Http\Livewire\Admin;

use App\Models\AdminAuditLog;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;
use App\Http\Livewire\Concerns\BlocksDuringMaintenance;

/**
 * ADM-006 / AUDIT LOG screen — Read-only، فیلترپذیر.
 * Owner/Super Admin: کامل. Admin: محدود به عملیات مرتبط با کاربران عادی
 * (نه تغییرات روی Staff بالادست) — طبق ROLE_PERMISSION_MATRIX.md.
 */
class AuditLogViewer extends Component
{
    use WithPagination, BlocksDuringMaintenance;

    public string $actionFilter = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', AdminAuditLog::class);
    }

    public function render()
    {
        $actor = Auth::user();

        $query = AdminAuditLog::query()->with('actor')->orderByDesc('created_at');

        if (! $actor->hasAnyRole(['owner', 'super_admin'])) {
            // Admin: فقط عملیات ثبت‌شده توسط خودش قابل مشاهده در Phase 1
            // (محدودیت محافظه‌کارانه؛ می‌تواند در فازهای بعد دقیق‌تر شود).
            $query->where('actor_user_id', $actor->id);
        }

        if ($this->actionFilter) {
            $query->where('action', 'like', "%{$this->actionFilter}%");
        }

        $logs = $query->paginate(30);

        return view('livewire.admin.audit-log-viewer', compact('logs'))->layout('layouts.admin');
    }
}
