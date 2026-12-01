<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Announcement extends Model
{
    use HasFactory;

    protected $table = 'announcements';

    protected $primaryKey = 'announcement_id';

    public $incrementing = true;

    protected $keyType = 'int';

    /*
    |--------------------------------------------------------------------------
    | IMPORTANT
    |--------------------------------------------------------------------------
    | The existing announcements table does not contain Laravel's
    | created_at and updated_at columns.
    */
    public $timestamps = false;

    protected $fillable = [
        'title',
        'content',
        'image',
        'priority',
        'status',
        'published_at',
        'expires_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'announcement_id' => 'integer',
            'published_at' => 'datetime',
            'expires_at' => 'datetime',
            'created_by' => 'integer',
        ];
    }

    /**
     * User who created the announcement.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'created_by',
            'user_id'
        );
    }

    /**
     * Determine whether the announcement is published.
     */
    public function isPublished(): bool
    {
        return $this->status === 'published';
    }

    /**
     * Determine whether the announcement is currently visible.
     */
    public function isCurrentlyVisible(): bool
    {
        if ($this->status !== 'published') {
            return false;
        }

        if (
            $this->published_at !== null &&
            $this->published_at->isFuture()
        ) {
            return false;
        }

        if (
            $this->expires_at !== null &&
            $this->expires_at->isPast()
        ) {
            return false;
        }

        return true;
    }

    /**
     * Scope for published announcements.
     */
    public function scopePublished($query)
    {
        return $query->where('status', 'published');
    }

    /**
     * Scope for announcements currently visible to users.
     */
    public function scopeVisible($query)
    {
        return $query
            ->where('status', 'published')
            ->where(function ($query) {
                $query
                    ->whereNull('published_at')
                    ->orWhere('published_at', '<=', now());
            })
            ->where(function ($query) {
                $query
                    ->whereNull('expires_at')
                    ->orWhere('expires_at', '>=', now());
            });
    }
}