<?php

namespace App\Services;

use App\Models\ActivityReport;
use App\Models\AttendanceLog;
use App\Models\Claim;
use App\Models\LeaveRequest;
use Carbon\Carbon;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use App\Exceptions\InsufficientBalanceException;
use App\Exceptions\OverlappingLeaveException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/*
 * Replaces: the admin side of hrms-java/.../dao/ApprovalDAO.java (getCeo*ByStatus, getAll*ByStatus, searchActivities,
 * amendApprovedLeave, amendApprovedClaim, amendActivity), dao/StatutoryDAO.java, dao/BankAmendmentDAO.java and the
 * attendance amendment methods of dao/attendance/AttendanceDAO.java (getPendingAttendanceAmendments,
 * approveAttendanceAmendment, rejectAttendanceAmendment, parseDateTimeOrTime).
 * Rules are ported as they are; differences are listed in docs/MIGRATION_PLAN.md (Module 8b result).
 */
class AdminApprovalService
{
    /** Marks a rejected amendment in amendment_reason (the status column has no REJECTED value). */
    public const REJECTED_PREFIX = 'Rejected';


    public function __construct(
        private NotificationService $notifications,
        private EmailService $email,
        private AmendmentNotifier $amendments,
        private AdminActionNotifier $adminLog,
        private AttendanceService $attendance,
    ) {}

    // ── Lists ──────────────────────────────────────────────────────────────────

    private function ceoCondition(): string
    {
        // Changed 22 Dec 2026 (stakeholders): the CEO tier only; staff with no supervisor are decided by the CEO.
        return app(ApproverRules::class)->hrDecidesSql();
    }

    /** "PENDING" for an empty status in the CEO lists, "ALL" in the company-wide lists. */
    private function status(?string $status, string $whenEmpty): string
    {
        $status = strtoupper(trim((string) $status));

        return $status === '' ? $whenEmpty : $status;
    }

