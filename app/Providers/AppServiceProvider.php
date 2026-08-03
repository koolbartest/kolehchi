<?php

namespace App\Providers;

use App\Models\AdminAuditLog;
use App\Models\Advertisement;
use App\Models\ContactRequest;
use App\Models\Interaction;
use App\Models\Report;
use App\Models\Review;
use App\Models\Setting;
use App\Models\TravelerVerification;
use App\Models\User;
use App\Models\UserBlock;
use App\Policies\AdvertisementPolicy;
use App\Policies\AuditLogPolicy;
use App\Policies\ContactRequestPolicy;
use App\Policies\InteractionPolicy;
use App\Policies\ReportPolicy;
use App\Policies\ReviewPolicy;
use App\Policies\SettingPolicy;
use App\Policies\TravelerVerificationPolicy;
use App\Policies\UserBlockPolicy;
use App\Policies\UserPolicy;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Setting::class, SettingPolicy::class);
        Gate::policy(AdminAuditLog::class, AuditLogPolicy::class);
        Gate::policy(Advertisement::class, AdvertisementPolicy::class);
        Gate::policy(TravelerVerification::class, TravelerVerificationPolicy::class);
        Gate::policy(ContactRequest::class, ContactRequestPolicy::class);
        Gate::policy(Interaction::class, InteractionPolicy::class);
        Gate::policy(Report::class, ReportPolicy::class);
        Gate::policy(UserBlock::class, UserBlockPolicy::class);
        Gate::policy(Review::class, ReviewPolicy::class);

        // Phase 15B-A — the first polymorphic relation in this project
        // (App\Models\Report::reportable()). An explicit, non-enforcing
        // morph map is registered for Advertisement/Interaction (and, since
        // Phase 15D-A, Review) so `reports.reportable_type` stores short,
        // stable aliases instead of the raw FQCN for those — a future class
        // rename/move would otherwise silently break every existing report
        // row against them.
        //
        // `User` is deliberately NOT included here, and Relation::morphMap()
        // (not the stricter enforceMorphMap()) is used: Laravel Sanctum's
        // own `PersonalAccessToken.tokenable` is also a morphTo relation
        // targeting User, and getMorphClass() resolves purely from the
        // target model's own class — irrespective of which relation is
        // asking. Mapping User here would silently change every new
        // personal_access_tokens.tokenable_type value from the raw FQCN to
        // an alias too (breaking any code/tests querying it by
        // `User::class`), and enforceMorphMap()'s strict mode would instead
        // throw outright on token creation, since User still wouldn't be a
        // registered key. A Report against a User target therefore falls
        // back to storing the raw FQCN for `reportable_type` — functionally
        // correct (round-trips exactly like any morph map miss already does
        // by design), just not aliased, and this is the one accepted
        // deviation from this Phase's approved "aliases, not FQCNs" design
        // note.
        Relation::morphMap([
            'advertisement' => Advertisement::class,
            'interaction' => Interaction::class,
            'review' => Review::class,
        ]);

        // رفع اشکال Revision 3 مورد ۶: طبق ROLE_PERMISSION_MATRIX.md ستون
        // Owner و Super Admin در همه ردیف‌ها «✓» (دسترسی کامل) است. قبلاً
        // این دو نقش هیچ Permission واقعی Spatie نداشتند (RoleSeeder عمداً
        // هیچ Permission را خودکار Assign نمی‌کند) و کد فقط با
        // `hasAnyRole([...])` پراکنده در چند Policy این را شبیه‌سازی
        // می‌کرد — یعنی هر Permission جدیدی که در فازهای بعد اضافه شود
        // (مثل approve-traveler-verifications) به‌طور پیش‌فرض برای Owner
        // هم مسدود می‌ماند مگر جداگانه اضافه شود. Gate::before این دو نقش
        // را به‌صورت متمرکز و ایمن Bypass می‌کند؛ نقش‌های دیگر (admin,
        // verification_admin, moderator) از این Gate عبور نمی‌کنند و باید
        // طبق ماتریس Permission واقعی داشته باشند یا در Policy رد شوند.
        // هشدار حیاتی: Gate::before برای *هر* Ability در کل اپلیکیشن اجرا
        // می‌شود و اگر true برگرداند، متد واقعی Policy اصلاً فراخوانی
        // نمی‌شود. اگر Ability های حساس به Self-action (ban/suspend/
        // reactivate/assignRole — رجوع به رفع اشکال Revision 3 مورد ۳ در
        // UserPolicy) از این قاعده مستثنا نشوند، این Gate::before به‌طور
        // ناخواسته قید «هیچ‌کس حتی Owner نتواند خودش را Ban/Suspend کند»
        // را از بین می‌برد (چون دیگر هرگز به کد واقعی Policy که آن قید را
        // بررسی می‌کند نمی‌رسد). برای همین این Ability های خاص صراحتاً از
        // Bypass عمومی مستثنا شده‌اند تا همیشه از مسیر واقعی UserPolicy
        // (با قید Self-action) عبور کنند.
        $selfActionSensitiveAbilities = ['ban', 'suspend', 'reactivate', 'assignRole'];

        Gate::before(function (User $user, string $ability) use ($selfActionSensitiveAbilities) {
            if (in_array($ability, $selfActionSensitiveAbilities, true)) {
                return null;
            }

            return $user->hasAnyRole(['owner', 'super_admin']) ? true : null;
        });

        // رفع اشکال Revision 4 مورد ۲: نسخه Revision 3 اینجا به‌صورت دستی
        // `Event::listen(Registered::class, SendEmailVerificationNotification::class)`
        // ثبت می‌کرد، با این توضیح که «اسکلت خام Laravel 11+ این Mapping
        // را دیگر خودکار ثبت نمی‌کند». این ادعا در بازبینی مستقل Revision 3
        // نادرست تشخیص داده شد: Laravel به‌صورت داخلی (از طریق
        // `Illuminate\Auth\AuthServiceProvider`، بخشی از خود Framework Core،
        // نه اسکلت تولیدشده توسط `laravel new`) این Listener را برای هر
        // مدلی که Contract `Illuminate\Contracts\Auth\MustVerifyEmail` را
        // پیاده‌سازی کند (که مدل `User` این پروژه از Revision 3 به بعد واقعاً
        // این کار را می‌کند — هم Contract و هم Trait واقعی) به‌طور خودکار
        // ثبت می‌کند. ثبت دستی تکراری آن اینجا یا بی‌اثر بود (اگر Laravel
        // خودش هم ثبت کند، Listener فقط یک‌بار اجرا می‌شود چون هر دو به یک
        // Handler اشاره دارند) یا در بدترین حالت می‌توانست به ارسال دوبار
        // Notification منجر شود اگر رفتار داخلی Laravel در نسخه‌ای متفاوت
        // باشد. برای اجتناب کامل از این ابهام، ثبت دستی حذف شد و اکنون
        // اتکا به‌طور کامل و مستند به رفتار پیش‌فرض مستندشده رسمی Laravel
        // است (https://laravel.com/docs/verification). این رفتار با
        // `tests/Feature/Auth/RegistrationTest.php::test_web_registration_sends_exactly_one_verification_notification`
        // به‌صورت صریح (دقیقاً یک Notification، نه صفر و نه دو) سنجیده
        // می‌شود. مسیر API همچنان مستقل است: `AuthController::register()`
        // به‌جای Fire کردن `Registered`، مستقیماً
        // `App\Notifications\ApiVerifyEmailNotification` را می‌فرستد —
        // پس این دو Flow (وب/API) هرگز با هم تداخل نمی‌کنند.

        // اجباری کردن HTTPS برای لینک‌های Generate شده در Production (Password Reset، Email Verify).
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        // Phase 18E — every other Livewire component in this project is
        // wired via an explicit `Route::get(..., SomeComponent::class)`
        // (full-page components), never the `<livewire:.../>` Blade tag —
        // so this is the first component that needs Livewire's tag-name
        // discovery to work at all. That discovery defaults to resolving
        // `<livewire:foo.bar>` against the `App\Livewire` namespace, not
        // this project's actual `App\Http\Livewire` convention (no
        // published config/livewire.php overrides that default). Rather
        // than move PlacementSlot out of the namespace every other
        // component in this project lives in, its kebab-case tag alias is
        // registered explicitly here — the officially supported way to
        // point a `<livewire:.../>` tag at a class outside the default
        // namespace.
        Livewire::component('commercial-advertisements.placement-slot', \App\Http\Livewire\CommercialAdvertisements\PlacementSlot::class);
    }
}
