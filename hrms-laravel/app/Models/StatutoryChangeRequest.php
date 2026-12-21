<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Replaces: hrms-java/.../model/StatutoryChangeRequest.java
class StatutoryChangeRequest extends Model
{
    protected $table = 'statutory_change_requests';

    public $timestamps = false;

    protected $fillable = ['user_id', 'kwsp_number', 'socso_number', 'tax_number', 'justification', 'status'];

    // B24: the three numbers are stored encrypted
    protected $casts = [
        'created_at' => 'datetime', 'reviewed_at' => 'datetime',
        'kwsp_number' => 'encrypted', 'socso_number' => 'encrypted', 'tax_number' => 'encrypted',
    ];
}
