<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Penalty extends Model
{
    use HasFactory;

    protected $table = 'penalties';

    protected $primaryKey = 'penalty_id';

    public $incrementing = true;

    protected $keyType = 'int';


    protected $fillable = [
        'user_id',
        'transaction_id',
        'penalty_type',
        'reason',
        'overdue_days',
        'fine_amount',
        'amount_paid',
        'remaining_balance',
        'payment_status',
        'assigned_hours',
        'completed_hours',
        'remaining_hours',
        'completion_deadline',
        'cs_status',
        'assigned_date',
        'assigned_by',
        'remarks',
    ];


    protected function casts(): array
    {
        return [
            'penalty_id' => 'integer',
            'user_id' => 'integer',
            'transaction_id' => 'integer',
            'overdue_days' => 'integer',

            'fine_amount' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'remaining_balance' => 'decimal:2',

            'assigned_hours' => 'decimal:2',
            'completed_hours' => 'decimal:2',
            'remaining_hours' => 'decimal:2',

            'completion_deadline' => 'date',
            'assigned_date' => 'date',

            'assigned_by' => 'integer',
        ];
    }


    /**
     * User who received the penalty.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'user_id',
            'user_id'
        );
    }


    /**
     * Borrowing associated with this penalty.
     */
    public function borrowing(): BelongsTo
    {
        return $this->belongsTo(
            Borrowing::class,
            'transaction_id',
            'transaction_id'
        );
    }


    /**
     * Staff member who assigned the penalty.
     */
    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'assigned_by',
            'user_id'
        );
    }


    /**
     * Penalties with an outstanding balance
     * or remaining community-service hours.
     */
    public function scopeOutstanding(
        Builder $query
    ): Builder {
        return $query->where(function ($q) {
            $q->where(function ($fineQuery) {
                $fineQuery
                    ->where(
                        'penalty_type',
                        'fine'
                    )
                    ->where(
                        'remaining_balance',
                        '>',
                        0
                    );
            })->orWhere(function ($serviceQuery) {
                $serviceQuery
                    ->where(
                        'penalty_type',
                        'community_service'
                    )
                    ->where(
                        'remaining_hours',
                        '>',
                        0
                    );
            });
        });
    }


    /**
     * Pending or in-progress community service.
     */
    public function scopePending(
        Builder $query
    ): Builder {
        return $query->whereIn(
            'cs_status',
            [
                'pending',
                'in_progress',
            ]
        );
    }


    public function isFine(): bool
    {
        return $this->penalty_type === 'fine';
    }


    public function isCommunityService(): bool
    {
        return $this->penalty_type === 'community_service';
    }


    public function hasOutstandingBalance(): bool
    {
        return (float) $this->remaining_balance > 0;
    }


    public function hasRemainingHours(): bool
    {
        return (float) $this->remaining_hours > 0;
    }


    public function isCompleted(): bool
    {
        if ($this->isFine()) {
            return in_array(
                $this->payment_status,
                [
                    'paid',
                    'waived',
                    'cancelled',
                ],
                true
            );
        }

        return $this->cs_status === 'completed';
    }


    public function paymentStatusLabel(): string
    {
        return match ($this->payment_status) {
            'unpaid' => 'Unpaid',
            'partially_paid' => 'Partially Paid',
            'paid' => 'Paid',
            'waived' => 'Waived',
            'cancelled' => 'Cancelled',
            default => ucfirst(
                str_replace(
                    '_',
                    ' ',
                    (string) $this->payment_status
                )
            ),
        };
    }


    public function communityServiceStatusLabel(): string
    {
        return match ($this->cs_status) {
            'pending' => 'Pending',
            'in_progress' => 'In Progress',
            'completed' => 'Completed',
            'cancelled' => 'Cancelled',
            default => ucfirst(
                str_replace(
                    '_',
                    ' ',
                    (string) $this->cs_status
                )
            ),
        };
    }


    public function statusLabel(): string
    {
        if ($this->isFine()) {
            return $this->paymentStatusLabel();
        }

        return $this->communityServiceStatusLabel();
    }


    public function penaltyTypeLabel(): string
    {
        return match ($this->penalty_type) {
            'fine' => 'Fine',
            'community_service' => 'Community Service',
            default => ucfirst(
                str_replace(
                    '_',
                    ' ',
                    (string) $this->penalty_type
                )
            ),
        };
    }
}