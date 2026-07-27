<?php

namespace Database\Factories;

use App\Enums\InteractionStatus;
use App\Models\ContactRequest;
use App\Models\Interaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Interaction>
 */
class InteractionFactory extends Factory
{
    protected $model = Interaction::class;

    /**
     * `contact_request_id` defaults to an already-`accepted` ContactRequest
     * (not the factory's own default `pending` state) so a bare
     * `Interaction::factory()->create()` fixture is realistic — an
     * Interaction only ever exists for an accepted request in practice
     * (App\Services\ContactRequestService::accept()).
     */
    public function definition(): array
    {
        return [
            'contact_request_id' => ContactRequest::factory()->accepted(),
            'owner_id' => User::factory(),
            'requester_id' => User::factory(),
            'status' => InteractionStatus::Active,
        ];
    }

    public function completed(): static
    {
        return $this->state(fn () => [
            'status' => InteractionStatus::Completed,
            'owner_confirmed_at' => now(),
            'requester_confirmed_at' => now(),
            'completed_at' => now(),
        ]);
    }

    public function disputed(): static
    {
        return $this->state(fn () => [
            'status' => InteractionStatus::Disputed,
            'disputed_at' => now(),
            'dispute_reason' => 'Simulated dispute for testing.',
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn () => [
            'status' => InteractionStatus::Cancelled,
            'cancelled_at' => now(),
        ]);
    }
}
