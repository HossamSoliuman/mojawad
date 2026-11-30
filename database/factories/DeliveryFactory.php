<?php

namespace Database\Factories;

use App\Models\ContentItem;
use App\Models\Delivery;
use App\Models\Tilawa;
use App\Models\User;
use App\Services\ContentSpine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Delivery>
 */
class DeliveryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'content_item_id' => ContentItem::factory(),
            'channel' => fake()->randomElement(['youtube', 'facebook', 'tiktok']),
            'status' => 'pending',
            'created_by' => User::factory(),
        ];
    }

    /**
     * Deliver the long video of a recitation, creating its content item.
     */
    public function forTilawa(Tilawa $tilawa): static
    {
        return $this->state(fn () => [
            'content_item_id' => app(ContentSpine::class)->longVideoFor($tilawa)->id,
        ]);
    }

    public function podcast(): static
    {
        return $this->state(fn () => ['channel' => 'podcast']);
    }

    public function youtube(): static
    {
        return $this->state(fn () => ['channel' => 'youtube']);
    }

    public function facebook(): static
    {
        return $this->state(fn () => ['channel' => 'facebook']);
    }

    public function tiktok(): static
    {
        return $this->state(fn () => ['channel' => 'tiktok']);
    }

    public function completed(): static
    {
        return $this->state(fn () => [
            'status' => 'completed',
            'external_id' => fake()->uuid(),
            'external_url' => fake()->url(),
            'published_at' => now(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn () => [
            'status' => 'failed',
            'error' => fake()->sentence(),
        ]);
    }
}
