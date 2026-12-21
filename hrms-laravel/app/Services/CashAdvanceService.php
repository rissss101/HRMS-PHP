<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/*
 * Replaces: hrms-java/.../util/CashAdvanceScheduler.java. Each row is claimed by an UPDATE before
 * anything is sent, so a second run does nothing twice. Typed values are escaped (S19).
 */
class CashAdvanceService
{
    private const DATE = 'COALESCE(c.proposed_date, c.purchase_date)';

    public function __construct(
        private EmailService $email,
        private RecipientResolver $recipients,
        private NotificationService $notifications,
    ) {}

    public function run(): void
    {
        $this->safely(fn () => $this->alertFinance());
        $this->safely(fn () => $this->escalateMissingReceipts());
    }

    /** Two days before the advance is to be used. */
    private function alertFinance(): void
    {
        $rows = DB::select(
            'SELECT c.id, c.user_id, c.amount, c.remarks, '.self::DATE.' AS use_date, u.full_name, d.name AS department_name '
            .'FROM claims c JOIN users u ON c.user_id = u.id LEFT JOIN departments d ON u.department_id = d.id '
            ."WHERE c.claim_type IN ('ADVANCE', 'CASH_ADV') AND c.status IN ('APPROVED', 'INCOMPLETE') "
            .'AND '.self::DATE.' = DATE_ADD(CURRENT_DATE, INTERVAL 2 DAY) AND c.transfer_notified = 0'
        );

        $finance = $this->recipients->hrEmail(); // Java sends the "finance" alert to the HR address

        foreach ($rows as $row) {
            $this->safely(function () use ($row, $finance) {
                if (DB::update('UPDATE claims SET transfer_notified = 1 WHERE id = ? AND transfer_notified = 0', [$row->id]) === 0) {
                    return;
                }

                $name = $row->full_name ?? 'Staff';
                $subject = "Action Required: Cash Advance for $name requires transfer by {$row->use_date}.";
                $amount = number_format((float) $row->amount, 2, '.', '');

                $this->email->send($finance, $subject, $this->email->html(
                    'FINANCE & CLAIMS', 'Action Required: Upcoming Cash Advance Transfer', 'Finance Department', e($subject),
                    'Cash Advance Transfer Details (T-Minus 2 Days):',
                    '<strong>Employee:</strong> '.e($name)." (ID: #{$row->user_id})<br>"
                        .'<strong>Department:</strong> '.e($row->department_name ?? 'General').'<br>'
                        ."<strong>Approved Amount:</strong> RM $amount<br>"
                        ."<strong>Proposed Date of Use:</strong> {$row->use_date}<br>"
                        .'<strong>Purpose / Remarks:</strong> '.e($row->remarks ?? '-'),
                    'View Pending Transfers →', $this->email->url('admin/approvals?category=transfers'),
                    'This record has been queued in the Pending Transfer tab on the Finance / Admin dashboard.'
                ));

                $this->audit($row, 'FINANCE_TRANSFER_ALERT',
                    "Dispatched T-2 Finance transfer alert for Cash Advance #{$row->id} ($name, RM {$row->amount}, Proposed Date: {$row->use_date}).");
            });
        }
    }

    /** No receipt more than 2 days after the date of use: warnings a week apart, then INCOMPLETE. */
    private function escalateMissingReceipts(): void
    {
        $rows = DB::select(
            'SELECT c.id, c.user_id, c.amount, '.self::DATE.' AS use_date, c.escalation_level, c.last_escalation_date, '
            .'u.full_name, u.email FROM claims c JOIN users u ON c.user_id = u.id '
            ."WHERE c.claim_type IN ('ADVANCE', 'CASH_ADV') AND (c.receipt_url IS NULL OR TRIM(c.receipt_url) = '') "
            .'AND '.self::DATE.' IS NOT NULL AND CURRENT_DATE > DATE_ADD('.self::DATE.', INTERVAL 2 DAY) '
            ."AND c.status NOT IN ('INCOMPLETE', 'COMPLETED', 'REJECTED', 'EXPIRED', 'PENDING_VERIFICATION')"
        );

        foreach ($rows as $row) {
            $this->safely(fn () => $this->escalate($row));
        }
    }

