<?php

namespace App\Http\Livewire\Admin;

use App\Http\Concerns\RequiresPasswordConfirmation;
use App\Models\Setting;
use App\Policies\SettingPolicy;
use App\Services\AuditLogService;
use App\Support\SettingsRegistry;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use App\Http\Livewire\Concerns\BlocksDuringMaintenance;

/**
 * ADM-005 — تنظیمات پایه (فقط بخش Phase 1؛ کلیدهای فازهای بعد در
 * SettingsRegistry::EDITABLE_KEYS نیستند و از این فرم قابل تغییر نیستند).
 *
 * رفع اشکالات Revision 1: هر کلید جداگانه با SettingsRegistry Authorize
 * می‌شود (نه یک Permission عمومی)؛ تغییر کلید حساس (maintenance_mode)
 * نیازمند Password Confirmation است؛ تغییر + Audit Log در یک Transaction.
 */
class SettingsManager extends Component
{
    use RequiresPasswordConfirmation, BlocksDuringMaintenance;

    public string $support_email = '';
    public string $support_telegram_username = '';
    public bool $maintenance_mode = false;

    public function mount(): void
    {
        Gate::authorize('viewAny', Setting::class);

        $this->support_email = (string) Setting::value('support_email', '');
        $this->support_telegram_username = (string) Setting::value('support_telegram_username', '');
        $this->maintenance_mode = (bool) Setting::value('maintenance_mode', false);
    }

    /**
     * رفع اشکال Revision 4 مورد ۸: قبلاً این متد قواعد Validation خودش
     * را به‌صورت جداگانه و دستی تعریف می‌کرد (مثلاً support_telegram_username
     * فقط `max:32` بدون هیچ Regex فرمتی، در حالی که SettingController
     * (API) از ابتدا Regex رسمی تلگرام را از SettingsRegistry::rules()
     * می‌گرفت) — یعنی وب و API دو معیار متفاوت برای «Telegram username
     * معتبر» داشتند. اکنون هر دو مسیر مستقیماً و بدون واسطه از همان
     * SettingsRegistry::rules($key) استفاده می‌کنند؛ هر تغییر آینده در
     * قواعد یک کلید فقط در یک نقطه (SettingsRegistry) اعمال می‌شود.
     */
    public function save(): void
    {
        $this->validate([
            'support_email' => SettingsRegistry::rules('support_email'),
            'support_telegram_username' => SettingsRegistry::rules('support_telegram_username'),
            'maintenance_mode' => SettingsRegistry::rules('maintenance_mode'),
        ]);

        $actor = Auth::user();
        $policy = app(SettingPolicy::class);

        $candidates = [
            'support_email' => $this->support_email,
            'support_telegram_username' => $this->support_telegram_username,
            'maintenance_mode' => $this->maintenance_mode,
        ];

        // فقط کلیدهایی که واقعاً تغییر کرده‌اند و actor برای آن‌ها Authorize
        // شده است پردازش می‌شوند؛ کلید خارج از Whitelist هرگز نوشته نمی‌شود.
        $changes = [];
        foreach ($candidates as $key => $newValue) {
            if (! $policy->updateKey($actor, $key)) {
                continue;
            }

            $before = Setting::value($key);
            if ($before !== $newValue) {
                $changes[$key] = ['before' => $before, 'after' => $newValue];
            }
        }

        if (empty($changes)) {
            $this->dispatch('settings-saved');

            return;
        }

        $touchesSensitiveKey = collect($changes)->keys()->contains(fn ($key) => SettingsRegistry::isSensitive($key));

        if ($touchesSensitiveKey && ! $this->ensurePasswordConfirmed()) {
            return;
        }

        DB::transaction(function () use ($changes, $actor) {
            $auditLog = app(AuditLogService::class);

            foreach ($changes as $key => $diff) {
                // group/is_public عمداً پاس داده نمی‌شوند تا Setting::set() مقدار
                // موجود رکورد را حفظ کند (رفع اشکال Revision 3 مورد ۲).
                Setting::set($key, $diff['after'], $actor->id);

                $auditLog->log(
                    $actor,
                    'settings.update',
                    Setting::class,
                    null,
                    [$key => $diff['before']],
                    [$key => $diff['after']],
                    request(),
                );
            }
        });

        $this->dispatch('settings-saved');
    }

    public function render()
    {
        return view('livewire.admin.settings-manager')->layout('layouts.admin');
    }
}
