<?php

namespace App\Services;

use Throwable;

/*
 * Replaces: the notice and e-mail sent by ApprovalDAO.updateLeaveStatus / updateClaimStatus / updateActivityStatus
 * after a decision. The e-mail goes out after the response, as Java's thread does. Values typed by users are
 * escaped before they enter the HTML (S19).
 */
class ApprovalNotifier
{
    public function __construct(
        private EmailService $email,
        private RecipientResolver $recipients,
        private NotificationService $notifications,
    ) {}

    public function leave(int $userId, string $type, ?string $start, ?string $end, bool $approved, ?string $note = null): void
    {
        $this->run($userId, function () use ($userId, $type, $start, $end, $approved, $note) {
            $this->notifications->create(
                $userId,
                $approved ? 'LEAVE_APPROVED' : 'LEAVE_REJECTED',
                'Leave Request '.($approved ? 'Approved' : 'Rejected'),
                "Your $type leave request ($start to $end) has been ".($approved ? 'approved' : 'rejected').'.'.($note ? " $note" : '')
            );
            $label = $approved ? 'Approved' : 'Rejected';
            $this->mail(
                $userId,
                'LEAVE MANAGEMENT',
                "Leave Request $label",
                'Your leave application has been '.strtolower($label).' by your reporting supervisor.',
                'Decision Summary:',
                "<strong>Status:</strong> $label<br><strong>Leave Type:</strong> ".e($type).'<br><strong>Period:</strong> '.e((string) $start).' to '.e((string) $end),
                '/leave.jsp',
                'Please check your personal leave records in Glosev HRMS for updated balance details.'
            );
        });
    }

    public function claim(int $userId, ?string $type, ?string $amount, bool $approved, bool $stageOne): void
    {
        $this->run($userId, function () use ($userId, $type, $amount, $approved, $stageOne) {
            $amount = $amount ?? '0.00';
            $this->notifications->create(
                $userId,
                $approved ? 'CLAIM_APPROVED' : 'CLAIM_REJECTED',
                'Claim Request '.($approved ? 'Approved' : 'Rejected'),
                "Your $type claim of RM $amount has been ".($approved
                    ? ($stageOne ? 'approved (Stage 1 - upload receipt after Proposed Use Date)' : 'approved and is awaiting payout')
                    : 'rejected').'.'
            );
            $label = $approved ? 'Approved' : 'Rejected';
            $this->mail(
                $userId,
                'EXPENSE CLAIMS',
                "Claim Request $label",
                'Your expense reimbursement claim has been '.strtolower($label).' by your supervisor.',
                'Decision Summary:',
                "<strong>Status:</strong> $label<br><strong>Claim Type:</strong> ".e((string) $type)."<br><strong>Amount:</strong> RM $amount",
                '/claims.jsp',
                'Approved claims will be processed according to company finance guidelines.'
            );
        });
    }

    public function activity(int $userId, ?string $category, ?string $name, ?string $date, bool $approved): void
    {
        $this->run($userId, function () use ($userId, $category, $name, $date, $approved) {
            $this->notifications->create(
                $userId,
                $approved ? 'ACTIVITY_APPROVED' : 'ACTIVITY_REJECTED',
                'Activity Movement '.($approved ? 'Approved' : 'Rejected'),
                'Your '.($category ?? '').' activity'.($name !== null && $name !== '' ? " '$name'" : '')
                    ." on $date has been ".($approved ? 'approved' : 'rejected').'.'
            );
            $label = $approved ? 'Approved' : 'Rejected';
            $this->mail(
                $userId,
                'ACTIVITY MOVEMENT',
                "Activity Movement $label",
                'Your scheduled out-of-office activity has been '.strtolower($label).' by your supervisor.',
                'Decision Summary:',
                "<strong>Status:</strong> $label<br><strong>Activity:</strong> ".e(($category ?? '').' '.($name ?? '')).'<br><strong>Date:</strong> '.e((string) $date),
                '/activity.jsp',
                'Your approved activities are reflected on your company calendar and attendance records.'
            );
        });
    }

    private function mail(int $userId, string $module, string $title, string $intro, string $heading, string $details, string $path, string $footer): void
    {
        $to = $this->recipients->userEmail($userId);
        if ($to === null) {
            return; // Java: no e-mail when the address cannot be resolved
        }
        $label = str_contains($title, 'Approved') ? 'Approved' : 'Rejected';
        $this->email->sendLater(
            $to,
            "Application Update - Your request has been $label.",
            $this->email->html($module, $title, 'Team Member', $intro, $heading, $details, 'View in HRMS →', $this->email->url($path), $footer)
        );
    }

    /** A failed message never undoes the decision. */
    private function run(int $userId, callable $work): void
    {
        if ($userId <= 0) {
            return;
        }
        try {
            $work();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
