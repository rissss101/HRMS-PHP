<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

/*
 * New on request (28 Dec 2026), no Java original: every action in the admin portal is e-mailed at once to the admins, as a
 * security log. The Superadmins and the HR Admins each get their own version: another subject, another text for an action done
 * with their own kind of account, and a button to a page they can open. So one person who holds both accounts, with one
 * address, can tell them apart. The addresses are the ones the admins saved on My Profile (RecipientResolver::adminEmails).
 *
 * Bank account and statutory numbers are never put in these e-mails. A failed e-mail never undoes the action.
 */
class AdminActionNotifier
{
    /** Where the button leads: [Superadmin address, label, HR Admin address, label]. */
    private const PAGES = [
        'amendments' => ['/admin/audit-amendments', 'Open Audit & Amendments', '/admin/approvals', 'Open Executive Approvals'],
        'users' => ['/admin/users', 'Open User Management', '/admin/users', 'Open Employee Directory'],
        'leave' => ['/admin/manage-leave', 'Open Manage Leave', '/admin/dashboard', 'Open the Admin Portal'],
        'payslips' => ['/UploadPayslips', 'Open Payslips', '/UploadPayslips', 'Open Upload Payslips'],
        'profile' => ['/admin/profile', 'Open My Profile', '/admin/profile', 'Open My Profile'],
    ];

    public function __construct(
        private EmailService $email,
        private RecipientResolver $recipients,
        private AdminContext $admins,
    ) {}

    /**
     * @param  string  $title  what happened, e.g. "Approved Leave Amended"
     * @param  string  $about  added to the subject, e.g. the staff member's name; may be empty
     * @param  string  $text  one plain sentence about it
     * @param  array  $details  see EmailService::rows()
     * @param  string  $page  a key of PAGES
     */
    public function done(string $title, string $about, string $text, array $details, string $page = 'amendments'): void
    {
        $this->safely(function () use ($title, $about, $text, $details, $page) {
            [$name, $bySuperadmin] = $this->actor();
            $details = ['Done By' => self::label($name, $bySuperadmin), 'Date and Time' => now()->format('d M Y, h:i A')] + $details;

            foreach ([true, false] as $superadmin) {
                $to = $this->recipients->adminEmails($superadmin);
                if ($to === []) {
                    continue;
                }
                $role = self::role($superadmin);
                $note = $superadmin === $bySuperadmin
                    ? "This was done with a <strong>$role</strong> account, the same kind as yours. If you do not recognise it, change your password in My Profile straight away."
                    : 'This was done by the <strong>'.self::role($bySuperadmin)."</strong>. It is sent to you as $role for your record.";
                [$path, $button] = array_slice(self::PAGES[$page], $superadmin ? 0 : 2, 2);

                $this->email->sendLater(
                    implode(', ', $to),
                    preg_replace('/\s+/', ' ', "[$role] $title".($about !== '' ? ": $about" : '')),
                    $this->email->html(
                        "$role SECURITY LOG", e($title), $role, e($text).'<br><br>'.$note, 'Details', $this->email->rows($details),
                        e($button).' →', e($this->email->url($path)),
                        "You receive this because your address is the notification e-mail of a $role account. You can change it in My Profile in the admin portal."
                    )
                );
            }
        });
    }

    /** @return array{0: string, 1: bool} the name of who is acting, and whether as a Superadmin (otherwise HR Admin) */
    public function actor(): array
    {
        $admin = $this->admins->current();
        if ($admin !== null) {
            return [(string) $admin->username, $admin->isSuperadmin()];
        }

        // A staff account with the Superadmin role may use a few of these actions without the admin portal.
        return [(string) (Auth::guard('web')->user()?->full_name ?? 'Unknown'), true];
    }

    /** "hradmin (HR Admin)": who did it, for e-mails and audit_logs.performed_by. */
    public function actorLabel(): string
    {
        return mb_substr(self::label(...$this->actor()), 0, 100);
    }

    // ── The actions that need the values of before ─────────────────────────────

