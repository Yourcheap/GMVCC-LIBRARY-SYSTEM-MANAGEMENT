<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VisitorLog extends Model
{
    use HasFactory;

    protected $table = 'visitor_logs';

    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    protected $fillable = [
        'name',
        'email',
        'purpose',
        'contact_number',
        'remarks',
        'visited_at',
    ];

    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'visited_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /**
     * Visitors currently recorded in the visitor log.
     *
     * The existing table does not have a time_out column,
     * so the dashboard cannot determine whether somebody
     * has physically left the library.
     *
     * For now, this scope returns the visitor records
     * available in the table.
     */
    public function scopeInside($query)
    {
        return $query;
    }

    /**
     * Return completed visitor records.
     *
     * The current database does not have a checkout column,
     * so this also returns the available visitor records.
     */
    public function scopeCompleted($query)
    {
        return $query;
    }

    /**
     * The current visitor_logs table has no checkout field.
     */
    public function isInside(): bool
    {
        return false;
    }
}