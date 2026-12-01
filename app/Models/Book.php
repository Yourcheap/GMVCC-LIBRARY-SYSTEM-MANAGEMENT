<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Book extends Model
{
    use HasFactory;

    protected $table = 'books';

    /**
     * The books table uses book_id as its primary key.
     */
    protected $primaryKey = 'book_id';

    public $incrementing = true;

    protected $keyType = 'int';

    /**
     * Fields that may be mass assigned.
     */
    protected $fillable = [
        'accession_number',
        'isbn',
        'title',
        'author',
        'publisher',
        'publication_year',
        'category_id',
        'material_type',
        'description',
        'cover_image',
        'shelf_location',
        'total_copies',
        'available_copies',
        'status',
        'created_by',
    ];

    /**
     * Attribute casting.
     */
    protected function casts(): array
    {
        return [
            'book_id' => 'integer',
            'publication_year' => 'integer',
            'category_id' => 'integer',
            'shelf_id' => 'integer',
            'total_copies' => 'integer',
            'available_copies' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /**
     * A book belongs to a book category.
     *
     * books.category_id
     *     -> categories.category_id
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(
            BookCategory::class,
            'category_id',
            'category_id'
        );
    }

    /**
     * A book can have many borrowing records.
     *
     * borrowings.book_id
     *     -> books.book_id
     */
    public function borrowings(): HasMany
    {
        return $this->hasMany(
            Borrowing::class,
            'book_id',
            'book_id'
        );
    }
}