<?php

namespace App\Services;

use App\Models\CashAdvanceSettlement;
use App\Models\Claim;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Throwable;

/*
 * Replaces: hrms-java/.../util/CashAdvanceScheduler.java. Each row is claimed by an UPDATE before
 * anything is sent, so a second run does nothing twice. Typed values are escaped (S19).
 * Changed on request (28 Dec 2026): the reminder goes to Finance for every advance that still has to be transferred, and
 * an advance is flagged as soon as its deadline has passed (48 hours or 2 weeks after the date of use, by its purpose),
 * with one e-mail. Java sent three weekly warnings first.
 */
class CashAdvanceService
{
    public function __construct(
        private EmailService $email,
        private RecipientResolver $recipients,
        private NotificationService $notifications,
    ) {}

    public function run(): void
    {
        $this->safely(fn () => $this->alertFinance());
        $this->safely(fn () => $this->flagMissingReceipts());
    }

    /** From two days before the advance is to be used, once, while Finance has not transferred it. */
    private function alertFinance(): void
    {
        $claims = $this->openAdvances()->where('transfer_notified', 0)
            ->whereRaw('COALESCE(proposed_date, purchase_date) <= DATE_ADD(CURRENT_DATE, INTERVAL 2 DAY)')->get()
            ->filter(fn (Claim $claim) => $claim->isAwaitingTransfer());

        foreach ($claims as $claim) {
            $this->safely(function () use ($claim) {
                if (DB::update('UPDATE claims SET transfer_notified = 1 WHERE id = ? AND transfer_notified = 0', [$claim->id]) === 0) {
                    return;
                }

                $user = User::query()->find($claim->user_id);
                $name = $user?->full_name ?? 'Staff';
                $date = $claim->effectiveProposedDate()?->format('Y-m-d');
                $subject = "Action Required: Cash Advance for $name requires transfer by $date.";

                $this->email->send($this->recipients->financeEmail(), $subject, $this->email->html(
                    'FINANCE & CLAIMS', 'Action Required: Upcoming Cash Advance Transfer', 'Finance Department', e($subject),
                    'Cash Advance Transfer Details:',
                    '<strong>Employee:</strong> '.e($name)." (ID: #{$claim->user_id})<br>"
                        .'<strong>Department:</strong> '.e(DB::table('departments')->where('id', $user?->department_id)->value('name') ?? 'General').'<br>'
                        ."<strong>Approved Amount:</strong> RM {$this->amount($claim)}<br>"
                        ."<strong>Proposed Date of Use:</strong> $date<br>"
                        ."<strong>Purpose:</strong> {$claim->advancePurposeLabel()}<br>"
                        .'<strong>Remarks:</strong> '.e($claim->remarks ?? '-'),
                    'Open Finance Payouts →', $this->email->url('finance/payouts'),
                    'This cash advance is waiting in the Finance Payouts list.'
                ));

                $this->audit($claim, 'FINANCE_TRANSFER_ALERT',
                    "Dispatched Finance transfer alert for Cash Advance #{$claim->id} ($name, RM {$claim->amount}, Proposed Date: $date).");
            });
        }
    }

    /**
     * The deadline has passed and there is no receipt: INCOMPLETE at once. The receipt can still be uploaded afterwards;
     * escalation_level 3 then keeps the late receipt in the performance figures, as in Java.
     */
    private function flagMissingReceipts(): void
    {
        $claims = $this->openAdvances()->whereRaw("(receipt_url IS NULL OR TRIM(receipt_url) = '')")->get()
            ->filter(fn (Claim $claim) => ! $claim->isAwaitingTransfer() && $claim->evidenceDueDate() !== null && today()->gt($claim->evidenceDueDate()));

        foreach ($claims as $claim) {
            $this->safely(fn () => $this->flag($claim));
        }
    }

    private function flag(Claim $claim): void
    {
        $due = $claim->evidenceDueDate()->format('Y-m-d');
        $useDate = $claim->effectiveProposedDate()->format('Y-m-d');
        $period = CashAdvanceSettlement::EVIDENCE_PERIOD[$claim->advancePurpose()];
        $note = "System Auto-Flagged INCOMPLETE: Cash Advance receipt not uploaded by $due.";

        $changed = DB::update(
            "UPDATE claims SET status = 'INCOMPLETE', performance_penalty = 1, escalation_level = 3, last_escalation_date = CURRENT_DATE, "
            ."remarks = IF(remarks IS NULL OR TRIM(remarks) = '', ?, CONCAT(remarks, ' [', ?, ']')) "
            ."WHERE id = ? AND status = 'APPROVED' AND (receipt_url IS NULL OR TRIM(receipt_url) = '')",
            [$note, $note, $claim->id]
        );
        if ($changed === 0) {
            return;
        }

        $user = User::query()->find($claim->user_id);
        $amount = $this->amount($claim);
        $title = 'Cash Advance Flagged: Receipt Not Uploaded in Time';
        $to = trim((string) $user?->email) !== '' ? trim($user->email) : $this->recipients->userEmail((int) $claim->user_id);

        $this->email->send($to, "Notice: Cash Advance #{$claim->id} Flagged as INCOMPLETE", $this->email->html(
            'EXPENSE CLAIMS COMPLIANCE', $title, e($user?->full_name ?? 'Employee'),
            "The receipt for your cash advance was due by $due ($period after the date of use) and has not been uploaded, so the advance is now flagged as INCOMPLETE. "
                .'You can still upload the receipt, together with the actual amount used. Please do so as soon as possible.',
            'Compliance & Analytics Penalty Notice:',
            "<strong>Cash Advance ID:</strong> #{$claim->id}<br><strong>Amount:</strong> RM $amount<br>"
                ."<strong>Purpose:</strong> {$claim->advancePurposeLabel()}<br>"
                ."<strong>Proposed Use Date:</strong> $useDate<br><strong>Receipt Due By:</strong> $due<br>"
                .'<strong>New Status:</strong> INCOMPLETE<br>'
                .'<strong>Impact:</strong> Recorded as a negative claim performance metric in the AI Analytics engine.',
            'Upload Receipt Now →', $this->email->url('claims'), 'Please contact the Finance Department if you have any questions.'
        ));

        $this->notifications->create((int) $claim->user_id, 'CASH_ADV_INCOMPLETE_PENALTY', $title,
            "Your Cash Advance (#{$claim->id} for RM $amount) is flagged INCOMPLETE: its receipt was due by $due. Please upload it with the actual amount used.");
        $this->audit($claim, 'CASH_ADV_PERMANENT_INCOMPLETE',
            "Cash Advance #{$claim->id} set to status='INCOMPLETE' and performance_penalty=1: receipt not uploaded by $due ({$claim->advancePurposeLabel()}, $period).");
    }

    private function openAdvances(): Builder
    {
        return Claim::query()->with('advance')->whereIn('claim_type', ['ADVANCE', 'CASH_ADV'])->where('status', 'APPROVED')->orderBy('id');
    }

    private function amount(Claim $claim): string
    {
        return ClaimService::money((string) $claim->amount) ?? '0.00';
    }

    private function audit(Claim $claim, string $action, string $details): void
    {
        $this->safely(fn () => DB::table('audit_logs')->insert([
            'entity_type' => 'CLAIM', 'entity_id' => $claim->id, 'action' => $action,
            'user_id' => $claim->user_id, 'performed_by' => 'SYSTEM', 'details' => $details,
        ]));
    }

    private function safely(callable $callback): void
    {
        try {
            $callback();
        } catch (Throwable $e) {
            report($e); // one failure never stops the other rows
        }
    }
}
