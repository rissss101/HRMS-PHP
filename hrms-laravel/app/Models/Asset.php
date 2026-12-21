<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Replaces: hrms-java/.../model/Asset.java and dao/AssetDAO.java
// (`assets` is a plain view of this table, so the table is used directly)
class Asset extends Model
{
    protected $table = 'assets_handover';

    public $timestamps = false; // created_at is filled by the database

    protected $fillable = ['user_id', 'model_name', 'serial_number', 'remark'];
}
