<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;

// Replaces: hrms-java/.../model/User.java
class User extends Authenticatable
{
    /**
     * users.activation_code of a new registration that the Superadmin has not approved yet. After approval the
     * column holds a random mark of the e-mailed activation link (Java: the 6-digit code itself), and after
     * activation it is NULL. (account_status is DISABLED until then.)
     */
    public const AWAITING_APPROVAL = 'PENDING';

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

    /** Registered, but not activated yet: waiting for the Superadmin's approval, or approved and holding an activation link. */
    public function isUnactivatedRegistration(): bool
    {
        return $this->account_status === 'DISABLED' && $this->activation_code !== null;
    }

    /** Member of the Finance department (there is no Finance role): the only people who may use Finance Payouts. */
    public function isFinance(): bool
    {
        return (int) $this->department_id === 2 || strcasecmp((string) $this->department?->name, 'Finance') === 0;
    }

    /** Head of department: role 2 (named "Supervisor" in the data) or a HOD role name. */
    public function isHod(): bool
    {
        return (int) $this->role_id === 2 || in_array(
            strtolower(trim((string) $this->roleName())), ['hod', 'supervisor', 'head of department'], true);
    }

    /** The CEO tier, by the role names used across the application, or role 4 ("Boss/Supervisor"). */
    public function isCeo(): bool
    {
        return (int) $this->role_id === 4 || in_array(
            strtolower(trim((string) $this->roleName())), ['ceo', 'boss', 'ceo/boss', 'boss/supervisor'], true);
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
