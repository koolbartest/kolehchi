{{--
    این Partial با @include از دو محل (نمای جدول دسکتاپ و کارت موبایل) در
    user-management.blade.php فراخوانی می‌شود و $user و $grantableRoles را
    به‌صورت صریح دریافت می‌کند — عمداً به‌جای فراخوانی `$this->grantableRolesFor($user)`
    درون خود این Partial، چون اتکای `$this` (اشاره به خود Component
    Livewire) داخل یک Blade View که با @include جداگانه Compile/Render
    می‌شود تضمین‌شده نیست (برخلاف View اصلی Component که Livewire صراحتاً
    آن Binding را برای آن فراهم می‌کند). محاسبه در View والد و پاس‌دادن
    Explicit، ریسک این ابهام را کاملاً حذف می‌کند.

    رفع اشکالات Revision 3:
    - مورد ۶: هر دکمه فقط وقتی رندر می‌شود که Policy واقعی (@can) اجازه
      بدهد — نه فقط بر اساس status ساده مثل قبل. Verification Admin/
      Moderator/Admin هرکدام فقط دکمه‌های واقعاً مجاز خودشان را می‌بینند.
    - مورد ۳: چون خود Policy اکنون Self-action را رد می‌کند، @can برای
      ردیف/کارت خود actor به‌طور خودکار همه دکمه‌ها را مخفی می‌کند.
    - مورد ۱۴: هر دکمه حین ارسال درخواست (wire:loading) غیرفعال می‌شود تا
      از Double-submit روی عملیات حساس جلوگیری شود.

    بازطراحی بصری: فقط کلاس‌های ظاهری تغییر کرده‌اند (سیستم تیره/طلایی
    Admin Shell) — هیچ wire:click/Policy/Validation ای دست‌نخورده نمانده.
--}}
<div class="flex flex-wrap gap-2 items-center">
    @can('suspend', $user)
        @if($user->status !== 'suspended')
            <button
                type="button"
                wire:click="suspend({{ $user->id }}, 'manual review')"
                wire:loading.attr="disabled"
                wire:target="suspend({{ $user->id }}, 'manual review')"
                class="inline-flex items-center min-h-11 text-caption border border-navy-border rounded-lg px-3 py-1.5 text-cream hover:border-gold hover:text-gold transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
            >
                <span wire:loading.remove wire:target="suspend({{ $user->id }}, 'manual review')">{{ __('admin.suspend') }}</span>
                <span wire:loading wire:target="suspend({{ $user->id }}, 'manual review')">...</span>
            </button>
        @endif
    @endcan

    @can('ban', $user)
        @if($user->status !== 'banned')
            <button
                type="button"
                wire:click="ban({{ $user->id }}, 'policy violation')"
                wire:loading.attr="disabled"
                wire:target="ban({{ $user->id }}, 'policy violation')"
                class="inline-flex items-center min-h-11 text-caption border border-danger/40 rounded-lg px-3 py-1.5 text-danger hover:bg-danger/10 transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
            >
                <span wire:loading.remove wire:target="ban({{ $user->id }}, 'policy violation')">{{ __('admin.ban') }}</span>
                <span wire:loading wire:target="ban({{ $user->id }}, 'policy violation')">...</span>
            </button>
        @endif
    @endcan

    @can('reactivate', $user)
        @if($user->status !== 'active')
            <button
                type="button"
                wire:click="reactivate({{ $user->id }})"
                wire:loading.attr="disabled"
                wire:target="reactivate({{ $user->id }})"
                class="inline-flex items-center min-h-11 text-caption bg-gold text-void rounded-lg px-3 py-1.5 font-medium hover:bg-gold-dark transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
            >
                <span wire:loading.remove wire:target="reactivate({{ $user->id }})">{{ __('admin.reactivate') }}</span>
                <span wire:loading wire:target="reactivate({{ $user->id }})">...</span>
            </button>
        @endif
    @endcan

    {{-- $grantableRoles از Blade @include (نه فراخوانی مستقیم $this) پاس داده می‌شود؛ رجوع به یادداشت بالا. --}}
    @if(! empty($grantableRoles))
        <form wire:submit.prevent="assignRole({{ $user->id }})" class="flex items-center gap-1.5">
            <label for="role-select-{{ $user->id }}" class="sr-only">{{ __('admin.change_role') }}</label>
            <select
                id="role-select-{{ $user->id }}"
                wire:model="selectedRole.{{ $user->id }}"
                class="rounded-lg border border-navy-border bg-navy-surface-2 text-caption text-cream px-2 py-1.5 focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
            >
                <option value="">{{ __('admin.select_role_placeholder') }}</option>
                @foreach($grantableRoles as $role)
                    <option value="{{ $role }}">{{ $role }}</option>
                @endforeach
            </select>
            <button
                type="submit"
                wire:loading.attr="disabled"
                wire:target="assignRole"
                class="inline-flex items-center min-h-11 text-caption border border-navy-border rounded-lg px-2.5 py-1.5 text-cream hover:border-gold hover:text-gold transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
            >
                {{ __('admin.apply') }}
            </button>
        </form>
    @endif

    @php
        $hasAnyAction = auth()->user()->can('suspend', $user)
            || auth()->user()->can('ban', $user)
            || auth()->user()->can('reactivate', $user)
            || ! empty($grantableRoles);
    @endphp
    @if(! $hasAnyAction)
        <span class="text-caption text-cream/75">{{ __('admin.no_actions_available') }}</span>
    @endif
</div>
