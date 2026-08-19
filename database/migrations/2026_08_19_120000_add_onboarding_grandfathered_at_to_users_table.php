<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kolehchi registration redesign Slice 5 — one-time backward-compatibility
 * marker for User::isActiveForPlatform()/nextOnboardingStep(). Every user
 * row that exists *at the moment this migration runs* is stamped as
 * grandfathered — exempt from the new email+profile+Telegram-link+
 * Telegram-OTP bar Slices 1-4 introduced, since none of them went through
 * a registration flow that ever collected that data.
 *
 * Deliberately a raw DB::table() backfill, not User::query()->update():
 * this must run exactly once against exactly the rows present right now,
 * with no Eloquent event/cast side effects, and must never be re-run.
 * Nothing in App\Http\Livewire\Auth\Register (or any other write path)
 * ever sets this column — every user created after this migration starts
 * NULL/not-grandfathered and must complete the real funnel. Owner/
 * super_admin accounts remain unaffected by either path: they already
 * bypass every gate this column feeds through AppServiceProvider's
 * Gate::before role bypass, independent of this column's value.
 *
 * database/factories/UserFactory.php separately defaults this column to
 * now() for test-created users only — this migration's backfill does
 * nothing for tests (RefreshDatabase always migrates against an empty
 * users table), so it is not what keeps the existing suite green; see
 * that factory's own docblock.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('onboarding_grandfathered_at')->nullable()->after('telegram_activated_at');
        });

        DB::table('users')->whereNull('onboarding_grandfathered_at')->update([
            'onboarding_grandfathered_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('onboarding_grandfathered_at');
        });
    }
};
