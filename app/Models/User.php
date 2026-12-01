<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    /**
     * Database table.
     */
    protected $table = 'users';

    /**
     * Actual primary key in the GMVCC database.
     */
    protected $primaryKey = 'user_id';

    /**
     * Primary key type.
     */
    protected $keyType = 'int';

    /**
     * Primary key is auto incrementing.
     */
    public $incrementing = true;

    /**
     * Fields that can be mass assigned.
     */
    protected $fillable = [
        'student_id',
        'employee_number',
        'contact_number',
        'email',
        'password_hash',
        'first_name',
        'last_name',
        'role',
        'year_level',
        'course',
        'avatar',
        'status',
        'last_login',
    ];

    /**
     * Hidden fields.
     */
    protected $hidden = [
        'password_hash',
        'remember_token',
    ];

    /**
     * Attribute casting.
     */
    protected function casts(): array
    {
        return [
            'last_login' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /**
     * Tell Laravel which database column contains the password hash.
     */
    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    /**
     * Return the stored password hash for authentication.
     */
    public function getAuthPassword(): string
    {
        return (string) $this->password_hash;
    }

    /**
     * Student profile associated with this user.
     */
    public function student(): HasOne
    {
        return $this->hasOne(
            Student::class,
            'user_id',
            'user_id'
        );
    }

    /**
     * Full name accessor.
     *
     * Usage: auth()->user()->full_name
     */
    public function getFullNameAttribute(): string
    {
        return trim($this->first_name . ' ' . $this->last_name);
    }

    /**
     * Determine whether the user is an administrator.
     */
    public function isAdministrator(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Determine whether the user is an admin.
     */
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Determine whether the user is a librarian.
     */
    public function isLibrarian(): bool
    {
        return $this->role === 'librarian';
    }

    /**
     * Determine whether the user is an assistant librarian.
     */
    public function isAssistantLibrarian(): bool
    {
        return $this->role === 'assistant';
    }

    /**
     * Determine whether the user is a teacher.
     */
    public function isTeacher(): bool
    {
        return $this->role === 'teacher';
    }

    /**
     * Determine whether the user is a student.
     */
    public function isStudent(): bool
    {
        return $this->role === 'student';
    }

    /**
     * Determine whether the account is active.
     */
    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * Determine whether the user can manage the library.
     */
    public function canManageLibrary(): bool
    {
        return in_array(
            $this->role,
            ['admin', 'librarian', 'assistant'],
            true
        );
    }

    /**
     * Determine whether the user can manage user accounts.
     * Restricted to administrators.
     */
    public function canManageUsers(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Determine whether the user can manage students.
     */
    public function canManageStudents(): bool
    {
        return in_array(
            $this->role,
            ['admin', 'librarian', 'assistant'],
            true
        );
    }

    /**
     * Determine whether the user can manage books.
     */
    public function canManageBooks(): bool
    {
        return in_array(
            $this->role,
            ['admin', 'librarian', 'assistant'],
            true
        );
    }

    /**
     * Determine whether the user can manage borrowings.
     */
    public function canManageBorrowings(): bool
    {
        return in_array(
            $this->role,
            ['admin', 'librarian', 'assistant'],
            true
        );
    }

    /**
     * Determine whether the user can manage visitor logs.
     */
    public function canManageVisitors(): bool
    {
        return in_array(
            $this->role,
            ['admin', 'librarian', 'assistant'],
            true
        );
    }

    /**
     * Determine whether the user can manage penalties.
     */
    public function canManagePenalties(): bool
    {
        return in_array(
            $this->role,
            ['admin', 'librarian', 'assistant'],
            true
        );
    }
}
