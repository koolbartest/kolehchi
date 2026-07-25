<?php

namespace Database\Factories;

use App\Enums\ContactRequestStatus;
use App\Models\Advertisement;
use App\Models\ContactRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContactRequest>
 */
class ContactRequestFactory extends Factory
{
    protected $model = ContactRequest::class;

    public function definition(): array
    {
        return [
            'advertisement_id' => Advertisement::factory(),
            'requester_id' => User::factory(),
            'owner_id' => User::factory(),
            'status' => ContactRequestStatus::Pending,
            'expires_at' => now()->addDays(7),
        ];
    }

    public function accepted(): static
    {
        return $this->state(fn () => [
            'status' => ContactRequestStatus::Accepted,
            'accepted_at' => now(),
        ]);
    }

    public function declined(): static
    {
        return $this->state(fn () => [
            'status' => ContactRequestStatus::Declined,
            'declined_at' => now(),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn () => [
            'status' => ContactRequestStatus::Cancelled,
            'cancelled_at' => now(),
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn () => [
            'status' => ContactRequestStatus::Expired,
            'expires_at' => now()->subDay(),
            'expired_at' => now(),
        ]);
    }
}
