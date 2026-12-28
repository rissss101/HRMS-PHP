<?php

namespace App\Services;

use App\Models\Claim;
use Illuminate\Support\Facades\DB;
use Throwable;

/*
 * New on request (28 Dec 2026), no Java original: when an admin amends a leave or a claim, the staff member's HOD is e-mailed
 * so they know what happened, the staff member is told too, and the admins get their security log (AdminActionNotifier).
 * "HOD" is whoever decides that person's requests (ApproverRules): the supervisor, for staff without one the CEO, and for
 * the CEO the HR Admin. The e-mails show the old and the new values; the record itself only keeps the new ones, so
 * AdminApprovalService also writes both to audit_logs.
 */
class AmendmentNotifier
{
    public function __construct(
        private EmailService $email,
        private RecipientResolver $recipients,
        private NotificationService $notifications,
        private ApproverRules $rules,
        private AdminActionNotifier $admins,
    ) {}

    /** @param object $before the leave_requests row before the amendment */
    public function leave(object $before, string $reason, ?LeaveSplit $split): void
    {
        $this->safely(function () use ($before, $reason, $split) {
            $after = DB::selectOne('SELECT * FROM leave_requests WHERE id = ?', [$before->id]);
            $this->amended('Leave', (int) $before->id, (int) $before->user_id, [
                'Leave Type' => [self::leaveType($before->leave_type), self::leaveType($after->leave_type)],
                'Start Date' => [AdminActionNotifier::date($before->start_date), AdminActionNotifier::date($after->start_date)],
                'End Date' => [AdminActionNotifier::date($before->end_date), AdminActionNotifier::date($after->end_date)],
                'Days' => [Balance::days((float) $before->total_days), Balance::days((float) $after->total_days)],
                'Remarks' => [$before->remarks, $after->remarks],
                'Moved to Unpaid Leave' => $split?->describe(),
            ], $reason, '/leave');

            if ($split === null) { // a split has its own notice (AdminApprovalService)
                $this->notifications->create((int) $before->user_id, 'LEAVE_AMENDED', 'Leave amended',
                    "Your leave #{$before->id} was amended by an administrator. Reason: ".trim($reason));
            }
        });
    }

    /** @param object $before the claims row before the amendment */
    public function claim(object $before, string $reason): void
    {
        $this->safely(function () use ($before, $reason) {
            $after = DB::selectOne('SELECT * FROM claims WHERE id = ?', [$before->id]);
            $this->amended('Claim', (int) $before->id, (int) $before->user_id, [
                'Claim Type' => [self::claimType($before->claim_type), self::claimType($after->claim_type)],
                'Amount' => ['RM '.$before->amount, 'RM '.$after->amount],
                'Claim Date' => [AdminActionNotifier::date($before->purchase_date), AdminActionNotifier::date($after->purchase_date)],
                'Remarks' => [$before->remarks, $after->remarks],
            ], $reason, '/claims');

            $this->notifications->create((int) $before->user_id, 'CLAIM_AMENDED', 'Claim amended',
                "Your claim #{$before->id} was amended by an administrator. Reason: ".trim($reason));
        });
    }

    private function amended(string $kind, int $id, int $userId, array $changes, string $reason, string $page): void
    {
        $staff = DB::selectOne('SELECT id, full_name, email FROM users WHERE id = ?', [$userId]);
        $name = AdminActionNotifier::name($staff);
        $lower = strtolower($kind);
        $rows = [$kind.' Reference' => '#'.$id] + $changes + ['Reason for Amendment' => trim($reason)];
        $byWhom = ['Amended By' => $this->admins->actorLabel(), 'Date and Time' => now()->format('d M Y, h:i A')];

        $this->toHod($userId, "Security Log: $kind #$id of $name Was Amended", "Approved $kind Amended",
            '<strong>'.e($this->admins->actorLabel()).'</strong> has amended the approved '.$lower.' of <strong>'.e($name).'</strong>'
                .($this->rules->approverUserId($userId) !== null ? ', a member of your team.' : '.'),
            $this->email->rows(['Staff' => $name] + $byWhom + $rows));

        $this->email->sendLater($staff?->email, "Your $kind #$id Has Been Amended", $this->email->html(
            "$kind MANAGEMENT", "Your $kind Has Been Amended", e($name),
            "An administrator has amended your approved $lower. The old and new details are shown below.",
            'Amendment Details', $this->email->rows($byWhom + $rows), "View My $kind".($kind === 'Claim' ? 's' : '').' →', e($this->email->url($page)),
            'If you think this is a mistake, please contact the HR Admin.'
        ));

        $this->admins->done("Approved $kind Amended", "$name (#$id)", "An approved $lower was amended in the admin portal. The staff member and their HOD were told by e-mail.",
            ['Staff' => $name] + $rows);
    }