    /** Staff member, role, supervisor and status: call it before the change, then accountChanged() after it. */
    public function account(int $userId): ?object
    {
        return DB::selectOne("SELECT u.id, u.full_name, u.email, r.name AS role, m.full_name AS supervisor,
                IF(u.account_status IN ('ENABLED', 'ACTIVE'), 'Enabled', 'Disabled') AS status
            FROM users u LEFT JOIN roles r ON r.id = u.role_id LEFT JOIN users m ON m.id = u.manager_id WHERE u.id = ?", [$userId]);
    }

    /** Silent when nothing changed, e.g. a form saved with the same values. */
    public function accountChanged(?object $before): void
    {
        $this->safely(function () use ($before) {
            $after = $before === null ? null : $this->account((int) $before->id);
            if ($after === null || $after == $before) {
                return;
            }
            $title = match (true) {
                $after->status !== $before->status => "Staff Account {$after->status}",
                $after->role !== $before->role => 'Staff Role Changed',
                default => 'Supervisor Changed',
            };
            $this->done($title, self::name($after), 'A staff account was changed in the admin portal.', [
                'Staff' => self::name($after),
                'Account' => [$before->status, $after->status],
                'Role' => [$before->role, $after->role],
                'Supervisor' => [$before->supervisor, $after->supervisor],
            ], 'users');
        });
    }

    /** One attendance day: call it before the change, then attendanceChanged() after it. */
    public function attendance(int $logId): ?object
    {
        return DB::selectOne('SELECT a.id, u.full_name, u.email, a.attendance_date, a.clock_in_time, a.clock_out_time, a.status, a.work_mode
            FROM attendance_logs a JOIN users u ON u.id = a.user_id WHERE a.id = ?', [$logId]);
    }

    public function attendanceChanged(string $title, ?object $before, ?string $reason = null): void
    {
        $this->safely(function () use ($title, $before, $reason) {
            $after = $before === null ? null : $this->attendance((int) $before->id);
            if ($after === null) {
                return;
            }
            $change = fn (string $column, callable $show) => [$show($before->$column), $show($after->$column)];
            $time = fn ($value) => $value ? Carbon::parse($value)->format('d M Y, h:i A') : null;
            $word = fn ($value) => $value ? ucwords(strtolower(str_replace('_', ' ', $value))) : null;

            $this->done($title, self::name($after), 'An attendance record was changed in the admin portal.', [
                'Staff' => self::name($after),
                'Date' => self::date($after->attendance_date),
                'Clock In' => $change('clock_in_time', $time),
                'Clock Out' => $change('clock_out_time', $time),
                'Status' => $change('status', $word),
                'Work Mode' => $change('work_mode', fn ($v) => $v === 'WFH' ? $v : $word($v)),
                'Reason' => $reason,
            ]);
        });
    }

    /** One activity: call it before the change, then activityAmended() after it. */
    public function activity(int $activityId): ?object
    {
        return DB::selectOne('SELECT a.id, u.full_name, u.email, a.activity_name, a.activity_date, a.start_time, a.end_time, a.location, a.client_name, a.activity_details
            FROM activity_reports a JOIN users u ON u.id = a.user_id WHERE a.id = ?', [$activityId]);
    }

    public function activityAmended(?object $before): void
    {
        $this->safely(function () use ($before) {
            $after = $before === null ? null : $this->activity((int) $before->id);
            if ($after === null) {
                return;
            }
            $change = fn (string $column, ?callable $show = null) => [$show ? $show($before->$column) : $before->$column, $show ? $show($after->$column) : $after->$column];
            $time = fn ($value) => $value ? substr($value, 0, 5) : null;

            $this->done('Activity Amended', self::name($after), 'An activity record was amended in the admin portal.', [
                'Staff' => self::name($after),
                'Reference' => '#'.$after->id,
                'Activity' => $change('activity_name'),
                'Date' => $change('activity_date', self::date(...)),
                'Start Time' => $change('start_time', $time),
                'End Time' => $change('end_time', $time),
                'Location' => $change('location'),
                'Client' => $change('client_name'),
                'Details' => $change('activity_details'),
            ]);
        });
    }

    /** HR Admin approved or rejected a request of the CEO, from any of the pages that offer it. */
    public function ceoRequestDecided(?string $type, int $id, bool $approved): void
    {
        $this->safely(function () use ($type, $id, $approved) {
            $type = ['leaves' => 'leave', 'claims' => 'claim', 'activities' => 'activity'][strtolower(trim((string) $type))] ?? strtolower(trim((string) $type));
            $row = match ($type) {
                'leave' => DB::selectOne('SELECT u.full_name, u.email, t.leave_type, t.start_date, t.end_date FROM leave_requests t JOIN users u ON u.id = t.user_id WHERE t.id = ?', [$id]),
                'claim' => DB::selectOne('SELECT u.full_name, u.email, t.claim_type, t.amount FROM claims t JOIN users u ON u.id = t.user_id WHERE t.id = ?', [$id]),
                'activity' => DB::selectOne('SELECT u.full_name, u.email, t.activity_name, t.activity_date FROM activity_reports t JOIN users u ON u.id = t.user_id WHERE t.id = ?', [$id]),
                default => null,
            };
            $decision = $approved ? 'Approved' : 'Rejected';
            if ($row === null) { // the approve action also accepts a request without a type
                $this->done("CEO Request $decision", "#$id", 'A request of the CEO was '.strtolower($decision).' in the admin portal.', ['Reference' => '#'.$id, 'Decision' => $decision]);

                return;
            }
            $this->done('CEO '.ucfirst($type)." Request $decision", self::name($row), 'A request of the CEO was '.strtolower($decision).' in the admin portal.', [
                'Applicant' => self::name($row),
                'Reference' => '#'.$id,
            ] + match ($type) {
                'leave' => ['Leave Type' => AmendmentNotifier::leaveType($row->leave_type), 'Dates' => self::date($row->start_date).' to '.self::date($row->end_date)],
                'claim' => ['Claim Type' => AmendmentNotifier::claimType($row->claim_type), 'Amount' => 'RM '.$row->amount],
                default => ['Activity' => $row->activity_name, 'Date' => self::date($row->activity_date)],
            } + ['Decision' => $decision]);
        });
    }

    /** New (29 Dec 2026, B6): the Superadmin decided a request to cancel an approved leave. */
    public function leaveCancellationDecided(int $leaveId, bool $approved): void
    {
        $this->safely(function () use ($leaveId, $approved) {
            $row = DB::selectOne('SELECT u.full_name, u.email, t.leave_type, t.start_date, t.end_date FROM leave_requests t JOIN users u ON u.id = t.user_id WHERE t.id = ?', [$leaveId]);
            $decision = $approved ? 'Approved' : 'Rejected';

            $this->done("Leave Cancellation $decision", self::name($row), 'A request to cancel an approved leave was '.strtolower($decision).' in the admin portal.', [
                'Staff' => self::name($row),
                'Reference' => '#'.$leaveId,
                'Leave Type' => AmendmentNotifier::leaveType($row?->leave_type),
                'Dates' => self::date($row?->start_date).' to '.self::date($row?->end_date),
                'Decision' => $decision,
                'Leave Status Now' => $approved ? 'Cancelled, days back in the balance' : 'Approved',
            ]);
        });
    }

    /** A staff member asked for new bank or statutory details and an admin decided. The numbers stay out of the e-mail. */
    public function detailsRequestDecided(bool $bank, int $requestId, bool $approved, ?string $remarks): void
    {
        $this->safely(function () use ($bank, $requestId, $approved, $remarks) {
            $row = DB::table(($bank ? 'bank_change_requests' : 'statutory_change_requests').' as t')->join('users as u', 'u.id', '=', 't.user_id')
                ->where('t.id', $requestId)->first(['u.full_name', 'u.email']);
            $decision = $approved ? 'Approved' : 'Rejected';
            $kind = $bank ? 'Bank Details' : 'Statutory Details';

            $this->done("$kind Change $decision", self::name($row), 'A request to change '.strtolower($kind).' was '.strtolower($decision).' in the admin portal.', [
                'Staff' => self::name($row), 'Reference' => '#'.$requestId, 'Decision' => $decision, 'Remarks' => $remarks,
            ]);
        });
    }

    // ── Helpers ────────────────────────────────────────────────────────────────

    public static function role(bool $superadmin): string
    {
        return $superadmin ? 'Superadmin' : 'HR Admin';
    }

    private static function label(string $name, bool $superadmin): string
    {
        return $name.' ('.self::role($superadmin).')';
    }

    public static function name(?object $person): string
    {
        return trim((string) ($person->full_name ?? '')) ?: (trim((string) ($person->email ?? '')) ?: 'Unknown');
    }

    /** "28 Dec 2026", or null. */
    public static function date(?string $value): ?string
    {
        return $value ? Carbon::parse($value)->format('d M Y') : null;
    }

    private function safely(callable $work): void
    {
        try {
            $work();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
