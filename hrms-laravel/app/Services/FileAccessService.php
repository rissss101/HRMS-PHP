<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/*
 * New (no Java counterpart: FileServlet only checked the login). P6, changed on request 2026-12-21.
 * Who may open an uploaded file, judged on the folder and on the database record that points to the file:
 *  - Payroll:    the employee it belongs to, and HR Admin (who uploads it).
 *  - Claim:      the claimant, whoever decides the claim, Superadmin (audit page), and Finance once it is to be paid.
 *  - Leave:      the applicant, whoever decides the leave, Superadmin (audit page).
 *  - activities: as Leave.
 *  - Payout:     the employee who was paid, and Finance.
 *  - Employees:  that employee, HR and Superadmin (decided 2026-12-16).
 *  - Media:      any signed-in user (login picture, logo).
 * "Whoever decides" is the rule of ApprovalService::refusal(): the applicant's own manager, HR for a CEO-tier applicant, and the CEO
 * for staff with no supervisor (ApproverRules, 22 Dec 2026).
 * A file no record points to is opened by nobody.
 */
class FileAccessService
{
    public function __construct(private AdminContext $admins, private HrDirectoryService $directory, private ApproverRules $rules) {}

    /** @param string $path path inside the uploads folder, with forward slashes, as found on disk */
    public function mayOpen(string $path): bool
    {
        $segments = explode('/', $path);
        /** @var User|null $user */
        $user = Auth::guard('web')->user();
        $admin = $this->admins->current();

        $superadmin = $admin?->isSuperadmin() || $user?->isSuperadmin();
        $hrAdmin = (bool) $admin?->isHrAdmin();
        $userId = (int) ($user?->id ?? 0);

        return match (strtolower($segments[0])) {
            'media' => true,
            'payroll' => $hrAdmin || $this->owns('payroll_documents', 'file_path', 'user_id', $path, $userId),
            'payout' => $user?->isFinance() || $this->owns('payout_transactions', 'receipt_url', 'staff_id', $path, $userId),
            'employees' => $superadmin || $hrAdmin
                || ($user !== null && ((string) $userId === ($segments[1] ?? '') || $this->directory->canView($user))),
            'claim' => $superadmin
                || $this->ownsOrDecides('claims', 'receipt_url', $path, $userId, $hrAdmin || $user?->isHrAdmin())
                || ($user?->isFinance() && $this->toBePaid($path)),
            'leave' => $superadmin || $this->ownsOrDecides('leave_requests', 'mc_slip_url', $path, $userId, $hrAdmin || $user?->isHrAdmin()),
            'activities' => $superadmin || $this->ownsOrDecides('activity_reports', 'document_url', $path, $userId, $hrAdmin || $user?->isHrAdmin()),
            default => false,
        };
    }

    private function owns(string $table, string $column, string $owner, string $path, int $userId): bool
    {
        [$match, $bindings] = $this->pointsTo("t.$column", $path);

        return $userId > 0 && DB::selectOne("SELECT 1 AS found FROM $table t WHERE t.$owner = ? AND $match LIMIT 1", [$userId, ...$bindings]) !== null;
    }

    private function ownsOrDecides(string $table, string $column, string $path, int $userId, bool $hr): bool
    {
        [$match, $bindings] = $this->pointsTo("t.$column", $path);

        return DB::selectOne(
            "SELECT 1 AS found FROM $table t JOIN users u ON u.id = t.user_id LEFT JOIN roles r ON r.id = u.role_id
             WHERE $match AND ((? > 0 AND (t.user_id = ? OR u.manager_id = ?)) OR (? = 1 AND ".$this->rules->hrDecidesSql().')
                OR (? = 1 AND '.$this->rules->ceoDecidesSql().')) LIMIT 1',
            [...$bindings, $userId, $userId, $userId, $hr ? 1 : 0, $this->rules->decidesUnassigned($userId) ? 1 : 0]
        ) !== null;
    }

    private function toBePaid(string $path): bool
    {
        [$match, $bindings] = $this->pointsTo('t.receipt_url', $path);

        return DB::selectOne("SELECT 1 AS found FROM claims t WHERE t.status IN ('AWAITING_PAYOUT', 'COMPLETED', 'BLOCKED') AND $match LIMIT 1", $bindings) !== null;
    }

    /**
     * The spellings a stored path may have: "Claim/a.jpg", "a.jpg" (old rows), or either after a prefix such as "/Upload/".
     *
     * @return array{0: string, 1: list<string>}
     */
    private function pointsTo(string $column, string $path): array
    {
        return ["($column = ? OR $column = ? OR $column LIKE ?)", [$path, basename($path), '%/'.addcslashes($path, '%_\\')]];
    }
}
