<?php

namespace Database\Factories;

use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Student>
 */
class StudentFactory extends Factory
{
    /**
     * Define the model's default state.
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->student(),
            'student_id' => 'GMVCC-' . fake()->unique()->numerify('######'),
            'tc_number' => 'TC-' . fake()->unique()->numerify('######'),
            'course' => fake()->randomElement([
                'Bachelor of Science in Information Technology',
                'Bachelor of Science in Business Administration',
                'Bachelor of Science in Education',
                'Bachelor of Science in Hospitality Management',
            ]),
            'year_level' => fake()->randomElement([
                '1st Year',
                '2nd Year',
                '3rd Year',
                '4th Year',
            ]),
            'section' => fake()->randomElement([
                'A',
                'B',
                'C',
            ]),
            'contact_number' => fake()->optional()->phoneNumber(),
            'photo' => null,
            'community_service_hours_required' => 0,
        ];
    }

    /**
     * Create a first-year student.
     */
    public function firstYear(): static
    {
        return $this->state(fn (array $attributes): array => [
            'year_level' => '1st Year',
        ]);
    }

    /**
     * Create a graduating/fourth-year student.
     */
    public function fourthYear(): static
    {
        return $this->state(fn (array $attributes): array => [
            'year_level' => '4th Year',
        ]);
    }
}
