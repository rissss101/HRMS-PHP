<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

// Replaces: the registration, activation and hierarchy methods of hrms-java/.../dao/UserDAO.java
class UserRegistrationService
{
    public const HOD_EXISTS = 'This department already has an active Head of Department and the current account must be deactivated first.';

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

    /**
     * The one CEO. Changed on request (2026-12-21): Java also took any account of the Management department;
     * now only the CEO role counts, or a Supervisor in Management who reports to nobody.
     */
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
                    OR (u.manager_id IS NULL AND (r.name = 'Supervisor' OR u.role_id = 2) AND (d.name = 'Management' OR u.department_id = 6))
               )
             ORDER BY (CASE WHEN r.name IN ('CEO', 'Boss', 'CEO/Boss') THEN 1
                            WHEN u.role_id = 4 THEN 2
                            ELSE 3 END), u.id ASC LIMIT 1"
        );

        return $row?->id;
    }

    /**
     * HOD: the CEO. Staff: the department's HOD, else the CEO.
     * Changed on request (2026-12-21): there is one CEO, so a Supervisor registering in Management no longer counts
     * as a second one; they report to the CEO like every other HOD.
     */
    public function managerIdForNewUser(int $roleId, int $departmentId): ?int
    {
        if ($roleId === 4) {
            return null;
        }

        if ($this->isHodRole($roleId)) {
            return $this->activeCeoUserId();
        }

        return $this->activeHodUserId($departmentId) ?? $this->activeCeoUserId();
    }

    /** Creates a DISABLED account that waits for the Superadmin's approval. No code exists until then. */
    public function register(array $data): User
    {
        return User::create($data + [
            'manager_id' => $this->managerIdForNewUser($data['role_id'], $data['department_id']),
            'account_status' => 'DISABLED',
            'activation_code' => User::AWAITING_APPROVAL,
            'hire_date' => now()->toDateString(),
        ]);
    }

    /**
     * New on request (2026-12-21), not in Java: the Superadmin approves a registration, and only then is the activation
     * code created and e-mailed. For a registration that is already approved it sends a new code.
     * Returns null on success, otherwise the reason. When the e-mail fails, nothing is changed.
     */
    public function approve(int $userId): ?string
    {
        try {
            return DB::transaction(function () use ($userId) {
                $user = User::whereKey($userId)->lockForUpdate()->first();

                if (! $user || ! $user->isUnactivatedRegistration()) {
                    return 'This account has no registration waiting for approval or activation.';
                }

                if ($this->departmentHasOtherHod($user)) {
                    return self::HOD_EXISTS;
                }

                $code = sprintf('%06d', random_int(0, 999998));
                $user->forceFill(['activation_code' => $code])->save();

                Mail::raw(
                    "Your Glosev HRMS registration has been approved.\n\nYour activation code is: $code\n\n"
                        .'Enter it here to activate your account: '.route('login', ['view' => 'activate', 'email' => $user->email]),
                    fn ($mail) => $mail->to($user->email)->subject('Activate your Glosev HRMS Account')
                );

                return null;
            });
        } catch (Throwable $e) {
            report($e);

            return 'Failed to send activation email.';
        }
    }

    private function departmentHasOtherHod(User $user): bool
    {
        if (! $this->isHodRole((int) $user->role_id)) {
            return false;
        }

        $hodId = $this->activeHodUserId((int) $user->department_id);

        return $hodId !== null && $hodId !== $user->id;
    }

    /** Null on success, otherwise the message for the user. */
    public function activate(?string $email, ?string $code): ?string
    {
        // Only a 6-digit code: the "waiting for approval" marker in the same column must never work as one.
        if ($email === null || $code === null || preg_match('/^\d{6}$/D', $code) !== 1) {
            return 'Invalid activation code.';
        }

        $user = User::where('email', $email)
            ->where('activation_code', $code)
            ->where('account_status', 'DISABLED')
            ->first();

        if (! $user) {
            return 'Invalid activation code.';
        }

        if ($this->departmentHasOtherHod($user)) {
            return self::HOD_EXISTS;
        }

        $isHod = $this->isHodRole((int) $user->role_id);
        // Looked up again, because the department can get or lose its HOD while the registration waits; and before
        // enabling, so the new account is never picked as its own CEO.
        $managerId = $this->managerIdForNewUser((int) $user->role_id, (int) $user->department_id) ?? $user->manager_id;

        DB::transaction(function () use ($user, $isHod, $managerId) {
            $user->forceFill(['account_status' => 'ENABLED', 'activation_code' => null, 'manager_id' => $managerId])->save();

            if ($isHod) {
                $this->reassignDepartmentStaffToHod($user->id, (int) $user->department_id);
            }
        });

        return null;
    }

    /**
     * New on request (2026-12-21): a department without a HOD reports to the CEO. Called when a HOD is disabled or gets
     * another role, so requests do not wait for someone who can no longer decide them. The CEO's own reports stay.
     */
    public function handOverReportsOf(int $formerHodId, int $departmentId): void
    {
        $newManager = $this->activeHodUserId($departmentId) ?? $this->activeCeoUserId();

        if ($newManager !== null && $newManager !== $formerHodId) {
            DB::update('UPDATE users SET manager_id = ? WHERE manager_id = ? AND id != ?', [$newManager, $formerHodId, $newManager]);
        }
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
