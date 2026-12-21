<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Replaces: hrms-java/.../model/LeaveRequest.java
class LeaveRequest extends Model
{
    /** Set after saving when emergency leave beyond the balance was recorded as unpaid leave. */
    public ?\App\Services\LeaveSplit $elSplit = null;

    protected $table = 'leave_requests';

    public $timestamps = false; // created_at is filled by the database

    protected $fillable = [
        'user_id', 'leave_type', 'start_date', 'end_date', 'total_days', 'status', 'remarks', 'mc_slip_url',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'created_at' => 'datetime',
        'last_amended_at' => 'datetime',
    ];

    public function typeLabel(): string
    {
        return match ((string) $this->leave_type) {
            '' => '—',
            'AL' => 'Annual Leave (AL)',
            'MC', 'MEDICAL' => 'Medical Leave (MC)',
            'EL' => 'Emergency Leave (EL)',
            'UL', 'UNPAID_LEAVE' => 'Unpaid Leave (UL)',
            'HL' => 'Hajj Leave (HL)',
            default => $this->leave_type,
        };
    }

    /** Java reads total_days as an integer, so half days are cut off (B5). */
    public function days(): int
    {
        return (int) $this->total_days;
    }

    public function isFuture(): bool
    {
        return $this->start_date !== null && $this->start_date->isAfter(today());
    }
}
