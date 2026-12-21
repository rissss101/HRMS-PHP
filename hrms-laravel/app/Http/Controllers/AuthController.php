<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AdminContext;
use App\Services\LoginThrottle;
use App\Services\PasswordService;
use App\Services\UserRegistrationService;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Throwable;

// Replaces: hrms-java/.../controller/AuthController.java and web/auth.jsp (server part)
class AuthController extends Controller
{
    /** Mirrors COMMON_PASSWORDS in public/assets/js/auth.js. */
    private const PASSWORD_BLACKLIST = [
        'password', 'password1', 'password12', 'password123',
        'admin', 'admin123', 'admin1234',
        'qwerty', 'qwert', 'qwerty123',
        '123456', '1234567', '12345678', '123456789',
        'letmein', 'welcome', 'iloveyou', 'monkey',
        'dragon', 'master', 'sunshine', 'princess',
        'glosev', 'glosev123', 'hrms', 'hrms123',
    ];

    public function __construct(
        private PasswordService $passwords,
        private LoginThrottle $throttle,
        private UserRegistrationService $registration,
    ) {}

    public function show(Request $request): View
    {
        // A query value wins, so old links such as auth.jsp?message=... still work.
        $value = fn (string $key) => is_string($request->query($key)) ? $request->query($key) : session($key);

        return view('auth.index', [
            'errorMsg' => $value('error'),
            'successMsg' => $value('message'),
            'view' => $value('view'),
            'activeEmail' => $value('email'),
            'departments' => DB::table('departments')->orderBy('name')->pluck('name', 'id'),
            'domains' => config('hrms.allowed_email_domains'),
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $email = $this->text($request, 'email');

        if ($blocked = $this->throttle->blockedMessage('login', $email)) {
            return $this->back(['error' => $blocked]);
        }

        $password = $this->text($request, 'password');
        $user = User::where('email', $email)->where('account_status', 'ENABLED')->first();

        if (! $user || $password === null || ! $this->passwords->check($password, $user->password_hash)) {
            $this->throttle->failed('login', $email);

            return $this->back(['error' => 'Invalid credentials or disabled account']);
        }

        $this->throttle->clear('login', $email);

        if ($this->passwords->shouldUpgrade($user->password_hash)) {
            $user->forceFill(['password_hash' => $this->passwords->make($password)])->save();
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->forget(AdminContext::VIA_STAFF);

        if ($user->needs_password_reset) {
            return redirect('reset-password.jsp'); // the page does not exist in Java either (B3)
        }

        if (! $user->is_onboarded) {
            return redirect()->route('onboarding.show');
        }

        if ($user->isSuperadmin()) {
            $request->session()->put(AdminContext::VIA_STAFF, true);

            return redirect()->route('admin.dashboard');
        }

        return redirect()->route('dashboard');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        Auth::guard('admin')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $this->back(['message' => 'You have been logged out.']);
    }

    public function register(Request $request): RedirectResponse
    {
        $email = $this->text($request, 'email');
        $password = $this->text($request, 'password');
        $roleId = (int) $this->text($request, 'roleId');
        $departmentId = (int) $this->text($request, 'departmentId');
        $employmentType = $this->text($request, 'employmentType');
        $internDuration = $this->text($request, 'internDuration');

        $fail = fn (string $message) => $this->back(['view' => 'register', 'error' => $message]);

        if ($password === null || $password !== $this->text($request, 'confirmPassword')) {
            return $fail('Passwords do not match.');
        }

        $domains = config('hrms.allowed_email_domains');
        $at = strrpos((string) $email, '@');

        if (! $at || ! in_array(strtolower(substr($email, $at + 1)), $domains, true)) {
            return $fail('Only @'.implode(' or @', $domains).' emails are allowed.');
        }

        if ($error = $this->passwordError($password)) {
            return $fail($error);
        }

        if ($roleId !== 1 && $roleId !== 2) {
            return $fail('Invalid role selection. Please choose Staff or Supervisor.');
        }

        if ($this->registration->isHodRole($roleId) && $departmentId > 0
            && $this->registration->activeHodUserId($departmentId) !== null) {
            return $fail('This department already has an active Head of Department and the current account must be deactivated first.');
        }

        if ($roleId === 1) {
            if (! $employmentType) {
                return $fail('Please select an Employment Type for Staff roles.');
            }

            if ($employmentType === 'Intern') {
                if (! $internDuration) {
                    return $fail('Please select an Intern Duration.');
                }

                if ((int) $internDuration < 2 || (int) $internDuration > 6) {
                    return $fail('Intern duration must be between 2 and 6 months.');
                }
            }
        }

        if (User::where('email', $email)->exists()) {
            return $fail('Email is already registered.');
        }

        $code = sprintf('%06d', random_int(0, 999998));

        try {
            $this->registration->register([
                'email' => $email,
                'password_hash' => $this->passwords->make($password),
                'full_name' => $this->text($request, 'fullName'),
                'phone_number' => $this->text($request, 'phone'),
                'address' => $this->text($request, 'address'),
                'role_id' => $roleId,
                'department_id' => $departmentId,
                'activation_code' => $code,
                'emergency_contact_phone' => $this->text($request, 'emergencyContactPhone'),
                'emergency_contact_relation' => $this->text($request, 'emergencyContactRelation'),
                // Supervisors do not choose a contract type.
                'employment_type' => $roleId === 1 ? $employmentType : 'Permanent',
                'intern_duration' => $roleId === 1 && $employmentType === 'Intern' ? (int) $internDuration : null,
            ]);
        } catch (QueryException $e) {
            report($e);

            return $fail('Registration failed.');
        }

        try {
            Mail::raw('Your activation code is: '.$code, fn ($mail) => $mail->to($email)->subject('Activate your Glosev HRMS Account'));
        } catch (Throwable $e) {
            report($e);

            return $fail('Failed to send activation email.');
        }

        return $this->back([
            'view' => 'activate',
            'email' => $email,
            'message' => 'Please enter the activation code sent to your email.',
        ]);
    }

    public function activate(Request $request): RedirectResponse
    {
        $email = $this->text($request, 'email');
        $retry = fn (string $message) => $this->back(['view' => 'activate', 'email' => $email, 'error' => $message]);

        if ($blocked = $this->throttle->blockedMessage('activate', $email)) {
            return $retry($blocked);
        }

        if (! $this->registration->activate($email, $this->text($request, 'code'))) {
            $this->throttle->failed('activate', $email);

            return $retry('Invalid activation code.');
        }

        $this->throttle->clear('activate', $email);

        try {
            Mail::raw(
                'Congratulations! Your Glosev HRMS account has been successfully activated. You may now log in to the portal and access your dashboard.',
                fn ($mail) => $mail->to($email)->subject('Glosev HRMS Registration Successful')
            );
        } catch (Throwable $e) {
            report($e);
        }

        return $this->back(['message' => 'Account activated successfully. You may now log in.']);
    }

    /** The "forgot password" panel has no server side in Java either. */
    public function forgot(): RedirectResponse
    {
        return $this->back(['error' => 'Invalid action']);
    }

    private function back(array $flash): RedirectResponse
    {
        $redirect = redirect()->route('login');

        foreach ($flash as $key => $value) {
            $redirect->with($key, $value);
        }

        return $redirect;
    }

    /** A request value as a string; anything else (e.g. an array) counts as missing. */
    private function text(Request $request, string $key): ?string
    {
        $value = $request->input($key);

        return is_string($value) ? $value : null;
    }

    private function passwordError(string $password): ?string
    {
        return match (true) {
            mb_strlen($password) < 8 => 'Password must be at least 8 characters long.',
            ! preg_match('/[A-Z]/', $password) => 'Password must contain at least one uppercase letter.',
            ! preg_match('/[a-z]/', $password) => 'Password must contain at least one lowercase letter.',
            ! preg_match('/[0-9]/', $password) => 'Password must contain at least one number (0–9).',
            ! preg_match('/[!@#$%^&*()\-_=+\[\]{};\':",.\/<>?\\\\|`~]/', $password) => 'Password must contain at least one special character (!@#$%...).',
            in_array(strtolower($password), self::PASSWORD_BLACKLIST, true) => 'This password is too common. Please choose a stronger one.',
            default => null,
        };
    }
}
