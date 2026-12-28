<?php

namespace App\Services;

use App\Mail\HtmlNotification;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Throwable;

// Replaces: the registration, activation and hierarchy methods of hrms-java/.../dao/UserDAO.java
class UserRegistrationService
{
    public const HOD_EXISTS = 'This department already has an active Head of Department and the current account must be deactivated first.';

    public const INVALID_LINK = 'This activation link has expired or was already used. If you cannot sign in, ask the Super Admin to send a new link.';

    private const LINK_DAYS = 7;

    public function __construct(private AuthenticatorService $authenticators, private EmailService $email) {}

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

    /** Creates a DISABLED account that waits for the Superadmin's approval. No activation link exists until then. */
    public function register(array $data): User
    {
        return DB::transaction(function () use ($data) {
            $user = User::create($data + [
                'manager_id' => $this->managerIdForNewUser($data['role_id'], $data['department_id']),
                'account_status' => 'DISABLED',
                'activation_code' => User::AWAITING_APPROVAL,
                'hire_date' => now()->toDateString(),
            ]);
            $this->authenticators->requireFor($user);

            return $user;
        });
    }

    /**
     * New on request (2026-12-21), not in Java: the Superadmin approves a registration, and only then is the activation
     * e-mail sent. For a registration that is already approved it sends a new link, and the old one stops working.
     * Changed on request (2026-12-26): the e-mail has a link to the authenticator QR code instead of a 6-digit code.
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

                $user->forceFill(['activation_code' => Str::random(10)])->save(); // only marks the current link, never shown
                Mail::to($user->email)->send(new HtmlNotification('Activate your Glosev HRMS Account', $this->activationMail($user)));

                return null;
            });
        } catch (Throwable $e) {
            report($e);

            return 'Failed to send activation email.';
        }
    }

    private function activationMail(User $user): string
    {
        // Signed with APP_KEY and built from APP_URL, like the password reset link (PasswordResetService).
        $link = URL::temporarySignedRoute('auth.activate', now()->addDays(self::LINK_DAYS),
            ['user' => $user->id, 'fp' => $this->fingerprint($user)], false);

        return $this->email->html(
            'ACCOUNT ACTIVATION',
            'Your Registration Is Approved',
            e($user->full_name ?: $user->email),
            'One step is left: connect an authenticator app to your account. You will need its 6-digit code each time you sign in.'
                .'<br><br>1. Install Google Authenticator or Microsoft Authenticator on your phone.'
                .'<br>2. Open the button below on a computer and scan the QR code with the app.'
                .'<br>3. Enter the 6-digit code the app shows.',
            'Account to activate',
            e($user->email),
            'Set Up Authenticator →',
            e($this->email->url($link)),
            'This link works once and expires in '.self::LINK_DAYS.' days. If you did not register, ignore this e-mail.',
        );
    }

    /** The approved registration the e-mailed link was made for, or null when the link was changed, has expired, was replaced or was used. */
    public function userFromLink(Request $request, int $userId): ?User
    {
        if (! URL::hasValidSignature($request, false)) {
            return null;
        }

        $user = User::find($userId);
        $fingerprint = $request->query('fp');

        return $user?->isUnactivatedRegistration() && is_string($fingerprint) && hash_equals($this->fingerprint($user), $fingerprint)
            ? $user
            : null;
    }

    /** Ties a link to one approval: activation_code changes with every new link and is NULL once the account is active. */
    private function fingerprint(User $user): string
    {
        return substr(hash_hmac('sha256', $user->id.'|'.$user->email.'|'.$user->activation_code, (string) config('app.key')), 0, 32);
    }

    private function departmentHasOtherHod(User $user): bool
    {
        if (! $this->isHodRole((int) $user->role_id)) {
            return false;
        }

        $hodId = $this->activeHodUserId((int) $user->department_id);

        return $hodId !== null && $hodId !== $user->id;
    }

    /**
     * $user comes from userFromLink(); $code is from the authenticator app that was just connected. Saves the app and
     * switches the account on. Null on success, otherwise the message for the user.
     */
    public function activate(User $user, ?string $code): ?string
    {
        if ($this->departmentHasOtherHod($user)) {
            return self::HOD_EXISTS;
        }

        $isHod = $this->isHodRole((int) $user->role_id);
        // Looked up again, because the department can get or lose its HOD while the registration waits; and before
        // enabling, so the new account is never picked as its own CEO.
        $managerId = $this->managerIdForNewUser((int) $user->role_id, (int) $user->department_id) ?? $user->manager_id;

        return DB::transaction(function () use ($user, $code, $isHod, $managerId) {
            // Locked and looked up again, so the link activates the account once even when it is used twice at the same moment.
            if (User::whereKey($user->id)->where('activation_code', $user->activation_code)->lockForUpdate()->first() === null) {
                return self::INVALID_LINK;
            }

            if ($error = $this->authenticators->finishSetUp($user, $code)) {
                return $error;
            }

            $user->forceFill(['account_status' => 'ENABLED', 'activation_code' => null, 'manager_id' => $managerId])->save();

            if ($isHod) {
                $this->reassignDepartmentStaffToHod($user->id, (int) $user->department_id);
            }

            return null;
        });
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
