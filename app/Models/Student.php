<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Student extends Model
{
    use HasFactory;

    protected $table = 'students';

    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    protected $fillable = [
        'user_id',
        'student_id',
        'barcode',
        'tc_number',
        'course',
        'year_level',
        'section',
        'contact_number',
        'photo',
        'community_service_hours_required',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'user_id' => 'integer',
            'community_service_hours_required' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    public function user(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'user_id',
            'user_id'
        );
    }

    public function borrowings(): HasMany
    {
        return $this->hasMany(
            Borrowing::class,
            'user_id',
            'user_id'
        );
    }

    public function penalties(): HasMany
    {
        return $this->hasMany(
            Penalty::class,
            'user_id',
            'user_id'
        );
    }

    public function visitorLogs(): HasMany
    {
        return $this->hasMany(
            VisitorLog::class,
            'student_id',
            'id'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Student Information
    |--------------------------------------------------------------------------
    */

    public function getDisplayNameAttribute(): string
    {
        if ($this->user) {
            $firstName = trim((string) $this->user->first_name);
            $lastName = trim((string) $this->user->last_name);

            $fullName = trim($firstName . ' ' . $lastName);

            if ($fullName !== '') {
                return $fullName;
            }
        }

        return $this->student_id ?: 'Unknown Student';
    }

    /*
    |--------------------------------------------------------------------------
    | Borrowing / Penalty Helpers
    |--------------------------------------------------------------------------
    */

    public function activeBorrowingsCount(): int
    {
        return $this->borrowings()
            ->whereIn('status', ['borrowed', 'overdue'])
            ->count();
    }

    public function outstandingBalance(): float
    {
        return (float) $this->penalties()
            ->whereIn('payment_status', ['unpaid', 'partial'])
            ->sum('remaining_balance');
    }

    public function remainingServiceHours(): float
    {
        return (float) $this->penalties()
            ->where('penalty_type', 'community_service')
            ->sum('remaining_hours');
    }

    public function isActive(): bool
    {
        return $this->user?->status === 'active';
    }

    /*
    |--------------------------------------------------------------------------
    | Convenience Accessors
    |--------------------------------------------------------------------------
    */

    public function getActiveBorrowingsCountAttribute(): int
    {
        return $this->activeBorrowingsCount();
    }

    public function getPenaltiesCountAttribute(): int
    {
        return $this->penalties()->count();
    }
}