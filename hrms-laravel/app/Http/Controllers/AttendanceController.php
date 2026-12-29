<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsParameters;
use App\Http\Controllers\Concerns\RedirectsInternally;
use App\Models\AttendanceLog;
use App\Models\User;
use App\Services\AdminActionNotifier;
use App\Services\AdminContext;
use App\Services\AttendanceService;
use App\Services\HolidayService;
use App\Services\PdfExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

// Replaces: hrms-java/.../controller/attendance/AttendanceController.java
class AttendanceController extends Controller
{
    use ReadsParameters, RedirectsInternally;

    public function __construct(private AttendanceService $attendance, private AdminActionNotifier $log) {}

    public function index(Request $request, HolidayService $holidays, AdminContext $admins): View
    {
        $user = $this->staff();
        // S6: an admin without a staff login has no attendance of their own; 0 matches no rows.
        $userId = $user?->id ?? 0;
        $today = today();

        $year = $this->number($request->query('year')) ?? $today->year;
        $monthGiven = $request->query->has('month');
        $month = $this->number($request->query('month')) ?? $today->month;

        $todayLog = $this->attendance->today($userId);
        $history = $this->attendance->history($userId, $year, $month);

        // With one record or none this month and no month chosen, the whole year is shown.
        if ($history->count() <= 1 && ! $monthGiven) {
            $wholeYear = $this->attendance->history($userId, $year, 0);

            if ($wholeYear->isNotEmpty()) {
                $history = $wholeYear;
                $month = 0;
            }
        }

        // A query value wins, so links with ?success= or ?error= still work.
        $value = fn (string $key) => is_string($request->query($key)) ? $request->query($key) : session($key);
        $admin = $user ? null : $admins->current();

        return view('attendance.index', [
            'pageTitle' => 'Attendance & Time Tracking',
            'todayLog' => $todayLog,
            'attendanceHistory' => $history,
            'kpis' => $this->attendance->monthlyKpis($userId, $year, $month),
            'approvedLeaveToday' => $this->attendance->approvedLeaveOn($userId, $today),
            'approvedActivityToday' => $this->attendance->approvedActivityOn($userId, $today),
            'holidayToday' => $holidays->name($today),
            'filterYear' => $year,
            'filterMonth' => $month,
            'successMsg' => $value('success'),
            'errorMsg' => $value('error'),
            'pdfUser' => [
                'moduleName' => 'Attendance',
                'userName' => $user?->full_name ?? $admin?->username ?? 'Super Admin',
                'staffId' => 'EMP-'.($user?->id ?? $admin?->id),
                'department' => $user ? (string) $user->sessionDepartment() : 'Management',
                'logoBase64' => PdfExport::logoBase64(),
            ],
            'googleMapsApiKey' => (string) config('services.google.maps_key'),
            'offices' => $this->attendance->offices(),
        ]);
    }

    public function clockIn(Request $request): RedirectResponse
    {
        $workMode = $this->param($request, 'workMode');
        $location = (string) $this->param($request, 'locationName');

        if (trim($location) === '') {
            $location = (string) $this->param($request, 'locationNameInput');
        }
        if (trim($location) === '' || str_starts_with(trim($location), 'GPS')) {
            $location = 'Location Logged';
        }
        $location = AttendanceLog::sanitizeLocation($location);

        [$lat, $lng] = $this->coordinates($request);

        // S20: a blank or lower-case mode is stored as OFFICE, so it is checked like OFFICE.
        $office = strtoupper($this->attendance->workMode($workMode)) === 'OFFICE';

        // B25: no clock-in of any mode without a detected location (Java only required it for OFFICE).
        if ($lat === null || $lng === null) {
            return $this->error($office
                ? 'Out of Office Range: GPS coordinates are required for Work from Office punch-in.'
                : 'Location not detected: allow location access and try again to clock in.');
        }

        // WFH and Outstation skip the distance check and keep the 09:00 start.
        $officeShift = null;
        if ($office) {
            // New on request (29 Dec 2026): the staff member chooses the office, and at PDN the shift.
            $keep = $request->only('workMode', 'office', 'shiftStart', 'remarks');
            $officeShift = $this->attendance->officeShift($this->param($request, 'office'), $this->param($request, 'shiftStart'));

            if ($officeShift === null) {
                return $this->error('Choose your office, and your shift at PDN, before clocking in.')->withInput($keep);
            }
            if (($outOfRange = $this->attendance->outOfOfficeRange((float) $lat, (float) $lng, $officeShift)) !== null) {
                return $this->error($outOfRange)->withInput($keep);
            }
        }

        $user = $this->staff();
        $saved = $user && $this->attendance->clockIn($user->id, $workMode, $location, $lat, $lng, $this->param($request, 'remarks'), $officeShift);

        return $saved
            ? $this->success('Successfully clocked in for today.')
            : $this->error('Failed to clock in. Please try again.');
    }

