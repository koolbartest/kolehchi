<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    /**
     * Kolehchi registration redesign Slice 5 — onboarding_grandfathered_at
     * defaults to now() here for the exact same reason email_verified_at
     * already defaults to now() below: hundreds of existing tests across
     * this suite create a bare `User::factory()->create()` and assume
     * today's simpler standing (isActive() + hasVerifiedEmail()) is
     * sufficient to act, with no Profile row and no Telegram fields ever
     * attached. Migration 2026_08_19_120000's backfill only reaches rows
     * that exist at rollout time — it does nothing for a fresh test
     * database (RefreshDatabase migrates against an empty users table
     * every run), so this factory default is what actually keeps that
     * assumption true for the rest of the suite, not the migration.
     *
     * Any test that needs to exercise the real Slice 5 gate must
     * explicitly opt out via requiresOnboarding() below — the default
     * here must never silently hide that gate's behavior.
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'username' => fake()->unique()->userName(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => Hash::make('Password123'),
            'remember_token' => Str::random(10),
            'status' => User::STATUS_ACTIVE,
            'onboarding_grandfathered_at' => now(),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn () => ['email_verified_at' => null]);
    }

    /**
     * Kolehchi registration redesign Slice 5 — the explicit opt-out from
     * this factory's grandfathered-by-default state, for any test that
     * needs a user genuinely subject to the new onboarding funnel (mirrors
     * ->unverified()'s shape). Does not touch email_verified_at/phone/
     * Profile/Telegram fields itself — callers build up whichever specific
     * incomplete (or complete) state they need on top of this, exactly
     * like every existing Slice 3/4 test already does.
     */
    public function requiresOnboarding(): static
    {
        return $this->state(fn () => ['onboarding_grandfathered_at' => null]);
    }

    public function suspended(): static
    {
        return $this->state(fn () => ['status' => User::STATUS_SUSPENDED, 'suspended_until' => now()->addDays(7)]);
    }

    public function banned(): static
    {
        return $this->state(fn () => ['status' => User::STATUS_BANNED]);
    }
}
