<?php

namespace App\Http\Livewire\Admin;

use App\Http\Concerns\RequiresPasswordConfirmation;
use App\Models\User;
use App\Policies\UserPolicy;
use App\Services\AuditLogService;
use App\Support\RoleHierarchy;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;
use App\Http\Livewire\Concerns\BlocksDuringMaintenance;

/**
 * ADM-002 — مدیریت کاربران: Search، Status، Role، Warning/Suspend/Ban.
 *
 * رفع اشکالات گزارش‌شده در بازبینی مستقل Revision 1:
 * - Mass Assignment: تغییر status/suspended_until اکنون با forceFill()
 *   کنترل‌شده انجام می‌شود (این ستون‌ها عمداً در $fillable مدل User نیستند).
 * - Atomicity: تغییر وضعیت/Role + ثبت Audit Log در یک DB::transaction
 *   انجام می‌شود؛ اگر ثبت Audit شکست بخورد، تغییر اصلی هم Rollback می‌شود.
 * - Role Hierarchy: Policy اکنون از RoleHierarchy::actorCanActOn استفاده
 *   می‌کند — هیچ Moderator/Admin نمی‌تواند روی هم‌رتبه یا بالاتر عمل کند.
 * - Role ورودی با whitelist معتبر (RoleHierarchy::ASSIGNABLE_ROLES) Validate می‌شود.
 * - Re-authentication (Password Confirmation) برای Ban و تغییر Role.
 */
class UserManagement extends Component
{
    use RequiresPasswordConfirmation, WithPagination, BlocksDuringMaintenance;

    public string $search = '';
    public string $statusFilter = '';

    /**
     * نقش انتخاب‌شده در فرم تغییر Role برای هر کاربر، Key = user id.
     * رفع اشکال Revision 3 مورد ۶: به‌جای پاس‌دادن مقدار Select با یک
     * Expression جاوااسکریپتی نامطمئن به wire:click (که در نسخه‌های
     * مختلف Livewire رفتار متفاوتی دارد)، از الگوی استاندارد و مستندشده
     * `wire:model` روی یک Property آرایه‌ای استفاده می‌شود.
     */
    public array $selectedRole = [];

    public function mount(): void
    {
        Gate::authorize('viewAny', User::class);
    }

    /**
     * رفع اشکال Revision 4 مورد ۱۴: قبلاً $reason هیچ Validation سرور
     * نداشت — یک درخواست دستکاری‌شده مستقیم به /livewire/update (نه از
     * طریق دکمه واقعی UI) می‌توانست هر مقدار/طول دلخواهی برای reason
     * ارسال کند. اکنون قبل از هر پردازش دیگری، nullable|string|max:500
     * روی reason اعمال می‌شود (طول ۵۰۰ به‌اندازه کافی برای یک توضیح
     * اداری کوتاه کافی است، هم‌راستا با محدودیت‌های مشابه در پروژه مثل
     * bio پروفایل).
     */
    public function suspend(int $userId, ?string $reason = null): void
    {
        $reason = $this->validateReason($reason);

        $target = User::findOrFail($userId);
        Gate::authorize('suspend', $target);

        $actor = Auth::user();
        $before = ['status' => $target->status, 'suspended_until' => $target->suspended_until];

        DB::transaction(function () use ($target, $actor, $before, $reason) {
            $target->forceFill([
                'status' => User::STATUS_SUSPENDED,
                'suspended_until' => now()->addDays(7),
            ])->save();

            // Phase 20 hardening (مورد ۴B): بدون این، Token/Session معتبر
            // موجود کاربر تا انقضای طبیعی خودش کار می‌کرد — یعنی Suspend
            // فوراً دسترسی API/وب را قطع نمی‌کرد. رجوع به الگوی مشابه در
            // App\Models\User::revokeAllTokensAndOtherSessions() که همین
            // الان برای تغییر/بازنشانی Password استفاده می‌شود.
            $target->revokeAllTokensAndOtherSessions();

            app(AuditLogService::class)->log(
                $actor,
                'user.suspend',
                User::class,
                $target->id,
                $before,
                ['status' => $target->status, 'suspended_until' => $target->suspended_until, 'reason' => $reason],
                request(),
            );
        });
    }

    public function ban(int $userId, ?string $reason = null): void
    {
        $reason = $this->validateReason($reason);

        if (! $this->ensurePasswordConfirmed()) {
            return;
        }

        $target = User::findOrFail($userId);
        Gate::authorize('ban', $target);

        $actor = Auth::user();
        $before = ['status' => $target->status, 'suspended_until' => $target->suspended_until];

        // رفع اشکال Revision 4 مورد ۵: «Ban مقدار suspended_until را پاک
        // کند» — Ban یک وضعیت دائمی و برتر از Suspend است؛ اگر کاربری
        // که از قبل Suspend موقت بود اکنون Ban شود، suspended_until باقی‌
        // مانده از Suspend قبلی باید پاک شود، وگرنه رکورد گمراه‌کننده
        // می‌ماند (کاربر Banned اما با یک تاریخ پایان Suspend در گذشته).
        DB::transaction(function () use ($target, $actor, $before, $reason) {
            $target->forceFill(['status' => User::STATUS_BANNED, 'suspended_until' => null])->save();

            // Phase 20 hardening (مورد ۴B): رجوع به توضیح مشابه در suspend()
            // بالا — Ban هم باید فوراً Token/Session موجود را باطل کند.
            $target->revokeAllTokensAndOtherSessions();

            app(AuditLogService::class)->log(
                $actor,
                'user.ban',
                User::class,
                $target->id,
                $before,
                ['status' => $target->status, 'suspended_until' => null, 'reason' => $reason],
                request(),
            );
        });
    }

