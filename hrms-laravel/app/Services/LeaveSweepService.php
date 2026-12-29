<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Throwable;

/*
 * Replaces: hrms-java/.../dao/ApprovalDAO.expireOverduePendingRequests() and the medical leave
 * checks of hrms-java/.../util/ReminderScheduler.java. Java runs these when the leave page loads
 * (and hourly in the background: hrms:medical-leave-checks). run() ends with the cash advance checks
 * (step 5, CashAdvanceScheduler.runDailyCashAdvanceChecksStatic()), as Java does on every sweep.
 * Safe to run twice.
 */
class LeaveSweepService
{
    public function __construct(
        private LeaveNotifier $notifier,
        private HolidayService $holidays,
        private CashAdvanceService $advances,
    ) {}

    /** Steps 1-3 of ApprovalDAO.expireOverduePendingRequests(): expire overdue pending leave and activity reports, complete past leave. */
    public function expireOverdue(): void
    {
        $this->safely(function () {
            DB::update("UPDATE leave_requests SET status = 'EXPIRED'
                        WHERE status = 'PENDING' AND end_date < CURRENT_DATE() AND leave_type NOT IN ('MC', 'MEDICAL')");
            DB::update("UPDATE activity_reports SET status = 'EXPIRED'
                        WHERE status = 'PENDING' AND activity_date < CURRENT_DATE()");
            $this->completePastLeaves();
        });
    }

    /** The whole of ApprovalDAO.expireOverduePendingRequests(): steps 1-3, the medical leave checks (4), the cash advance checks (5). */
    public function run(): void
    {
        $this->expireOverdue();
        $this->medicalLeaveChecks();
        // Step 5. Java catches and logs a failure here, so it never stops the page that triggered the sweep.
        $this->safely(fn () => $this->advances->run());
    }

    /** The hourly check of ReminderScheduler.checkMedicalLeaveSla(): 24 h reminder, 48 h conversion, complete past leave. */
    public function medicalLeaveChecks(): void
    {
        $this->safely(fn () => $this->remindMissingSlips());
        $this->safely(fn () => $this->convertMissingSlips());
        $this->safely(fn () => $this->completePastLeaves());
    }

    private function completePastLeaves(): void
    {
        // New (29 Dec 2026, B6): a cancellation nobody decided before the leave ended counts as leave taken, like any finished leave.
        DB::update("UPDATE leave_requests SET status = 'COMPLETED' WHERE status IN ('APPROVED', 'PENDING_CANCELLATION') AND end_date < CURRENT_DATE()");
    }

    private function remindMissingSlips(): void
    {
        $rows = DB::select(
            "SELECT lr.id, lr.user_id, lr.start_date, lr.created_at, u.full_name, u.email
             FROM leave_requests lr JOIN users u ON lr.user_id = u.id
             WHERE lr.leave_type IN ('MC', 'MEDICAL') AND lr.status IN ('PENDING', 'INCOMPLETE')
               AND (lr.mc_slip_url IS NULL OR TRIM(lr.mc_slip_url) = '') AND lr.mc_reminder_sent = 0
               AND TIMESTAMPDIFF(HOUR, lr.created_at, NOW()) >= 24
               AND TIMESTAMPDIFF(HOUR, lr.created_at, NOW()) < 48"
        );

        foreach ($rows as $row) {
            // Claim the row first, so two page loads cannot send the reminder twice.
            if (DB::update('UPDATE leave_requests SET mc_reminder_sent = 1 WHERE id = ? AND mc_reminder_sent = 0', [$row->id]) === 0) {
                continue;
            }
            $this->notifier->mcReminder(
                (int) $row->user_id, $row->full_name ?? 'Employee', $row->email, (string) $row->created_at, (string) $row->start_date
            );
        }
    }

    /** 48 hours without a slip: annual leave if the balance covers it, otherwise unpaid leave. */
    private function convertMissingSlips(): void
    {
        $missing = "lr.leave_type IN ('MC', 'MEDICAL') AND lr.status IN ('PENDING', 'INCOMPLETE')
                    AND (lr.mc_slip_url IS NULL OR TRIM(lr.mc_slip_url) = '')
                    AND TIMESTAMPDIFF(HOUR, lr.created_at, NOW()) >= 48";

        $rows = DB::select(
            "SELECT lr.id, lr.user_id, lr.start_date, lr.end_date, lr.total_days, u.full_name, u.email, u.manager_id
             FROM leave_requests lr JOIN users u ON lr.user_id = u.id WHERE $missing"
        );

        foreach ($rows as $row) {
            $this->safely(fn () => $this->convert($row, $missing));
        }
    }

    private function convert(object $row, string $missing): void
    {
        $days = $row->total_days !== null ? (float) $row->total_days : max(1, $this->holidays->workingDays(
            \Carbon\CarbonImmutable::parse($row->start_date), \Carbon\CarbonImmutable::parse($row->end_date)
        ));
        $year = (int) substr((string) $row->start_date, 0, 4);
        $userId = (int) $row->user_id;

        $toAnnual = DB::transaction(function () use ($row, $missing, $days, $year, $userId) {
            // The annual balance row is locked before the leave row, as everywhere else.
            $balances = app(LeaveBalanceService::class);
            $available = max(0.0, $balances->lock($userId, 'AL', $year)->remaining());

            $still = DB::selectOne("SELECT lr.id FROM leave_requests lr WHERE lr.id = ? AND $missing FOR UPDATE", [$row->id]);
            if ($still === null) {
                return null; // another request has just handled it
            }

            // Annual leave first: the whole block must fit, otherwise it becomes unpaid leave.
            $toAnnual = $available >= $days;
            $remark = $toAnnual
                ? 'System Auto-Converted to AL: Missing MC evidence after 48 hours.'
                : 'System Auto-Converted to UL: Missing MC evidence and insufficient AL quota.';

            DB::update(
                "UPDATE leave_requests SET leave_type = ?, status = 'COMPLETED', is_converted_to_al = ?, total_days = ?,
                   remarks = IF(remarks IS NULL OR TRIM(remarks) = '', ?, CONCAT(remarks, ' [', ?, ']')),
                   last_amended_by = NULL, last_amended_at = NOW(), amendment_reason = ?
                 WHERE id = ?",
                [$toAnnual ? 'AL' : 'UL', $toAnnual ? 1 : 0, $days, $remark, $remark, $remark, $row->id]
            );
            $balances->lock($userId, $toAnnual ? 'AL' : 'UL', $year);
            $balances->lock($userId, 'MC', $year);

            $this->safely(fn () => DB::table('audit_logs')->insert([
                'entity_type' => 'LEAVE',
                'entity_id' => $row->id,
                'action' => $toAnnual ? 'AUTO_CONVERT_MC_TO_AL' : 'AUTO_CONVERT_MC_TO_UL',
                'user_id' => $userId,
                'performed_by' => 'SYSTEM',
                'details' => $toAnnual
                    ? "System Auto-Converted Medical Leave #{$row->id} to Annual Leave (AL) after 48h missing MC SLA. Deducted {$this->number($days)} day(s) from AL balance (remaining balance: {$this->number($available - $days)} day(s))."
                    : "System Auto-Converted Medical Leave #{$row->id} to Unpaid Leave (UL) after 48h missing MC SLA due to insufficient AL quota (available: {$this->number($available)} day(s), required: {$this->number($days)} day(s)).",
            ]));

            return $toAnnual;
        });

        if ($toAnnual === null) {
            return;
        }

        $this->notifier->autoConverted(
            $userId, $row->full_name ?? 'Employee', $row->email, (int) $row->manager_id ?: null,
            (string) $row->start_date, (string) $row->end_date, $this->number($days), $toAnnual
        );
    }

    /** 2.0 and 2.5, as Java prints its doubles. */
    private function number(float $value): string
    {
        return number_format($value, 1, '.', '');
    }

    private function safely(callable $callback): void
    {
        try {
            $callback();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
