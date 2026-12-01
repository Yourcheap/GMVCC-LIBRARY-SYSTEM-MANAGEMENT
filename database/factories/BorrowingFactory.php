<?php

namespace Database\Factories;

use App\Models\Book;
use App\Models\Borrowing;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<Borrowing>
 */
class BorrowingFactory extends Factory
{
    /**
     * Define the model's default state.
     */
    public function definition(): array
    {
        $borrowedAt = Carbon::instance(
            fake()->dateTimeBetween('-30 days', 'now')
        );

        $dueDate = $borrowedAt->copy()->addDays(
            (int) env('LIBRARY_DEFAULT_BORROWING_DAYS', 7)
        );

        return [
            'transaction_id' => 'BRW-' . strtoupper(
                fake()->unique()->bothify('####??##')
            ),
            'student_id' => Student::factory(),
            'book_id' => Book::factory(),
            'processed_by' => User::factory()->librarian(),
            'borrowed_at' => $borrowedAt,
            'due_date' => $dueDate->toDateString(),
            'returned_at' => null,
            'status' => 'borrowed',
            'renewal_count' => 0,
            'remarks' => null,
        ];
    }

    /**
     * Create a returned borrowing.
     */
    public function returned(): static
    {
        return $this->state(function (array $attributes): array {
            $borrowedAt = Carbon::parse($attributes['borrowed_at']);

            return [
                'returned_at' => $borrowedAt->copy()->addDays(
                    fake()->numberBetween(1, 7)
                ),
                'status' => 'returned',
            ];
        });
    }

    /**
     * Create an overdue borrowing.
     */
    public function overdue(): static
    {
        return $this->state(function (array $attributes): array {
            $borrowedAt = Carbon::parse($attributes['borrowed_at']);

            return [
                'due_date' => $borrowedAt->copy()
                    ->subDays(fake()->numberBetween(1, 10))
                    ->toDateString(),
                'status' => 'overdue',
            ];
        });
    }

    /**
     * Create a lost borrowing.
     */
    public function lost(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'lost',
            'remarks' => 'Book reported as lost.',
        ]);
    }

    /**
     * Create a cancelled borrowing.
     */
    public function cancelled(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'cancelled',
            'remarks' => 'Borrowing transaction cancelled.',
        ]);
    }
}
