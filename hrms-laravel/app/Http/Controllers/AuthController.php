<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureOnboarded;
use App\Models\User;
use App\Services\AdminContext;
use App\Services\AuthenticatorService;
use App\Services\LoginThrottle;
use App\Services\NotificationService;
use App\Services\PasswordResetService;
use App\Services\PasswordService;
use App\Services\UserRegistrationService;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Throwable;

// Replaces: hrms-java/.../controller/AuthController.java and web/auth.jsp (server part)
class AuthController extends Controller
{
    public function __construct(
        private PasswordService $passwords,
        private LoginThrottle $throttle,
        private UserRegistrationService $registration,
        private PasswordResetService $resets,
        private AuthenticatorService $authenticators,
    ) {}

    public function show(Request $request): Response
    {
        // A query value wins, so old links such as auth.jsp?message=... still work.
        $value = fn (string $key) => is_string($request->query($key)) ? $request->query($key) : session($key);

        // Never from the browser's cache (2026-12-29): on Back the browser reused a stored copy and its message was lost.
        return response($this->page([
            'errorMsg' => $value('error'),
            'successMsg' => $value('message'),
            'view' => $value('view'),
        ]))->header('Cache-Control', 'no-store, private');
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

        if ($this->authenticators->isRequired($user)) {
            $this->authenticators->startSignIn($user);

            return redirect()->route('auth.authenticator');
        }

        return $this->signIn($request, $user);
    }

    /** New on request (2026-12-26): the second step of signing in, the code of the authenticator app (or its first set-up). */
    public function showAuthenticator(): Response|RedirectResponse
    {
        if (! $user = $this->authenticators->waitingUser()) {
            return $this->signInAgain();
        }

        return $this->private(response($this->page([
            'errorMsg' => session('error'),
            'authenticator' => $this->authenticators->signInForm($user)
                + ['action' => route('auth.authenticator.confirm'), 'submit' => 'Sign In'],
        ])));
    }

    public function confirmAuthenticator(Request $request): RedirectResponse
    {
        if (! $user = $this->authenticators->waitingUser()) {
            return $this->signInAgain();
        }

        if ($error = $this->authenticators->confirmSignIn($user, $this->text($request, 'code'))) {
            return redirect()->route('auth.authenticator')->with('error', $error);
        }

        return $this->signIn($request, $user);
    }

    /** Nobody is waiting to enter a code: already signed in (e.g. the Back button), or the 15 minutes are over. */
    private function signInAgain(): RedirectResponse
    {
        return Auth::guard('web')->check()
            ? redirect()->route('dashboard')
            : $this->back(['error' => 'Your sign-in has expired. Please sign in again.']);
    }

