<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Replaces: hrms-java/.../model/ClaimToll.java
class ClaimToll extends Model
{
    protected $table = 'claim_tolls';

    public $timestamps = false;

    protected $fillable = ['claim_id', 'toll_name', 'amount'];
}
