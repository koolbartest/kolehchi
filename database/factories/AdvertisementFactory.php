<?php

namespace Database\Factories;

use App\Models\Advertisement;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Advertisement>
 */
class AdvertisementFactory extends Factory
{
    protected $model = Advertisement::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => Advertisement::TYPE_CARGO,
            'status' => Advertisement::STATUS_PENDING_REVIEW,
            'origin_country' => 'CA',
            'origin_city' => 'Vancouver',
            'destination_country' => 'IR',
            'destination_city' => 'Tehran',
            'travel_date' => now()->addDays(14)->toDateString(),
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'price' => fake()->randomFloat(2, 20, 300),
            'currency' => 'CAD',
            'meta_json' => [],
        ];
    }

    public function cargo(): static
    {
        return $this->state(fn () => [
            'type' => Advertisement::TYPE_CARGO,
            'meta_json' => ['weight_kg' => fake()->randomFloat(1, 1, 30), 'item_category' => 'documents'],
        ]);
    }

    public function traveler(): static
    {
        return $this->state(fn () => [
            'type' => Advertisement::TYPE_TRAVELER,
            'meta_json' => ['available_weight_kg' => fake()->randomFloat(1, 5, 40), 'price_per_kg' => fake()->randomFloat(2, 5, 20)],
        ]);
    }

    public function companion(): static
    {
        return $this->state(fn () => [
            'type' => Advertisement::TYPE_COMPANION,
            'meta_json' => ['assistance_type' => 'elderly_support'],
        ]);
    }

    public function published(): static
    {
        return $this->state(fn () => [
            'status' => Advertisement::STATUS_PUBLISHED,
            'published_at' => now(),
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn () => [
            'status' => Advertisement::STATUS_REJECTED,
            'rejection_reason' => fake()->sentence(),
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn () => [
            'status' => Advertisement::STATUS_EXPIRED,
            'published_at' => now()->subDays(40),
            'expires_at' => now()->subDays(10),
        ]);
    }
}