    /**
     * A change of the public holidays was applied to existing leave (HolidayManagementService::recalculate). One e-mail per
     * HOD with all of their staff. The staff members get an in-app notice there.
     *
     * @param  list<array{id: int, userId: int, type: string, start: string, end: string, old: float, new: float, status: string}>  $changes
     */
    public function leaveDaysRecalculated(array $changes): void
    {
        $this->safely(function () use ($changes) {
            if ($changes === []) {
                return;
            }
            $names = DB::table('users')->whereIn('id', array_column($changes, 'userId'))->get(['id', 'full_name', 'email'])->keyBy('id');
            $lines = [];
            $byHod = [];
            foreach ($changes as $c) {
                $label = AdminActionNotifier::name($names[$c['userId']] ?? null)." (leave #{$c['id']})";
                $text = self::leaveType($c['type']).', '.AdminActionNotifier::date($c['start']).' to '.AdminActionNotifier::date($c['end']).', '
                    .ucwords(strtolower(str_replace('_', ' ', $c['status']))).': ';
                $lines[$label] = [$text.Balance::days($c['old']).' day(s)', Balance::days($c['new']).' day(s)'];
                $byHod[(int) $this->rules->approverUserId($c['userId'])][] = $label;
            }

            foreach ($byHod as $labels) {
                $first = array_search($labels[0], array_keys($lines), true);
                $this->toHod($changes[$first]['userId'], 'Security Log: Leave Days Changed by a Public Holiday Update', 'Leave Days Recalculated',
                    'The public holidays were changed and <strong>'.e($this->admins->actorLabel()).'</strong> recalculated the leave below.',
                    $this->email->rows(['Date and Time' => now()->format('d M Y, h:i A')] + array_intersect_key($lines, array_flip($labels))));
            }
            $this->admins->done('Leave Days Recalculated', count($changes).' request(s)',
                'Leave was recalculated after a change of the public holidays. The HODs of the staff were told by e-mail.', $lines, 'leave');
        });
    }

    /** To the person who decides this staff member's requests. The admins' own security log already covers a request HR Admin decides. */
    private function toHod(int $userId, string $subject, string $title, string $text, string $details): void
    {
        $hod = $this->rules->approverUserId($userId);
        if ($hod === null && $this->recipients->adminEmails(false) !== []) {
            return;
        }
        $to = $hod !== null ? DB::selectOne('SELECT full_name, email FROM users WHERE id = ?', [$hod]) : null;

        $this->email->sendLater(
            $to !== null ? $to->email : $this->recipients->approverEmail($userId, null),
            preg_replace('/\s+/', ' ', $subject),
            $this->email->html(
                'SECURITY LOG', $title, $to !== null ? e(AdminActionNotifier::name($to)) : 'HR Admin',
                $text.' This e-mail is for your record. You do not need to approve anything.', 'What Changed', $details,
                $hod !== null ? 'View My Team →' : 'Open the Admin Portal →', e($this->email->url($hod !== null ? '/team' : '/admin/dashboard')),
                'If you did not expect this change, please contact the HR Admin.'
            )
        );
    }

    /** "Annual Leave", whatever spelling the record uses. */
    public static function leaveType(?string $type): string
    {
        try {
            return LeaveBalanceService::LABELS[app(LeaveBalanceService::class)->normalize($type)];
        } catch (Throwable) {
            return (string) $type;
        }
    }

    public static function claimType(?string $type): string
    {
        return (new Claim)->forceFill(['claim_type' => $type])->typeLabel();
    }

    /** A failed message never undoes the amendment. */
    private function safely(callable $work): void
    {
        try {
            $work();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
