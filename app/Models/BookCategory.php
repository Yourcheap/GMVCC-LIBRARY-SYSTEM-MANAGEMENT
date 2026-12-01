<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BookCategory extends Model
{
    use HasFactory;

    /**
     * Your existing database uses the legacy `categories` table.
     */
    protected $table = 'categories';

    /**
     * Legacy primary key.
     */
    protected $primaryKey = 'category_id';

    public $incrementing = true;

    protected $keyType = 'int';

    /**
     * The legacy table has normal created_at / updated_at timestamps.
     */
    public $timestamps = true;

    /**
     * Fields that may be mass assigned.
     */
    protected $fillable = [
        'name',
        'description',
        'color',
        'icon',
        'display_order',
        'status',
        'created_by',
    ];

    /**
     * Attribute casting.
     */
    protected function casts(): array
    {
        return [
            'category_id' => 'integer',
            'display_order' => 'integer',
            'created_by' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /**
     * Books belonging to this category.
     *
     * Legacy books.category_id -> categories.category_id
     */
    public function books(): HasMany
    {
        return $this->hasMany(
            Book::class,
            'category_id',
            'category_id'
        );
    }

    /**
     * User who created the category.
     */
    public function creator()
    {
        return $this->belongsTo(
            User::class,
            'created_by',
            'user_id'
        );
    }

    /**
     * Published category helper.
     */
    public function isPublished(): bool
    {
        return $this->status === 'published';
    }

    /**
     * Archived category helper.
     */
    public function isArchived(): bool
    {
        return $this->status === 'archived';
    }

    /**
     * Scope published categories.
     */
    public function scopePublished($query)
    {
        return $query->where('status', 'published');
    }

    /**
     * Scope unpublished categories.
     */
    public function scopeUnpublished($query)
    {
        return $query->where('status', 'unpublished');
    }

    /**
     * Scope archived categories.
     */
    public function scopeArchived($query)
    {
        return $query->where('status', 'archived');
    }

    /**
     * Human-readable status.
     */
    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'published' => 'Published',
            'unpublished' => 'Unpublished',
            'archived' => 'Archived',
            default => ucfirst((string) $this->status),
        };
    }

    /**
     * Friendly category name.
     */
    public function getDisplayNameAttribute(): string
    {
        return (string) $this->name;
    }
}