<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ReadsParameters;
use App\Http\Controllers\Concerns\RedirectsInternally;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AdminActionNotifier;
use App\Services\AdminContext;
use App\Services\AdminService;
use App\Services\AuthenticatorService;
use App\Services\UserRegistrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/*
 * Replaces: hrms-java/.../controller/admin/ToggleUserStatusServlet.java and the page web/admin/user-management.jsp
 * (web/user-management.jsp only forwarded to it).
 */
class UserController extends Controller
{
    use ReadsParameters;
    use RedirectsInternally;

    public function __construct(private AdminService $admin, private AdminActionNotifier $log) {}

    /** Changed on request (2026-12-21, P5): the admin portal only. Java let any signed-in staff member open it. */
    public function index(Request $request, AdminContext $admins): View|RedirectResponse
    {
        $adminUser = $admins->current();
        if ($adminUser === null) {
            return redirect()->route('dashboard', ['error' => 'Access denied. This page is for administrators only.']);
        }
        $isSuperAdmin = $adminUser->isSuperadmin();
        $isHrAdmin = $adminUser->isHrAdmin();

        $employees = $this->admin->employees();
        $count = fn (string $status) => count(array_filter($employees, fn ($e) => ($e->registration === null ? $e->account_status : 'PENDING') === $status));
        $query = fn (string $key) => is_string($request->query($key)) ? $request->query($key) : null;

        return view('admin.user-management', [
            'pageTitle' => $isSuperAdmin ? 'User Management' : 'Employee Directory',
            'activePage' => 'user_management',
            'isSuperAdmin' => $isSuperAdmin,
            'isHrAdmin' => $isHrAdmin,
            'empList' => $employees,
            'departments' => collect($employees)->pluck('dept_name')->filter()->unique()->sort()->values()->all(),
            'totalEmp' => count($employees),
            'activeCount' => $count('ENABLED'),
            'inactiveCount' => $count('DISABLED'),
            'pendingCount' => $count('PENDING'),
            'awaitingCount' => count(array_filter($employees, fn ($e) => $e->registration === 'AWAITING_APPROVAL')),
            'adminError' => $query('error'),
            'adminSuccess' => $query('success'),
        ]);
    }

    /**
     * New on request (2026-12-22), not in Java: the "Reporting Structure" tab of User Management. Superadmin changes supervisors
     * and roles; HR Admin sees it read-only. Messages are flashed so the address stays /admin/users/structure.
     */
    public function structure(AdminContext $admins, \App\Services\ReportingStructureService $structure): View|RedirectResponse
    {
        $adminUser = $admins->current();
        if ($adminUser === null) {
            return redirect()->route('dashboard', ['error' => 'Access denied. This page is for administrators only.']);
        }
        $people = $structure->people();
        $order = fn (string $dept) => $dept === 'Management' ? '0' : ($dept === 'No department' ? '2' : '1'.$dept);
        $groups = collect($people)->groupBy('department')->sortBy(fn ($rows, $dept) => $order((string) $dept))
            ->map(fn ($rows) => $rows->sortBy(fn ($p) => [$p['ceoTier'] ? 0 : 1, $p['reports'] > 0 ? 0 : 1, $p['name']])->values());

        return view('admin.reporting-structure', [
            'pageTitle' => $adminUser->isSuperadmin() ? 'User Management' : 'Employee Directory',
            'activePage' => 'user_management',
            'isSuperAdmin' => $adminUser->isSuperadmin(),
            'isHrAdmin' => $adminUser->isHrAdmin(),
            'people' => $people,
            'groups' => $groups,
            'roles' => \Illuminate\Support\Facades\DB::table('roles')->orderBy('id')->get(['id', 'name']),
            'ceoName' => collect($people)->firstWhere('id', app(\App\Services\ApproverRules::class)->ceoUserId())['name'] ?? null,
            'adminError' => session('adminError'),
            'adminSuccess' => session('adminSuccess'),
        ]);
    }

    public function changeReporting(Request $request, AdminContext $admins, \App\Services\ReportingStructureService $structure): RedirectResponse
    {
        abort_unless($admins->current()?->isSuperadmin(), 403, 'Only Superadmin can change the reporting structure.');

        $id = fn (string $key) => preg_match('/^\d+$/D', trim((string) $request->input($key))) === 1 ? (int) $request->input($key) : null;
        $userId = $id('userId');
        $roleId = $id('roleId');
        $managerId = $id('managerId'); // empty: no supervisor
        $shown = $id('shownManagerId');
        $back = redirect()->route('admin.users.structure');

        if ($userId === null || $roleId === null || (trim((string) $request->input('managerId')) !== '' && $managerId === null)) {
            return $back->with('adminError', 'Missing or invalid details. Please try again.');
        }
        if (($refusal = $structure->refusal($userId, $managerId, $roleId)) !== null) {
            return $back->with('adminError', $refusal);
        }
        $before = $this->log->account($userId);
        [$type, $message] = $structure->change($userId, $managerId, $roleId, $shown);
        $this->log->accountChanged($before);

        return $back->with($type === 'error' ? 'adminError' : 'adminSuccess', $message);
    }

