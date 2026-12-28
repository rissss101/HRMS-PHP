<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/*
 * New (2026-12-26), no Java original: one row per account that must use an authenticator app, staff (user_id) or admin
 * portal (super_admin_id). confirmed_at is NULL while the app still has to be set up. See App\Services\AuthenticatorService.
 */
class Authenticator extends Model
{
    protected $table = 'authenticators';

    protected $fillable = ['user_id', 'super_admin_id', 'secret', 'confirmed_at', 'last_used_step'];

    protected $hidden = ['secret'];

    protected $casts = [
        'secret' => 'encrypted',
        'confirmed_at' => 'datetime',
        'last_used_step' => 'integer',
    ];
}
