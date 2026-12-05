<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class GoogleTokenFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'refresh_token' => 'dummy_refresh',
            'expires_at' => now()->addHour(),
        ];
    }

    public function expired()
    {
        return $this->state([
            'expires_at' => now()->subHour(),
        ]);
    }

    public function valid()
    {
        return $this->state([
            'expires_at' => now()->addHour(),
        ]);
    }
}
