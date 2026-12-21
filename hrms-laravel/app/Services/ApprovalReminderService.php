<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/*
 * Replaces: checkPendingLeaves/Activities/Claims of hrms-java/.../util/ReminderScheduler.java:
 * e-mails to approvers for requests still pending. Typed values are escaped (S19).
 */
class ApprovalReminderService
{
    public function __construct(private EmailService $email, private RecipientResolver $recipients) {}

    public function run(): void
    {
        foreach (['leaves', 'activities', 'claims'] as $check) {
            try {
                $this->{$check}();
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /** Pending leave starting in 3 days. */
    private function leaves(): void
    {
        $rows = DB::select(
            'SELECT lr.id, lr.user_id, lr.leave_type, lr.start_date, lr.end_date, u.full_name, u.manager_id FROM leave_requests lr '
            ."JOIN users u ON lr.user_id = u.id WHERE lr.status = 'PENDING' AND DATEDIFF(lr.start_date, CURDATE()) = 3"
        );

        foreach ($rows as $row) {
            $name = (string) $row->full_name;

            $this->remind('leave', $row, "[HIGH PRIORITY] Reminder: Pending Leave Request from $name Starts in 3 Days",
                'LEAVE MANAGEMENT', 'Action Required: Pending Leave Request',
                'This is a high-priority approval reminder. A leave application submitted by '.e($name).' is scheduled to start in 3 days and is still pending review.',
                e($name).' requested '.e($row->leave_type)." leave starting on {$row->start_date} (until {$row->end_date}). Please review this before it impacts operations.",
                'Timely approval ensures operational continuity and accurate attendance records.');
        }
    }

    /** Pending activity in 3 days. */
    private function activities(): void
    {
        $rows = DB::select(
            'SELECT ar.id, ar.user_id, ar.category, ar.activity_name, ar.activity_date, u.full_name, u.manager_id FROM activity_reports ar '
            ."JOIN users u ON ar.user_id = u.id WHERE ar.status = 'PENDING' AND DATEDIFF(ar.activity_date, CURDATE()) = 3"
        );

        foreach ($rows as $row) {
            $name = (string) $row->full_name;

            $this->remind('activity', $row, "[HIGH PRIORITY] Reminder: Pending Activity Request from $name Starts in 3 Days",
                'ACTIVITY MOVEMENT', 'Action Required: Pending Activity Report',
                'This is a high-priority approval reminder. An out-of-office activity report submitted by '.e($name).' is scheduled in 3 days and is still pending review.',
                e($name).' scheduled a '.e($row->category)." activity ('".e($row->activity_name)."') for {$row->activity_date}. Please review and authorize this movement.",
                'Timely approval ensures off-site operations and schedule alignment.');
        }
    }

    /** Claims still pending 7 days after they were made. */
    private function claims(): void
    {
        $rows = DB::select(
            'SELECT c.id, c.user_id, c.claim_type, c.amount, c.created_at, u.full_name, u.manager_id FROM claims c '
            ."JOIN users u ON c.user_id = u.id WHERE c.status IN ('PENDING', 'PENDING_SV') AND DATEDIFF(CURDATE(), c.created_at) = 7"
        );

        foreach ($rows as $row) {
            $name = (string) $row->full_name;

            $this->remind('claim', $row, "[HIGH PRIORITY] Reminder: Pending Claim Request from $name (7 Days Old)",
                'EXPENSE CLAIMS', 'Action Required: Pending Expense Claim',
                'This is a pending claim reminder. An expense reimbursement claim submitted by '.e($name).' has been pending review for 7 days.',
                e($name).' submitted a '.e($row->claim_type)." claim of RM {$row->amount} on {$row->created_at}. Please review attached receipts and finalize approval.",
                'Expense claims older than 7 days require prompt review to avoid reimbursement delays.');
        }
    }

    private function remind(string $kind, object $row, string $subject, string $module, string $title, string $body, string $callout, string $footer): void
    {
        // Once per request per day, so running the command again does not send it again.
        if (! Cache::add("reminder.$kind.{$row->id}.".now()->format('Y-m-d'), true, now()->addDay())) {
            return;
        }

        $this->email->send(
            $this->recipients->approverEmail((int) $row->user_id, (int) $row->manager_id ?: null),
            $subject,
            $this->email->html($module, $title, 'Approver', $body, 'Approval Required:', $callout,
                'Log In & Review Request →', $this->email->url('approvals'), $footer)
        );
    }
}
