<?php

namespace Database\Factories;

use App\Models\Advertisement;
use App\Models\TravelerVerification;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TravelerVerification>
 */
class TravelerVerificationFactory extends Factory
{
    protected $model = TravelerVerification::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'advertisement_id' => null,
            'status' => TravelerVerification::STATUS_PENDING,
            'origin_country' => 'CA',
            'origin_city' => 'Vancouver',
            'destination_country' => 'IR',
            'destination_city' => 'Tehran',
            'flight_date' => now()->addDays(14)->toDateString(),
            'contact_phone' => '+16045550100',
            'notes' => fake()->sentence(),
        ];
    }

    public function forAdvertisement(Advertisement $advertisement): static
    {
        return $this->state(fn () => ['advertisement_id' => $advertisement->id]);
    }

    public function approved(): static
    {
        return $this->state(fn () => [
            'status' => TravelerVerification::STATUS_APPROVED,
            'reviewed_at' => now(),
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn () => [
            'status' => TravelerVerification::STATUS_REJECTED,
            'rejection_reason' => fake()->sentence(),
            'reviewed_at' => now(),
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn () => [
            'status' => TravelerVerification::STATUS_EXPIRED,
            'flight_date' => now()->subDays(10)->toDateString(),
            'reviewed_at' => now()->subDays(12),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn () => [
            'status' => TravelerVerification::STATUS_CANCELLED,
        ]);
    }
}
