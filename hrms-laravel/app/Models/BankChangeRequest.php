<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Replaces: hrms-java/.../model/BankChangeRequest.java
class BankChangeRequest extends Model
{
    protected $table = 'bank_change_requests';

    public $timestamps = false;

    protected $fillable = ['user_id', 'bank_name', 'account_number', 'bank_account_holder_name', 'status'];

    protected $casts = ['created_at' => 'datetime', 'reviewed_at' => 'datetime', 'account_number' => 'encrypted'];
}
