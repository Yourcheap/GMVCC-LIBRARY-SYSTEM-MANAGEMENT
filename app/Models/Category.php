<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    use HasFactory;

    protected $table = 'categories';

    protected $primaryKey = 'category_id';

    public $incrementing = true;

    protected $keyType = 'int';


    protected $fillable = [
        'name',
        'description',
        'color',
        'icon',
        'display_order',
        'status',
        'created_by',
    ];


    protected function casts(): array
    {
        return [
            'category_id' => 'integer',
            'display_order' => 'integer',
            'created_by' => 'integer',
        ];
    }


    /**
     * Books belonging to this category.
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
     * Active/published categories.
     *
     * Existing database statuses:
     * published
     * unpublished
     * archived
     */
    public function scopePublished(
        Builder $query
    ): Builder {
        return $query->where(
            'status',
            'published'
        );
    }


    /**
     * Categories that have not been archived.
     */
    public function scopeActive(
        Builder $query
    ): Builder {
        return $query->where(
            'status',
            '!=',
            'archived'
        );
    }


    public function isPublished(): bool
    {
        return $this->status === 'published';
    }


    public function isArchived(): bool
    {
        return $this->status === 'archived';
    }


    public function isActive(): bool
    {
        return $this->status !== 'archived';
    }


    public function statusLabel(): string
    {
        return match ($this->status) {
            'published' => 'Published',
            'unpublished' => 'Unpublished',
            'archived' => 'Archived',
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