    public function reactivate(int $userId): void
    {
        $target = User::findOrFail($userId);
        Gate::authorize('reactivate', $target);

        $actor = Auth::user();
        $before = ['status' => $target->status];

        DB::transaction(function () use ($target, $actor, $before) {
            $target->forceFill(['status' => User::STATUS_ACTIVE, 'suspended_until' => null])->save();

            app(AuditLogService::class)->log(
                $actor,
                'user.reactivate',
                User::class,
                $target->id,
                $before,
                ['status' => $target->status],
                request(),
            );
        });
    }

    /**
     * تغییر Role — نیازمند Re-authentication، Validation whitelist صریح
     * (owner هرگز از این مسیر قابل اعطا نیست)، و Transaction اتمی با Audit.
     */
    public function assignRole(int $userId): void
    {
        if (! $this->ensurePasswordConfirmed()) {
            return;
        }

        $role = $this->selectedRole[$userId] ?? '';

        Validator::make(
            ['role' => $role],
            ['role' => ['required', Rule::in(RoleHierarchy::ASSIGNABLE_ROLES)]],
        )->validate();

        $target = User::findOrFail($userId);
        $actor = Auth::user();

        abort_unless(app(UserPolicy::class)->assignRole($actor, $target, $role), 403);

        $before = ['roles' => $target->getRoleNames()->toArray()];

        DB::transaction(function () use ($target, $actor, $before, $role) {
            $target->syncRoles([$role]);

            app(AuditLogService::class)->log(
                $actor,
                'user.role_change',
                User::class,
                $target->id,
                $before,
                ['roles' => [$role]],
                request(),
            );
        });
    }

    /**
     * رفع اشکال Revision 3 مورد ۶: قبلاً هیچ UI برای assignRole در این
     * Component وجود نداشت (متد سرور بدون هیچ نقطه ورود در Blade). این
     * متد فهرست نقش‌های واقعاً قابل‌اعطا توسط actor فعلی به یک target خاص
     * را برمی‌گرداند (whitelist دوباره اعمال‌شده در سرور هنگام submit)،
     * تا Blade بتواند فقط گزینه‌های واقعاً مجاز را نمایش دهد.
     */
    public function grantableRolesFor(User $target): array
    {
        $actor = Auth::user();

        if ($actor->id === $target->id) {
            return [];
        }

        $actorRoles = $actor->getRoleNames()->toArray();

        if (! RoleHierarchy::actorCanActOn($actorRoles, $target->getRoleNames()->toArray())) {
            return [];
        }

        return array_values(array_filter(
            RoleHierarchy::ASSIGNABLE_ROLES,
            fn (string $role) => RoleHierarchy::canGrant($actorRoles, $role)
        ));
    }

    /**
     * رفع اشکال Revision 4 مورد ۱۴: reason یک فیلد آزاد (Free text) است
     * اما بدون سقف طول یا نوع، هنوز یک ورودی کنترل‌نشده محسوب می‌شود.
     */
    private function validateReason(?string $reason): ?string
    {
        Validator::make(
            ['reason' => $reason],
            ['reason' => ['nullable', 'string', 'max:500']],
        )->validate();

        return $reason;
    }

    public function render()
    {
        // رفع اشکال Revision 4 مورد ۱۴: statusFilter یک ورودی انتخاب‌شده
        // توسط کاربر (wire:model روی <select>) است؛ حتی اگر UI فعلی فقط
        // مقادیر معتبر را در Options دارد، سرور مستقل از UI فقط مقادیر
        // واقعاً موجود در User::STATUSES را می‌پذیرد — یک مقدار دستکاری‌شده
        // در درخواست خام /livewire/update نباید مستقیم به WHERE برسد.
        $statusFilter = in_array($this->statusFilter, User::STATUSES, true) ? $this->statusFilter : null;

        $users = User::query()
            ->when($this->search, fn ($q) => $q->where(function ($q) {
                $q->where('name', 'like', "%{$this->search}%")
                    ->orWhere('email', 'like', "%{$this->search}%");
            }))
            ->when($statusFilter, fn ($q) => $q->where('status', $statusFilter))
            ->orderByDesc('id')
            ->paginate(20);

        return view('livewire.admin.user-management', compact('users'))->layout('layouts.admin');
    }
}
