<?php

namespace Database\Factories;

use App\Enums\CommercialAdvertisementPlacement;
use App\Enums\CommercialAdvertisementStatus;
use App\Enums\CommercialAdvertisementType;
use App\Models\CommercialAdvertisement;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CommercialAdvertisement>
 *
 * Phase 18A — default fixture is a `text` placement targeting the home
 * banner slot, active for a 30-day window starting now. `image_path`
 * defaults to null (only a `banner`-type placement populates it — see
 * banner() below), mirroring how AdvertisementFactory's own default state
 * leaves type-specific fields at their simplest valid value.
 */
class CommercialAdvertisementFactory extends Factory
{
    protected $model = CommercialAdvertisement::class;

    public function definition(): array
    {
        return [
            'created_by' => User::factory(),
            'type' => CommercialAdvertisementType::Text,
            'placement' => CommercialAdvertisementPlacement::HomeBanner,
            'title' => fake()->sentence(4),
            'body' => fake()->paragraph(),
            'image_path' => null,
            'link_url' => fake()->url(),
            'starts_at' => now(),
            'ends_at' => now()->addDays(30),
            'rotation_weight' => 1,
            'status' => CommercialAdvertisementStatus::Active,
        ];
    }

    public function text(): static
    {
        return $this->state(fn () => [
            'type' => CommercialAdvertisementType::Text,
            'body' => fake()->paragraph(),
            'image_path' => null,
        ]);
    }

    public function banner(): static
    {
        return $this->state(fn () => [
            'type' => CommercialAdvertisementType::Banner,
            'body' => null,
            'image_path' => 'commercial-advertisements/'.fake()->uuid().'.jpg',
        ]);
    }

    public function paused(): static
    {
        return $this->state(fn () => [
            'status' => CommercialAdvertisementStatus::Paused,
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn () => [
            'status' => CommercialAdvertisementStatus::Expired,
            'starts_at' => now()->subDays(40),
            'ends_at' => now()->subDays(10),
        ]);
    }
}
