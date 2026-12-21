<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Replaces: hrms-java/.../model/Notification.java and the read queries of dao/NotificationDAO.java
class Notification extends Model
{
    protected $table = 'notifications';

    public $timestamps = false;

    protected $casts = [
        'is_read' => 'boolean',
        'is_acknowledged' => 'boolean',
        'created_at' => 'datetime',
    ];
}