    /** New on request (2026-12-22), not in Java: the registrations waiting for approval or activation. Superadmin only, like the Approve button. */
    public function activations(Request $request, AdminContext $admins): View|RedirectResponse
    {
        if ($admins->current() === null) {
            return redirect()->route('dashboard', ['error' => 'Access denied. This page is for administrators only.']);
        }
        if (! $this->isSuperadmin($request, $admins)) {
            return redirect()->route('admin.dashboard', ['error' => 'Only Superadmin can review new registrations.']);
        }

        $registrations = collect($this->admin->registrations());
        $query = fn (string $key) => is_string($request->query($key)) ? $request->query($key) : null;

        return view('admin.activations', [
            'pageTitle' => 'Account Activations',
            'activePage' => 'activations',
            'awaiting' => $registrations->where('registration', 'AWAITING_APPROVAL')->values(),
            'linkSent' => $registrations->where('registration', 'LINK_SENT')->values(),
            'adminError' => $query('error'),
            'adminSuccess' => $query('success'),
        ]);
    }

    /** New on request (2026-12-21), not in Java: approve a registration and e-mail its activation link (or send a new link). */
    public function approve(Request $request, AdminContext $admins, UserRegistrationService $registration): RedirectResponse
    {
        abort_unless($this->isSuperadmin($request, $admins), 403, 'Only Superadmin can approve registrations.');

        $error = $registration->approve((int) $this->param($request, 'userId'));
        if ($error === null) {
            $person = $this->log->account((int) $this->param($request, 'userId'));
            $this->log->done('Registration Approved', AdminActionNotifier::name($person), 'A new registration was approved and the activation link was e-mailed to the staff member.',
                ['Staff' => AdminActionNotifier::name($person), 'E-mail' => $person?->email, 'Role' => $person?->role], 'users');
        }

        return $this->redirectBackTo($request, $this->param($request, 'returnUrl'), route('admin.activations'),
            $error === null ? 'success' : 'error',
            $error ?? 'Registration approved. The activation link was sent to the user\'s email.');
    }

    /** New on request (2026-12-26), not in Java: for a lost or new phone. The user scans a new QR code at the next sign-in. */
    public function resetAuthenticator(Request $request, AdminContext $admins, AuthenticatorService $authenticators): RedirectResponse
    {
        abort_unless($this->isSuperadmin($request, $admins), 403, 'Only Superadmin can reset an authenticator.');

        $user = User::find((int) $this->param($request, 'userId'));
        $by = $admins->current()?->username ?? $request->user('web')->full_name;
        $done = $user !== null && $authenticators->reset($user, (string) $by);
        if ($done) {
            $this->log->done('Staff Authenticator Reset', AdminActionNotifier::name($user), 'The authenticator app of a staff member was reset. They scan a new QR code at their next sign-in.',
                ['Staff' => AdminActionNotifier::name($user), 'E-mail' => $user->email], 'users');
        }

        return $this->redirectBackTo($request, $this->param($request, 'returnUrl'), route('admin.users.index'),
            $done ? 'success' : 'error',
            $done ? 'The authenticator of '.($user->full_name ?: $user->email).' was reset. They scan a new QR code at their next sign-in.'
                : 'This account has no authenticator to reset.');
    }

    private function isSuperadmin(Request $request, AdminContext $admins): bool
    {
        $staff = $request->user('web');

        return $admins->current()?->isSuperadmin() || ($staff instanceof User && $staff->isSuperadmin());
    }

    public function toggle(Request $request, AdminContext $admins): RedirectResponse
    {
        abort_unless($this->isSuperadmin($request, $admins), 403, 'Only Superadmin can enable or disable user accounts.');

        $userId = $this->param($request, 'userId');
        if ($userId === null || trim($userId) === '') {
            $userId = $this->param($request, 'id');
        }
        $status = $this->param($request, 'status');
        if ($status === null || trim($status) === '') {
            $status = $this->param($request, 'account_status');
        }
        $action = $this->param($request, 'action');
        if ($status === null && $action !== null) {
            $status = match (strtolower($action)) {
                'enable', 'activate' => 'ACTIVE',
                'disable', 'deactivate' => 'INACTIVE',
                'suspend' => 'SUSPENDED',
                default => null,
            };
        }

        if ($userId === null || trim($userId) === '' || $status === null || trim($status) === '') {
            return redirect()->route('admin.dashboard', ['error' => 'Missing userId or status parameter.']);
        }
        $text = trim($userId);
        if (preg_match('/^[+-]?\d+$/D', $text) !== 1 || (int) $text > 2147483647 || (int) $text < -2147483648) {
            return redirect()->route('admin.dashboard', ['error' => 'Invalid user ID format.']);
        }
        $id = (int) $text;

        $normalized = AdminService::storedStatus($status);

        $default = route('admin.dashboard');
        if ($refusal = $this->admin->statusRefusal($id, $normalized)) {
            return $this->redirectBackTo($request, $this->param($request, 'returnUrl'), $default, 'error', $refusal);
        }
        $before = $this->log->account($id);
        $ok = $this->admin->setStatus($id, $normalized);
        $this->log->accountChanged($before);

        return $this->redirectBackTo($request, $this->param($request, 'returnUrl'), $default,
            $ok ? 'success' : 'error',
            $ok ? 'User #'.$id.' account status updated to '.$normalized.'.' : 'Failed to update status for user #'.$id.'.');
    }
}
