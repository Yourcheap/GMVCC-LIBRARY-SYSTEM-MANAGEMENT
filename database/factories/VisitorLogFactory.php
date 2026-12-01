<?php

namespace Database\Factories;

use App\Models\Student;
use App\Models\User;
use App\Models\VisitorLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VisitorLog>
 */
class VisitorLogFactory extends Factory
{
    /**
     * Define the model's default state.
     */
    public function definition(): array
    {
        $visitorType = fake()->randomElement([
            'student',
            'guest',
        ]);

        $timeIn = fake()->dateTimeBetween('-7 days', 'now');

        return [
            'visitor_log_id' => 'VIS-' . strtoupper(
                fake()->unique()->bothify('####??##')
            ),
            'visitor_type' => $visitorType,
            'student_id' => $visitorType === 'student'
                ? Student::factory()
                : null,
            'guest_number' => $visitorType === 'guest'
                ? 'G-' . fake()->unique()->numerify('######')
                : null,
            'name' => fake()->name(),
            'purpose' => fake()->randomElement([
                'reading',
                'studying',
                'borrowing_book',
                'returning_book',
                'research',
                'computer_use',
                'asking_assistance',
                'meeting_someone',
                'other',
            ]),
            'other_purpose' => null,
            'location' => fake()->randomElement([
                'Main Library',
                'Reading Area',
                'Reference Section',
                'Computer Area',
            ]),
            'year_level' => $visitorType === 'student'
                ? fake()->randomElement([
                    '1st Year',
                    '2nd Year',
                    '3rd Year',
                    '4th Year',
                ])
                : null,
            'visit_date' => $timeIn->format('Y-m-d'),
            'time_in' => $timeIn->format('H:i:s'),
            'time_out' => null,
            'status' => 'inside',
            'recorded_by' => User::factory()->librarian(),
        ];
    }

    /**
     * Create a guest visitor.
     */
    public function guest(): static
    {
        return $this->state(function (array $attributes): array {
            return [
                'visitor_type' => 'guest',
                'student_id' => null,
                'guest_number' => 'G-' . fake()->unique()->numerify('######'),
                'year_level' => null,
            ];
        });
    }

    /**
     * Create a student visitor.
     */
    public function student(): static
    {
        return $this->state(function (array $attributes): array {
            return [
                'visitor_type' => 'student',
                'student_id' => Student::factory(),
                'guest_number' => null,
                'year_level' => fake()->randomElement([
                    '1st Year',
                    '2nd Year',
                    '3rd Year',
                    '4th Year',
                ]),
            ];
        });
    }

    /**
     * Create a checked-out visitor.
     */
    public function checkedOut(): static
    {
        return $this->state(function (array $attributes): array {
            $timeIn = $attributes['time_in'] ?? '08:00:00';

            return [
                'status' => 'checked_out',
                'time_out' => fake()->dateTimeBetween(
                    '-6 hours',
                    'now'
                )->format('H:i:s'),
            ];
        });
    }

    /**
     * Create a completed visitor record.
     */
    public function completed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'completed',
            'time_out' => now()->format('H:i:s'),
        ]);
    }

    /**
     * Create a cancelled visitor record.
     */
    public function cancelled(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => 'cancelled',
            'time_out' => null,
        ]);
    }
}
