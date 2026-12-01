<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Borrowing extends Model
{
    use HasFactory;

    protected $table = 'borrowings';

    protected $primaryKey = 'transaction_id';

    public $incrementing = true;

    protected $keyType = 'int';

    /**
     * The existing table does not use created_at or updated_at.
     */
    public $timestamps = false;

    /**
     * Attributes that can be saved through mass assignment.
     */
    protected $fillable = [
        'book_id',
        'user_id',

        // Borrower category
        'borrower_type',

        // Manual borrower details
        'borrower_first_name',
        'borrower_middle_name',
        'borrower_last_name',
        'borrower_contact',
        'borrower_email',
        'borrower_address',
        'borrower_organization',
        'borrower_reference_number',

        // Legacy guest fields retained for existing records
        'guest_name',
        'guest_contact',
        'guest_address',

        // Transaction details
        'borrowed_date',
        'due_date',
        'return_date',
        'status',
        'processed_by',
        'remarks',
    ];

    /**
     * Attribute casting.
     */
    protected function casts(): array
    {
        return [
            'transaction_id' => 'integer',
            'book_id' => 'integer',
            'user_id' => 'integer',
            'processed_by' => 'integer',

            'borrowed_date' => 'datetime',
            'due_date' => 'datetime',
            'return_date' => 'datetime',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    /**
     * Book associated with this borrowing transaction.
     */
    public function book(): BelongsTo
    {
        return $this->belongsTo(
            Book::class,
            'book_id',
            'book_id'
        );
    }

    /**
     * Registered user associated with this transaction.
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
     * Staff member who processed the transaction.
     */
    public function processor(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'processed_by',
            'user_id'
        );
    }

    /**
     * Penalty associated with this transaction.
     */
    public function penalty(): HasOne
    {
        return $this->hasOne(
            Penalty::class,
            'transaction_id',
            'transaction_id'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Scopes
    |--------------------------------------------------------------------------
    */

    /**
     * Get active borrowing transactions.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn(
            'status',
            ['borrowed', 'overdue']
        );
    }

    /**
     * Get borrowing transactions whose due date has passed.
     */
    public function scopeOverdue(Builder $query): Builder
    {
        return $query
            ->whereIn('status', ['borrowed', 'overdue'])
            ->where('due_date', '<', now());
    }

    /*
    |--------------------------------------------------------------------------
    | Borrower Helpers
    |--------------------------------------------------------------------------
    */

    /**
     * Return the borrower's full name.
     *
     * Priority:
     * 1. Manual borrower first, middle, and last name
     * 2. Legacy guest_name
     * 3. Registered user's first, middle, and last name
     * 4. Unknown Borrower
     */
    public function getBorrowerFullNameAttribute(): string
    {
        $manualParts = [
            $this->borrower_first_name,
            $this->borrower_middle_name,
            $this->borrower_last_name,
        ];

        $manualName = collect($manualParts)
            ->filter(function ($value) {
                return trim((string) $value) !== '';
            })
            ->map(function ($value) {
                return trim((string) $value);
            })
            ->implode(' ');

        if ($manualName !== '') {
            return $manualName;
        }

        $guestName = trim((string) $this->guest_name);

        if ($guestName !== '') {
            return $guestName;
        }

        $user = $this->user;

        if ($user) {
            $registeredName = collect([
                $user->first_name,
                $user->middle_name ?? null,
                $user->last_name,
            ])
                ->filter(function ($value) {
                    return trim((string) $value) !== '';
                })
                ->map(function ($value) {
                    return trim((string) $value);
                })
                ->implode(' ');

            if ($registeredName !== '') {
                return $registeredName;
            }
        }

        return 'Unknown Borrower';
    }

    /**
     * Return the best available contact number.
     */
    public function getBorrowerContactNumberAttribute(): ?string
    {
        return $this->borrower_contact
            ?: $this->guest_contact;
    }

    /**
     * Return the best available address.
     */
    public function getBorrowerFullAddressAttribute(): ?string
    {
        return $this->borrower_address
            ?: $this->guest_address;
    }

    /*
    |--------------------------------------------------------------------------
    | Status Helpers
    |--------------------------------------------------------------------------
    */

    /**
     * Check whether the borrowing is active.
     */
    public function isActive(): bool
    {
        return in_array(
            $this->status,
            ['borrowed', 'overdue'],
            true
        );
    }

    /**
     * Check whether the borrowing is overdue.
     */
    public function isOverdue(): bool
    {
        if (!$this->isActive() || !$this->due_date) {
            return false;
        }

        return $this->due_date->isBefore(now());
    }

    /**
     * Calculate the number of overdue days.
     */
    public function overdueDays(): int
    {
        if (!$this->isOverdue()) {
            return 0;
        }

        return (int) $this->due_date
            ->copy()
            ->startOfDay()
            ->diffInDays(now()->startOfDay());
    }

    /**
     * Check whether the book has been returned.
     */
    public function isReturned(): bool
    {
        return $this->status === 'returned'
            || $this->return_date !== null;
    }

    /**
     * Return a readable borrowing status.
     */
    public function statusLabel(): string
    {
        return match ($this->status) {
            'borrowed' => 'Borrowed',
            'overdue' => 'Overdue',
            'returned' => 'Returned',
            'lost' => 'Lost',
            default => ucfirst(
                str_replace(
                    '_',
                    ' ',
                    (string) $this->status
                )
            ),
        };
    }
}