    private function escalate(object $row): void
    {
        $level = (int) $row->escalation_level;
        $waited = $row->last_escalation_date === null ? 999
            : (int) CarbonImmutable::parse($row->last_escalation_date)->diffInDays(CarbonImmutable::today());

        if ($level !== 0 && $waited < 7) {
            return;
        }

        $amount = number_format((float) $row->amount, 2, '.', '');

        if ($level >= 3) {
            $note = 'System Auto-Flagged INCOMPLETE: Missing Cash Advance receipt after 3-week escalation window.';
            $changed = DB::update(
                "UPDATE claims SET status = 'INCOMPLETE', performance_penalty = 1, last_escalation_date = CURRENT_DATE, "
                ."remarks = IF(remarks IS NULL OR TRIM(remarks) = '', ?, CONCAT(remarks, ' [', ?, ']')) "
                ."WHERE id = ? AND status <> 'INCOMPLETE'",
                [$note, $note, $row->id]
            );

            if ($changed === 0) {
                return;
            }

            $this->warn($row, 'Notice: Cash Advance Permanently Flagged as INCOMPLETE', 'EXPENSE CLAIMS COMPLIANCE',
                'Notice: Cash Advance Permanently Flagged as INCOMPLETE',
                "Because no official receipt was uploaded following 3 weekly escalation warnings for your Cash Advance (Proposed Use Date: {$row->use_date}), your record has been permanently flagged as INCOMPLETE.",
                'Compliance & Analytics Penalty Notice:',
                "<strong>Cash Advance ID:</strong> #{$row->id}<br><strong>Amount:</strong> RM $amount<br>"
                    ."<strong>Proposed Use Date:</strong> {$row->use_date}<br>"
                    .'<strong>New Status:</strong> INCOMPLETE (Permanent Compliance Flag)<br>'
                    .'<strong>Impact:</strong> Recorded as a negative claim performance metric in the AI Analytics engine.',
                'View My Claims →', 'Please contact Finance and Human Resources immediately regarding payroll reconciliation.');

            $this->notifications->create((int) $row->user_id, 'CASH_ADV_INCOMPLETE_PENALTY', 'Cash Advance Permanently Flagged Incomplete',
                "Your Cash Advance (#{$row->id} for RM $amount) has been permanently marked INCOMPLETE after 3 weeks without a receipt.");
            $this->audit($row, 'CASH_ADV_PERMANENT_INCOMPLETE',
                "Cash Advance #{$row->id} permanently set to status='INCOMPLETE' and performance_penalty=1 after 3-week receipt escalation window.");

            return;
        }

        $next = $level + 1;
        $changed = DB::update(
            'UPDATE claims SET escalation_level = ?, last_escalation_date = CURRENT_DATE WHERE id = ? AND escalation_level = ?',
            [$next, $row->id, $level]
        );

        if ($changed === 0) {
            return;
        }

        $details = fn (string $label, string $last) => "<strong>Cash Advance ID:</strong> #{$row->id}<br><strong>Amount:</strong> RM $amount<br>"
            ."<strong>Proposed Use Date:</strong> {$row->use_date}<br><strong>Escalation Level:</strong> $label<br>$last";

        [$subject, $title, $body, $calloutTitle, $callout, $button, $footer, $noticeTitle, $notice, $auditText] = match ($next) {
            1 => [
                'Warning 1: Missing Cash Advance Receipt (48-Hour Window Expired)',
                'Warning 1: Cash Advance Receipt Overdue',
                "The mandatory 48-hour post-use window to upload your official receipt for your Cash Advance (Proposed Use Date: {$row->use_date}) has expired.",
                'Escalation Notice (Warning 1 of 3):',
                $details('Level 1 (First Warning)', '<strong>Action Required:</strong> Please upload your official receipt immediately to reconcile this advance.'),
                'Upload Receipt Now →',
                'Failure to reconcile this Cash Advance within the 3-week escalation window will permanently flag your record as INCOMPLETE in staff performance analytics.',
                'Warning 1: Cash Advance Receipt Overdue',
                "Your Cash Advance (#{$row->id} for RM $amount, use date {$row->use_date}) is missing its receipt after 48 hours. Please upload immediately.",
                "Warning Email 1 dispatched for Cash Advance #{$row->id} (48h post-use receipt missed). Escalation level set to 1.",
            ],
            2 => [
                'Warning 2: Overdue Cash Advance Receipt (2nd Escalation Notice)',
                'Warning 2: Cash Advance Receipt Still Missing',
                "It has been 7 days since our first warning regarding your unreconciled Cash Advance (Proposed Use Date: {$row->use_date}). No receipt has been uploaded.",
                'Escalation Notice (Warning 2 of 3):',
                $details('Level 2 (Second Warning)', '<strong>Action Required:</strong> Upload your receipt immediately.'),
                'Upload Receipt Now →',
                'You have 14 days remaining before this Cash Advance is permanently flagged as INCOMPLETE.',
                'Warning 2: Cash Advance Receipt Still Missing',
                "Second warning: Your Cash Advance (#{$row->id} for RM $amount) receipt is still overdue after 1 week.",
                "Warning Email 2 dispatched for Cash Advance #{$row->id} (7 days after Warning 1). Escalation level set to 2.",
            ],
            default => [
                'FINAL WARNING (Warning 3): Cash Advance Receipt Overdue',
                'Final Warning: Cash Advance Receipt Overdue',
                "This is your 3rd and FINAL warning regarding your unreconciled Cash Advance (Proposed Use Date: {$row->use_date}). If no receipt is uploaded within 7 days, this advance will be permanently flagged as INCOMPLETE.",
                'Final Escalation Notice (Warning 3 of 3):',
                $details('Level 3 (Final Warning)', '<strong>Deadline:</strong> 7 days remaining before permanent INCOMPLETE status and AI Analytics performance penalty.'),
                'Upload Receipt Immediately →',
                'This final warning has been logged in the compliance audit system.',
                'FINAL WARNING: Cash Advance Receipt Overdue',
                "Final warning (3/3): Upload receipt for Cash Advance #{$row->id} (RM $amount) within 7 days to avoid permanent INCOMPLETE status.",
                "Final Warning Email 3 dispatched for Cash Advance #{$row->id} (7 days after Warning 2). Escalation level set to 3.",
            ],
        };

        $this->warn($row, $subject, 'EXPENSE CLAIMS ESCALATION', $title, $body, $calloutTitle, $callout, $button, $footer);
        $this->notifications->create((int) $row->user_id, "CASH_ADV_WARNING_$next", $noticeTitle, $notice);
        $this->audit($row, "CASH_ADV_ESCALATION_L$next", $auditText);
    }

    private function warn(object $row, string $subject, string $module, string $title, string $body, string $calloutTitle, string $callout, string $button, string $footer): void
    {
        $to = trim((string) $row->email) !== '' ? trim($row->email) : $this->recipients->userEmail((int) $row->user_id);

        $this->email->send($to, $subject, $this->email->html(
            $module, $title, e($row->full_name ?? 'Employee'), $body, $calloutTitle, $callout, $button, $this->email->url('Claims'), $footer
        ));
    }

    private function audit(object $row, string $action, string $details): void
    {
        $this->safely(fn () => DB::table('audit_logs')->insert([
            'entity_type' => 'CLAIM', 'entity_id' => $row->id, 'action' => $action,
            'user_id' => $row->user_id, 'performed_by' => 'SYSTEM', 'details' => $details,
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
