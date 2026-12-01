<?php

namespace Database\Factories;

use App\Models\Book;
use App\Models\BookCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Book>
 */
class BookFactory extends Factory
{
    /**
     * Define the model's default state.
     */
    public function definition(): array
    {
        $totalCopies = fake()->numberBetween(1, 5);

        return [
            'accession_number' => 'GMVCC-' . fake()->unique()->numerify('######'),
            'isbn' => fake()->optional()->isbn13(),
            'title' => fake()->sentence(fake()->numberBetween(2, 6)),
            'author' => fake()->name(),
            'publisher' => fake()->optional()->company(),
            'publication_year' => fake()->optional()->numberBetween(1990, (int) date('Y')),
            'category_id' => BookCategory::factory(),
            'material_type' => fake()->randomElement([
                'book',
                'reference',
                'thesis',
                'journal',
                'magazine',
                'other',
            ]),
            'description' => fake()->optional()->paragraph(),
            'cover_image' => null,
            'shelf_location' => fake()->optional()->bothify('Shelf-##-??'),
            'total_copies' => $totalCopies,
            'available_copies' => $totalCopies,
            'status' => 'published',
            'created_by' => null,
        ];
    }

    /**
     * Create an unpublished book.
     */
    public function unpublished(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'unpublished',
        ]);
    }

    /**
     * Create an archived book.
     */
    public function archived(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'archived',
        ]);
    }

    /**
     * Create a book with no available copies.
     */
    public function unavailable(): static
    {
        return $this->state(function (array $attributes): array {
            return [
                'total_copies' => $attributes['total_copies'] ?? 1,
                'available_copies' => 0,
            ];
        });
    }
}
