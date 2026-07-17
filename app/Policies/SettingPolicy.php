<?php

namespace App\Policies;

use App\Models\User;
use App\Support\SettingsRegistry;

class SettingPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasAnyRole(['owner', 'super_admin', 'admin']);
    }

    /**
     * بررسی کلی صفحه تنظیمات (نه یک کلید خاص). دسترسی نوشتاری واقعی برای
     * هر کلید با updateKey() و whitelist در SettingsRegistry کنترل می‌شود
     * (رفع اشکال Revision 1: قبلاً یک Permission عمومی برای همه کلیدها کافی بود).
     */
    public function update(User $actor): bool
    {
        return $actor->hasAnyRole(['owner', 'super_admin', 'admin']);
    }

    public function updateKey(User $actor, string $key): bool
    {
        return SettingsRegistry::canEdit($key, $actor->getRoleNames()->toArray());
    }
}
