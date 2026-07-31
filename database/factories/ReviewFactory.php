<?php

namespace Database\Factories;

use App\Enums\ReviewStatus;
use App\Models\Interaction;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Review>
 */
class ReviewFactory extends Factory
{
    protected $model = Review::class;

    /**
     * `interaction_id` defaults to an already-`completed` Interaction (not
     * that factory's own default `active` state) so a bare
     * `Review::factory()->create()` fixture is realistic — a Review only
     * ever exists for a completed Interaction in practice (the not-yet-built
     * App\Services\ReviewService::submit(), Phase 15C-B). `reviewer_id`/
     * `reviewee_id` default to independent fresh users, mirroring
     * ReportFactory's own default target being unrelated to any specific
     * real relationship — callers needing the reviewer/reviewee to actually
     * match the parent Interaction's own owner_id/requester_id pair set
     * those fields explicitly.
     */
    public function definition(): array
    {
        return [
            'interaction_id' => Interaction::factory()->completed(),
            'reviewer_id' => User::factory(),
            'reviewee_id' => User::factory(),
            'rating' => $this->faker->numberBetween(1, 5),
            'body' => $this->faker->sentence(),
            'status' => ReviewStatus::Visible,
        ];
    }
}
