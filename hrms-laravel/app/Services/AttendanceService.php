<?php

namespace App\Services;

use App\Models\AttendanceLog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 * Replaces: hrms-java/.../dao/attendance/AttendanceDAO.java (the staff page and its actions)
 * and the geofence in controller/attendance/AttendanceController.java.
 * The team and admin queries are ported with the pages that use them.
 */
class AttendanceService
{
    /**
     * The offices: name, latitude, longitude, radius in metres, and the times a shift may start there.
     * Java knows one office and one shift (9:00). PDN and Polisas were added on request (2026-12-28), and each office
     * got its own hours on request (2026-12-29); PDN has two shifts and the staff member says which one they work.
     */
    private const OFFICE_AREAS = [
        'HQ' => ['HQ Office', 3.1106256053309664, 101.66569647961381, 150.0, ['09:00']],
        'PDN' => ['PDN', 3.173301594976001, 101.70638065263081, 150.0, ['08:00', '11:00']],
        'Polisas' => ['Polisas', 3.862073, 103.316798, 500.0, ['08:00']],
    ];

    /** Clock-ins later than this after the start of the shift are LATE. */
    public const GRACE_MINUTES = 15;

    /** @return array<string, array{name: string, starts: array<int, string>}> by office code, for the clock-in form */
    public function offices(): array
    {
        return array_map(fn (array $area) => ['name' => $area[0], 'starts' => $area[4]], self::OFFICE_AREAS);
    }

    /**
     * The value of attendance_logs.office_shift for the posted choice, e.g. "PDN 08:00", or null when the choice is not
     * complete. No office means HQ, and where an office has one shift the posted start is ignored.
     */
    public function officeShift(?string $office, ?string $start): ?string
    {
        $office = trim((string) $office) === '' ? 'HQ' : trim($office);
        $starts = self::OFFICE_AREAS[$office][4] ?? null;

        if ($starts === null) {
            return null;
        }
        if (count($starts) === 1) {
            return $office.' '.$starts[0];
        }

        return in_array($start, $starts, true) ? $office.' '.$start : null;
    }

    /**
     * Null inside the area of the office in $officeShift, or inside any area without one (clock-out). Otherwise the
     * message with that office, or with the nearest one.
     */
    public function outOfOfficeRange(float $lat, float $lng, ?string $officeShift = null): ?string
    {
        $nearest = null;
        $code = $officeShift === null ? null : explode(' ', $officeShift)[0];

        foreach ($code === null ? self::OFFICE_AREAS : [self::OFFICE_AREAS[$code]] as [$name, $areaLat, $areaLng, $radius]) {
            $distance = $this->distance($lat, $lng, $areaLat, $areaLng);

            if ($distance <= $radius) {
                return null;
            }
            if ($nearest === null || $distance < $nearest[1]) {
                $nearest = [$name, $distance, $radius];
            }
        }

        return sprintf('Out of Office Range: You are %2$.1fm away from %1$s (allowed radius: %3$.1fm).', ...$nearest);
    }

