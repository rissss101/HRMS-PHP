<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/*
 * Who decides a leave, claim or activity application. Changed on the stakeholders' request (22 December 2026):
 *  - the CEO tier's own applications: HR Admin (as before);
 *  - staff with a supervisor (users.manager_id): that supervisor (as before);
 *  - staff with no supervisor: the CEO (before: HR Admin, which treated them as a "CEO application", as Java did).
 * Every queue, check, e-mail and file permission that needs this rule takes it from here.
 */
class ApproverRules
{
    /** Role names of the CEO tier, as used across the application (role 4 "Boss/Supervisor" is CEO tier by id too). */
    public const CEO_ROLE_NAMES = "('CEO', 'Boss', 'CEO/Boss', 'Boss/Supervisor')";

    public function __construct(private UserRegistrationService $registration) {}

    /**
     * SQL: HR Admin decides for the applicant (users $u, roles $r joined): the CEO tier, and the active CEO themself (who may be
     * the manager-less Management supervisor when nobody holds a CEO role, see UserRegistrationService::activeCeoUserId).
     */
    public function hrDecidesSql(string $u = 'u', string $r = 'r'): string
    {
        $ceo = (int) ($this->ceoUserId() ?? 0);

        return "($u.role_id = 4 OR $u.role_id IN (SELECT id FROM roles WHERE name IN ".self::CEO_ROLE_NAMES.')'
            ." OR COALESCE($r.name, '') IN ".self::CEO_ROLE_NAMES." OR $u.id = $ceo)";
    }

    /** SQL: the applicant has no supervisor and HR Admin does not decide for them, so the CEO decides. */
    public function ceoDecidesSql(string $u = 'u', string $r = 'r'): string
    {
        return "(($u.manager_id IS NULL OR $u.manager_id = 0) AND NOT ".$this->hrDecidesSql($u, $r).')';
    }

    /** HR Admin decides for this applicant: CEO tier, or the active CEO. */
    public function hrDecides(int $applicantId): bool
    {
        $row = DB::selectOne('SELECT u.role_id, r.name FROM users u LEFT JOIN roles r ON r.id = u.role_id WHERE u.id = ?', [$applicantId]);

        return $row !== null && (self::isCeoTier((int) $row->role_id, $row->name) || $this->ceoUserId() === $applicantId);
    }

    public static function isCeoTier(int $roleId, ?string $roleName): bool
    {
        return $roleId === 4 || preg_match('/^(CEO|Boss|CEO\/Boss|Boss\/Supervisor)$/iD', trim((string) $roleName)) === 1;
    }

    /** The active CEO, who decides for staff with no supervisor. */
    public function ceoUserId(): ?int
    {
        $id = $this->registration->activeCeoUserId();

        return $id !== null && $id > 0 ? $id : null;
    }

    /** Does this staff user decide for the staff who have no supervisor? The CEO tier, or the active CEO. */
    public function decidesUnassigned(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        $row = DB::selectOne('SELECT u.role_id, r.name FROM users u LEFT JOIN roles r ON r.id = u.role_id WHERE u.id = ?', [$userId]);

        return $row !== null && (self::isCeoTier((int) $row->role_id, $row->name) || $this->ceoUserId() === $userId);
    }

    /**
     * The staff user who decides for this applicant: their supervisor, or the CEO when they have none.
     * Null when HR Admin decides (a CEO-tier applicant, or no active CEO to send it to).
     */
    public function approverUserId(int $applicantId): ?int
    {
        $row = DB::selectOne('SELECT u.manager_id FROM users u WHERE u.id = ?', [$applicantId]);
        if ($row === null || $this->hrDecides($applicantId)) {
            return null;
        }
        if ((int) $row->manager_id > 0) {
            return (int) $row->manager_id;
        }
        $ceo = $this->ceoUserId();

        return $ceo !== null && $ceo !== $applicantId ? $ceo : null;
    }
}
