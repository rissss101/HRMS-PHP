<?php

namespace App\Services;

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

    /** B12: the column only holds ENABLED / DISABLED, so this counts nothing there. */
    public function pendingActivations(): int
    {
        return $this->count("SELECT COUNT(*) FROM users WHERE account_status IN ('INACTIVE','PENDING')");
    }

    /** @return array<int, object{id: int, full_name: ?string, email: ?string, role_name: ?string, dept_name: ?string, account_status: ?string, hire_date: ?string}> */
    public function employees(): array
    {
        try {
            return DB::select('SELECT u.id, u.full_name, u.email, r.name AS role_name, d.name AS dept_name, u.account_status, u.hire_date
                FROM users u LEFT JOIN roles r ON u.role_id = r.id LEFT JOIN departments d ON u.department_id = d.id
                ORDER BY u.full_name ASC');
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * AdminDAO.setEmployeeStatus: sets account_status; activating a head of department makes them manager of
     * the active staff of that department (and of the CEO as their own manager when they have none).
     */
    public function setStatus(int $userId, string $newStatus): bool
    {
        $newStatus = self::storedStatus($newStatus);

        try {
            $user = DB::selectOne('SELECT u.id, u.role_id, u.department_id, u.manager_id, r.name AS role_name
                FROM users u LEFT JOIN roles r ON u.role_id = r.id WHERE u.id = ?', [$userId]);
            if ($user === null) {
                return false;
            }

            return DB::transaction(function () use ($user, $userId, $newStatus) {
                DB::update('UPDATE users SET account_status = ? WHERE id = ?', [$newStatus, $userId]);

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

                return true;
            });
        } catch (Throwable) {
            return false;
        }
    }

    /** AdminDAO.setEmployeeRole: promoting to head of department also assigns the CEO as their manager and the department's staff to them. */
    public function setRole(int $userId, int $roleId): bool
    {
        try {
            $row = DB::selectOne('SELECT u.id, u.department_id, r.name AS new_role_name FROM users u, roles r WHERE u.id = ? AND r.id = ?', [$userId, $roleId]);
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

    private function isHod(int $roleId, ?string $roleName): bool
    {
        return $roleId === 2 || in_array(strtolower((string) $roleName), ['hod', 'supervisor', 'head of department'], true);
    }

    private function count(string $sql): int
    {
        try {
            return (int) DB::scalar($sql);
        } catch (Throwable) {
            return 0;
        }
    }
}