    /** Haversine, in metres. */
    private function distance(float $lat, float $lng, float $toLat, float $toLng): float
    {
        $dLat = deg2rad($toLat - $lat);
        $dLng = deg2rad($toLng - $lng);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat)) * cos(deg2rad($toLat)) * sin($dLng / 2) ** 2;

        return 6371000.0 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /** True while the user is clocked in today in Office mode: clocking out then needs an office area too. */
    public function clockOutNeedsOffice(int $userId): bool
    {
        $log = AttendanceLog::where('user_id', $userId)->where('attendance_date', today()->toDateString())
            ->whereNotNull('clock_in_time')->first();

        return $log !== null && $log->mode() === 'OFFICE';
    }

    /** Past days with a clock-in and no clock-out become MISSED_PUNCH when the page is viewed. */
    public function sweepMissedPunches(int $userId): void
    {
        DB::update(
            "UPDATE attendance_logs SET status = 'MISSED_PUNCH' WHERE user_id = ? AND attendance_date < CURRENT_DATE
             AND clock_in_time IS NOT NULL AND clock_out_time IS NULL AND status != 'MISSED_PUNCH'",
            [$userId],
        );
    }

    public function today(int $userId): ?AttendanceLog
    {
        $this->sweepMissedPunches($userId);

        return AttendanceLog::where('user_id', $userId)->where('attendance_date', today()->toDateString())->first();
    }

    /** @return Collection<int, AttendanceLog> newest first; a year or month of 0 means all */
    public function history(int $userId, int $year, int $month): Collection
    {
        $this->sweepMissedPunches($userId);

        return $this->filtered($userId, $year, $month)->with('amender')->orderByDesc('attendance_date')->get();
    }

    /** The five summary cards. */
    public function monthlyKpis(int $userId, int $year, int $month): array
    {
        $present = $late = $missed = $daysWithHours = 0;
        $totalHours = $overtime = 0.0;

        foreach ($this->filtered($userId, $year, $month)->get() as $log) {
            $status = strtoupper((string) $log->status);
            $hours = (float) $log->total_hours;
            $present += (int) in_array($status, ['PRESENT', 'LATE', 'HALF_DAY', 'ACTIVITY'], true);
            $late += (int) ($status === 'LATE');
            $missed += (int) ($status === 'MISSED_PUNCH' || $log->correction_requested);

            if ($hours > 0) {
                $totalHours += $hours;
                $daysWithHours++;
            }

            // Unlike the row display, a day with only one of the two times has no overtime here.
            if (($log->clock_in_time === null) === ($log->clock_out_time === null)) {
                $overtime += $log->overtimeMinutes() / 60;
            }
        }

        return [
            'daysPresent' => $present,
            'lateArrivals' => $late,
            'avgHours' => $daysWithHours > 0 ? number_format(round($totalHours / $daysWithHours + 1e-9, 1), 1, '.', '') : '0',
            'overtimeHours' => number_format(round($overtime + 1e-9, 1), 1, '.', ''),
            'missedPunches' => $missed,
        ];
    }

    /**
     * New on request (2026-12-26), no Java equivalent: how late the user clocked in this year, all days added up, for the
     * dashboard. A late day counts from the start of the shift, in whole minutes, as the pages show the time. A missed
     * clock-out replaces the LATE mark but not the late arrival, so those days count too. A day that was given another
     * status (PRESENT, HALF_DAY, ON_LEAVE, ACTIVITY, ABSENT) does not.
     *
     * @return array{days: int, minutes: int}
     */
    public function lateThisYear(int $userId): array
    {
        $late = $this->lateLogs([$userId], today()->year.'-01-01', today()->year.'-12-31');

        return ['days' => $late->count(), 'minutes' => $late->sum('late_minutes')];
    }

    /**
     * The late days of these people from $start to $end (Y-m-d), newest first, each with its late_minutes. The rule above,
     * shared by the dashboard and the Team Ranking chart.
     *
     * @param  array<int, int>  $userIds
     * @return Collection<int, AttendanceLog>
     */
    public function lateLogs(array $userIds, string $start, string $end): Collection
    {
        // Each row is judged by its own shift start (office_shift), so the grace time is checked here and not in SQL.
        return AttendanceLog::whereIn('user_id', $userIds)
            ->whereBetween('attendance_date', [$start, $end])
            ->whereIn('status', ['LATE', 'MISSED_PUNCH'])
            ->whereNotNull('clock_in_time')
            ->orderByDesc('attendance_date')->get()
            ->filter(fn (AttendanceLog $log) => $this->isLate($log->clock_in_time, $log->office_shift))
            ->values()
            ->each(fn (AttendanceLog $log) => $log->late_minutes = $log->clock_in_time->hour * 60 + $log->clock_in_time->minute
                - AttendanceLog::minutesOfDay(AttendanceLog::shiftStartOf($log->office_shift)));
    }

    /** After the grace time of the shift, to the second: 09:15:00 is on time, 09:15:01 is late. */
    private function isLate(Carbon $clockIn, ?string $officeShift): bool
    {
        $limit = AttendanceLog::minutesOfDay(AttendanceLog::shiftStartOf($officeShift)) + self::GRACE_MINUTES;

        return $clockIn->hour * 3600 + $clockIn->minute * 60 + $clockIn->second > $limit * 60;
    }

    public function approvedLeaveOn(int $userId, Carbon $date): ?string
    {
        $leave = DB::table('leave_requests')->where('user_id', $userId)->where('status', 'APPROVED')
            ->where('start_date', '<=', $date->toDateString())->where('end_date', '>=', $date->toDateString())
            ->first(['leave_type']);

        return $leave ? ($leave->leave_type ?? 'Leave') : null;
    }

    public function approvedActivityOn(int $userId, Carbon $date): ?string
    {
        $activity = DB::table('activity_reports')->where('user_id', $userId)->where('status', 'APPROVED')
            ->where('activity_date', $date->toDateString())->first(['activity_name', 'client_name']);

        if (! $activity) {
            return null;
        }

        return trim((string) $activity->client_name) !== ''
            ? $activity->activity_name.' ('.$activity->client_name.')'
            : ($activity->activity_name ?? 'Approved Activity');
    }

    /** LATE or PRESENT, by the time of the clock-in and the start of the shift (9:00 without one). */
    public function statusFor(Carbon $clockIn, ?string $officeShift = null): string
    {
        return $this->isLate($clockIn, $officeShift) ? 'LATE' : 'PRESENT';
    }

    /** One row per user per day; clocking in again updates the location and work mode. */
    public function clockIn(int $userId, ?string $workMode, string $location, ?string $lat, ?string $lng, ?string $remarks, ?string $officeShift = null): bool
    {
        $status = $this->statusFor(now(), $officeShift);

        return $this->attempt(fn () => DB::statement(
            "INSERT INTO attendance_logs
             (user_id, attendance_date, clock_in_time, work_mode, office_shift, status,
              clock_in_location, location_name, clock_in_lat, clock_in_lng, remarks)
             VALUES (?, ?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
               office_shift = IF(clock_in_time IS NULL, VALUES(office_shift), office_shift),
               clock_in_time = IF(clock_in_time IS NULL, NOW(), clock_in_time),
               work_mode = VALUES(work_mode),
               status = IF(status = 'MISSED_PUNCH' OR status = 'ABSENT', VALUES(status), status),
               clock_in_location = VALUES(clock_in_location),
               location_name = VALUES(location_name),
               clock_in_lat = VALUES(clock_in_lat),
               clock_in_lng = VALUES(clock_in_lng),
               remarks = IF(VALUES(remarks) IS NOT NULL, VALUES(remarks), remarks)",
            [$userId, today()->toDateString(), strtoupper($this->workMode($workMode)), $officeShift, $status,
                $location, $location, $lat, $lng, $remarks],
        ));
    }

    /** A blank work mode is stored as OFFICE. */
    public function workMode(?string $workMode): string
    {
        return trim((string) $workMode) === '' ? 'OFFICE' : $workMode;
    }

    /** May be repeated; the last time counts. */
    public function clockOut(int $userId, ?string $remarks): bool
    {
        $today = today()->toDateString();

        if (! AttendanceLog::where('user_id', $userId)->where('attendance_date', $today)->whereNotNull('clock_in_time')->exists()) {
            return false;
        }

        return $this->attempt(fn () => DB::update(
            "UPDATE attendance_logs SET
               clock_out_time = NOW(),
               total_hours = ROUND(TIMESTAMPDIFF(SECOND, clock_in_time, NOW()) / 3600.0, 2),
               remarks = IF(? IS NOT NULL AND ? != '',
                            IF(remarks IS NULL OR remarks = '', ?, CONCAT(remarks, ' | Out: ', ?)),
                            remarks)
             WHERE user_id = ? AND attendance_date = ? AND clock_in_time IS NOT NULL",
            [$remarks, $remarks, $remarks, $remarks, $userId, $today],
        ));
    }

    public function requestCorrection(int $logId, int $userId, Carbon $proposedClockOut, string $reason): bool
    {
        $own = AttendanceLog::where('id', $logId)->where('user_id', $userId);

        if (! (clone $own)->exists()) {
            return false;
        }

        return $this->attempt(fn () => $own->update([
            'proposed_clock_out' => $proposedClockOut->format('Y-m-d H:i:s'),
            'correction_reason' => $reason,
            'correction_requested' => 1,
        ]));
    }

    /** No role or ownership check, as in Java (P4 in the migration plan). */
    public function approveCorrection(int $logId): bool
    {
        $log = AttendanceLog::find($logId);

        if (! $log?->clock_in_time || ! $log->proposed_clock_out) {
            return false;
        }

        return $this->attempt(fn () => AttendanceLog::where('id', $logId)->update([
            'clock_out_time' => $log->proposed_clock_out->format('Y-m-d H:i:s'),
            'total_hours' => $this->hoursBetween($log->clock_in_time, $log->proposed_clock_out),
            'status' => $this->statusFor($log->clock_in_time, $log->office_shift),
            'correction_requested' => 0,
        ]));
    }

    public function amend(
        int $logId, ?Carbon $clockIn, ?Carbon $clockOut, ?string $status, ?string $workMode, string $reason, ?int $amendedBy,
    ): bool {
        if (! AttendanceLog::where('id', $logId)->exists()) {
            return false;
        }

        return $this->attempt(fn () => AttendanceLog::where('id', $logId)->update([
            'clock_in_time' => $clockIn?->format('Y-m-d H:i:s'),
            'clock_out_time' => $clockOut?->format('Y-m-d H:i:s'),
            'status' => $status,
            'work_mode' => $workMode,
            'total_hours' => $clockIn && $clockOut ? $this->hoursBetween($clockIn, $clockOut) : 0,
            'last_amended_by' => $amendedBy,
            'last_amended_at' => DB::raw('NOW()'),
            'amendment_reason' => $reason,
        ]));
    }

    /** "yyyy-MM-dd HH:mm[:ss]", with a space or a T; null when not a date and time. */
    public function parseDateTime(?string $value): ?Carbon
    {
        $value = str_replace('T', ' ', trim((string) $value));

        if (strlen($value) === 16) {
            $value .= ':00';
        }

        if (! preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2}) (\d{1,2}):(\d{1,2}):(\d{1,2})/', $value, $m)
            || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || $m[4] > 23 || $m[5] > 59 || $m[6] > 59) {
            return null;
        }

        return Carbon::create((int) $m[1], (int) $m[2], (int) $m[3], (int) $m[4], (int) $m[5], (int) $m[6]);
    }

    private function hoursBetween(Carbon $from, Carbon $to): float
    {
        return round(max(0, $to->getTimestamp() - $from->getTimestamp()) / 3600, 2);
    }

    private function filtered(int $userId, int $year, int $month)
    {
        return AttendanceLog::where('user_id', $userId)
            ->when($year > 0, fn ($q) => $q->whereYear('attendance_date', $year))
            ->when($month > 0, fn ($q) => $q->whereMonth('attendance_date', $month));
    }

    private function attempt(callable $write): bool
    {
        try {
            $write();

            return true;
        } catch (QueryException $e) {
            report($e);

            return false;
        }
    }
}
