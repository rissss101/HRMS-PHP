<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Replaces: the departments lookups in hrms-java/.../dao/UserDAO.java
class Department extends Model
{
    protected $table = 'departments';

    public $timestamps = false;
}
