<?php

namespace Database\Factories;

use App\Models\ShortPhoto;
use App\Support\PhotoFlaw;
use App\Support\ShortTheme;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ShortPhoto>
 */
class ShortPhotoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => 'upload:'.fake()->uuid().'.jpg',
            'theme' => fake()->randomElement(ShortTheme::cases()),
        ];
    }

    public function accepted(): static
    {
        return $this->state(['verdict' => ShortPhoto::ACCEPTED]);
    }

    public function refused(): static
    {
        return $this->state([
            'verdict' => ShortPhoto::REFUSED,
            'flaws' => [fake()->randomElement(PhotoFlaw::cases())->value],
        ]);
    }
}
