<?php

namespace App\Services;

use App\Models\LeaveRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/*
 * New requirement (29 Dec 2026), no Java original: fixes B6. Java's LeaveDAO.requestCancellation only set the status
 * PENDING_CANCELLATION and nothing ever processed it.
 *
 * - The Superadmin decides each request on Audit & Amendments, tab "Leave Cancellations".
 * - Approve: the leave becomes CANCELLED and its days go back to the balance.
 * - Reject: the leave stays APPROVED.
 * - A leave that ends before anyone decides counts as taken: it becomes COMPLETED, the status of finished leave
 *   (LeaveSweepService::completePastLeaves, and here when the Superadmin is too late).
 */
class LeaveCancellationService
{
    public const WAITING = 'PENDING_CANCELLATION';

    public const CANCELLED = 'CANCELLED';

    public function __construct(
        private AdminApprovalService $admin,
        private LeaveBalanceService $balances,
        private ApprovalNotifier $notifier,
        private AdminActionNotifier $adminLog,
    ) {}

    /** @return Collection<int, LeaveRequest> the requests waiting for a decision, soonest leave first */
    public function waiting(): Collection
    {
        return $this->admin->leaves(false, self::WAITING)->sortBy(fn ($row) => [(string) $row->getRawOriginal('start_date'), $row->id])->values();
    }

    public function waitingCount(): int
    {
        return DB::table('leave_requests')->where('status', self::WAITING)->count();
    }

    /**
     * Approves or rejects one request. Returns null when done, otherwise the message for the Superadmin.
     */
    public function decide(int $leaveId, bool $approve): ?string
    {
        $outcome = DB::transaction(function () use ($leaveId, $approve) {
            $leave = DB::selectOne(
                'SELECT lr.id, lr.user_id, lr.leave_type, lr.start_date, lr.end_date, lr.status, lr.end_date < CURRENT_DATE() AS ended
                 FROM leave_requests lr WHERE lr.id = ? FOR UPDATE', [$leaveId]);

            if ($leave === null || $leave->status !== self::WAITING) {
                return 'This cancellation request was already processed. Refresh the page to see its current status.';
            }

            $status = $leave->ended ? 'COMPLETED' : ($approve ? self::CANCELLED : 'APPROVED');
            DB::update('UPDATE leave_requests SET status = ? WHERE id = ? AND status = ?', [$status, $leaveId, self::WAITING]);
            $this->balances->recalculate((int) $leave->user_id, (string) $leave->leave_type, (int) substr((string) $leave->start_date, 0, 4));

            return $leave->ended
                ? "Leave #$leaveId has already ended, so it counts as taken. Its status is now Completed."
                : $leave;
        });

        if (is_string($outcome)) {
            return $outcome;
        }

        $start = substr((string) $outcome->start_date, 0, 10);
        $end = substr((string) $outcome->end_date, 0, 10);
        try {
            $this->notifier->leaveCancellation((int) $outcome->user_id, AmendmentNotifier::leaveType($outcome->leave_type), $start, $end, $approve);
            $this->adminLog->leaveCancellationDecided($leaveId, $approve);
        } catch (Throwable $e) {
            report($e); // a failed message never undoes the decision
        }

        return null;
    }
}
