<?php

namespace App\Services;

use App\Models\SuperAdmin;
use Illuminate\Support\Facades\DB;

// Replaces: the resolve*Email methods of hrms-java/.../util/EmailUtility.java
class RecipientResolver
{
    /** audit_logs action: this admin account saved its notification e-mail on My Profile (AdminProfileService). */
    public const ADMIN_EMAIL_SET = 'NOTIFICATION_EMAIL_SET';

    public function userEmail(int $userId): ?string
    {
        return $userId > 0 ? $this->email(DB::table('users')->where('id', $userId)->value('email')) : null;
    }

    /**
     * Whoever decides (ApproverRules, 22 Dec 2026): the manager; for staff with no supervisor the CEO; then the HR Admins
     * (several addresses are separated by commas). Java's step "the department's supervisor" is gone: that person could not
     * decide the request, so the e-mail went to someone who had nothing to act on.
     */
    public function approverEmail(int $applicantUserId, ?int $managerId): string
    {
        if ($managerId > 0 && ($email = $this->userEmail($managerId))) {
            return $email;
        }
        $approver = app(ApproverRules::class)->approverUserId($applicantUserId);
        if ($approver !== null && ($email = $this->userEmail($approver))) {
            return $email;
        }

        // B20: the CEO tier, or nobody to send it to: the HR Admins, who approve CEO requests.
        return $this->anyAdminEmail();
    }

    public function hrEmail(): string
    {
        return $this->email(DB::table('users')->where('role_id', 3)->value('email')) ?? $this->anyAdminEmail();
    }

    /**
     * New (28 Dec 2026): the notification addresses of the admin accounts with this role. Only addresses the admin saved on
     * My Profile count: accounts from before hold made-up ones, and these e-mails must not go to a stranger.
     *
     * @return list<string> each address once, also when several accounts share it
     */
    public function adminEmails(bool $superadmin): array
    {
        $saved = DB::table('audit_logs')->where('entity_type', 'SUPER_ADMIN')->where('action', self::ADMIN_EMAIL_SET)->distinct()->pluck('entity_id');

        return $this->accountEmails($superadmin, $saved->all());
    }

    /**
     * The HR Admins (saved addresses first, otherwise whatever their accounts hold), else the Superadmins. It replaces the
     * address Java had in its code (hr@…), on request: no e-mail address is fixed in the program (28 Dec 2026).
     */
    private function anyAdminEmail(): string
    {
        foreach ([false, true] as $superadmin) {
            $emails = $this->adminEmails($superadmin) ?: $this->accountEmails($superadmin);
            if ($emails !== []) {
                return implode(', ', $emails);
            }
        }

        return '';
    }

    /** @return list<string> */
    private function accountEmails(bool $superadmin, ?array $onlyIds = null): array
    {
        return SuperAdmin::orderBy('id')->get()
            ->filter(fn (SuperAdmin $a) => ($superadmin ? $a->isSuperadmin() : $a->isHrAdmin()) && ($onlyIds === null || in_array($a->id, $onlyIds)))
            ->map(fn (SuperAdmin $a) => $this->email($a->email))->filter()
            ->unique(fn (string $email) => mb_strtolower($email))->values()->all();
    }

    /**
     * New (23 Dec 2026): the people who release payouts, i.e. the enabled staff of the Finance department (the same test
     * as User::isFinance and the Finance Payouts page); several addresses are separated by commas. With nobody there it
     * falls back to HR, where Java sends its only Finance alert (CashAdvanceScheduler).
     */
    public function financeEmail(): string
    {
        $emails = DB::table('users as u')
            ->leftJoin('departments as d', 'd.id', '=', 'u.department_id')
            ->where('u.account_status', 'ENABLED')
            ->where(fn ($q) => $q->where('u.department_id', 2)->orWhereRaw('LOWER(d.name) = ?', ['finance']))
            ->orderBy('u.id')->pluck('u.email')
            ->map(fn ($email) => $this->email($email))->filter()->unique()->values();

        return $emails->isNotEmpty() ? $emails->implode(', ') : $this->hrEmail();
    }

    private function email(?string $value): ?string
    {
        return trim((string) $value) !== '' ? trim($value) : null;
    }
}
