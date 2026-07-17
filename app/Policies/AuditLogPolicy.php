<?php

namespace App\Policies;

use App\Models\User;

class AuditLogPolicy
{
    /**
     * Owner/Super Admin: مشاهده کامل. Admin: محدود (فقط عملیات مرتبط با خودش
     * یا کاربران عادی — فیلتر دقیق در کوئری Livewire Component اعمال می‌شود،
     * نه اینجا؛ این Policy فقط دسترسی کلی به صفحه را کنترل می‌کند).
     */
    public function viewAny(User $actor): bool
    {
        return $actor->hasAnyRole(['owner', 'super_admin', 'admin', 'verification_admin', 'moderator']);
    }
}
