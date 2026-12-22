<?php

namespace App\Services;

use App\Models\User;
use Throwable;

/*
 * Replaces: the notice and the two e-mails sent by controller/claim/ClaimController.java after a submission.
 * E-mails go out after the response, as Java's thread does. Typed values are escaped (S19).
 */
class ClaimNotifier
{
    private const MODULE = 'EXPENSE CLAIMS';

    public function __construct(
        private EmailService $email,
        private RecipientResolver $recipients,
        private NotificationService $notifications,
    ) {}

    public function submitted(User $user, string $claimType, string $amount): void
    {
        try {
            $this->notifications->create(
                (int) $user->id,
                'CLAIM_SUBMITTED',
                'Claim Application Submitted',
                "Your $claimType claim of RM $amount has been submitted."
            );

            $userEmail = trim((string) $user->email) !== '' ? trim($user->email) : $this->recipients->userEmail((int) $user->id);
            $userName = trim((string) $user->full_name) !== '' ? (string) $user->full_name : 'Employee';
            $managerId = (int) $user->manager_id > 0 ? (int) $user->manager_id : null;
            $who = e($userName);

            $this->email->sendLater(
                $userEmail,
                'Application Received - Your Claim request has been successfully submitted.',
                $this->email->html(
                    self::MODULE,
                    'Application Received: Expense Claim Submitted',
                    $who,
                    'Your expense claim request has been successfully submitted and logged into Glosev HRMS. It is currently queued for review and approval.',
                    'Claim Request Details:',
                    "<strong>Claim Type:</strong> $claimType<br><strong>Claim Amount:</strong> RM $amount",
                    'View My Claim Status →',
                    $this->email->url('/claims.jsp'),
                    'You will receive an automated notification as soon as your claim is processed.'
                )
            );

            $this->email->sendLater(
                $this->recipients->approverEmail((int) $user->id, $managerId),
                "Action Required - A new Claim request from $userName requires your approval.",
                $this->email->html(
                    self::MODULE,
                    'Action Required: Pending Expense Claim',
                    'Approver',
                    "$who has submitted a new expense claim of RM $amount that requires your review and approval.",
                    'Approval Required:',
                    "$who submitted a $claimType claim for RM $amount. Please review and authorize this reimbursement request.",
                    'Log In & Review Request →',
                    $this->email->url('/approvals'),
                    'Please log in to the Glosev HRMS portal to review attached receipts and approve this claim.'
                )
            );
        } catch (Throwable $e) {
            report($e); // a failed message never fails the submission
        }
    }

    /**
     * New requirement (22 Dec 2026): Finance blocked the payment of approved claims. The staff member gets an in-app
     * notice and an e-mail, both with Finance's remark, so they know why the money was not released.
     *
     * @param  list<array{id:int, label:string, amount:string}>  $claims
     */
    public function paymentBlocked(int $userId, array $claims, string $total, string $reason): void
    {
        $count = count($claims);
        $ids = implode(', ', array_map(fn ($c) => '#'.$c['id'], $claims));
        $what = $count === 1 ? 'claim '.$ids : $count.' claims ('.$ids.')';

        try {
            $this->notifications->create($userId, 'PAYOUT_BLOCKED', 'Claim Payment Blocked',
                "Finance has blocked the payment of your $what totalling RM $total. Reason: $reason");
        } catch (Throwable $e) {
            report($e);
        }

        try {
            $name = trim((string) User::query()->whereKey($userId)->value('full_name'));
            $lines = implode('<br>', array_map(fn ($c) => '<strong>#'.$c['id'].'</strong> '.e($c['label']).': RM '.e($c['amount']), $claims));

            $this->email->sendLater(
                $this->recipients->userEmail($userId),
                'Payment Blocked - Finance has blocked the payment of your claim.',
                $this->email->html(
                    self::MODULE,
                    'Payment Blocked by Finance',
                    e($name !== '' ? $name : 'Employee'),
                    'Your approved expense claim was not paid: Finance has blocked the payment. This is final, so this claim will not be paid.',
                    'Reason given by Finance:',
                    nl2br(e($reason)).'<br><br>'.$lines.'<br><strong>Total:</strong> RM '.e($total),
                    'View My Claims →',
                    $this->email->url('/claims'),
                    'If you have questions about this decision, please contact the Finance department.'
                )
            );
        } catch (Throwable $e) {
            report($e);
        }
    }
}