    private function signIn(Request $request, User $user): RedirectResponse
    {
        // Changed on request (2026-12-30): one account per browser. A staff sign-in ends an admin login in the same
        // browser, and the new form token makes forms in tabs opened before this sign-in fail safely (HTTP 419).
        if (Auth::guard('admin')->check()) {
            Auth::guard('admin')->logout();
        }
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->regenerateToken();
        $request->session()->forget(AdminContext::VIA_STAFF);
        app(NotificationService::class)->clearShown($user->id);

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
        // New (2026-12-29): leaving the onboarding page (Log Out or the Back button) says why the system was closed.
        $onboarding = ($user = Auth::guard('web')->user()) !== null && ! $user->is_onboarded;

        Auth::guard('web')->logout();
        Auth::guard('admin')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $this->back(['message' => $onboarding ? EnsureOnboarded::LOGGED_OUT : 'You have been logged out.']);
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

        if ($error = PasswordService::ruleError($password)) {
            return $fail($error);
        }

        if ($roleId !== 1 && $roleId !== 2) {
            return $fail('Invalid role selection. Please choose Staff or Supervisor.');
        }

        if ($this->registration->isHodRole($roleId) && $departmentId > 0
            && $this->registration->activeHodUserId($departmentId) !== null) {
            return $fail(UserRegistrationService::HOD_EXISTS);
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

        try {
            $this->registration->register([
                'email' => $email,
                'password_hash' => $this->passwords->make($password),
                'full_name' => $this->text($request, 'fullName'),
                'phone_number' => $this->text($request, 'phone'),
                'address' => $this->text($request, 'address'),
                'role_id' => $roleId,
                'department_id' => $departmentId,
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

        // Changed on request (2026-12-21): Java e-mailed an activation code here. Now the Superadmin approves the registration
        // first (UserRegistrationService::approve e-mails the activation link).
        return $this->back([
            'message' => 'Registration submitted. After the Super Admin approves it, an activation link will be sent to your email.',
        ]);
    }

    /**
     * The page behind the e-mailed activation link. Changed on request (2026-12-26): Java asked for the e-mailed code; now the
     * new user connects an authenticator app by scanning a QR code.
     */
    public function showActivate(Request $request, int $user): Response|RedirectResponse
    {
        if (! $account = $this->registration->userFromLink($request, $user)) {
            return $this->back(['error' => UserRegistrationService::INVALID_LINK]);
        }

        return $this->private(response($this->page([
            'errorMsg' => session('error'),
            'authenticator' => $this->authenticators->setUpForm($account)
                + ['action' => $request->getRequestUri(), 'submit' => 'Activate Account'],
        ])));
    }

    public function activate(Request $request, int $user): RedirectResponse
    {
        if (! $account = $this->registration->userFromLink($request, $user)) {
            return $this->back(['error' => UserRegistrationService::INVALID_LINK]);
        }

        if ($error = $this->registration->activate($account, $this->text($request, 'code'))) {
            return $this->sameLink($request, $error);
        }

        try {
            Mail::raw(
                'Congratulations! Your Glosev HRMS account has been successfully activated. You may now log in to the portal and access your dashboard.',
                fn ($mail) => $mail->to($account->email)->subject('Glosev HRMS Registration Successful')
            );
        } catch (Throwable $e) {
            report($e);
        }

        return $this->back(['message' => 'Account activated successfully. You may now log in.']);
    }

    /**
     * New (2026-12-23): Java's forgot password panel had no server side. E-mails a reset link (PasswordResetService).
     * The answer is the same whether or not the address has an account, so nobody can use the form to find out.
     */
    public function forgot(Request $request): RedirectResponse
    {
        $email = trim((string) $this->text($request, 'email'));
        $retry = fn (string $message) => $this->back(['view' => 'forgot', 'error' => $message]);

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return $retry('Please enter a valid email address.');
        }

        // Counted per IP address (no e-mail in the key): 5 requests a minute, whatever addresses they name.
        if ($blocked = $this->throttle->blockedMessage('forgot', null)) {
            return $retry($blocked);
        }

        $this->throttle->failed('forgot', null);
        $this->resets->sendLink($email);

        return $this->back([
            'message' => 'If an active account uses that email, a password reset link has been sent to it. The link expires in '
                .$this->resets->minutes().' minutes.',
        ]);
    }

    /** The page behind the e-mailed link. It opens only with a valid, unexpired, unused link. */
    public function showReset(Request $request, int $user): Response|RedirectResponse
    {
        if (! $account = $this->resets->userFromLink($request, $user)) {
            return $this->back(['view' => 'forgot', 'error' => PasswordResetService::INVALID_LINK]);
        }

        return $this->private(response($this->page([
            'errorMsg' => session('error'),
            'resetAction' => $request->getRequestUri(),
            'resetEmail' => $account->email,
        ])));
    }

    /** Saves the new password. The link is checked again, and the rules are those of registration. */
    public function reset(Request $request, int $user): RedirectResponse
    {
        if (! $account = $this->resets->userFromLink($request, $user)) {
            return $this->back(['view' => 'forgot', 'error' => PasswordResetService::INVALID_LINK]);
        }

        $password = $this->text($request, 'password');

        if ($password === null || $password !== $this->text($request, 'confirmPassword')) {
            return $this->sameLink($request, 'Passwords do not match.');
        }

        if ($error = PasswordService::ruleError($password)) {
            return $this->sameLink($request, $error);
        }

        $this->resets->reset($account, $password);
        $this->throttle->clear('login', $account->email);

        return $this->back(['message' => 'Your password has been reset successfully. Please sign in with your new password.']);
    }

    /** The login page (all cards) with the given messages. */
    private function page(array $data): View
    {
        return view('auth.index', $data + [
            'departments' => DB::table('departments')->orderBy('name')->pluck('name', 'id'),
            'domains' => config('hrms.allowed_email_domains'),
            'errorMsg' => null,
            'successMsg' => null,
            'view' => null,
            'resetAction' => null,
            'resetEmail' => null,
            'authenticator' => null,
        ]);
    }

    /** Back to the page behind an e-mailed link, with a message. */
    private function sameLink(Request $request, string $error): RedirectResponse
    {
        return $this->private(redirect()->to($request->getSchemeAndHttpHost().$request->getRequestUri())->with('error', $error));
    }

    /** For a page with a link's signature or an authenticator key: keep it out of caches and out of the Referer sent to other sites. */
    private function private(Response|RedirectResponse $response): Response|RedirectResponse
    {
        return $response->withHeaders(['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer']);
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
}