    public function clockOut(Request $request): RedirectResponse
    {
        $user = $this->staff();

        // New on request (2026-12-28), Java has no such check: who clocked in as Office also clocks out inside an office area.
        if ($user && $this->attendance->clockOutNeedsOffice($user->id)) {
            [$lat, $lng] = $this->coordinates($request);
            $refused = $lat === null || $lng === null
                ? 'Location not detected: allow location access and try again to clock out.'
                : $this->attendance->outOfOfficeRange((float) $lat, (float) $lng);

            if ($refused !== null) {
                return $this->error($refused)->withInput($request->only('remarks'));
            }
        }

        $saved = $user && $this->attendance->clockOut($user->id, $this->param($request, 'remarks'));

        return $saved
            ? $this->success('Successfully clocked out. Total hours recorded.')
            : $this->error('Failed to clock out. Ensure you have clocked in first.');
    }

    public function requestCorrection(Request $request): RedirectResponse
    {
        $logId = $this->number($request->input('logId'));

        if ($logId === null) {
            return $this->error('An error occurred.');
        }

        $time = trim((string) $this->param($request, 'proposedClockOut'));
        $reason = (string) $this->param($request, 'correctionReason');

        if ($time === '' || trim($reason) === '') {
            return $this->error('Proposed clock-out time and reason are required.');
        }

        // A time alone belongs to the day of the record.
        if (! str_contains($time, '-') && ! str_contains($time, '/')) {
            $date = trim((string) $this->param($request, 'logDate'));
            $time = ($date !== '' ? $date : today()->toDateString()).' '.$time.(strlen($time) === 5 ? ':00' : '');
        }

        $proposed = $this->attendance->parseDateTime($time);

        if (! $proposed) {
            return $this->error('Invalid proposed clock out time format.');
        }

        $user = $this->staff();
        $saved = $user && $this->attendance->requestCorrection($logId, $user->id, $proposed, $reason);

        return $saved
            ? $this->success('Time correction request submitted for Superadmin review.')
            : $this->error('Failed to submit time correction request.');
    }

    public function approveCorrection(Request $request, AdminContext $admins): RedirectResponse
    {
        // Changed on request (2026-12-16, P4): only a Superadmin may approve corrections; HR Admin and supervisors may not.
        if (! ($admins->current()?->isSuperadmin() || $this->staff()?->isSuperadmin())) {
            return $this->redirectBackTo($request, $this->param($request, 'redirectUrl'), url('/team?tab=attendance'),
                'error', 'Only Superadmin can approve attendance corrections.');
        }
        $logId = $this->number($request->input('logId'));

        if ($logId === null) {
            return $this->error('An error occurred.');
        }

        $before = $this->log->attendance($logId);
        $ok = $this->attendance->approveCorrection($logId);
        if ($ok) {
            $this->log->attendanceChanged('Attendance Correction Approved', $before);
        }

        return $this->redirectBackTo($request, $this->param($request, 'redirectUrl'), url('/team?tab=attendance'),
            $ok ? 'success' : 'error',
            $ok ? 'Attendance time correction approved.' : 'Failed to approve time correction.');
    }

    public function amend(Request $request, AdminContext $admins): RedirectResponse
    {
        $user = $this->staff();

        abort_unless(
            $admins->current()?->isSuperadmin() || ($user?->isSuperadmin() ?? false),
            403, 'Only Superadmin is authorized to amend historical attendance records.',
        );

        $logId = $this->number($request->input('logId'));

        if ($logId === null) {
            return $this->error('An error occurred.');
        }

        $approvals = url('/admin/approvals?category=attendance&status=ALL');
        $reason = (string) $this->param($request, 'amendmentReason');

        if (trim($reason) === '') {
            return $this->redirectBackTo($request, null, $approvals, 'error', 'Reason for amendment is strictly mandatory.');
        }

        $before = $this->log->attendance($logId);
        $ok = $this->attendance->amend(
            $logId,
            $this->attendance->parseDateTime($this->param($request, 'clockInTime')),
            $this->attendance->parseDateTime($this->param($request, 'clockOutTime')),
            $this->param($request, 'status'),
            $this->param($request, 'workMode'),
            $reason,
            $user?->id, // S6: null for the admin portal, never an admin id
        );
        if ($ok) {
            $this->log->attendanceChanged('Attendance Record Amended', $before, $reason);
        }

        return $this->redirectBackTo($request, $this->param($request, 'redirectUrl'), $approvals,
            $ok ? 'success' : 'error',
            $ok ? "Attendance record #{$logId} amended successfully." : "Failed to amend attendance record #{$logId}.");
    }

    /** The signed-in staff member; null for a request from the admin portal only. */
    private function staff(): ?User
    {
        return auth('web')->user();
    }

    /** @return array{?string, ?string} latitude and longitude as sent by the page, null when not a number */
    private function coordinates(Request $request): array
    {
        return array_map(function (string $name) use ($request): ?string {
            $value = trim((string) $this->param($request, $name));

            return is_numeric($value) ? $value : null;
        }, ['lat', 'lng']);
    }

    /** Integer.parseInt: null when the value is not a whole number. */
    private function number(mixed $value): ?int
    {
        $value = is_string($value) ? trim($value) : '';

        return preg_match('/^[+-]?\d{1,9}$/', $value) ? (int) $value : null;
    }

    private function success(string $text): RedirectResponse
    {
        return redirect()->route('attendance.index')->with('success', $text);
    }

    private function error(string $text): RedirectResponse
    {
        return redirect()->route('attendance.index')->with('error', $text);
    }
}
