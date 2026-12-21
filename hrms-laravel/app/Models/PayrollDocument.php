<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Replaces: hrms-java/.../model/PayrollDocument.java
class PayrollDocument extends Model
{
    protected $table = 'payroll_documents';

    public $timestamps = false;

    protected $fillable = ['user_id', 'document_type', 'period_month', 'period_year', 'file_path', 'uploaded_at'];

    protected $casts = ['uploaded_at' => 'datetime'];
}
