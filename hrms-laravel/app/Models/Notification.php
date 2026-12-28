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

    /** Icon and colours of the bell list and the notification cards. */
    public function look(): array
    {
        $has = fn (string ...$words) => \Illuminate\Support\Str::contains((string) $this->type, $words);

        return match (true) {
            $has('APPROVED', 'PAYOUT_PROCESSED') => ['check_circle', 'text-emerald-600 bg-emerald-50'],
            $has('REJECTED', 'BLOCKED') => ['cancel', 'text-red-600 bg-red-50'],
            $has('REMINDER', 'WARNING', 'INCOMPLETE') => ['warning', 'text-amber-600 bg-amber-50'],
            $has('SUBMITTED') => ['send', 'text-blue-600 bg-blue-50'],
            default => ['info', 'text-indigo-600 bg-indigo-50'],
        };
    }

    /** Route name and button text of the page this message is about, or null. */
    public function link(): ?array
    {
        $type = (string) $this->type;
        $starts = fn (string ...$words) => \Illuminate\Support\Str::startsWith($type, $words);

        return match (true) {
            $type === 'MC_SLIP_UPLOADED' => ['approvals.index', 'View Approvals'], // sent to the approver
            $starts('CLAIM_', 'CASH_ADV_', 'PAYOUT_') => ['claim.index', 'View Claims'],
            $starts('LEAVE_', 'MC_') => ['leave.index', 'View Leave'],
            $starts('ACTIVITY_') => ['activity.index', 'View Activities'],
            $starts('ASSET_REMINDER', 'STATUTORY_REMINDER') => ['profile.show', 'Update Profile'],
            $starts('BANK_', 'STATUTORY_') => ['profile.show', 'View Profile'],
            default => null,
        };
    }
}
