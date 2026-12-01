<?php

namespace App\Services;

use App\Models\Borrowing;
use App\Models\Penalty;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class PenaltyCalculator
{
    /**
     * Create or update an overdue fine for a borrowing.
     */
    public function calculateForBorrowing(
        Borrowing $borrowing
    ): ?Penalty {
        $borrowing->loadMissing([
            'user',
            'book',
            'penalty',
        ]);

        if (!$borrowing->due_date) {
            return null;
        }

        $dueDate = Carbon::parse(
            $borrowing->due_date
        );

        $today = now()->startOfDay();

        $overdueDays = max(
            0,
            (int) $dueDate->diffInDays($today)
        );

        /*
         * The existing legacy penalties table does not have
         * category grace-day configuration.
         *
         * Therefore, the legacy calculation uses zero
         * grace days.
         */
        $graceDays = 0;

        $chargeableDays = max(
            0,
            $overdueDays - $graceDays
        );

        if ($chargeableDays <= 0) {
            return null;
        }

        $finePerDay = (float) config(
            'library.fine_per_day',
            env(
                'LIBRARY_FINE_PER_DAY',
                5
            )
        );

        $fineAmount = round(
            $chargeableDays * $finePerDay,
            2
        );

        return DB::transaction(
            function () use (
                $borrowing,
                $overdueDays,
                $fineAmount
            ) {
                $penalty = Penalty::query()
                    ->where(
                        'transaction_id',
                        $borrowing->transaction_id
                    )
                    ->where(
                        'penalty_type',
                        'fine'
                    )
                    ->lockForUpdate()
                    ->first();

                if (!$penalty) {
                    return Penalty::create([
                        'user_id' =>
                            $borrowing->user_id,

                        'transaction_id' =>
                            $borrowing->transaction_id,

                        'penalty_type' =>
                            'fine',

                        'reason' =>
                            "Overdue book: {$borrowing->book->title}",

                        'overdue_days' =>
                            $overdueDays,

                        'fine_amount' =>
                            $fineAmount,

                        'amount_paid' =>
                            0,

                        'remaining_balance' =>
                            $fineAmount,

                        'assigned_hours' =>
                            0,

                        'completed_hours' =>
                            0,

                        'remaining_hours' =>
                            0,

                        'assigned_date' =>
                            today(),

                        'assigned_by' =>
                            auth()->id(),

                        'payment_status' =>
                            'unpaid',

                        'cs_status' =>
                            'pending',
                    ]);
                }

                /*
                 * Do not modify penalties that were already
                 * waived or cancelled.
                 */
                if (
                    in_array(
                        $penalty->payment_status,
                        [
                            'waived',
                            'cancelled',
                        ],
                        true
                    )
                ) {
                    return $penalty;
                }

                $amountPaid =
                    (float) $penalty->amount_paid;

                $remainingBalance = max(
                    0,
                    $fineAmount - $amountPaid
                );

                $paymentStatus = match (true) {
                    $remainingBalance <= 0 =>
                        'paid',

                    $amountPaid > 0 =>
                        'partially_paid',

                    default =>
                        'unpaid',
                };

                $penalty->update([
                    'overdue_days' =>
                        $overdueDays,

                    'fine_amount' =>
                        $fineAmount,

                    'remaining_balance' =>
                        $remainingBalance,

                    'payment_status' =>
                        $paymentStatus,
                ]);

                return $penalty->fresh();
            }
        );
    }


    /**
     * Create a fine when a book is reported lost.
     */
    public function calculateForLostBook(
        Borrowing $borrowing
    ): ?Penalty {
        $borrowing->loadMissing([
            'user',
            'book',
        ]);

        if (!$borrowing->book) {
            return null;
        }

        return DB::transaction(
            function () use ($borrowing) {
                $existing = Penalty::query()
                    ->where(
                        'transaction_id',
                        $borrowing->transaction_id
                    )
                    ->where(
                        'penalty_type',
                        'fine'
                    )
                    ->where(
                        'reason',
                        'like',
                        '%Lost book%'
                    )
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    return $existing;
                }

                /*
                 * The legacy books table does not contain a
                 * purchase-price field.
                 *
                 * Use the configured daily fine as the
                 * minimum replacement amount.
                 */
                $finePerDay = (float) config(
                    'library.fine_per_day',
                    env(
                        'LIBRARY_FINE_PER_DAY',
                        5
                    )
                );

                $replacementAmount = max(
                    $finePerDay,
                    $finePerDay * max(
                        1,
                        (int) $borrowing
                            ->book
                            ->total_copies
                    )
                );

                return Penalty::create([
                    'user_id' =>
                        $borrowing->user_id,

                    'transaction_id' =>
                        $borrowing->transaction_id,

                    'penalty_type' =>
                        'fine',

                    'reason' =>
                        "Lost book replacement: {$borrowing->book->title}",

                    'overdue_days' =>
                        0,

                    'fine_amount' =>
                        $replacementAmount,

                    'amount_paid' =>
                        0,

                    'remaining_balance' =>
                        $replacementAmount,

                    'assigned_hours' =>
                        0,

                    'completed_hours' =>
                        0,

                    'remaining_hours' =>
                        0,

                    'assigned_date' =>
                        today(),

                    'assigned_by' =>
                        auth()->id(),

                    'payment_status' =>
                        'unpaid',

                    'cs_status' =>
                        'pending',
                ]);
            }
        );
    }
}