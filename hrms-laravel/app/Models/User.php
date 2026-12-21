<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;

// Replaces: hrms-java/.../model/User.java
class User extends Authenticatable
{
    protected $table = 'users';

    public $timestamps = false; // created_at is filled by the database

    protected $fillable = [
        'email', 'password_hash', 'full_name', 'phone_number', 'address',
        'role_id', 'department_id', 'account_status', 'activation_code',
        'emergency_contact_name', 'emergency_contact_phone', 'emergency_contact_relation',
        'employment_type', 'intern_duration', 'hire_date', 'manager_id',
    ];

    protected $hidden = ['password_hash', 'activation_code'];

    protected $casts = [
        'is_onboarded' => 'boolean',
        // B24: stored encrypted
        'account_number' => 'encrypted',
        'kwsp_number' => 'encrypted',
        'socso_number' => 'encrypted',
        'tax_number' => 'encrypted',
        'needs_password_reset' => 'boolean',
    ];

    protected $authPasswordName = 'password_hash';

    protected $rememberTokenName = ''; // the table has no remember_token column

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function roleName(): ?string
    {
        return $this->role?->name;
    }

    /** The "department" session value of the Java app (AuthController.handleLogin). */
    public function sessionDepartment(): ?string
    {
        return strcasecmp((string) $this->roleName(), 'CEO/Boss') === 0
            ? 'Management'
            : $this->department?->name;
    }

    public function isSuperadmin(): bool
    {
        return (int) $this->role_id === 5 || in_array(
            strtolower(trim((string) $this->roleName())),
            ['superadmin', 'super admin', 'super_admin', 'app admin'],
            true
        );
    }

    /** Member of the Finance department (there is no Finance role): the only people who may use Finance Payouts. */
    public function isFinance(): bool
    {
        return (int) $this->department_id === 2 || strcasecmp((string) $this->department?->name, 'Finance') === 0;
    }

    /** Java User.isHrAdmin(): role id 3 or an HR role name. */
    public function isHrAdmin(): bool
    {
        return (int) $this->role_id === 3 || in_array(
            strtolower(trim((string) $this->roleName())),
            ['hr admin', 'hr_admin', 'hr'],
            true
        );
    }
}
