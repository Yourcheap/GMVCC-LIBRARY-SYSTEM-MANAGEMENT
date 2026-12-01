<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends Model
{
    protected $table = 'activity_logs';

    protected $primaryKey = 'activity_id';

    public $incrementing = true;

    protected $keyType = 'int';

    /*
    |--------------------------------------------------------------------------
    | Activity logs only use created_at.
    |--------------------------------------------------------------------------
    |
    | The existing activity_logs table does NOT have updated_at.
    |
    */
    public $timestamps = true;

    const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'action',
        'description',
        'ip_address',
    ];

    protected function casts(): array
    {
        return [
            'activity_id' => 'integer',
            'user_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * User who performed the activity.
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
     * Record a library activity.
     */
    public static function record(
        string $action,
        string $description,
        ?int $userId = null
    ): self {
        $userId ??= auth()->id();

        return static::create([
            'user_id' => $userId,
            'action' => trim($action),
            'description' => trim($description),
            'ip_address' => request()->ip(),
        ]);
    }

    /**
     * Scope logs belonging to a specific user.
     */
    public function scopeByUser(
        Builder $query,
        int $userId
    ): Builder {
        return $query->where('user_id', $userId);
    }

    /**
     * Scope logs for a specific action.
     */
    public function scopeForAction(
        Builder $query,
        string $action
    ): Builder {
        return $query->where('action', $action);
    }
}