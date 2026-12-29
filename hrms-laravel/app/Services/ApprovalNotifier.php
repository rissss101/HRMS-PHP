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
        private ClaimNotifier $claims,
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

    /** New (29 Dec 2026, B6): the Superadmin decided a request to cancel an approved leave. */
    public function leaveCancellation(int $userId, string $type, string $start, string $end, bool $approved): void
    {
        $this->run($userId, function () use ($userId, $type, $start, $end, $approved) {
            $label = $approved ? 'Approved' : 'Rejected';
            $result = $approved
                ? 'The leave is cancelled and its days are back in your leave balance.'
                : 'The leave stays approved and still counts against your leave balance.';
            $this->notifications->create(
                $userId,
                $approved ? 'LEAVE_CANCELLATION_APPROVED' : 'LEAVE_CANCELLATION_REJECTED',
                "Leave Cancellation $label",
                "Your request to cancel your $type ($start to $end) has been ".strtolower($label).". $result"
            );

            $to = $this->recipients->userEmail($userId);
            if ($to === null) {
                return;
            }
            $this->email->sendLater(
                $to,
                "Leave Cancellation $label",
                $this->email->html(
                    'LEAVE MANAGEMENT', "Leave Cancellation $label", 'Team Member',
                    'Your request to cancel an approved leave has been '.strtolower($label).' by the Superadmin. '.$result,
                    'Decision Summary:',
                    "<strong>Status:</strong> ".($approved ? 'Cancelled' : 'Approved').'<br><strong>Leave Type:</strong> '.e($type)
                        .'<br><strong>Period:</strong> '.e($start).' to '.e($end),
                    'View in HRMS →', $this->email->url('/leave.jsp'),
                    'Please check your personal leave records in Glosev HRMS for updated balance details.'
                )
            );
        });
    }

    /**
     * The in-app notice is Java's. The e-mail is ClaimNotifier::decided (reworded on request, 23 Dec 2026), and a claim
     * approved for payout also goes to Finance (ClaimNotifier::awaitingPayout, new).
     */
    public function claim(int $userId, ?string $type, ?string $amount, bool $approved, bool $stageOne, int $claimId = 0): void
    {
        $this->run($userId, function () use ($userId, $type, $amount, $approved, $stageOne, $claimId) {
            $amount = $amount ?? '0.00';
            $this->notifications->create(
                $userId,
                $approved ? 'CLAIM_APPROVED' : 'CLAIM_REJECTED',
                'Claim Request '.($approved ? 'Approved' : 'Rejected'),
                "Your $type claim of RM $amount has been ".($approved
                    ? ($stageOne ? 'approved (Stage 1 - upload receipt after Proposed Use Date)' : 'approved and is awaiting payout')
                    : 'rejected').'.'
            );
            $this->claims->decided($userId, $claimId, $type, $amount, $approved, $stageOne);
        });

        // An approved cash advance goes to Finance too since 28 Dec 2026: it is transferred before it is used.
        if ($approved && $claimId > 0) {
            $this->claims->awaitingPayout($claimId); // never throws: a failure is reported
        }
    }

    /** New (28 Dec 2026): the evidence of a cash advance was decided (ApprovalService::decideEvidence). */
    public function advanceEvidence(int $claimId, string $outcome): void
    {
        $this->claims->evidenceDecided($claimId, $outcome);
        if (in_array($outcome, ['COMPANY_OWES', 'STAFF_OWES'], true)) {
            $this->claims->awaitingPayout($claimId);
        }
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
