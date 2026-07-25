<?php

namespace App\Http\Livewire\Concerns;

use App\Support\MaintenanceMode;

/**
 * Phase 13B — the actual is-blocked/staff-bypass decision now lives in
 * App\Support\MaintenanceMode (extracted so an action-level caller that
 * must not trigger this trait's whole-component bootXxx() side effect —
 * see App\Http\Livewire\Advertisements\Show::requestContact() — can reuse
 * the identical check). Behavior for every existing consumer of this
 * trait is unchanged; this is a pure extraction, not a new rule.
 *
 * رفع اشکال Revision 4 مورد ۳: نسخه Revision 3 مسیر داخلی مشترک Livewire
 * (`/livewire/update`) را به‌طور کامل و بدون قید‌وشرط از Middleware
 * `CheckMaintenanceMode` مستثنا می‌کرد تا صفحه Login کار کند. اما این
 * مسیر یک Endpoint *مشترک* برای اکشن هر Component (نه فقط Login) است —
 * یعنی این استثنا در عمل باعث می‌شد Register، ذخیره پروفایل، ذخیره
 * Settings و همه اکشن‌های پنل Admin هم در حالت Maintenance کاملاً کار
 * کنند، دقیقاً برخلاف هدف Maintenance Mode.
 *
 * چرا راه‌حل در سطح Middleware (بر اساس مسیر URL) ممکن نیست: خود مسیر
 * `/livewire/update` برای *هر* Component یکسان است؛ تشخیص این‌که کدام
 * Component/اکشن در یک درخواست خاص فراخوانی شده نیازمند Parse کردن
 * ساختار داخلی و شکننده Payload سریال‌شده Livewire است (که بین نسخه‌ها
 * می‌تواند تغییر کند) — یک وابستگی ناپایدار و ناامن.
 *
 * راه‌حل امن: هر Component (به‌جز `Login`, که باید در حالت Maintenance هم
 * برای امکان ورود Staff کار کند) این Trait را `use` می‌کند. متد
 * `bootBlocksDuringMaintenance()` طبق قرارداد نام‌گذاری Livewire
 * («bootXxx») در ابتدای **هر** درخواست به این Component — چه بارگذاری
 * اول صفحه، چه هر Action بعدی ارسالی از طریق `/livewire/update` — اجرا
 * می‌شود (برخلاف `mount()` که فقط یک‌بار در بارگذاری اول اجرا می‌شود و
 * برای این منظور کافی نیست). یعنی حتی اگر کاربر صفحه را قبل از روشن‌شدن
 * Maintenance Mode باز کرده باشد، اولین Action بعدی او (مثل کلیک روی
 * دکمه ذخیره) با ۵۰۳ متوقف می‌شود.
 */
trait BlocksDuringMaintenance
{
    public function bootBlocksDuringMaintenance(): void
    {
        MaintenanceMode::abortIfBlockingCurrentActor();
    }
}
