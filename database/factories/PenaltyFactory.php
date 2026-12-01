<?php

namespace Database\Factories;

use App\Models\Borrowing;
use App\Models\Penalty;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Penalty>
 */
class PenaltyFactory extends Factory
{
    /**
     * Define the model's default state.
     */
    public function definition(): array
    {
        $overdueDays = fake()->numberBetween(1, 15);
        $graceDays = fake()->numberBetween(0, 3);
        $finePerDay = (float) env('LIBRARY_FINE_PER_DAY', 5);

        $chargeableDays = max(0, $overdueDays - $graceDays);
        $fineAmount = $chargeableDays * $finePerDay;

        return [
            'penalty_id' => 'PEN-' . strtoupper(
                fake()->unique()->bothify('####??##')
            ),
            'student_id' => Student::factory(),
            'borrowing_id' => Borrowing::factory(),
            'penalty_type' => 'fine',
            'reason' => 'Overdue book return',
            'overdue_days' => $overdueDays,
            'grace_days_applied' => $graceDays,
            'effective_due_date' => fake()->dateTimeBetween(
                '-30 days',
                '-1 day'
            )->format('Y-m-d'),
            'fine_amount' => $fineAmount,
            'amount_paid' => 0,
            'remaining_balance' => $fineAmount,
            'assigned_hours' => 0,
            'completed_hours' => 0,
            'remaining_hours' => 0,
            'assigned_date' => now()->toDateString(),
            'completion_deadline' => null,
            'assigned_by' => User::factory()->librarian(),
            'payment_status' => $fineAmount > 0 ? 'unpaid' : 'paid',
            'status' => 'pending',
            'remarks' => null,
        ];
    }

    /**
     * Create a community-service penalty.
     */
    public function communityService(): static
    {
        $hoursPerDay = (float) env(
            'LIBRARY_COMMUNITY_SERVICE_HOURS_PER_DAY',
            1
        );

        return $this->state(function (array $attributes) use ($hoursPerDay): array {
            $overdueDays = (int) ($attributes['overdue_days'] ?? 1);
            $graceDays = (int) ($attributes['grace_days_applied'] ?? 0);

            $chargeableDays = max(0, $overdueDays - $graceDays);
            $hours = $chargeableDays * $hoursPerDay;

            return [
                'penalty_type' => 'community_service',
                'fine_amount' => 0,
                'amount_paid' => 0,
                'remaining_balance' => 0,
                'assigned_hours' => $hours,
                'completed_hours' => 0,
                'remaining_hours' => $hours,
                'payment_status' => 'waived',
                'status' => 'pending',
                'reason' => 'Community service for overdue book',
            ];
        });
    }

    /**
     * Create a paid penalty.
     */
    public function paid(): static
    {
        return $this->state(function (array $attributes): array {
            $amount = (float) ($attributes['fine_amount'] ?? 0);

            return [
                'amount_paid' => $amount,
                'remaining_balance' => 0,
                'payment_status' => 'paid',
                'status' => 'completed',
            ];
        });
    }

    /**
     * Create a partially paid penalty.
     */
    public function partiallyPaid(): static
    {
        return $this->state(function (array $attributes): array {
            $amount = (float) ($attributes['fine_amount'] ?? 0);
            $paid = $amount > 0
                ? round($amount / 2, 2)
                : 0;

            return [
                'amount_paid' => $paid,
                'remaining_balance' => max(0, $amount - $paid),
                'payment_status' => 'partially_paid',
                'status' => 'in_progress',
            ];
        });
    }

    /**
     * Create a waived penalty.
     */
    public function waived(): static
    {
        return $this->state(fn (array $attributes): array => [
            'amount_paid' => 0,
            'remaining_balance' => 0,
            'payment_status' => 'waived',
            'status' => 'completed',
        ]);
    }
}
