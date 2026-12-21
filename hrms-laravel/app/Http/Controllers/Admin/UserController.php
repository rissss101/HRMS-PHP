<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ReadsParameters;
use App\Http\Controllers\Concerns\RedirectsInternally;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AdminContext;
use App\Services\AdminService;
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

    public function __construct(private AdminService $admin) {}

    /** Changed on request (2026-12-21, P5): the admin portal only. Java let any signed-in staff member open it. */
    public function index(Request $request, AdminContext $admins): View|RedirectResponse
    {
        $adminUser = $admins->current();
        if ($adminUser === null) {
            return redirect()->route('dashboard', ['error' => 'Access denied. This page is for administrators only.']);
        }
        $isSuperAdmin = $adminUser->isSuperadmin();
        $isHrAdmin = $adminUser->isHrAdmin();

        // New registrations first, so the Superadmin finds them at the top of the list.
        $employees = collect($this->admin->employees())->sortBy(fn ($e) => match ($e->registration) {
            'AWAITING_APPROVAL' => 0, 'CODE_SENT' => 1, default => 2,
        })->values()->all();
        $count = fn (string $status) => count(array_filter($employees, fn ($e) => ($e->registration ?? $e->account_status) === $status));
        $query = fn (string $key) => is_string($request->query($key)) ? $request->query($key) : null;

        return view('admin.user-management', [
            'pageTitle' => 'User Management',
            'activePage' => 'user_management',
            'isSuperAdmin' => $isSuperAdmin,
            'isHrAdmin' => $isHrAdmin,
            'empList' => $employees,
            'totalEmp' => count($employees),
            'activeCount' => $count('ENABLED'),
            'inactiveCount' => $count('DISABLED'),
            'pendingCount' => $count('AWAITING_APPROVAL'),
            'adminError' => $query('error'),
            'adminSuccess' => $query('success'),
        ]);
    }

    /** New on request (2026-12-21), not in Java: approve a registration and e-mail its activation code (or send a new code). */
    public function approve(Request $request, AdminContext $admins, UserRegistrationService $registration): RedirectResponse
    {
        abort_unless($this->isSuperadmin($request, $admins), 403, 'Only Superadmin can approve registrations.');

        $error = $registration->approve((int) $this->param($request, 'userId'));

        return $this->redirectBackTo($request, $this->param($request, 'returnUrl'), route('admin.users.index'),
            $error === null ? 'success' : 'error',
            $error ?? 'Registration approved. The activation code was sent to the user\'s email.');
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
        $ok = $this->admin->setStatus($id, $normalized);

        return $this->redirectBackTo($request, $this->param($request, 'returnUrl'), $default,
            $ok ? 'success' : 'error',
            $ok ? 'User #'.$id.' account status updated to '.$normalized.'.' : 'Failed to update status for user #'.$id.'.');
    }
}
