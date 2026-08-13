<?php

namespace Database\Factories;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Profile>
 */
class ProfileFactory extends Factory
{
    protected $model = Profile::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'display_name' => fake()->name(),
            'bio' => fake()->sentence(),
            'country_code' => 'CA',
            'city' => 'Vancouver',
            'show_phone' => false,
            'show_telegram' => true,
            'show_email' => false,
            'contact_preference' => 'telegram',
        ];
    }
}