    /** @return Collection<int, LeaveRequest> */
    public function leaves(bool $ceoOnly, ?string $status): Collection
    {
        $status = $this->status($status, $ceoOnly ? 'PENDING' : 'ALL');
        $query = LeaveRequest::query()->from('leave_requests as lr')
            ->join('users as u', 'lr.user_id', '=', 'u.id')
            ->join('roles as r', 'u.role_id', '=', 'r.id')
            ->leftJoin('departments as d', 'u.department_id', '=', 'd.id')
            ->selectRaw('lr.id, lr.user_id, u.full_name AS employee_name, d.name AS department_name, lr.leave_type, lr.start_date, lr.end_date,
                COALESCE(lr.total_days, DATEDIFF(lr.end_date, lr.start_date) + 1) AS total_days, lr.remarks, lr.status, lr.mc_slip_url,
                lr.created_at, lr.last_amended_by, lr.last_amended_at, lr.amendment_reason');
        if ($ceoOnly) {
            $query->whereRaw($this->ceoCondition());
        }

        match ($status) {
            'ALL' => null,
            'PENDING' => $query->whereIn('lr.status', ['PENDING', 'PENDING_VERIFICATION'])->whereRaw('lr.end_date >= CURRENT_DATE()'),
            'APPROVED', 'REJECTED' => $query->where('lr.status', $status),
            'EXPIRED' => $query->whereRaw("(lr.status = 'EXPIRED' OR (lr.status = 'PENDING' AND lr.end_date < CURRENT_DATE()))"),
            default => $query->where('lr.status', $status),
        };

        return $ceoOnly ? $query->orderByDesc('lr.id')->get() : $query->orderByDesc('lr.start_date')->orderByDesc('lr.id')->get();
    }

    /** @return Collection<int, Claim> */
    public function claims(bool $ceoOnly, ?string $status): Collection
    {
        $status = $this->status($status, $ceoOnly ? 'PENDING' : 'ALL');
        $query = Claim::query()->from('claims as c')
            ->join('users as u', 'c.user_id', '=', 'u.id')
            ->join('roles as r', 'u.role_id', '=', 'r.id')
            ->leftJoin('departments as d', 'u.department_id', '=', 'd.id')
            ->selectRaw('c.id, c.user_id, u.full_name AS employee_name, d.name AS department_name, c.claim_type, c.amount, c.remarks, c.status,
                c.receipt_url, c.purchase_date, c.proposed_date, c.origin, c.destination, c.location, c.total_distance, c.trip_type, c.trip_breakdown,
                c.created_at, c.last_amended_by, c.last_amended_at, c.amendment_reason, c.block_reason, c.blocked_at');
        if ($ceoOnly) {
            $query->whereRaw($this->ceoCondition());
        }

        match ($status) {
            'ALL' => null,
            'PENDING' => $query->whereIn('c.status', ['PENDING', 'PENDING_SV', 'PENDING_VERIFICATION', 'INCOMPLETE']),
            'APPROVED' => $query->whereIn('c.status', ['APPROVED', 'AWAITING_PAYOUT', 'COMPLETED']),
            'REJECTED', 'EXPIRED' => $query->where('c.status', $status),
            default => $query->where('c.status', $status),
        };

        $claims = $query->orderByDesc('c.id')->get();
        $claims->load(['tolls', 'advance']);
        $claims->filter(fn (Claim $claim) => strcasecmp((string) $claim->claim_type, 'PURCHASE') === 0)->load('items');

        return $claims;
    }

    /** @return Collection<int, ActivityReport> */
    public function activities(bool $ceoOnly, ?string $status): Collection
    {
        $query = ActivityReport::query()->from('activity_reports as ar')
            ->join('users as u', 'ar.user_id', '=', 'u.id')
            ->leftJoin('departments as d', 'u.department_id', '=', 'd.id');

        if ($ceoOnly) {
            $status = $this->status($status, 'PENDING');
            $query->join('roles as r', 'u.role_id', '=', 'r.id')->whereRaw($this->ceoCondition())
                ->selectRaw('ar.id, u.full_name AS employee_name, d.name AS department_name, ar.category, ar.activity_name, ar.activity_date,
                    ar.start_time, ar.end_time, ar.location, ar.client_name, ar.activity_details, ar.document_url, ar.status');
            match ($status) {
                'ALL' => null,
                'PENDING' => $query->where('ar.status', 'PENDING')->whereRaw('ar.activity_date >= CURRENT_DATE()'),
                'APPROVED', 'REJECTED' => $query->where('ar.status', $status),
                'EXPIRED' => $query->whereRaw("(ar.status = 'EXPIRED' OR (ar.status = 'PENDING' AND ar.activity_date < CURRENT_DATE()))"),
                default => $query->where('ar.status', $status),
            };

            return $query->orderByDesc('ar.id')->get();
        }

        // searchActivities(): everything, newest date first, at most 2000 rows.
        $status = $this->status($status, 'ALL');
        $query->leftJoin('users as u2', 'ar.amended_by_admin_id', '=', 'u2.id')
            ->selectRaw('ar.id, ar.user_id, ar.category, ar.activity_name, ar.activity_date, ar.start_time, ar.end_time, ar.location,
                ar.client_name, ar.activity_details, ar.document_url, ar.status, ar.amended_by_admin_id, ar.amended_at, ar.created_at,
                u.full_name AS employee_name, d.name AS department_name, u2.full_name AS amended_by_name');
        if ($status !== 'ALL') {
            $query->where('ar.status', $status);
        }

        return $query->orderByDesc('ar.activity_date')->orderByDesc('ar.id')->limit(2000)->get();
    }

    /** Statutory change requests, newest first; the numbers are decrypted for display (B24). */
    public function statutoryRequests(?string $status): Collection
    {
        return $this->changeRequests('statutory_change_requests', $status)->map(function ($row) {
            foreach (['kwsp_number', 'socso_number', 'tax_number'] as $column) {
                $row->$column = $this->reveal($row->$column);
            }

            return $row;
        });
    }

    public function bankRequests(?string $status): Collection
    {
        return $this->changeRequests('bank_change_requests', $status)->map(function ($row) {
            $row->account_number = $this->reveal($row->account_number);

            return $row;
        });
    }

    public function pendingStatutoryCount(): int
    {
        return DB::table('statutory_change_requests')->where('status', 'PENDING')->count();
    }

    public function pendingBankCount(): int
    {
        return DB::table('bank_change_requests')->where('status', 'PENDING')->count();
    }

    private function changeRequests(string $table, ?string $status): Collection
    {
        $query = DB::table("$table as r")
            ->join('users as u', 'r.user_id', '=', 'u.id')
            ->leftJoin('departments as d', 'u.department_id', '=', 'd.id')
            ->selectRaw('r.*, u.full_name, u.email, d.name AS department_name');
        $status = trim((string) $status);
        if ($status !== '' && strcasecmp($status, 'ALL') !== 0) {
            $query->where('r.status', strtoupper($status));
        }
        $rows = $query->orderByDesc('r.id')->get();
        foreach ($rows as $row) {
            $row->created_at = $row->created_at !== null ? Carbon::parse($row->created_at) : null;
        }

        return $rows;
    }

    private function reveal(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }
        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return $value; // a value saved before encryption was switched on
        }
    }

    /** @return Collection<int, AttendanceLog> */
    public function attendanceRequests(?string $status): Collection
    {
        $query = AttendanceLog::query()->from('attendance_logs as a')
            ->join('users as u', 'a.user_id', '=', 'u.id')
            ->leftJoin('departments as d', 'u.department_id', '=', 'd.id')
            ->selectRaw('a.*, u.full_name AS employee_name, u.email AS employee_email, d.name AS department_name');

        $status = strtoupper(trim((string) $status));
        if ($status === 'APPROVED') {
            // B14 fix: the status column cannot hold APPROVED / REJECTED, so a decision is a closed request with an audit stamp.
            $query->whereRaw('a.correction_requested = 0 AND a.last_amended_at IS NOT NULL AND (a.amendment_reason IS NULL OR a.amendment_reason NOT LIKE ?)', [self::REJECTED_PREFIX.'%']);
        } elseif ($status === 'REJECTED') {
            $query->whereRaw('a.correction_requested = 0 AND a.last_amended_at IS NOT NULL AND a.amendment_reason LIKE ?', [self::REJECTED_PREFIX.'%']);
        } elseif ($status === 'ALL') {
            $query->whereRaw("(a.correction_requested = 1 OR a.proposed_clock_out IS NOT NULL OR a.status = 'MISSED_PUNCH' OR a.last_amended_by IS NOT NULL OR a.last_amended_at IS NOT NULL)");
        } else {
            $query->whereRaw("(a.correction_requested = 1 OR a.status = 'MISSED_PUNCH')");
        }

        return $query->orderByDesc('a.attendance_date')->orderByDesc('a.id')->get();
    }

    public function pendingAttendanceCount(): int
    {
        return AttendanceLog::query()->whereRaw("correction_requested = 1 OR status = 'MISSED_PUNCH'")->count();
    }

    // ── Attendance amendment requests ──────────────────────────────────────────

    /** "09:30" on the log's date, or a full "yyyy-MM-dd[T ]HH:mm[:ss]"; null when it cannot be read (parseDateTimeOrTime). */
    public function parseDateTimeOrTime(?string $baseDate, ?string $value): ?Carbon
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        $value = str_replace('T', ' ', $value);

        if (str_contains($value, '-') && str_contains($value, ':')) {
            return $this->attendance->parseDateTime($value);
        }
        if ($baseDate !== null && str_contains($value, ':')) {
            $parts = explode(':', $value);
            foreach ($parts as $part) {
                if (preg_match('/^\s*[+-]?\d+\s*$/D', $part) !== 1) {
                    return null;
                }
            }
            [$h, $m] = [(int) $parts[0], (int) ($parts[1] ?? 0)];
            $s = isset($parts[2]) ? (int) $parts[2] : 0;
            if (count($parts) < 2 || $h < 0 || $h > 23 || $m < 0 || $m > 59 || $s < 0 || $s > 59) {
                return null;
            }

            return Carbon::parse($baseDate)->setTime($h, $m, $s);
        }

        return null;
    }

    /** Date (Y-m-d) of an attendance row, or null. */
    public function attendanceDate(int $logId): ?string
    {
        $date = DB::table('attendance_logs')->where('id', $logId)->value('attendance_date');

        return $date !== null ? (string) $date : null;
    }

    public function approveAttendance(int $logId, ?Carbon $requestedIn, ?Carbon $requestedOut, int $adminUserId, ?string $remarks): bool
    {
        $row = DB::table('attendance_logs as a')->join('users as u', 'a.user_id', '=', 'u.id')
            ->where('a.id', $logId)
            ->selectRaw('a.attendance_date, a.clock_in_time, a.clock_out_time, a.proposed_clock_out, a.office_shift, u.full_name, u.email')
            ->first();
        if ($row === null) {
            return false;
        }

        // The page sends the clock-in without its seconds. The same minute is no change, so 09:15:30 stays late.
        $clockIn = $row->clock_in_time ? Carbon::parse($row->clock_in_time) : null;
        $finalIn = $requestedIn === null || $clockIn?->isSameMinute($requestedIn) ? $clockIn : $requestedIn;
        $finalOut = $requestedOut ?? ($row->proposed_clock_out ? Carbon::parse($row->proposed_clock_out) : ($row->clock_out_time ? Carbon::parse($row->clock_out_time) : null));
        $hours = $finalIn && $finalOut && $finalOut->getTimestamp() > $finalIn->getTimestamp()
            ? round(($finalOut->getTimestamp() - $finalIn->getTimestamp()) / 3600, 2) : 0;

        try {
            // B14 fixed: the status column has no APPROVED value. An approved missed punch becomes LATE or PRESENT by its
            // clock-in (always PRESENT until 2026-12-26, changed on request), any other status is kept.
            $done = DB::update(
                "UPDATE attendance_logs SET clock_in_time = ?, clock_out_time = ?, total_hours = ?, status = IF(status = 'MISSED_PUNCH', ?, status), correction_requested = 0,
                    last_amended_by = ?, last_amended_at = NOW(), amendment_reason = ? WHERE id = ?",
                [$finalIn?->format('Y-m-d H:i:s'), $finalOut?->format('Y-m-d H:i:s'), $hours,
                    $finalIn ? $this->attendance->statusFor($finalIn, $row->office_shift) : 'PRESENT', $this->userIdOrNull($adminUserId),
                    $remarks !== null && trim($remarks) !== '' ? trim($remarks) : 'Approved attendance amendment', $logId]
            ) > 0;
        } catch (QueryException $e) {
            report($e);

            return false;
        }

        if ($done && trim((string) $row->email) !== '') {
            $date = $row->attendance_date ?? 'the requested date';
            $this->email->sendLater(
                $row->email,
                "Attendance Amendment Approved — $date",
                $this->email->html(
                    'ATTENDANCE & AUDIT', 'Attendance Amendment Approved', e($row->full_name ?? 'Team Member'),
                    'Your attendance amendment for '.e($date).' has been Approved and your timeline updated.',
                    'Updated Timeline Details:',
                    '<strong>Date:</strong> '.e($date).'<br><strong>Clock In:</strong> '.($finalIn?->format('H:i') ?? '—')
                        .'<br><strong>Clock Out:</strong> '.($finalOut?->format('H:i') ?? '—')
                        ."<br><strong>Total Recorded Hours:</strong> $hours hrs<br><strong>Status:</strong> APPROVED",
                    'View Attendance Timeline →', $this->email->url('/attendance'),
                    'Your official attendance record and timeline have been adjusted.'
                )
            );
        }

        return $done;
    }

    public function rejectAttendance(int $logId, int $adminUserId, ?string $remarks): bool
    {
        $row = DB::table('attendance_logs as a')->join('users as u', 'a.user_id', '=', 'u.id')
            ->where('a.id', $logId)->selectRaw('a.attendance_date, u.full_name, u.email')->first();
        if ($row === null) {
            return false;
        }

        $reason = $remarks !== null && trim($remarks) !== '' ? trim($remarks) : null;
        try {
            // B14 fixed: no REJECTED status exists. A rejected missed punch becomes ABSENT; the reason starts with "Rejected" so the page can list it.
            $stored = $reason === null ? 'Rejected attendance amendment' : (str_starts_with($reason, self::REJECTED_PREFIX) ? $reason : self::REJECTED_PREFIX.': '.$reason);
            $done = DB::update(
                "UPDATE attendance_logs SET status = IF(status = 'MISSED_PUNCH', 'ABSENT', status), correction_requested = 0, last_amended_by = ?, last_amended_at = NOW(), amendment_reason = ? WHERE id = ?",
                [$this->userIdOrNull($adminUserId), $stored, $logId]
            ) > 0;
        } catch (QueryException $e) {
            report($e);

            return false;
        }

        if ($done && trim((string) $row->email) !== '') {
            $date = $row->attendance_date ?? 'the requested date';
            $this->email->sendLater(
                $row->email,
                "Attendance Amendment Rejected — $date",
                $this->email->html(
                    'ATTENDANCE & AUDIT', 'Attendance Amendment Rejected', e($row->full_name ?? 'Team Member'),
                    'Your attendance amendment for '.e($date).' has been Rejected.',
                    'Decision Summary:',
                    '<strong>Date:</strong> '.e($date).'<br><strong>Status:</strong> REJECTED<br><strong>Remarks:</strong> '.e($reason ?? 'Request declined by Administrator'),
                    'View Attendance Timeline →', $this->email->url('/attendance'),
                    'Please contact HR or management if you require further clarification.'
                )
            );
        }

        return $done;
    }

    /** last_amended_by points at users, so a portal admin without a staff row is stored as NULL (as for B33). */
    private function userIdOrNull(int $id): ?int
    {
        return $id > 0 && DB::table('users')->where('id', $id)->exists() ? $id : null;
    }

    // ── Statutory and bank change requests ─────────────────────────────────────

    public function approveStatutory(int $requestId, int $adminId, ?string $remarks): bool
    {
        $req = DB::table('statutory_change_requests')->where('id', $requestId)->first();
        if ($req === null || strcasecmp((string) $req->status, 'PENDING') !== 0) {
            return false;
        }

        try {
            return DB::transaction(function () use ($req, $requestId, $adminId, $remarks) {
                DB::update(
                    "UPDATE statutory_change_requests SET status = 'APPROVED', reviewed_by = ?, reviewed_at = CURRENT_TIMESTAMP, admin_remarks = ? WHERE id = ?",
                    [$adminId, $remarks !== null ? trim($remarks) : 'Approved by Administrator', $requestId]
                );
                // The stored values are already encrypted (B24); they are copied as they are.
                DB::update(
                    'UPDATE users SET kwsp_number = COALESCE(?, kwsp_number), socso_number = COALESCE(?, socso_number), tax_number = COALESCE(?, tax_number) WHERE id = ?',
                    [$req->kwsp_number, $req->socso_number, $req->tax_number, $req->user_id]
                );
                $this->notifications->create((int) $req->user_id, 'STATUTORY_APPROVED', 'Statutory Details Approved',
                    'Your statutory numbers change request has been reviewed and approved by HR Administration.');

                return true;
            });
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    public function rejectStatutory(int $requestId, int $adminId, ?string $remarks): bool
    {
        $req = DB::table('statutory_change_requests')->where('id', $requestId)->first();
        if ($req === null || strcasecmp((string) $req->status, 'PENDING') !== 0) {
            return false;
        }

        try {
            $done = DB::update(
                "UPDATE statutory_change_requests SET status = 'REJECTED', reviewed_by = ?, reviewed_at = CURRENT_TIMESTAMP, admin_remarks = ? WHERE id = ?",
                [$adminId, $remarks !== null && trim($remarks) !== '' ? trim($remarks) : 'Declined by Administrator', $requestId]
            ) > 0;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
        if ($done) {
            $this->notifications->create((int) $req->user_id, 'STATUTORY_REJECTED', 'Statutory Details Update Declined',
                'Your statutory update request was declined: '.($remarks ?? 'See administrator.'));
        }

        return $done;
    }

    public function approveBank(int $requestId, int $adminId, ?string $remarks): bool
    {
        $req = DB::table('bank_change_requests')->where('id', $requestId)->first();
        if ($req === null || strcasecmp((string) $req->status, 'PENDING') !== 0) {
            return false;
        }

        try {
            return DB::transaction(function () use ($req, $requestId, $adminId, $remarks) {
                DB::update(
                    "UPDATE bank_change_requests SET status = 'APPROVED', reviewed_by = ?, reviewed_at = CURRENT_TIMESTAMP, admin_remarks = ? WHERE id = ?",
                    [$adminId, $remarks !== null && trim($remarks) !== '' ? trim($remarks) : 'Approved by Super Admin', $requestId]
                );
                // account_number is already encrypted (B24) and is copied as it is.
                DB::update('UPDATE users SET bank_name = ?, account_number = ?, bank_account_holder_name = ? WHERE id = ?',
                    [$req->bank_name, $req->account_number, $req->bank_account_holder_name, $req->user_id]);
                $this->notifications->create((int) $req->user_id, 'BANK_DETAILS_APPROVED', 'Bank Details Amendment Approved',
                    'Your bank details amendment request has been approved by the Super Admin and your active profile records have been updated.');

                return true;
            });
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    public function rejectBank(int $requestId, int $adminId, ?string $remarks): bool
    {
        $req = DB::table('bank_change_requests')->where('id', $requestId)->first();
        if ($req === null || strcasecmp((string) $req->status, 'PENDING') !== 0) {
            return false;
        }

        $text = $remarks !== null && trim($remarks) !== '' ? trim($remarks) : null;
        try {
            $done = DB::update(
                "UPDATE bank_change_requests SET status = 'REJECTED', reviewed_by = ?, reviewed_at = CURRENT_TIMESTAMP, admin_remarks = ? WHERE id = ?",
                [$adminId, $text ?? 'Declined by Super Admin', $requestId]
            ) > 0;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
        if ($done) {
            $this->notifications->create((int) $req->user_id, 'BANK_DETAILS_REJECTED', 'Bank Details Amendment Declined',
                'Your bank details amendment request was declined by the Super Admin: '.($text ?? 'Please contact HR / Super Admin.'));
        }

        return $done;
    }

    // ── Amendments of decided applications ─────────────────────────────────────

    /**
     * amendApprovedLeave(): only an APPROVED leave. Both balances involved are recalculated, and days newly charged
     * to emergency leave beyond its balance become unpaid leave. Annual and medical leave are held to their balance unless
     * $allowOverBalance is set (B89); an override is written to audit_logs.
     *
     * @throws InsufficientBalanceException when the balance does not cover the change, or unpaid leave cannot take the days
     * @throws OverlappingLeaveException when the employee has other leave on one of the new dates
     */
    public function amendLeave(int $leaveId, int $adminId, ?string $newType, string $start, string $end, int $newDays, string $remarks, string $reason,
        ?LeaveSplit &$split = null, bool $allowOverBalance = false): bool
    {
        if ($leaveId <= 0 || $newDays <= 0 || trim($reason) === '') {
            return false;
        }
        $balances = app(LeaveBalanceService::class);
        $splitter = app(EmergencyLeaveSplit::class);

        $owner = (int) DB::scalar('SELECT user_id FROM leave_requests WHERE id = ?', [$leaveId]);
        $before = null;

        try {
            $done = DB::transaction(function () use ($owner, $balances, $splitter, $leaveId, $adminId, $newType, $start, $end, $newDays, $remarks, $reason, &$split, &$before, $allowOverBalance) {
                DB::table('users')->where('id', $owner)->lockForUpdate()->value('id');
                $newYear = (int) substr($start, 0, 4);
                if ($owner > 0 && str_starts_with(strtoupper((string) $newType), 'E')) {
                    $splitter->lockBalances($owner, $newYear);
                }

                $row = DB::selectOne('SELECT id, user_id, leave_type, total_days, status, start_date, end_date, remarks FROM leave_requests WHERE id = ? FOR UPDATE', [$leaveId]);
                if ($row === null || strcasecmp((string) $row->status, 'APPROVED') !== 0) {
                    return false;
                }
                $before = $row;
                app(LeaveService::class)->requireFreeDates($owner, $start, $end, $leaveId, true);
                // An unknown new type becomes AL, as before.
                try {
                    $type = $balances->normalize($newType);
                } catch (InvalidArgumentException) {
                    $type = 'AL';
                }
                $oldType = $balances->normalize($row->leave_type);
                $oldDays = (float) $row->total_days;
                $userId = (int) $row->user_id;
                $oldYear = $row->start_date !== null ? (int) substr($row->start_date, 0, 4) : $newYear;

                if (DB::update(
                    "UPDATE leave_requests SET leave_type = ?, start_date = ?, end_date = ?, total_days = ?, remarks = ?, last_amended_by = ?, last_amended_at = NOW(), amendment_reason = ?
                     WHERE id = ? AND status = 'APPROVED'",
                    [$type, $start, $end, $newDays, $remarks, $adminId > 0 ? $adminId : null, trim($reason), $leaveId]
                ) === 0) {
                    return false;
                }

                $balances->lock($userId, $oldType, $oldYear);
                if ($oldType !== $type || $oldYear !== $newYear) {
                    $balances->lock($userId, $type, $newYear);
                }
                // Only a change that takes more days is checked, so older over-balance leave can still be corrected.
                if ($oldType !== $type || $oldYear !== $newYear || $newDays > $oldDays) {
                    $over = $balances->requireAmendmentFits($userId, $type, $newYear, $allowOverBalance);
                    if ($over > 0) {
                        DB::table('audit_logs')->insert(['entity_type' => 'LEAVE', 'entity_id' => $leaveId, 'action' => 'AMEND_OVER_BALANCE',
                            'user_id' => $userId, 'performed_by' => "admin #$adminId",
                            'details' => "Leave #$leaveId amended to $type, $newDays day(s) in $newYear: ".Balance::days($over).' day(s) over the balance. Reason: '.trim($reason)]);
                    }
                }
                // Only days newly charged to EL can move to unpaid leave; what was already EL stays.
                $split = $splitter->enforce($leaveId, 'APPROVED', $oldType === 'EL' && $oldYear === $newYear ? $oldDays : 0, "admin #$adminId");
                if ($split !== null) {
                    $this->notifications->create($userId, 'LEAVE_AMENDED', 'Emergency Leave updated', $split->describe());
                }
                $this->auditAmendment('LEAVE', 'leave_requests', $row, ['leave_type', 'start_date', 'end_date', 'total_days', 'remarks'], $reason);

                return true;
            });
        } catch (InsufficientBalanceException|OverlappingLeaveException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
        if ($done) {
            $this->amendments->leave($before, $reason, $split); // new (28 Dec 2026): HOD, staff member and admins are e-mailed
        }

        return $done;
    }

    /** New (28 Dec 2026): the record keeps only the new values, so the old ones are kept here, also when no e-mail arrives. */
    private function auditAmendment(string $entity, string $table, object $before, array $columns, string $reason): void
    {
        $after = DB::table($table)->where('id', $before->id)->first();
        $list = fn (object $row) => implode('; ', array_map(fn ($c) => $c.'='.($row->$c ?? ''), $columns));
        DB::table('audit_logs')->insert(['entity_type' => $entity, 'entity_id' => $before->id, 'action' => 'AMEND', 'user_id' => $before->user_id,
            'performed_by' => $this->adminLog->actorLabel(), 'details' => 'old: '.$list($before).' | new: '.$list($after).' | reason: '.trim($reason)]);
    }

    /** @throws \LogicException when the claim is a cash advance whose money was already transferred (its message is shown) */
    public function amendClaim(int $claimId, int $adminId, ?string $newType, string $amount, ?string $date, string $remarks, string $reason): bool
    {
        if ($claimId <= 0 || ! ClaimService::positive($amount) || trim($reason) === '') {
            return false;
        }

        $before = null;
        try {
            $done = DB::transaction(function () use ($claimId, $adminId, $newType, $amount, $date, $remarks, $reason, &$before) {
                $before = DB::selectOne('SELECT id, user_id, status, claim_type, amount, purchase_date, remarks FROM claims WHERE id = ? FOR UPDATE', [$claimId]);
                $status = $before?->status;
                if ($status === null || ! in_array(strtoupper($status), ['APPROVED', 'AWAITING_PAYOUT', 'COMPLETED'], true)) {
                    return false;
                }

                // New (28 Dec 2026): what Finance transferred is a fact, and the difference is calculated from it.
                $claim = Claim::with('advance')->findOrFail($claimId);
                if ($claim->isAdvance() && $claim->advance !== null) {
                    if (! in_array(strtoupper((string) $newType), ['ADVANCE', 'CASH_ADV'], true)) {
                        throw new \LogicException('A cash advance cannot be changed into another type of claim.');
                    }
                    if ($claim->advance->paid_at !== null && bccomp($amount, (string) $claim->amount, 2) !== 0) {
                        throw new \LogicException('The amount of a cash advance cannot be amended after Finance has transferred it.');
                    }
                }

                // A type outside the claim_type list is refused by the database (Java: the update fails).
                $rows = DB::update(
                    "UPDATE claims SET claim_type = ?, amount = ?, purchase_date = ?, remarks = ?, last_amended_by = ?, last_amended_at = NOW(), amendment_reason = ?
                     WHERE id = ? AND status IN ('APPROVED', 'AWAITING_PAYOUT', 'COMPLETED')",
                    [$newType, $amount, $date, $remarks, $adminId > 0 ? $adminId : null, trim($reason), $claimId]
                );
                if ($rows > 0) {
                    $this->auditAmendment('CLAIM', 'claims', $before, ['claim_type', 'amount', 'purchase_date', 'remarks'], $reason);
                }

                return $rows > 0;
            });
        } catch (\LogicException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
        if ($done) {
            $this->amendments->claim($before, $reason); // new (28 Dec 2026): HOD, staff member and admins are e-mailed
        }

        return $done;
    }

    /**
     * amendActivity(): any activity, status unchanged. $userFkId goes into amended_by_admin_id, which points at users (S6: 0 for the admin portal).
     *
     * @return bool false when the date or time cannot be read, or the update fails
     */
    public function amendActivity(int $activityId, ?string $name, ?string $date, ?string $start, ?string $end, ?string $location, ?string $client, ?string $details, int $userFkId): bool
    {
        $time = function (?string $value): ?string {
            if ($value === null || $value === '') {
                return null;
            }
            $value = strlen($value) === 5 ? $value.':00' : $value;
            if (preg_match('/^([01]\d|2[0-3]):[0-5]\d:[0-5]\d$/D', $value) !== 1) {
                throw new \InvalidArgumentException('time');
            }

            return $value;
        };

        try {
            if ($date !== null && $date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) !== 1) {
                return false;
            }

            return DB::update(
                'UPDATE activity_reports SET activity_name = ?, activity_date = ?, start_time = ?, end_time = ?, location = ?, client_name = ?, activity_details = ?,
                    amended_by_admin_id = ?, amended_at = NOW() WHERE id = ?',
                [$name, $date !== null && $date !== '' ? $date : null, $time($start), $time($end), $location, $client, $details,
                    $userFkId > 0 && DB::table('users')->where('id', $userFkId)->exists() ? $userFkId : null, $activityId]
            ) > 0;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }
}
