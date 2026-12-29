<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Replaces: hrms-java/.../model/AttendanceLog.java
class AttendanceLog extends Model
{
    protected $table = 'attendance_logs';

    public $timestamps = false; // created_at is filled by the database

    protected $casts = [
        'attendance_date' => 'date',
        'clock_in_time' => 'datetime',
        'clock_out_time' => 'datetime',
        'proposed_clock_out' => 'datetime',
        'last_amended_at' => 'datetime',
        'correction_requested' => 'boolean',
    ];

    public function amender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_amended_by');
    }

    /*
     * New on request (29 Dec 2026), no Java original: office_shift holds the office and the start of the shift chosen at
     * clock-in ("PDN 08:00"). It is empty for WFH, Outstation and older records, which keep 09:00. Every shift is 9 hours.
     */
    public const DEFAULT_SHIFT_START = '09:00';

    public const SHIFT_HOURS = 9;

    public static function shiftStartOf(?string $officeShift): string
    {
        return preg_match('/(\d\d:\d\d)$/', (string) $officeShift, $found) ? $found[1] : self::DEFAULT_SHIFT_START;
    }

    public static function minutesOfDay(string $time): int
    {
        return (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);
    }

    /** "17:00" for a shift that starts at 08:00. */
    public static function shiftEndOf(?string $officeShift): string
    {
        return sprintf('%02d:%s', (int) substr(self::shiftStartOf($officeShift), 0, 2) + self::SHIFT_HOURS, substr(self::shiftStartOf($officeShift), 3, 2));
    }

    /** "PDN, 8am" for the history lists, null when no office was chosen. */
    public function shiftLabel(): ?string
    {
        if (! preg_match('/^(.+) (\d\d):(\d\d)$/', (string) $this->office_shift, $found)) {
            return null;
        }
        [, $office, $hour, $minute] = $found;

        return ($office === 'HQ' ? 'HQ Office' : $office).', '.(((int) $hour + 11) % 12 + 1)
            .($minute === '00' ? '' : ':'.$minute).((int) $hour < 12 ? 'am' : 'pm');
    }

    /** "apartment" anywhere in a location is shown as "Office". */
    public static function sanitizeLocation(?string $location): ?string
    {
        return $location !== null && str_contains(strtolower($location), 'apartment') ? 'Office' : $location;
    }

    public function mode(): string
    {
        return $this->work_mode ?? 'OFFICE';
    }

    public function statusCode(): string
    {
        return $this->status ?? 'PRESENT';
    }

    public function hours(): string
    {
        return (string) ($this->total_hours ?? '0');
    }

    public function location(): string
    {
        foreach ([$this->location_name, $this->clock_in_location] as $location) {
            if ($location !== null && trim($location) !== '' && ! str_starts_with(trim($location), 'GPS')) {
                return self::sanitizeLocation($location);
            }
        }

        return 'Location Logged';
    }

    /** Worked minutes minus the 9 hour shift and a 30 minute buffer, never below zero. */
    public function overtimeMinutes(): int
    {
        $worked = 0;

        if ($this->clock_in_time && $this->clock_out_time) {
            $seconds = $this->clock_out_time->getTimestamp() - $this->clock_in_time->getTimestamp();
            $worked = $seconds > 0 ? (int) round($seconds / 60) : 0;
        } elseif (! $this->clock_in_time && (float) $this->total_hours > 0) {
            $worked = (int) round((float) $this->total_hours * 60);
        }

        return max(0, $worked - 540 - 30);
    }

    public function overtimeText(): string
    {
        return self::durationText($this->overtimeMinutes());
    }

    /** "0 hrs", "45 mins", "1 hr", "2 hrs" or "2h 15m". */
    public static function durationText(int $minutes): string
    {
        if ($minutes <= 0) {
            return '0 hrs';
        }

        if ($minutes < 60) {
            return $minutes.' mins';
        }

        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return $rest > 0 ? "{$hours}h {$rest}m" : $hours.($hours === 1 ? ' hr' : ' hrs');
    }

    public function displayDate(): string
    {
        return $this->attendance_date?->format('d M Y (D)') ?? '—';
    }

    public function isoDate(): string
    {
        return $this->attendance_date?->format('Y-m-d') ?? '—';
    }

    public function clockInText(): string
    {
        return $this->clock_in_time?->format('h:i A') ?? '—';
    }

    public function clockOutText(): string
    {
        return $this->clock_out_time?->format('h:i A') ?? '—';
    }

    public function isAmended(): bool
    {
        return (int) $this->last_amended_by > 0 || trim((string) $this->amendment_reason) !== '' || $this->last_amended_at !== null;
    }

    public function amendedByName(): ?string
    {
        return $this->amender?->full_name ?? ($this->amendment_reason !== null ? 'Superadmin' : null);
    }
}
