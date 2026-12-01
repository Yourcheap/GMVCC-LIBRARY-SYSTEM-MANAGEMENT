<?php

namespace Database\Factories;

use App\Models\BookCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<BookCategory>
 */
class BookCategoryFactory extends Factory
{
    /**
     * Define the model's default state.
     */
    public function definition(): array
    {
        $name = fake()->unique()->words(
            fake()->numberBetween(1, 3),
            true
        );

        return [
            'name' => ucfirst($name),
            'slug' => Str::slug($name),
            'description' => fake()->optional()->sentence(),
            'icon' => fake()->randomElement([
                'book',
                'books',
                'bookmark',
                'library',
                'academic-cap',
            ]),
            'color' => fake()->randomElement([
                '#0b4f8a',
                '#f4c542',
                '#2e7d32',
                '#7b1fa2',
                '#c62828',
            ]),
            'display_order' => fake()->numberBetween(0, 20),
            'is_published' => true,
            'archived_at' => null,
            'grace_days' => fake()->numberBetween(0, 3),
        ];
    }

    /**
     * Create an unpublished category.
     */
    public function unpublished(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_published' => false,
        ]);
    }

    /**
     * Create an archived category.
     */
    public function archived(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_published' => false,
            'archived_at' => now(),
        ]);
    }
}
