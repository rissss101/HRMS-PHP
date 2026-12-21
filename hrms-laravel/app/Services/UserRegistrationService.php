<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

// Replaces: the registration, activation and hierarchy methods of hrms-java/.../dao/UserDAO.java
class UserRegistrationService
{
    public function isHodRole(int $roleId): bool
    {
        if ($roleId === 2) {
            return true;
        }

        $name = DB::table('roles')->where('id', $roleId)->value('name');

        return in_array(strtolower((string) $name), ['hod', 'supervisor', 'head of department'], true);
    }

    public function activeHodUserId(int $departmentId): ?int
    {
        if ($departmentId <= 0) {
            return null;
        }

        $row = DB::selectOne(
            "SELECT u.id FROM users u
             LEFT JOIN roles r ON u.role_id = r.id
             WHERE u.department_id = ?
               AND (u.account_status = 'ENABLED' OR u.account_status = 'ACTIVE')
               AND (r.name IN ('HOD', 'Supervisor', 'Head of Department') OR u.role_id = 2)
             ORDER BY u.id ASC LIMIT 1",
            [$departmentId]
        );

        return $row?->id;
    }

    public function activeCeoUserId(): ?int
    {
        $row = DB::selectOne(
            "SELECT u.id FROM users u
             LEFT JOIN roles r ON u.role_id = r.id
             LEFT JOIN departments d ON u.department_id = d.id
             WHERE (u.account_status = 'ENABLED' OR u.account_status = 'ACTIVE')
               AND (
                    r.name IN ('CEO', 'Boss', 'CEO/Boss', 'Boss/Supervisor')
                    OR u.role_id = 4
                    OR d.name = 'Management'
                    OR (u.manager_id IS NULL AND (r.name = 'Supervisor' OR u.role_id = 2) AND (d.name = 'Management' OR u.department_id = 6))
               )
             ORDER BY (CASE WHEN r.name IN ('CEO', 'Boss', 'CEO/Boss') THEN 1
                            WHEN u.role_id = 4 THEN 2
                            WHEN d.name = 'Management' THEN 3
                            ELSE 4 END), u.id ASC LIMIT 1"
        );

        return $row?->id;
    }

    /** CEO: none. HOD: the CEO. Staff: the department's HOD, else the CEO. */
    public function managerIdForNewUser(int $roleId, int $departmentId): ?int
    {
        // Java's isCeoUser(); the role name is not loaded yet at registration.
        if ($roleId === 4 || ($departmentId === 6 && $roleId === 2)) {
            return null;
        }

        if ($this->isHodRole($roleId)) {
            return $this->activeCeoUserId();
        }

        return $this->activeHodUserId($departmentId) ?? $this->activeCeoUserId();
    }

    /** Creates a DISABLED account waiting for its activation code. */
    public function register(array $data): User
    {
        return User::create($data + [
            'manager_id' => $this->managerIdForNewUser($data['role_id'], $data['department_id']),
            'account_status' => 'DISABLED',
            'hire_date' => now()->toDateString(),
        ]);
    }

    public function activate(?string $email, ?string $code): bool
    {
        if ($email === null || $code === null) {
            return false;
        }

        $user = User::where('email', $email)
            ->where('activation_code', $code)
            ->where('account_status', 'DISABLED')
            ->first();

        if (! $user) {
            return false;
        }

        $isHod = $this->isHodRole((int) $user->role_id);
        // Looked up before enabling, so the new account is never picked as its own CEO.
        $ceoId = $isHod && ! $user->manager_id ? $this->activeCeoUserId() : null;

        DB::transaction(function () use ($user, $isHod, $ceoId) {
            $user->forceFill(['account_status' => 'ENABLED', 'activation_code' => null])->save();

            if (! $isHod) {
                return;
            }

            if ($ceoId && $ceoId !== $user->id) {
                $user->forceFill(['manager_id' => $ceoId])->save();
            }

            $this->reassignDepartmentStaffToHod($user->id, (int) $user->department_id);
        });

        return true;
    }

    public function reassignDepartmentStaffToHod(int $hodUserId, int $departmentId): void
    {
        if ($hodUserId <= 0 || $departmentId <= 0) {
            return;
        }

        DB::update(
            "UPDATE users SET manager_id = ?
             WHERE department_id = ?
               AND (role_id = 1 OR role_id IN (SELECT id FROM roles WHERE name IN ('Staff', 'Permanent', 'Contract Staff', 'Intern')))
               AND (account_status = 'ENABLED' OR account_status = 'ACTIVE')
               AND id != ?",
            [$hodUserId, $departmentId, $hodUserId]
        );
    }
}
