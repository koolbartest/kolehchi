<?php

namespace Database\Factories;

use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends Factory<Report>
 */
class ReportFactory extends Factory
{
    protected $model = Report::class;

    /**
     * `reportable_type`/`reportable_id` default to a fresh User target (the
     * simplest of the three approved target types) — callers needing an
     * Advertisement/Interaction target use forTarget() below.
     */
    public function definition(): array
    {
        return [
            'reporter_id' => User::factory(),
            'reportable_type' => (new User())->getMorphClass(),
            'reportable_id' => User::factory(),
            'category' => $this->faker->randomElement(ReportCategory::cases()),
            'explanation' => $this->faker->sentence(),
            'status' => ReportStatus::Open,
        ];
    }

    /**
     * Points this Report at an already-persisted target instance of any of
     * the three approved types, resolving the morph alias via
     * getMorphClass() rather than a hardcoded string — stays correct
     * regardless of how App\Providers\AppServiceProvider's morph map is
     * defined.
     */
    public function forTarget(Model $target): static
    {
        return $this->state(fn () => [
            'reportable_type' => $target->getMorphClass(),
            'reportable_id' => $target->getKey(),
        ]);
    }

    public function underReview(): static
    {
        return $this->state(fn () => [
            'status' => ReportStatus::UnderReview,
        ]);
    }

    public function resolved(): static
    {
        return $this->state(fn () => [
            'status' => ReportStatus::Resolved,
            'resolved_by' => User::factory(),
            'resolved_at' => now(),
            'resolution_notes' => 'Simulated staff resolution for testing.',
        ]);
    }

    public function dismissed(): static
    {
        return $this->state(fn () => [
            'status' => ReportStatus::Dismissed,
            'resolved_by' => User::factory(),
            'resolved_at' => now(),
            'resolution_notes' => 'Simulated staff dismissal for testing.',
        ]);
    }
}
