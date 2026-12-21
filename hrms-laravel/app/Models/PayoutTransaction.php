<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Replaces: hrms-java/.../model/PayoutTransaction.java
class PayoutTransaction extends Model
{
    protected $table = 'payout_transactions';

    public $timestamps = false; // created_at is filled by the database

    protected $fillable = ['staff_id', 'total_amount', 'receipt_url', 'processed_by'];

    protected $casts = ['created_at' => 'datetime'];
}
