<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Advertisement>
 */
class AdvertisementFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            // Categories and provinces come from the seeders (php artisan db:seed).
            'category_id' => Category::query()->where('type', 'product')->inRandomOrder()->value('id'),
            'location_id' => Location::query()->inRandomOrder()->value('id'),
            'type' => 'product',
            'title' => rtrim(fake()->sentence(4), '.'),
            'description' => fake()->paragraph(),
            'price' => fake()->numberBetween(100, 500000),
            'status' => 'active',
            'removed_reason' => null,
        ];
    }

    public function sold(): static
    {
        return $this->state(fn () => ['status' => 'sold']);
    }

    public function removed(): static
    {
        return $this->state(fn () => [
            'status' => 'removed',
            'removed_reason' => 'Removed by an administrator for breaking the rules.',
        ]);
    }

    /** Used in Phase 9. */
    public function service(): static
    {
        return $this->state(fn () => [
            'type' => 'service',
            'category_id' => Category::query()->where('type', 'service')->inRandomOrder()->value('id'),
        ]);
    }
}
