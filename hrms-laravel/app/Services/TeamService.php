<?php

namespace App\Services;

use App\Models\ActivityReport;
use App\Models\AttendanceLog;
use App\Models\Claim;
use App\Models\LeaveRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/*
 * Replaces: hrms-java/.../dao/TeamDAO.java and the team methods of dao/attendance/AttendanceDAO.java
 * (getTeamTodayStatus, getTeamAttendanceLogs). Everything here only reads.
 * HOD scope: users whose manager_id is the signed-in user. CEO / Super Admin scope: every enabled
 * user except the CEO tier (role names below, or role_id 4).
 */
class TeamService
{
    private const CEO_TIER = "('CEO', 'Boss', 'CEO/Boss', 'Boss/Supervisor', 'Super Admin', 'App Admin')";

    private const MEMBER_COLUMNS = 'u.id, u.full_name, u.email, u.phone_number, r.name AS role_name, d.name AS department_name,
        u.employment_type, u.hire_date, u.account_status';

    /** @return array<int, object> */
    public function membersForHod(int $managerId): array
    {
        return DB::select("SELECT ".self::MEMBER_COLUMNS." FROM users u
            LEFT JOIN roles r ON u.role_id = r.id LEFT JOIN departments d ON u.department_id = d.id
            WHERE u.manager_id = ? AND u.account_status IN ('ENABLED', 'ACTIVE') ORDER BY u.full_name ASC", [$managerId]);
    }

    /** @return array<int, object> */
    public function membersForCeo(): array
    {
        return DB::select("SELECT ".self::MEMBER_COLUMNS." FROM users u
            LEFT JOIN roles r ON u.role_id = r.id LEFT JOIN departments d ON u.department_id = d.id
            WHERE u.account_status IN ('ENABLED', 'ACTIVE') AND r.name NOT IN ".self::CEO_TIER." AND u.role_id != 4
            ORDER BY d.name ASC, u.full_name ASC");
    }

    /** @return Collection<int, LeaveRequest> */
    public function leaves(bool $all, int $managerId): Collection
    {
        $query = LeaveRequest::query()->from('leave_requests as lr')
            ->join('users as u', 'lr.user_id', '=', 'u.id')
            ->leftJoin('departments as d', 'u.department_id', '=', 'd.id')
            ->selectRaw('lr.id, u.full_name AS employee_name, d.name AS department_name, lr.leave_type, lr.start_date, lr.end_date,
                COALESCE(lr.total_days, DATEDIFF(lr.end_date, lr.start_date) + 1) AS total_days,
                lr.remarks, lr.status, lr.mc_slip_url, lr.created_at, u.manager_id');

        return $this->withOwnFilesOnly($this->scope($query, $all, $managerId)->orderByDesc('lr.created_at')->get(), 'mc_slip_url', $managerId);
    }

    /** @return Collection<int, Claim> purchase claims carry their line items */
    public function claims(bool $all, int $managerId): Collection
    {
        $query = Claim::query()->from('claims as c')
            ->join('users as u', 'c.user_id', '=', 'u.id')
            ->leftJoin('departments as d', 'u.department_id', '=', 'd.id')
            ->selectRaw('c.id, u.full_name AS employee_name, d.name AS department_name, c.claim_type, c.amount, c.remarks, c.status,
                c.receipt_url, c.purchase_date, c.created_at, c.block_reason, c.blocked_at, u.manager_id');

        $claims = $this->scope($query, $all, $managerId)->orderByDesc('c.created_at')->get();
        $claims->filter(fn (Claim $claim) => strcasecmp((string) $claim->claim_type, 'PURCHASE') === 0)->load('items');

        return $this->withOwnFilesOnly($claims, 'receipt_url', $managerId);
    }

    /** @return Collection<int, ActivityReport> */
    public function activities(bool $all, int $managerId): Collection
    {
        $query = ActivityReport::query()->from('activity_reports as ar')
            ->join('users as u', 'ar.user_id', '=', 'u.id')
            ->leftJoin('departments as d', 'u.department_id', '=', 'd.id')
            ->selectRaw('ar.id, u.full_name AS employee_name, d.name AS department_name, ar.category, ar.activity_name, ar.activity_date,
                ar.start_time, ar.end_time, ar.location, ar.client_name, ar.activity_details, ar.document_url, ar.status, ar.created_at, u.manager_id');

        return $this->withOwnFilesOnly($this->scope($query, $all, $managerId)->orderByDesc('ar.activity_date')->orderByDesc('ar.created_at')->get(),
            'document_url', $managerId);
    }

    /** P6: no link to a document the viewer may not open (only the applicant's own manager and a Superadmin may, FileAccessService). */
    private function withOwnFilesOnly(Collection $rows, string $column, int $viewerId): Collection
    {
        if (auth('web')->user()?->isSuperadmin() || app(AdminContext::class)->current()?->isSuperadmin()) {
            return $rows;
        }

        return $rows->each(function ($row) use ($column, $viewerId) {
            if ((int) $row->manager_id !== $viewerId || $viewerId <= 0) {
                $row->$column = null;
            }
        });
    }

    /** KPI counts: member, pending leave, pending claim and pending activity. */
    public function counts(bool $all, int $managerId): array
    {
        $tier = self::CEO_TIER;
        if ($all) {
            return [
                'members' => (int) DB::scalar("SELECT COUNT(*) FROM users u LEFT JOIN roles r ON u.role_id = r.id
                    WHERE u.account_status IN ('ENABLED','ACTIVE') AND r.name NOT IN $tier AND u.role_id != 4"),
                'leaves' => (int) DB::scalar("SELECT COUNT(*) FROM leave_requests lr JOIN users u ON lr.user_id = u.id
                    LEFT JOIN roles r ON u.role_id = r.id WHERE lr.status = 'PENDING' AND r.name NOT IN $tier AND u.role_id != 4"),
                'claims' => (int) DB::scalar("SELECT COUNT(*) FROM claims c JOIN users u ON c.user_id = u.id
                    LEFT JOIN roles r ON u.role_id = r.id WHERE c.status IN ('PENDING','PENDING_SV','PENDING_VERIFICATION')
                    AND r.name NOT IN $tier AND u.role_id != 4"),
                'activities' => (int) DB::scalar("SELECT COUNT(*) FROM activity_reports ar JOIN users u ON ar.user_id = u.id
                    LEFT JOIN roles r ON u.role_id = r.id WHERE ar.status = 'PENDING' AND r.name NOT IN $tier AND u.role_id != 4"),
            ];
        }

        return [
            'members' => (int) DB::scalar("SELECT COUNT(*) FROM users WHERE manager_id = ? AND account_status IN ('ENABLED','ACTIVE')", [$managerId]),
            'leaves' => (int) DB::scalar("SELECT COUNT(*) FROM leave_requests lr JOIN users u ON lr.user_id = u.id
                WHERE lr.status = 'PENDING' AND u.manager_id = ?", [$managerId]),
            'claims' => (int) DB::scalar("SELECT COUNT(*) FROM claims c JOIN users u ON c.user_id = u.id
                WHERE c.status IN ('PENDING','PENDING_SV','PENDING_VERIFICATION') AND u.manager_id = ?", [$managerId]),
            'activities' => (int) DB::scalar("SELECT COUNT(*) FROM activity_reports ar JOIN users u ON ar.user_id = u.id
                WHERE ar.status = 'PENDING' AND u.manager_id = ?", [$managerId]),
        ];
    }

    /**
     * "Who's In Today": AttendanceDAO.getTeamTodayStatus. As in Java, a person with two matching leave or
     * activity rows appears twice.
     *
     * @param  array<int, int>  $userIds
     * @return array<int, array{full_name: ?string, role_name: ?string, status: string}>
     */
    public function todayStatus(array $userIds, Carbon $today): array
    {
        if ($userIds === []) {
            return [];
        }

        $day = $today->format('Y-m-d');
        $marks = implode(',', array_fill(0, count($userIds), '?'));
        $rows = DB::select("SELECT u.id, u.full_name, d.name AS department_name, r.name AS role_name,
                a.clock_in_time, a.clock_out_time, a.status AS att_status, a.work_mode, lr.leave_type, ar.activity_name
            FROM users u
            LEFT JOIN departments d ON u.department_id = d.id
            LEFT JOIN roles r ON u.role_id = r.id
            LEFT JOIN attendance_logs a ON u.id = a.user_id AND a.attendance_date = ?
            LEFT JOIN leave_requests lr ON u.id = lr.user_id AND lr.status = 'APPROVED' AND lr.start_date <= ? AND lr.end_date >= ?
            LEFT JOIN activity_reports ar ON u.id = ar.user_id AND ar.status = 'APPROVED' AND ar.activity_date = ?
            WHERE u.id IN ($marks) ORDER BY u.full_name ASC", [$day, $day, $day, $day, ...$userIds]);

        return array_map(function ($row) {
            $in = $row->clock_in_time ? Carbon::parse($row->clock_in_time) : null;
            $out = $row->clock_out_time ? Carbon::parse($row->clock_out_time) : null;

            if ($in) {
                $time = $in->format('h:i A');
                $mode = $row->work_mode ?? 'Office';
                $status = match (true) {
                    $out !== null => 'Completed ('.$time.' - '.$out->format('h:i A').')',
                    strcasecmp((string) $row->att_status, 'LATE') === 0 => 'Late @ '.$time.' ('.$mode.')',
                    default => 'Clocked In @ '.$time.' ('.$mode.')',
                };
            } elseif ($row->leave_type !== null) {
                $status = 'On Leave ('.$row->leave_type.')';
            } elseif ($row->activity_name !== null) {
                $status = 'Outstation ('.$row->activity_name.')';
            } else {
                $status = 'Not Clocked In';
            }

            return ['full_name' => $row->full_name, 'role_name' => $row->role_name, 'status' => $status];
        }, $rows);
    }

    /**
     * AttendanceDAO.getTeamAttendanceLogs(ids, 0, 0): every log of the given people, newest first.
     *
     * @param  array<int, int>  $userIds
     * @return Collection<int, AttendanceLog>
     */
    public function attendance(array $userIds): Collection
    {
        if ($userIds === []) {
            return collect();
        }

        return AttendanceLog::query()->from('attendance_logs as a')
            ->join('users as u', 'a.user_id', '=', 'u.id')
            ->leftJoin('users as adm', 'a.last_amended_by', '=', 'adm.id')
            ->whereIn('a.user_id', $userIds)
            ->selectRaw('a.*, u.full_name AS employee_name, adm.full_name AS amended_by_name')
            ->orderByDesc('a.attendance_date')->orderByDesc('a.clock_in_time')
            ->get();
    }

    private function scope($query, bool $all, int $managerId)
    {
        if ($all) {
            return $query->leftJoin('roles as r', 'u.role_id', '=', 'r.id')
                ->whereRaw('r.name NOT IN '.self::CEO_TIER)->where('u.role_id', '!=', 4);
        }

        return $query->where('u.manager_id', $managerId);
    }
}
