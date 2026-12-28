<?php

namespace App\Services;

use App\Models\SuperAdmin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/*
 * New on request (28 Dec 2026), no Java original: what an admin can change on My Profile. The notification e-mail is
 * super_admins.email, a column that already existed. When the admin role goes to another person, they enter their own
 * address, set their own password and connect their own phone; nothing about a person is fixed in the program.
 *
 * Every change asks for the authenticator code again, so an unlocked computer is not enough, and is told to the admins
 * (AdminActionNotifier). Several accounts may use the same address.
 */
class AdminProfileService
{
    public function __construct(
        private AuthenticatorService $authenticators,
        private PasswordService $passwords,
        private LoginThrottle $throttle,
        private EmailService $email,
        private AdminActionNotifier $log,
    ) {}

    /**
     * Has this admin saved their address here at least once? Until then nothing is e-mailed to it, because the accounts from
     * before hold made-up addresses. A Superadmin who came in through the staff login has no admin account and no address.
     */
    public function hasNotificationEmail(SuperAdmin $admin): bool
    {
        return $admin->exists && DB::table('audit_logs')->where('entity_type', 'SUPER_ADMIN')->where('entity_id', $admin->id)
            ->where('action', RecipientResolver::ADMIN_EMAIL_SET)->exists();
    }

    /** Null when saved, otherwise the message for the page. */
    public function changeEmail(SuperAdmin $admin, string $email, ?string $code): ?string
    {
        $email = trim($email);
        $old = trim((string) $admin->email);
        $wasSaved = $this->hasNotificationEmail($admin);

        $error = match (true) {
            $email === '' => 'Please enter your e-mail address.',
            mb_strlen($email) > 150 || filter_var($email, FILTER_VALIDATE_EMAIL) === false => 'Please enter one valid e-mail address, e.g. name@company.com.',
            $wasSaved && $email === $old => 'This is already your notification e-mail.',
            default => $this->authenticators->confirmChange($admin, $code), // last: a code works only once
        };
        if ($error !== null) {
            return $error;
        }

        DB::transaction(function () use ($admin, $email, $old) {
            $admin->forceFill(['email' => $email])->save();
            $this->audit($admin, RecipientResolver::ADMIN_EMAIL_SET, "old: $old | new: $email");
        });

        if ($old !== '' && strcasecmp($old, $email) !== 0) {
            $this->email->sendLater($old, 'Security Notice: This Address No Longer Receives HRMS Admin Notifications', $this->email->html(
                'ACCOUNT SECURITY', 'Notification E-mail Changed', e($admin->username),
                'The notification e-mail of a Glosev HRMS admin account was changed. This address no longer receives its notifications.',
                'What Changed', $this->email->rows([
                    'Admin Account' => $this->log->actorLabel(),
                    'New Address' => $this->masked($email),
                    'Date and Time' => now()->format('d M Y, h:i A'),
                ]),
                'Open the Admin Portal →', e($this->email->url('/admin/login')),
                'If you did not expect this, please tell the other administrators straight away: someone may be using this account.'
            ));
        }
        $this->log->done('Notification E-mail '.($email === $old ? 'Confirmed' : 'Changed'), $admin->username,
            'The address that receives the notifications of an admin account was saved in My Profile.',
            ['Admin Account' => $this->log->actorLabel(), 'Notification E-mail' => [$old, $email]], 'profile');

        return null;
    }

    /** Null when saved, otherwise the message for the page. */
    public function changePassword(SuperAdmin $admin, string $current, string $new, string $repeat, ?string $code): ?string
    {
        if ($blocked = $this->throttle->blockedMessage('admin-password', $admin->username)) {
            return $blocked;
        }
        if ($current === '' || $new === '') {
            return 'Please fill in your current and your new password.';
        }
        if (! $this->passwords->check($current, (string) $admin->password_hash)) {
            $this->throttle->failed('admin-password', $admin->username);

            return 'Your current password is not correct.';
        }

        $error = match (true) {
            $new !== $repeat => 'The two new passwords are not the same.',
            $new === $current => 'Please choose a password that is different from the current one.',
            default => PasswordService::ruleError($new) ?? $this->authenticators->confirmChange($admin, $code), // the code last: it works only once
        };
        if ($error !== null) {
            return $error;
        }

        $this->throttle->clear('admin-password', $admin->username);
        DB::transaction(function () use ($admin, $new) {
            $admin->forceFill(['password_hash' => Hash::make($new)])->save(); // the admin login only knows bcrypt, as in Java
            $this->audit($admin, 'PASSWORD_CHANGED');
        });
        $this->log->done('Admin Password Changed', $admin->username, 'The password of an admin account was changed in My Profile.',
            ['Admin Account' => $this->log->actorLabel()], 'profile');

        return null;
    }

    /** The last step of moving to a new phone. Null when done, otherwise the message for the page. */
    public function finishAuthenticatorMove(SuperAdmin $admin, ?string $code): ?string
    {
        if ($error = $this->authenticators->finishMove($admin, $code)) {
            return $error;
        }
        $this->audit($admin, 'AUTHENTICATOR_MOVED');
        $this->log->done('Admin Authenticator Moved', $admin->username, 'An admin account was connected to another authenticator app in My Profile. The old app no longer works.',
            ['Admin Account' => $this->log->actorLabel()], 'profile');

        return null;
    }

    private function audit(SuperAdmin $admin, string $action, ?string $details = null): void
    {
        DB::table('audit_logs')->insert(['entity_type' => 'SUPER_ADMIN', 'entity_id' => $admin->id, 'action' => $action,
            'performed_by' => $this->log->actorLabel(), 'details' => $details]);
    }

    /** "n***@company.com": enough to recognise it, without giving the address to someone who no longer is an admin. */
    private function masked(string $email): string
    {
        [$name, $domain] = explode('@', $email, 2);

        return mb_substr($name, 0, 1).'***@'.$domain;
    }
}
