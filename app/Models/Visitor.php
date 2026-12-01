<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Visitor extends Model
{
    use HasFactory;

    protected $table = 'visitors';

    protected $primaryKey = 'visitor_id';

    public $incrementing = true;

    protected $keyType = 'int';

    public $timestamps = false;

    protected $fillable = [
        'visitor_type',
        'student_tc',
        'guest_number',
        'full_name',
        'purpose',
        'other_purpose',
        'place_visited',
        'year_level',
        'date_visited',
        'time_in',
        'time_out',
        'status',
        'recorded_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'visitor_id' => 'integer',
            'date_visited' => 'date',
            'time_in' => 'datetime',
            'time_out' => 'datetime',
            'recorded_by' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'recorded_by',
            'user_id'
        );
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'student_tc',
            'student_id'
        );
    }

    public function isStudent(): bool
    {
        return $this->visitor_type === 'student';
    }

    public function isGuest(): bool
    {
        return $this->visitor_type === 'guest';
    }


    public function isInside(): bool
    {
        return in_array(
            strtolower(trim((string) $this->status)),
            ['inside', 'checked in', 'checked_in', 'in'],
            true
        );
    }


    
    public function isCheckedOut(): bool
    {
        return in_array(
            strtolower(trim((string) $this->status)),
            ['checked out', 'checked_out', 'out', 'completed'],
            true
        );
    }


    public function getDisplayNameAttribute(): string
    {
        return $this->full_name ?: 'Unknown Visitor';
    }

    public function getPurposeLabelAttribute(): string
    {
        if (
            strtolower((string) $this->purpose) === 'other'
            && !empty($this->other_purpose)
        ) {
            return $this->other_purpose;
        }

        return match (strtolower((string) $this->purpose)) {
            'reading' => 'Reading',
            'studying' => 'Studying',
            'research' => 'Research',
            'borrow_return' => 'Borrow / Return',
            'borrowing' => 'Borrow / Return',
            'meeting' => 'Meeting',
            'other' => 'Other',
            default => ucfirst(
                str_replace('_', ' ', (string) $this->purpose)
            ),
        };
    }

    public function getStatusLabelAttribute(): string
    {
        return match (strtolower((string) $this->status)) {
            'inside',
            'checked_in',
            'in' => 'Inside',

            'checked_out',
            'out',
            'completed' => 'Checked Out',

            default => ucfirst(
                str_replace('_', ' ', (string) $this->status)
            ),
        };
    }
}