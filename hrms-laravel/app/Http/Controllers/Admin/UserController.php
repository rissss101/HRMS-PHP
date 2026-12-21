<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ReadsParameters;
use App\Http\Controllers\Concerns\RedirectsInternally;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AdminContext;
use App\Services\AdminService;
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

    /** Open to any signed-in staff or admin, as in Java (P5, not changed). */
    public function index(Request $request, AdminContext $admins): View
    {
        $adminUser = $admins->current();
        if ($adminUser !== null) {
            $isSuperAdmin = $adminUser->isSuperadmin();
            $isHrAdmin = $adminUser->isHrAdmin();
        } else {
            /** @var User $staff */
            $staff = $request->user('web');
            $isSuperAdmin = $staff->isSuperadmin();
            $isHrAdmin = (int) $staff->role_id === 3;
        }

        $employees = $this->admin->employees();
        $count = fn (string $status) => count(array_filter($employees, fn ($e) => strcasecmp((string) $e->account_status, $status) === 0));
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
            'pendingCount' => $count('PENDING'),
            'adminError' => $query('error'),
            'adminSuccess' => $query('success'),
        ]);
    }

    public function toggle(Request $request, AdminContext $admins): RedirectResponse
    {
        $staff = $request->user('web');
        abort_unless(
            $admins->current()?->isSuperadmin() || ($staff instanceof User && $staff->isSuperadmin()),
            403, 'Only Superadmin can enable or disable user accounts.',
        );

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

        $ok = $this->admin->setStatus($id, $normalized);
        $default = route('admin.dashboard');

        return $this->redirectBackTo($request, $this->param($request, 'returnUrl'), $default,
            $ok ? 'success' : 'error',
            $ok ? 'User #'.$id.' account status updated to '.$normalized.'.' : 'Failed to update status for user #'.$id.'.');
    }
}
