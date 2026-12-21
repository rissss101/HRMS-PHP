<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Replaces: the roles lookups in hrms-java/.../dao/UserDAO.java
class Role extends Model
{
    protected $table = 'roles';

    public $timestamps = false;
}
