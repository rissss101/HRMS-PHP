<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;

/*
 * New feature (2026-12-23), no Java equivalent: the "Forgot Password" panel of hrms-java/HRMS/web/auth.jsp posted to
 * AuthController.java, which had no branch for it. Java's UserDAO.findByEmail() and updatePassword() are the pieces it
 * was meant to use.
 *
 * The link needs no table: it is a signed URL (HMAC with APP_KEY) that carries the user id, an expiry time and a
 * fingerprint of the current password hash. Changing any part breaks the signature, it stops working after
 * config('auth.passwords.users.expire') minutes, and it stops working once the password changes (the fingerprint no longer
 * matches), so it can be used only once.
 */
class PasswordResetService
{
    public const INVALID_LINK = 'This password reset link is invalid or has expired. Please request a new one.';

    /** One e-mail per address per minute, so the form cannot be used to flood someone's inbox. */
    private const MAIL_DECAY_SECONDS = 60;

    public function __construct(private EmailService $email, private PasswordService $passwords) {}

    public function minutes(): int
    {
        return (int) config('auth.passwords.users.expire', 60);
    }

    /**
     * E-mails a reset link if the address belongs to an enabled account. It does nothing otherwise, and the caller shows the
     * same message either way, so the form does not reveal which addresses have accounts. The e-mail goes out after the
     * response, so the response time does not reveal it either.
     */
    public function sendLink(string $email): void
    {
        $user = User::where('email', $email)->where('account_status', 'ENABLED')->first();

        if (! $user) {
            return;
        }

        $key = 'password-reset-mail|'.$user->id;

        if (RateLimiter::tooManyAttempts($key, 1)) {
            return;
        }

        RateLimiter::hit($key, self::MAIL_DECAY_SECONDS);

        $minutes = $this->minutes();
        $this->email->sendLater($user->email, 'Glosev HRMS Password Reset', $this->email->html(
            'ACCOUNT SECURITY',
            'Password Reset Request',
            e($user->full_name ?: $user->email),
            'We received a request to reset the password of your Glosev HRMS account. Click the button below to choose a new password.',
            'This link expires in '.$minutes.' minutes',
            'It can be used once. If it has expired, request a new one from the Forgot Password page.',
            'Reset Password →',
            e($this->link($user)),
            'If you did not ask to reset your password, ignore this e-mail. Your password stays the same.',
        ));
    }

    /** The absolute link for the e-mail, built from APP_URL rather than the request's Host header. */
    public function link(User $user): string
    {
        $relative = URL::temporarySignedRoute(
            'auth.reset',
            now()->addMinutes($this->minutes()),
            ['user' => $user->id, 'fp' => $this->fingerprint($user)],
            false,
        );

        return $this->email->url($relative);
    }

    /** The account the link was made for, or null if the link was changed, has expired, was already used, or the account is disabled. */
    public function userFromLink(Request $request, int $userId): ?User
    {
        if (! URL::hasValidSignature($request, false)) {
            return null;
        }

        $user = User::where('id', $userId)->where('account_status', 'ENABLED')->first();
        $fingerprint = $request->query('fp');

        if (! $user || ! is_string($fingerprint) || ! hash_equals($this->fingerprint($user), $fingerprint)) {
            return null;
        }

        return $user;
    }

    /** Java UserDAO.updatePassword(userId, hash, false): the new hash, and the forced-reset flag cleared. */
    public function reset(User $user, string $password): void
    {
        $user->forceFill([
            'password_hash' => $this->passwords->make($password),
            'needs_password_reset' => false,
        ])->save();

        $this->email->sendLater($user->email, 'Glosev HRMS Password Changed', $this->email->html(
            'ACCOUNT SECURITY',
            'Your Password Was Changed',
            e($user->full_name ?: $user->email),
            'The password of your Glosev HRMS account was just reset using the link sent to this e-mail address.',
            'Did not do this?',
            'Contact HR or the system administrator straight away.',
            'Sign In to HRMS →',
            e($this->email->url('auth')),
            'This is an automated security notice from Glosev HRMS.',
        ));
    }

    /** Ties the link to the current e-mail and password hash. Keyed with APP_KEY so it reveals nothing about the hash. */
    private function fingerprint(User $user): string
    {
        return substr(hash_hmac('sha256', $user->id.'|'.$user->email.'|'.$user->password_hash, (string) config('app.key')), 0, 32);
    }
}
