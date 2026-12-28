<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SuperAdmin;
use App\Services\AdminContext;
use App\Services\AuthenticatorService;
use App\Services\LoginThrottle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

// Replaces: hrms-java/.../controller/admin/AdminAuthController.java and dao/admin/AdminDAO.authenticate()
class AuthController extends Controller
{
    public function __construct(
        private AdminContext $admins,
        private LoginThrottle $throttle,
        private AuthenticatorService $authenticators,
    ) {}

    public function show(Request $request): View|RedirectResponse
    {
        if ($this->admins->current()) {
            return redirect()->route('admin.dashboard');
        }

        $value = fn (string $key) => is_string($request->query($key)) ? $request->query($key) : session($key);

        return view('admin.login', ['errorMsg' => $value('error'), 'messageMsg' => $value('message'), 'authenticator' => null]);
    }

    public function login(Request $request): RedirectResponse
    {
        $username = is_string($request->input('username')) ? trim($request->input('username')) : '';
        $password = is_string($request->input('password')) ? $request->input('password') : '';

        if ($username === '' || trim($password) === '') {
            return $this->fail('Username and password are required.');
        }

        if ($blocked = $this->throttle->blockedMessage('admin-login', $username)) {
            return $this->fail($blocked);
        }

        $admin = SuperAdmin::where('username', $username)->first();

        if (! $admin || ! password_verify($password, (string) $admin->password_hash)) {
            $this->throttle->failed('admin-login', $username);
            logger()->warning('Failed admin login attempt', ['username' => $username, 'ip' => $request->ip()]);

            return $this->fail('Invalid credentials. Please try again.');
        }

        $this->throttle->clear('admin-login', $username);
        $this->authenticators->startSignIn($admin);

        return redirect()->route('admin.authenticator');
    }

    /** New on request (2026-12-26): the second step of signing in, the code of the authenticator app (or its first set-up). */
    public function showAuthenticator(): Response|RedirectResponse
    {
        if (! $admin = $this->authenticators->waitingAdmin()) {
            return $this->signInAgain();
        }

        return response()->view('admin.login', [
            'errorMsg' => session('error'),
            'messageMsg' => null,
            'authenticator' => $this->authenticators->signInForm($admin)
                + ['action' => route('admin.authenticator.confirm'), 'submit' => 'Sign In to Admin Portal'],
        ], 200, ['Cache-Control' => 'no-store, private']); // the page can hold the key of the app
    }

    public function confirmAuthenticator(Request $request): RedirectResponse
    {
        if (! $admin = $this->authenticators->waitingAdmin()) {
            return $this->signInAgain();
        }

        if ($error = $this->authenticators->confirmSignIn($admin, is_string($request->input('code')) ? $request->input('code') : null)) {
            logger()->warning('Failed admin login attempt (authenticator code)', ['username' => $admin->username, 'ip' => $request->ip()]);

            return redirect()->route('admin.authenticator')->with('error', $error);
        }

        Auth::guard('admin')->login($admin);
        $request->session()->regenerate();
        $request->session()->forget(AdminContext::VIA_STAFF);

        return redirect()->route('admin.dashboard');
    }

    public function logout(Request $request): RedirectResponse
    {
        $viaStaff = (bool) $request->session()->get(AdminContext::VIA_STAFF);

        Auth::guard('admin')->logout();

        if ($viaStaff) {
            // One person, one sign-in: end both.
            Auth::guard('web')->logout();
            $request->session()->invalidate();
        } else {
            // A separate staff login in the same browser stays, as in Java.
            $request->session()->regenerate(true);
        }

        $request->session()->regenerateToken();

        return redirect()->route('admin.login')->with('message', 'Logged out successfully.');
    }

    /** Nobody is waiting to enter a code: already signed in (e.g. the Back button), or the 15 minutes are over. */
    private function signInAgain(): RedirectResponse
    {
        return $this->admins->current()
            ? redirect()->route('admin.dashboard')
            : $this->fail('Your sign-in has expired. Please sign in again.');
    }

    private function fail(string $message): RedirectResponse
    {
        return redirect()->route('admin.login')->with('error', $message);
    }
}
