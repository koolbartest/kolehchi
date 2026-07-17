<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $fillable = [
        'key',
        'value_json',
        'group',
        'is_public',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'value_json' => 'array',
            'is_public' => 'boolean',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * خواندن یک مقدار Setting با Cache ساده. مقدار Default در صورت نبود کلید
     * برگردانده می‌شود (هیچ مقدار تجاری Hard-code در کد قرار ندارد؛ فقط
     * Default امن برای زمانی که Seed هنوز اجرا نشده).
     */
    public static function value(string $key, mixed $default = null): mixed
    {
        return Cache::remember("setting:{$key}", now()->addMinutes(10), function () use ($key, $default) {
            $setting = static::where('key', $key)->first();

            return $setting ? $setting->value_json : $default;
        });
    }

    /**
     * ثبت/به‌روزرسانی مقدار یک Setting.
     *
     * رفع اشکال Revision 3 مورد ۲: قبلاً این متد همیشه `group` و `is_public`
     * را با مقدار پیش‌فرض (`'general'`, `false`) بازنویسی می‌کرد، حتی وقتی
     * فراخوان (مثل SettingController::update) این پارامترها را صریح
     * پاس نمی‌داد — یعنی هر تغییر مقدار از طریق API متادیتای واقعی رکورد
     * را هم پاک می‌کرد. اکنون $group و $isPublic پیش‌فرض null دارند و
     * فقط زمانی نوشته می‌شوند که فراخوان صریحاً مقدار بدهد؛ در غیر این
     * صورت مقدار موجود رکورد (در صورت وجود) حفظ می‌شود.
     */
    public static function set(string $key, mixed $value, ?int $updatedByUserId = null, ?string $group = null, ?bool $isPublic = null): self
    {
        $existing = static::where('key', $key)->first();

        $attributes = [
            'value_json' => $value,
            'group' => $group ?? $existing?->group ?? 'general',
            'is_public' => $isPublic ?? $existing?->is_public ?? false,
            'updated_by' => $updatedByUserId,
        ];

        $setting = static::updateOrCreate(['key' => $key], $attributes);

        Cache::forget("setting:{$key}");

        return $setting;
    }
}
