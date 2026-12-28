<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

/*
 * Replaces: hrms-java/.../dao/admin/AdminDAO.java (the dashboard totals, employee list, status and role changes).
 * The login part of AdminDAO belongs to module 1 (AdminAuthController).
 */
class AdminService
{
    private const STAFF_ROLE_NAMES = "('Staff', 'Permanent', 'Contract Staff', 'Intern')";

    public function __construct(private UserRegistrationService $registration) {}

    /**
     * B64 (fixed on request): the pages send ACTIVE / INACTIVE / SUSPENDED, but users.account_status only
     * holds ENABLED / DISABLED. Any other value is passed through, and the database refuses it.
     */
    public static function storedStatus(string $status): string
    {
        return match ($status = strtoupper(trim($status))) {
            'ACTIVE' => 'ENABLED',
            'INACTIVE', 'SUSPENDED' => 'DISABLED',
            default => $status,
        };
    }

    public function totalEmployees(): int
    {
        return $this->count('SELECT COUNT(*) FROM users');
    }

    /** Registrations waiting for the Superadmin's approval. (B65: Java counted statuses the column cannot hold, so always 0.) */
    public function pendingActivations(): int
    {
        return $this->count("SELECT COUNT(*) FROM users WHERE account_status = 'DISABLED' AND activation_code = ?", [User::AWAITING_APPROVAL]);
    }

