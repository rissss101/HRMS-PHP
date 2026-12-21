<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SuperAdmin;
use App\Services\AdminContext;
use App\Services\LoginThrottle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

// Replaces: hrms-java/.../controller/admin/AdminAuthController.java and dao/admin/AdminDAO.authenticate()
class AuthController extends Controller
{
    public function __construct(private AdminContext $admins, private LoginThrottle $throttle) {}

    public function show(Request $request): View|RedirectResponse
    {
        if ($this->admins->current()) {
            return redirect()->route('admin.dashboard');
        }

        $value = fn (string $key) => is_string($request->query($key)) ? $request->query($key) : session($key);

        return view('admin.login', ['errorMsg' => $value('error'), 'messageMsg' => $value('message')]);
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

    private function fail(string $message): RedirectResponse
    {
        return redirect()->route('admin.login')->with('error', $message);
    }
}
