<?php

namespace App\Services;

use App\Models\AttendanceLog;
use Illuminate\Support\Collection;

/*
 * Replaces: the history queries used by hrms-java/.../controller/admin/SuperadminHistoryController.java
 * (ApprovalDAO.getAllLeavesByStatus("ALL"), getAllClaimsByStatus("ALL"), searchActivities with no filters,
 * AttendanceDAO.getAllAttendanceLogsForAdmin(0, 0)).
 */
class ReportService
{
    public function __construct(private AdminApprovalService $approvals, private LeaveSweepService $sweep) {}

    public function leaves(): Collection
    {
        $this->sweep->expireOverdue(); // getAllLeavesByStatus expires overdue requests first

        return $this->approvals->leaves(false, 'ALL');
    }

    public function claims(): Collection
    {
        return $this->approvals->claims(false, 'ALL');
    }

    /** Newest date first, at most 2000 rows. */
    public function activities(): Collection
    {
        return $this->approvals->activities(false, 'ALL');
    }

    /** @return Collection<int, AttendanceLog> newest first, at most 5000 rows */
    public function attendance(): Collection
    {
        return AttendanceLog::query()->from('attendance_logs as a')
            ->join('users as u', 'a.user_id', '=', 'u.id')
            ->leftJoin('departments as d', 'u.department_id', '=', 'd.id')
            ->selectRaw('a.*, u.full_name AS employee_name, d.name AS department_name')
            ->orderByDesc('a.attendance_date')->orderByDesc('a.clock_in_time')
            ->limit(5000)->get();
    }
}
