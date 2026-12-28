<?php

namespace App\Services;

use App\Models\CashAdvanceSettlement;
use App\Models\Claim;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/*
 * Replaces: the notice and the two e-mails sent by controller/claim/ClaimController.java after a submission, and the claim
 * e-mail of ApprovalDAO.updateClaimStatus (decided(), called by ApprovalNotifier).
 * New (23 Dec 2026, on request): Finance is e-mailed when a claim is approved for payout (awaitingPayout) and the staff
 * member when Finance releases the payment (paidOut). All claim e-mails were reworded to read professionally then.
 * New (28 Dec 2026): a cash advance is transferred first and only its difference is settled afterwards, so Finance is also
 * e-mailed for an approved advance, and the staff member hears what their evidence came to (evidenceDecided).
 * E-mails go out after the response, as Java's thread does. Typed values are escaped (S19). A failed e-mail never undoes
 * the action that sent it.
 */
class ClaimNotifier
{
    private const MODULE = 'EXPENSE CLAIMS';

    public function __construct(
        private EmailService $email,
        private RecipientResolver $recipients,
        private NotificationService $notifications,
        private PayoutService $payouts,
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
            $type = $this->typeLabel($claimType);

            $this->email->sendLater(
                $userEmail,
                "Claim Submitted: $type (RM $amount)",
                $this->email->html(
                    self::MODULE,
                    'Your Expense Claim Has Been Submitted',
                    e($userName),
                    'Thank you for your submission. Your expense claim has been received and forwarded to your approver for review.',
                    'Claim Summary',
                    $this->rows(['Claim Type' => $type, 'Amount' => 'RM '.$amount, 'Status' => 'Pending Approval']),
                    'View My Claims →',
                    $this->email->url('/claims'),
                    'You will be notified by e-mail once a decision has been made on your claim.'
                )
            );

            $this->email->sendLater(
                $this->recipients->approverEmail((int) $user->id, $managerId),
                "Approval Required: Expense Claim from $userName",
                $this->email->html(
                    self::MODULE,
                    'Expense Claim Awaiting Your Approval',
                    'Approver',
                    e($userName).' has submitted an expense claim that requires your review. Please examine the supporting documents and approve or reject the claim in Glosev HRMS.',
                    'Claim Summary',
                    $this->rows(['Employee' => $userName, 'Claim Type' => $type, 'Amount' => 'RM '.$amount]),
                    'Review Claim →',
                    $this->email->url('/approvals'),
                    'This claim will remain pending until it has been reviewed.'
                )
            );
        } catch (Throwable $e) {
            report($e); // a failed message never fails the submission
        }
    }

    /**
     * The approver's decision, to the staff member (Java: ApprovalDAO.updateClaimStatus). Three cases: approved for payout,
     * a cash advance approved at stage 1 (receipts still needed), and rejected.
     */
    public function decided(int $userId, int $claimId, ?string $claimType, ?string $amount, bool $approved, bool $stageOne): void
    {
        $to = $this->recipients->userEmail($userId);
        if ($to === null) {
            return; // Java: no e-mail when the address cannot be resolved
        }

        $type = $this->typeLabel($claimType);
        $ref = $claimId > 0 ? ' #'.$claimId : '';
        $advance = $approved && $stageOne ? Claim::with('advance')->find($claimId) : null;
        $period = CashAdvanceSettlement::EVIDENCE_PERIOD[$advance?->advancePurpose() ?? CashAdvanceSettlement::PURCHASE];
        $details = fn (string $status) => $this->rows(array_filter([
            'Claim Reference' => $claimId > 0 ? '#'.$claimId : null,
            'Claim Type' => $type,
            'Purpose' => $advance?->advancePurposeLabel(),
            'Amount' => 'RM '.(ClaimService::money((string) $amount) ?? '0.00'),
            'Date of Use' => $advance?->effectiveProposedDate()?->format('d M Y'),
            'Receipts Due By' => $advance?->evidenceDueDate()?->format('d M Y'),
            'Status' => $status,
        ]));

        [$subject, $title, $body, $status, $footer] = match (true) {
            $approved && $stageOne => [
                "Cash Advance$ref Approved: Receipts Required",
                'Your Cash Advance Has Been Approved',
                "Your cash advance request has been approved and forwarded to the Finance Department, who will transfer the money to you before the date of use. Within $period after the date of use, please upload your receipts on the Claims page as one file, together with the actual amount you used.",
                'Approved - Receipts Required',
                'Receipts must be uploaded to complete this cash advance.',
            ],
            $approved => [
                "Claim$ref Approved: Awaiting Payment",
                'Your Expense Claim Has Been Approved',
                'We are pleased to inform you that your expense claim has been approved. It has been forwarded to the Finance Department for payment, and you will receive a further e-mail once the payment has been released.',
                'Approved - Awaiting Payout',
                'Approved claims are paid by the Finance Department in line with company reimbursement procedures.',
            ],
            default => [
                "Claim$ref Rejected",
                'Your Expense Claim Was Not Approved',
                'We regret to inform you that your expense claim has been rejected by your approver. If you would like further details, please contact your approver.',
                'Rejected',
                'You may submit a new claim if you have additional or corrected supporting documents.',
            ],
        };

        $this->email->sendLater($to, $subject, $this->email->html(
            self::MODULE, $title, e($this->name($userId)), $body, 'Claim Summary', $details($status),
            'View My Claims →', $this->email->url('/claims'), $footer,
        ));
    }

    /**
     * New (23 Dec 2026): a claim was approved and now waits for payout, so Finance is asked to release it. Sent only while
     * the claim still waits for Finance: AWAITING_PAYOUT, or a cash advance that was not transferred yet (28 Dec 2026).
     */
    public function awaitingPayout(int $claimId): void
    {
        try {
            $claim = Claim::query()->from('claims as c')
                ->join('users as u', 'c.user_id', '=', 'u.id')
                ->leftJoin('departments as d', 'u.department_id', '=', 'd.id')
                ->where('c.id', $claimId)
                ->selectRaw("c.*, u.full_name AS employee_name, COALESCE(d.name, 'Unassigned') AS department_name")
                ->first()?->load('advance');

            if (! $claim || (strcasecmp((string) $claim->status, 'AWAITING_PAYOUT') !== 0 && ! $claim->isAwaitingTransfer())) {
                return;
            }

            $name = trim((string) $claim->employee_name) !== '' ? trim($claim->employee_name) : 'Employee';

            $given = $this->rm((string) $claim->amount);
            $used = ['Advance Given' => $given, 'Actual Amount Used' => $this->rm((string) $claim->advance?->actual_amount)];
            $useDate = $claim->effectiveProposedDate()?->format('d M Y');

            [$subject, $title, $body, $amounts, $footer] = match (true) {
                $claim->isAwaitingTransfer() => [
                    "Transfer Required: Cash Advance #{$claim->id} for $name",
                    'Cash Advance Awaiting Transfer',
                    'A cash advance has been approved. Please transfer the money to the employee before the date of use and upload the bank slip through the Finance Payouts page in Glosev HRMS.',
                    ['Purpose' => $claim->advancePurposeLabel(), 'Amount' => $given, 'Date of Use' => $useDate ?? '-'],
                    'The employee uploads the receipt and the actual amount used afterwards. Only the difference is settled then.',
                ],
                $claim->isBalanceOwed() => [
                    "Balance to Recover: Cash Advance #{$claim->id} for $name",
                    'Cash Advance Balance to Recover',
                    'The receipt of a cash advance has been approved. The employee used less than the amount given, so the balance has to come back to the company. It is deducted automatically from their next approved claims, or you can record their repayment on the Finance Payouts page in Glosev HRMS.',
                    $used + ['Balance to Recover' => $this->rm(ltrim($claim->payoutAmount(), '-'))],
                    'The balance stays in the Finance Payouts list until it has been settled.',
                ],
                $claim->advanceDifference() !== null => [
                    "Payout Required: Cash Advance #{$claim->id} for $name",
                    'Cash Advance Difference Awaiting Payout',
                    'The receipt of a cash advance has been approved. The employee used more than the amount given, so the company owes them the difference. Please release it through the Finance Payouts page in Glosev HRMS.',
                    $used + ['Amount to Pay' => $this->rm($claim->payoutAmount())],
                    'The employee will be notified automatically once the payout has been processed.',
                ],
                default => [
                    "Payout Required: Claim #{$claim->id} for $name",
                    'New Claim Awaiting Payout',
                    'An expense claim has been approved and is now awaiting payout. Please review the claim and release the payment through the Finance Payouts page in Glosev HRMS.',
                    ['Amount' => $given],
                    'The employee will be notified automatically once the payout has been processed.',
                ],
            };

            $this->email->sendLater(
                $this->recipients->financeEmail(),
                $subject,
                $this->email->html(
                    'FINANCE PAYOUTS',
                    $title,
                    'Finance Team',
                    $body,
                    'Claim Details',
                    $this->rows([
                        'Claim Reference' => '#'.$claim->id,
                        'Employee' => $name,
                        'Department' => (string) $claim->department_name,
                        'Claim Type' => $claim->typeLabel(),
                        ...$amounts,
                        'Approved On' => now()->format('d M Y, h:i A'),
                    ]),
                    'Open Finance Payouts →',
                    $this->email->url('/finance/payouts'),
                    $footer
                )
            );
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * New (28 Dec 2026): the approver decided the evidence of a cash advance, which was already transferred.
     *
     * @param  string  $outcome  SETTLED, COMPANY_OWES, STAFF_OWES or RETURNED (ApprovalService::decideEvidence)
     */
    public function evidenceDecided(int $claimId, string $outcome): void
    {
        try {
            $claim = Claim::with('advance')->findOrFail($claimId);
            $given = $this->rm((string) $claim->amount);
            $used = $this->rm((string) $claim->advance?->actual_amount);
            $difference = $this->rm(ltrim((string) $claim->advanceDifference(), '-'));
            $due = $claim->evidenceDueDate()?->format('d M Y');

            [$type, $title, $result, $status, $footer] = match ($outcome) {
                'SETTLED' => ['CLAIM_APPROVED', 'Cash Advance Settled',
                    "You used exactly the $given that was given, so the advance is complete.", 'Completed',
                    'No further action is required.'],
                'COMPANY_OWES' => ['CLAIM_APPROVED', 'Cash Advance Receipt Approved',
                    "You used $used of the $given that was given, so Finance will pay you the difference of $difference.", 'Awaiting Payout',
                    'You will receive a further e-mail once the difference has been paid.'],
                'STAFF_OWES' => ['CLAIM_APPROVED', 'Cash Advance Receipt Approved',
                    "You used $used of the $given that was given. The balance of $difference will be deducted from your next approved claims, or you can return it to the Finance Department.", 'Balance to Return',
                    'If you return the balance by bank transfer, please send the proof of payment to the Finance Department.'],
                default => ['CLAIM_REJECTED', 'Cash Advance Receipt Not Accepted',
                    "Please upload the correct receipt and the actual amount used by $due.", 'Receipt Required Again',
                    'If you would like further details, please contact your approver.'],
            };
            $intro = "Your receipt for cash advance #$claimId ".($outcome === 'RETURNED' ? 'was not accepted.' : 'has been approved.');

            $this->notifications->create((int) $claim->user_id, $type, $title, $intro.' '.$result);
            $this->email->sendLater(
                $this->recipients->userEmail((int) $claim->user_id),
                "$title: #$claimId",
                $this->email->html(
                    self::MODULE, $title, e($this->name((int) $claim->user_id)), $intro.' '.$result, 'Claim Summary',
                    $this->rows(array_filter([
                        'Claim Reference' => '#'.$claimId,
                        'Purpose' => $claim->advancePurposeLabel(),
                        'Advance Given' => $given,
                        'Actual Amount Used' => $outcome === 'RETURNED' ? null : $used,
                        'Status' => $status,
                    ])),
                    'View My Claims →', $this->email->url('/claims'), $footer,
                )
            );
        } catch (Throwable $e) {
            report($e); // a failed message never undoes the decision
        }
    }

    /** New (23 Dec 2026): Finance released the payment, so the staff member is told the claims are complete. */
    public function paidOut(int $transactionId): void
    {
        try {
            $payout = DB::table('payout_transactions')->where('id', $transactionId)->first();
            $claims = $this->payouts->claimsForTransaction($transactionId);

            if (! $payout || $claims->isEmpty() || ! ($to = $this->recipients->userEmail((int) $payout->staff_id))) {
                return;
            }

            $count = $claims->count();
            $total = (string) $payout->total_amount;
            $lines = $claims->map(fn (Claim $c) => '#'.$c->id.' - '.e($c->typeLabel()).match (true) {
                (bool) $c->is_transfer || $c->advanceDifference() === null => '',
                bccomp((string) $c->paid_amount, '0', 2) < 0 => ' (balance returned)',
                default => ' (difference)',
            }.': '.$this->rm((string) $c->paid_amount))->implode('<br>');
            // An advance that was transferred now is not complete: its receipt is still to come.
            $transfers = $claims->filter(fn (Claim $c) => (bool) $c->is_transfer);
            $receipts = $transfers->map(fn (Claim $c) => 'Cash advance #'.$c->id.': please upload your receipts as one file, with the actual amount used, by '
                .$c->evidenceDueDate()?->format('d M Y').'.')->implode('<br>');
            $first = '#'.$claims->first()->id;
            $proof = 'The proof of payment is available on each completed claim in Glosev HRMS. For any questions regarding this payment, please contact the Finance Department.';

            [$subject, $title, $body, $label, $footer] = match (bccomp($total, '0', 2)) {
                -1 => [
                    'Repayment Recorded: '.($count === 1 ? 'Cash Advance '.$first : "$count Claims"),
                    'Your Repayment Has Been Recorded',
                    'The Finance Department has received your repayment. '.($count === 1 ? 'The cash advance is' : 'The claims listed below are').' now marked as Completed.',
                    'Total Returned',
                    'For any questions regarding this repayment, please contact the Finance Department.',
                ],
                0 => [
                    "Claims Settled: $count Claims Completed",
                    'Your Claims Have Been Settled',
                    'Your approved claims cover the balance of your cash advance exactly, so there is nothing left to pay or to return.',
                    'Total',
                    'For any questions regarding this settlement, please contact the Finance Department.',
                ],
                default => [
                    match (true) {
                        $transfers->isNotEmpty() => 'Payment Released: '.($count === 1 ? 'Cash Advance '.$first : "$count Claims"),
                        $count === 1 => 'Payment Released: Claim '.$first.' Completed',
                        default => "Payment Released: $count Claims Completed",
                    },
                    $count === 1 && $transfers->isNotEmpty() ? 'Your Cash Advance Has Been Transferred' : 'Your Claim Payment Has Been Released',
                    'We are pleased to confirm that the Finance Department has released the payment for your approved '
                        .match (true) {
                            $count === 1 && $transfers->isNotEmpty() => 'cash advance.',
                            $transfers->isNotEmpty() => 'claims listed below.',
                            $count === 1 => 'expense claim. The claim is now marked as Completed.',
                            default => 'expense claims. The claims listed below are now marked as Completed.',
                        },
                    'Total Paid',
                    $transfers->isNotEmpty() ? 'The proof of payment is available on your claim in Glosev HRMS. Receipts that are not uploaded in time are flagged.' : $proof,
                ],
            };

            $this->email->sendLater(
                $to,
                $subject,
                $this->email->html(
                    self::MODULE,
                    $title,
                    e($this->name((int) $payout->staff_id)),
                    $body,
                    'Payment Summary',
                    $this->rows([
                        'Payout Reference' => '#'.$payout->id,
                        'Date Released' => Carbon::parse($payout->created_at)->format('d M Y'),
                    ]).'<br><strong>'.($count === 1 ? 'Claim' : 'Claims').':</strong><br>'.$lines
                        .'<br><br><strong>'.$label.':</strong> '.$this->rm(bccomp($total, '0', 2) < 0 ? ltrim($total, '-') : $total)
                        .($receipts === '' ? '' : '<br><br><strong>Next step:</strong><br>'.$receipts),
                    'View My Claims →',
                    $this->email->url('/claims'),
                    $footer
                )
            );
        } catch (Throwable $e) {
            report($e);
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
            $lines = implode('<br>', array_map(fn ($c) => '#'.$c['id'].' - '.e($c['label']).': RM '.e($c['amount']), $claims));

            $this->email->sendLater(
                $this->recipients->userEmail($userId),
                $count === 1 ? 'Payment Blocked: Claim '.$ids : "Payment Blocked: $count Claims",
                $this->email->html(
                    self::MODULE,
                    'Your Claim Payment Has Been Blocked',
                    e($this->name($userId)),
                    'We regret to inform you that the Finance Department has blocked the payment of your approved expense '
                        .($count === 1 ? 'claim' : 'claims').'. This decision is final, and the '
                        .($count === 1 ? 'claim' : 'claims').' listed below will not be paid.',
                    'Reason Provided by Finance',
                    nl2br(e($reason)).'<br><br><strong>'.($count === 1 ? 'Claim' : 'Claims').':</strong><br>'.$lines
                        .'<br><br><strong>Total:</strong> RM '.e($total),
                    'View My Claims →',
                    $this->email->url('/claims'),
                    'If you have any questions regarding this decision, please contact the Finance Department.'
                )
            );
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function rm(string $amount): string
    {
        $amount = ClaimService::money($amount) ?? '0.00';

        return str_starts_with($amount, '-') ? '-RM '.substr($amount, 1) : 'RM '.$amount;
    }

    /** Label/value lines for the e-mail's details box; values are escaped. */
    private function rows(array $pairs): string
    {
        return implode('<br>', array_map(fn ($label, $value) => '<strong>'.$label.':</strong> '.e((string) $value), array_keys($pairs), $pairs));
    }

    /** The type as the claims page shows it (e.g. "Mileage Claim"), not the stored code. */
    private function typeLabel(?string $claimType): string
    {
        return (new Claim)->forceFill(['claim_type' => (string) $claimType])->typeLabel();
    }

    private function name(int $userId): string
    {
        $name = trim((string) User::query()->whereKey($userId)->value('full_name'));

        return $name !== '' ? $name : 'Employee';
    }
}
