<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

// Replaces: hrms-java/.../model/SuperAdmin.java
class SuperAdmin extends Authenticatable
{
    protected $table = 'super_admins';

    public $timestamps = false;

    protected $hidden = ['password_hash'];

    protected $authPasswordName = 'password_hash';

    protected $rememberTokenName = '';

    public function isSuperadmin(): bool
    {
        return in_array(strtolower(trim((string) $this->admin_role)), ['superadmin', 'super admin', 'super_admin', 'app admin'], true);
    }

    public function isHrAdmin(): bool
    {
        return in_array(strtolower(trim((string) $this->admin_role)), ['hr admin', 'hr_admin', 'hr'], true);
    }
}
