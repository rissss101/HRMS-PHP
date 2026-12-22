<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/*
 * New on request (22 December 2026), not in Java: the "Reporting Structure" tab of User Management. Lists every staff account
 * with its supervisor (users.manager_id), the chain above it and who decides its requests (ApproverRules), and lets the
 * Superadmin change a person's supervisor and role. Role changes go through AdminService::setRole, so the Java side effects
 * of promoting or demoting a head of department still happen.
 */
class ReportingStructureService
{
    /** Role names the head-of-department promotion moves under the new HOD (AdminService::assignDepartmentStaff). */
    private const STAFF_ROLES = ['staff', 'intern', 'permanent', 'contract staff'];

    public function __construct(private ApproverRules $rules, private AdminService $admin) {}

    /**
     * Every account that is not a pending registration, with what the page shows.
     *
     * @return list<array<string, mixed>>
     */
    public function people(): array
    {
        $rows = DB::select("SELECT u.id, u.full_name, u.email, u.role_id, r.name AS role_name, u.department_id, d.name AS dept_name,
                u.manager_id, u.account_status,
                (SELECT COUNT(*) FROM leave_requests lr WHERE lr.user_id = u.id AND lr.status IN ('PENDING', 'PENDING_VERIFICATION')
                    AND lr.end_date >= CURRENT_DATE()) AS pending_leaves,
                (SELECT COUNT(*) FROM claims c WHERE c.user_id = u.id AND c.status IN ('PENDING', 'PENDING_SV', 'PENDING_VERIFICATION')) AS pending_claims,
                (SELECT COUNT(*) FROM activity_reports ar WHERE ar.user_id = u.id AND ar.status = 'PENDING'
                    AND ar.activity_date >= CURRENT_DATE()) AS pending_activities
            FROM users u LEFT JOIN roles r ON r.id = u.role_id LEFT JOIN departments d ON d.id = u.department_id
            WHERE NOT (u.account_status = 'DISABLED' AND u.activation_code IS NOT NULL)
            ORDER BY u.full_name ASC");

        $byId = [];
        foreach ($rows as $row) {
            $byId[(int) $row->id] = $row;
        }
        $ceoId = $this->rules->ceoUserId();
        $ceoName = $ceoId !== null ? ($byId[$ceoId]->full_name ?? null) : null;
        $reports = [];
        foreach ($rows as $row) {
            if ((int) $row->manager_id > 0 && $this->active($row)) {
                $reports[(int) $row->manager_id] = ($reports[(int) $row->manager_id] ?? 0) + 1;
            }
        }

        $people = [];
        foreach ($rows as $row) {
            $id = (int) $row->id;
            $managerId = (int) $row->manager_id > 0 ? (int) $row->manager_id : null;
            $manager = $managerId !== null ? ($byId[$managerId] ?? null) : null;
            $hrDecides = ApproverRules::isCeoTier((int) $row->role_id, $row->role_name) || $ceoId === $id;

            // The chain above: supervisor, their supervisor, ... (stops at a loop or after 12 steps).
            [$chain, $loop] = $this->chain($id, $byId);

            $warnings = [];
            if ($loop) {
                $warnings[] = ['red', 'Reporting loop'];
            }
            if ($managerId !== null && $manager === null) {
                $warnings[] = ['red', 'Supervisor not found'];
            } elseif ($manager !== null && ! $this->active($manager)) {
                $warnings[] = ['red', 'Supervisor disabled'];
            } elseif ($manager !== null && ! $hrDecides && (int) $manager->department_id !== (int) $row->department_id
                && ! ApproverRules::isCeoTier((int) $manager->role_id, $manager->role_name) && $managerId !== $ceoId) {
                $warnings[] = ['amber', 'Supervisor in another department'];
            }

            $decider = match (true) {
                $hrDecides => 'HR Admin',
                $managerId !== null => $manager->full_name ?? 'Unknown (#'.$managerId.')',
                $ceoId !== null && $ceoId !== $id => $ceoName ?? 'The CEO',
                default => 'HR Admin', // no active CEO to send it to
            };

            $people[] = [
                'id' => $id,
                'name' => (string) ($row->full_name ?? 'Staff '.$id),
                'email' => (string) $row->email,
                'roleId' => (int) $row->role_id,
                'role' => (string) ($row->role_name ?? '—'),
                'departmentId' => (int) $row->department_id,
                'department' => (string) ($row->dept_name ?? 'No department'),
                'active' => $this->active($row),
                'managerId' => $managerId,
                'managerName' => $manager?->full_name,
                'chain' => $chain,
                'reports' => $reports[$id] ?? 0,
                'pending' => (int) $row->pending_leaves + (int) $row->pending_claims + (int) $row->pending_activities,
                'ceoTier' => $hrDecides,
                'decider' => $decider,
                'warnings' => $warnings,
                // staff the head-of-department promotion would move under this person
                'deptStaff' => count(array_filter($rows, fn ($o) => (int) $o->id !== $id && (int) $o->department_id === (int) $row->department_id
                    && (int) $row->department_id > 0 && $this->active($o)
                    && ((int) $o->role_id === 1 || in_array(strtolower((string) $o->role_name), self::STAFF_ROLES, true)))),
            ];
        }

        return $people;
    }

    /**
     * Why this change may not be saved, or null. $managerId null means "no supervisor".
     */
    public function refusal(int $userId, ?int $managerId, int $roleId): ?string
    {
        $user = DB::selectOne('SELECT id, account_status, activation_code FROM users WHERE id = ?', [$userId]);
        if ($user === null || ($user->account_status === 'DISABLED' && $user->activation_code !== null)) {
            return 'That staff account was not found.';
        }
        if (! DB::table('roles')->where('id', $roleId)->exists()) {
            return 'Please choose a valid role.';
        }
        if (($refusal = $this->admin->roleRefusal($userId, $roleId)) !== null) {
            return $refusal;
        }
        if ($managerId === null) {
            return null;
        }
        if ($managerId === $userId) {
            return 'A person cannot be their own supervisor.';
        }
        $manager = DB::selectOne('SELECT id, account_status FROM users WHERE id = ?', [$managerId]);
        if ($manager === null || ! in_array($manager->account_status, ['ENABLED', 'ACTIVE'], true)) {
            return 'The supervisor must be an active staff account.';
        }
        // No loops: the new supervisor may not report (directly or further down) to this person.
        $seen = [];
        for ($step = $managerId; $step !== null && ! isset($seen[$step]); $step = $this->managerOf($step)) {
            if ($step === $userId) {
                return 'That would make a loop: the chosen supervisor already reports to this person.';
            }
            $seen[$step] = true;
        }

        return null;
    }

    /**
     * Saves a new role and supervisor. The supervisor is only written when it differs from the one the page showed
     * ($shownManagerId), so the head-of-department side effects of a role change are not undone by an untouched field.
     *
     * @return array{0: 'success'|'error', 1: string} the message for the page
     */
    public function change(int $userId, ?int $managerId, int $roleId, ?int $shownManagerId): array
    {
        return DB::transaction(fn () => $this->save($userId, $managerId, $roleId, $shownManagerId));
    }

    /** @return array{0: 'success'|'error', 1: string} */
    private function save(int $userId, ?int $managerId, int $roleId, ?int $shownManagerId): array
    {
        $before = DB::selectOne('SELECT u.full_name, u.role_id, u.manager_id FROM users u WHERE u.id = ?', [$userId]);
        $name = (string) ($before->full_name ?? 'The employee');
        $notes = [];

        if ((int) $before->role_id !== $roleId) {
            if (! $this->admin->setRole($userId, $roleId)) {
                return ['error', 'Failed to update employee role.'];
            }
            $notes[] = 'role is now '.DB::table('roles')->where('id', $roleId)->value('name');
        }

        $current = (int) DB::table('users')->where('id', $userId)->value('manager_id') ?: null;
        if ($managerId !== $shownManagerId && $managerId !== $current) {
            DB::update('UPDATE users SET manager_id = ? WHERE id = ?', [$managerId, $userId]);
            $current = $managerId;
            $notes[] = $managerId === null ? 'they have no supervisor'
                : 'they report to '.DB::table('users')->where('id', $managerId)->value('full_name');
        }

        if ($notes === []) {
            return ['success', 'Nothing changed for '.$name.'.'];
        }
        $approver = $this->rules->approverUserId($userId);
        $decider = $approver !== null ? DB::table('users')->where('id', $approver)->value('full_name') : 'the HR Admin';

        return ['success', $name.': '.implode(', ', $notes).'. Their requests are now decided by '.$decider.'.'];
    }

    private function managerOf(int $userId): ?int
    {
        $id = (int) DB::table('users')->where('id', $userId)->value('manager_id');

        return $id > 0 ? $id : null;
    }

    /** @return array{0: list<string>, 1: bool} names above the person, and whether the chain loops */
    private function chain(int $id, array $byId): array
    {
        $names = [];
        $seen = [$id => true];
        $step = (int) ($byId[$id]->manager_id ?? 0);
        for ($i = 0; $step > 0 && $i < 12; $i++) {
            if (isset($seen[$step])) {
                return [$names, true];
            }
            $seen[$step] = true;
            $names[] = (string) ($byId[$step]->full_name ?? 'Unknown (#'.$step.')');
            $step = (int) ($byId[$step]->manager_id ?? 0);
        }

        return [$names, false];
    }

    private function active(object $row): bool
    {
        return in_array($row->account_status, ['ENABLED', 'ACTIVE'], true);
    }
}
