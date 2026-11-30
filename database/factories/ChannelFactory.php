<?php

namespace Database\Factories;

use App\Models\Channel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Channel>
 */
class ChannelFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => fake()->unique()->slug(2),
            'name' => fake()->company(),
            'mode' => 'manual',
            'is_active' => true,
            'accepts' => ['long_video', 'short', 'post'],
            'sort_order' => 0,
        ];
    }

    public function auto(): static
    {
        return $this->state(fn () => ['mode' => 'auto']);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
