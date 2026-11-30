<?php

namespace Database\Factories;

use App\Models\ContentItem;
use App\Models\VideoClip;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContentItem>
 */
class ContentItemFactory extends Factory
{
    /**
     * A short by default, since a clip needs nothing beyond its recitation.
     * The clip is created without events so the spine does not give it a
     * second content item of its own.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => 'short',
            'stage' => 'review',
            'subject_type' => (new VideoClip)->getMorphClass(),
            'subject_id' => fn () => VideoClip::withoutEvents(fn () => VideoClip::factory()->create()->id),
            'title' => fake()->sentence(3),
        ];
    }

    public function stage(string $stage): static
    {
        return $this->state(fn () => ['stage' => $stage]);
    }

    public function approved(): static
    {
        return $this->state(fn () => ['approved_at' => now()]);
    }
}
