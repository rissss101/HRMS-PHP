<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Replaces: hrms-java/.../dao/DocumentDAO.java
class UserDocument extends Model
{
    protected $table = 'user_documents';

    public $timestamps = false; // uploaded_at is filled by the database

    protected $fillable = ['user_id', 'document_type', 'file_path'];
}
