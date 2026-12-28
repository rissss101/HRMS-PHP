<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ReadsParameters;
use App\Http\Controllers\Controller;
use App\Models\SuperAdmin;
use App\Services\AdminContext;
use App\Services\AdminProfileService;
use App\Services\AuthenticatorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/*
 * New on request (28 Dec 2026), no Java original: My Profile of the admin portal, for Superadmin and HR Admin. Notification
 * e-mail, password and authenticator app of the signed-in admin, never of another account (see AdminProfileService).
 */
class ProfileController extends Controller
{
    use ReadsParameters;

    /** The buttons under the account box: address => [label, icon]. Only the chosen one is shown (changed on request, 28 Dec 2026). */
    public const SECTIONS = [
        'email' => ['Notification Email', 'mail'],
        'password' => ['Reset Password', 'lock'],
        'authenticator' => ['Authenticator Setting', 'phonelink_lock'],
    ];

    public function __construct(
        private AdminContext $admins,
        private AdminProfileService $profile,
        private AuthenticatorService $authenticators,
    ) {}

    public function show(string $section = 'email'): Response
    {
        $admin = $this->admins->current();
        $moving = $section === 'authenticator' && $admin->exists && $this->authenticators->isMoving($admin);

        return response()->view('admin.profile', [
            'pageTitle' => 'My Profile',
            'activePage' => 'profile',
            'sections' => self::SECTIONS,
            'section' => $section,
            'admin' => $admin,
            'ownAccount' => $admin->exists,
            'emailSaved' => $this->profile->hasNotificationEmail($admin),
            'authenticator' => $moving ? $this->authenticators->setUpForm($admin)
                + ['action' => route('admin.profile.authenticator.confirm'), 'submit' => 'Connect New Phone'] : null,
            'formError' => session('profileError'),
            'adminSuccess' => session('adminSuccess'),
        ], 200, ['Cache-Control' => 'no-store, private']); // the page can hold the key of the app
    }

    public function email(Request $request): RedirectResponse
    {
        $admin = $this->account();
        $error = $this->profile->changeEmail($admin, (string) $this->param($request, 'email'), $this->param($request, 'code'));

        return $error === null
            ? $this->saved('email', 'Saved. We sent an email to '.$admin->email.'. If it does not arrive, please check the address.')
            : $this->refused('email', $error)->withInput($request->only('email'));
    }

    public function password(Request $request): RedirectResponse
    {
        $error = $this->profile->changePassword($this->account(), (string) $this->param($request, 'currentPassword'),
            (string) $this->param($request, 'newPassword'), (string) $this->param($request, 'confirmPassword'), $this->param($request, 'code'));

        return $error === null ? $this->saved('password', 'Your password was changed. Use it at your next sign-in.') : $this->refused('password', $error);
    }

    /** Moving to a new phone: the code of the old app first, then the page shows the QR code for the new one. */
    public function moveAuthenticator(Request $request): RedirectResponse
    {
        $error = $this->authenticators->startMove($this->account(), $this->param($request, 'code'));

        return $error === null ? $this->back('authenticator') : $this->refused('authenticator', $error);
    }

    public function confirmAuthenticator(Request $request): RedirectResponse
    {
        $error = $this->profile->finishAuthenticatorMove($this->account(), $this->param($request, 'code'));

        return $error === null
            ? $this->saved('authenticator', 'Your new phone is connected. The code of the old phone no longer works.')
            : $this->refused('authenticator', $error);
    }

    public function cancelAuthenticator(): RedirectResponse
    {
        $this->authenticators->cancelMove($this->account());

        return $this->back('authenticator');
    }

    /** A Superadmin who came in through the staff login has no admin account; their e-mail and password belong to the staff account. */
    private function account(): SuperAdmin
    {
        $admin = $this->admins->current();
        abort_unless($admin?->exists, 403, 'You are signed in with a staff account. Sign in on the admin login page to change these settings.');

        return $admin;
    }

    private function saved(string $section, string $message): RedirectResponse
    {
        return $this->back($section)->with('adminSuccess', $message);
    }

    private function refused(string $form, string $message): RedirectResponse
    {
        return $this->back($form)->with('profileError', ['form' => $form, 'text' => $message]);
    }

    private function back(string $section): RedirectResponse
    {
        return redirect()->route('admin.profile.section', $section);
    }
}
