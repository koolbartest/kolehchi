<?php

namespace Database\Factories;

use App\Enums\UserBlockStatus;
use App\Models\User;
use App\Models\UserBlock;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserBlock>
 */
class UserBlockFactory extends Factory
{
    protected $model = UserBlock::class;

    public function definition(): array
    {
        return [
            'blocker_id' => User::factory(),
            'blocked_id' => User::factory(),
            'status' => UserBlockStatus::Active,
            'blocked_at' => now(),
        ];
    }

    public function lifted(): static
    {
        return $this->state(fn () => [
            'status' => UserBlockStatus::Lifted,
            'unblocked_at' => now(),
        ]);
    }
}
