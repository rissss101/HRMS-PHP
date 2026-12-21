<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Replaces: the leave_balances rows read and written by hrms-java/.../dao/leave/LeaveDAO.java
class LeaveBalance extends Model
{
    protected $table = 'leave_balances';

    public $timestamps = false;

    protected $fillable = ['user_id', 'leave_type', 'year', 'total_allocated', 'total_used'];
}