    /** @return array<int, object{id: int, full_name: ?string, email: ?string, role_name: ?string, dept_name: ?string, account_status: ?string, hire_date: ?string, registration: ?string, has_authenticator: int}> registration: AWAITING_APPROVAL, LINK_SENT or null */
    public function employees(): array
    {
        try {
            return DB::select('SELECT u.id, u.full_name, u.email, r.name AS role_name, d.name AS dept_name, u.account_status, u.hire_date,
                CASE WHEN u.account_status <> \'DISABLED\' OR u.activation_code IS NULL THEN NULL
                     WHEN u.activation_code = ? THEN \'AWAITING_APPROVAL\' ELSE \'LINK_SENT\' END AS registration,
                a.confirmed_at IS NOT NULL AS has_authenticator
                FROM users u LEFT JOIN roles r ON u.role_id = r.id LEFT JOIN departments d ON u.department_id = d.id
                LEFT JOIN authenticators a ON a.user_id = u.id
                ORDER BY u.full_name ASC', [User::AWAITING_APPROVAL]);
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * New on request (2026-12-22), not in Java: the registrations for the Activations page, newest first.
     * registration: AWAITING_APPROVAL (the Superadmin has not approved yet) or LINK_SENT (approved, the user has not activated the account with the link).
     *
     * @return array<int, object{id: int, full_name: ?string, email: ?string, phone_number: ?string, employment_type: ?string, role_name: ?string, dept_name: ?string, created_at: ?string, registration: string}>
     */
    public function registrations(): array
    {
        try {
            return DB::select('SELECT u.id, u.full_name, u.email, u.phone_number, u.employment_type, r.name AS role_name, d.name AS dept_name, u.created_at,
                CASE WHEN u.activation_code = ? THEN \'AWAITING_APPROVAL\' ELSE \'LINK_SENT\' END AS registration
                FROM users u LEFT JOIN roles r ON u.role_id = r.id LEFT JOIN departments d ON u.department_id = d.id
                WHERE u.account_status = \'DISABLED\' AND u.activation_code IS NOT NULL
                ORDER BY u.created_at DESC, u.id DESC', [User::AWAITING_APPROVAL]);
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * New on request (2026-12-21): the status buttons cannot switch on an account that was never activated; it needs the
     * approval and the e-mailed link. Null when the change is allowed, otherwise the reason.
     */
    public function statusRefusal(int $userId, string $newStatus): ?string
    {
        return self::storedStatus($newStatus) === 'ENABLED' && User::find($userId)?->isUnactivatedRegistration()
            ? 'This registration is not activated yet. Approve it; the user then activates the account with the emailed link.'
            : null;
    }

    /** New on request (2026-12-21): the company has one CEO. Null when the role may be given, otherwise the reason. */
    public function roleRefusal(int $userId, int $roleId): ?string
    {
        $name = DB::table('roles')->where('id', $roleId)->value('name');
        $ceo = $this->isCeoRole($roleId, $name) ? $this->registration->activeCeoUserId() : null;

        return $ceo !== null && $ceo !== $userId ? 'There is already an active CEO. The company has only one.' : null;
    }

    /**
     * AdminDAO.setEmployeeStatus: sets account_status; activating a head of department makes them manager of
     * the active staff of that department (and of the CEO as their own manager when they have none).
     */
    public function setStatus(int $userId, string $newStatus): bool
    {
        $newStatus = self::storedStatus($newStatus);
        if ($this->statusRefusal($userId, $newStatus) !== null) {
            return false;
        }

        try {
            $user = DB::selectOne('SELECT u.id, u.role_id, u.department_id, u.manager_id, r.name AS role_name
                FROM users u LEFT JOIN roles r ON u.role_id = r.id WHERE u.id = ?', [$userId]);
            if ($user === null) {
                return false;
            }

            return DB::transaction(function () use ($user, $userId, $newStatus) {
                // Clears activation_code too, so a disabled user cannot switch the account back on with an unused activation link.
                DB::update('UPDATE users SET account_status = ?, activation_code = NULL WHERE id = ?', [$newStatus, $userId]);

                $activating = $newStatus === 'ENABLED';
                if ($activating && $this->isHod((int) $user->role_id, $user->role_name) && (int) $user->department_id > 0) {
                    if ((int) $user->manager_id <= 0) {
                        $ceo = $this->registration->activeCeoUserId();
                        if ($ceo !== null && $ceo > 0 && $ceo !== $userId) {
                            DB::update('UPDATE users SET manager_id = ? WHERE id = ?', [$ceo, $userId]);
                        }
                    }
                    $this->assignDepartmentStaff($userId, (int) $user->department_id);
                }
                // A HOD who reports to someone (so not the CEO) is leaving: the department falls back to the CEO.
                if ($newStatus === 'DISABLED' && (int) $user->manager_id > 0 && $this->isHod((int) $user->role_id, $user->role_name)) {
                    $this->registration->handOverReportsOf($userId, (int) $user->department_id);
                }

                return true;
            });
        } catch (Throwable) {
            return false;
        }
    }

    /** AdminDAO.setEmployeeRole: promoting to head of department also assigns the CEO as their manager and the department's staff to them. */
    public function setRole(int $userId, int $roleId): bool
    {
        if ($this->roleRefusal($userId, $roleId) !== null) {
            return false;
        }

        try {
            $row = DB::selectOne('SELECT u.id, u.department_id, u.manager_id, old.id AS old_role_id, old.name AS old_role_name, r.name AS new_role_name
                FROM users u LEFT JOIN roles old ON old.id = u.role_id JOIN roles r ON r.id = ? WHERE u.id = ?', [$roleId, $userId]);
            if ($row === null) {
                return false;
            }

            return DB::transaction(function () use ($row, $userId, $roleId) {
                if ($this->isHod($roleId, $row->new_role_name)) {
                    $ceo = $this->registration->activeCeoUserId();
                    DB::update('UPDATE users SET role_id = ?, manager_id = ? WHERE id = ?',
                        [$roleId, $ceo !== null && $ceo > 0 && $ceo !== $userId ? $ceo : null, $userId]);
                    if ((int) $row->department_id > 0) {
                        $this->assignDepartmentStaff($userId, (int) $row->department_id);
                    }
                } else {
                    DB::update('UPDATE users SET role_id = ? WHERE id = ?', [$roleId, $userId]);
                    // A HOD who gets another role (not CEO): the department falls back to the CEO.
                    if (! $this->isCeoRole($roleId, $row->new_role_name) && (int) $row->manager_id > 0
                        && $this->isHod((int) $row->old_role_id, $row->old_role_name)) {
                        $this->registration->handOverReportsOf($userId, (int) $row->department_id);
                    }
                }

                return true;
            });
        } catch (Throwable) {
            return false;
        }
    }

    private function assignDepartmentStaff(int $hodId, int $departmentId): void
    {
        DB::update('UPDATE users SET manager_id = ? WHERE department_id = ?
            AND (role_id = 1 OR role_id IN (SELECT id FROM roles WHERE name IN '.self::STAFF_ROLE_NAMES.'))
            AND (account_status = \'ENABLED\' OR account_status = \'ACTIVE\') AND id != ?', [$hodId, $departmentId, $hodId]);
    }

    private function isCeoRole(int $roleId, ?string $roleName): bool
    {
        return $roleId === 4 || in_array(strtolower(trim((string) $roleName)), ['ceo', 'boss', 'ceo/boss', 'boss/supervisor'], true);
    }

    private function isHod(int $roleId, ?string $roleName): bool
    {
        return $roleId === 2 || in_array(strtolower((string) $roleName), ['hod', 'supervisor', 'head of department'], true);
    }

    private function count(string $sql, array $bindings = []): int
    {
        try {
            return (int) DB::scalar($sql, $bindings);
        } catch (Throwable) {
            return 0;
        }
    }
}
