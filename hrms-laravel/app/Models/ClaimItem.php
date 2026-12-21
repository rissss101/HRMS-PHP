<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Replaces: hrms-java/.../model/ClaimItem.java
class ClaimItem extends Model
{
    protected $table = 'claim_items';

    public $timestamps = false;

    protected $fillable = ['claim_id', 'item_category', 'item_description', 'item_amount'];
}
