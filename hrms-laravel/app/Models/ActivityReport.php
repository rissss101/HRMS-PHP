<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Replaces: hrms-java/.../model/ActivityReport.java
class ActivityReport extends Model
{
    protected $table = 'activity_reports';

    public $timestamps = false; // created_at is filled by the database

    protected $fillable = [
        'user_id', 'category', 'activity_name', 'activity_date', 'start_time', 'end_time',
        'location', 'client_name', 'activity_details', 'document_url', 'status',
    ];

    protected $casts = [
        'activity_date' => 'date',
        'amended_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    public function categoryLabel(): string
    {
        return match (strtoupper((string) $this->category)) {
            '' => '',
            'MEETING' => 'Meeting',
            'TRAINING' => 'Training',
            'OUTSTATION' => 'Outstation',
            'SUPPORT' => 'Support',
            default => (string) $this->category,
        };
    }

    public function isAmended(): bool
    {
        return (int) $this->amended_by_admin_id > 0;
    }

    /** "09:00" from a TIME column, as the JSP's substring(0, 5). */
    public function shortTime(?string $time): string
    {
        return $time === null ? '' : substr($time, 0, 5);
    }

    /** ActivityReport.getFormattedTime(): "09:00 AM - 05:00 PM", one end only, or "All Day". */
    public function formattedTime(): string
    {
        if ($this->start_time === null && $this->end_time === null) {
            return 'All Day';
        }
        $start = $this->time12($this->start_time);
        $end = $this->time12($this->end_time);

        return match (true) {
            $start !== '' && $end !== '' => "$start - $end",
            $start !== '' => $start,
            $end !== '' => "Until $end",
            default => 'All Day',
        };
    }

    private function time12(?string $time): string
    {
        if ($time === null || $time === '') {
            return '';
        }
        $parsed = \DateTime::createFromFormat('H:i:s', $time);

        return $parsed ? strtoupper($parsed->format('h:i A')) : substr($time, 0, 5);
    }
}
