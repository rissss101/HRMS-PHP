<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ReadsParameters;
use App\Http\Controllers\Controller;
use App\Services\AdminActionNotifier;
use App\Services\AdminContext;
use App\Services\AdminService;
use App\Services\ApprovalService;
use App\Services\LeaveSweepService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/*
 * Replaces: hrms-java/.../controller/admin/AdminDashboardController.java (/admin/dashboard) and the page web/admin/dashboard.jsp.
 * One route and method per "action" of the Java POST; the old POST URL still dispatches on "action".
 */
class DashboardController extends Controller
{
    use ReadsParameters;

    public function __construct(private AdminService $admin, private ApprovalService $approvals, private AdminActionNotifier $log) {}

    public function index(Request $request, AdminContext $admins, LeaveSweepService $sweep): View
    {
        $user = $admins->current();
        $isSuperAdmin = (bool) $user?->isSuperadmin();
        $isHrAdmin = (bool) $user?->isHrAdmin();

        $sweep->run();

        // CEO requests are shown to the HR Admin only; the Superadmin does not handle them (Java Task 1).
        $leaves = $isHrAdmin ? $this->approvals->pendingLeaves('HR Admin', '') : collect();
        $claims = $isHrAdmin ? $this->approvals->pendingClaims('HR Admin', '') : collect();
        $activities = $isHrAdmin ? $this->approvals->pendingActivities('HR Admin', '') : collect();

        $query = fn (string $key) => is_string($request->query($key)) ? $request->query($key) : null;

        // Tidied on request (2026-12-22): the staff table moved to the Users page; the dashboard shows counts and to-dos.
        $employees = collect($this->admin->employees());

        return view('admin.dashboard', [
            'pageTitle' => 'Dashboard',
            'activePage' => 'dashboard',
            'adminUser' => $user,
            'isSuperAdmin' => $isSuperAdmin,
            'isHrAdmin' => $isHrAdmin,
            'totalEmployees' => $this->admin->totalEmployees(),
            'activeCount' => $employees->whereNull('registration')->where('account_status', 'ENABLED')->count(),
            'disabledCount' => $employees->whereNull('registration')->where('account_status', 'DISABLED')->count(),
            'pendingActivations' => $this->admin->pendingActivations(),
            'registrations' => $isSuperAdmin ? collect($this->admin->registrations())->take(5) : collect(),
            'totalCeoPending' => $leaves->count() + $claims->count() + $activities->count(),
            'ceoPendingLeaves' => $leaves,
            'ceoPendingClaims' => $claims,
            'ceoPendingActivities' => $activities,
            'adminError' => $query('error') ?? $query('adminError'),
            'adminSuccess' => $query('success') ?? $query('adminSuccess'),
        ]);
    }

    /** The Java POST: one URL, the "action" field says what to do. */
    public function legacy(Request $request, AdminContext $admins): RedirectResponse
    {
        return match ($this->param($request, 'action')) {
            'setEmployeeStatus' => $this->setStatus($request, $admins),
            'setEmployeeRole', 'promoteToHod' => $this->setRole($request, $admins),
            'approveCeoRequest' => $this->approveCeo($request, $admins),
            'rejectCeoRequest' => $this->rejectCeo($request, $admins),
            default => $this->back('error', 'Unknown admin action.'),
        };
    }

    public function setStatus(Request $request, AdminContext $admins): RedirectResponse
    {
        abort_unless($admins->current()?->isSuperadmin(), 403, 'Only Superadmin can enable or disable user accounts.');

        $userId = $this->param($request, 'userId');
        $status = $this->param($request, 'status');
        if ($userId === null || $status === null) {
            return $this->back('error', 'Missing parameters.');
        }
        $id = $this->int($userId);
        if ($id === null) {
            return $this->back('error', 'Invalid employee ID.');
        }

        if ($refusal = $this->admin->statusRefusal($id, $status)) {
            return $this->back('error', $refusal);
        }

        $before = $this->log->account($id);
        $done = $this->admin->setStatus($id, strtoupper(trim($status)));
        $this->log->accountChanged($before);

        return $done
            ? $this->back('success', 'Employee status updated to '.AdminService::storedStatus($status).'.')
            : $this->back('error', 'Failed to update employee status.');
    }

    public function setRole(Request $request, AdminContext $admins): RedirectResponse
    {
        abort_unless($admins->current()?->isSuperadmin(), 403, 'Only Superadmin can change employee roles.');

        $userId = $this->param($request, 'userId');
        $roleId = $this->param($request, 'roleId');
        if ($userId === null || $roleId === null) {
            return $this->back('error', 'Missing parameters.');
        }
        $uid = $this->int($userId);
        $rid = $this->int($roleId);
        if ($uid === null || $rid === null) {
            return $this->back('error', 'Invalid ID format.');
        }

        if ($refusal = $this->admin->roleRefusal($uid, $rid)) {
            return $this->back('error', $refusal);
        }

        $before = $this->log->account($uid);
        $done = $this->admin->setRole($uid, $rid);
        $this->log->accountChanged($before);

        return $done
            ? $this->back('success', 'Employee role updated successfully.')
            : $this->back('error', 'Failed to update employee role.');
    }

    public function approveCeo(Request $request, AdminContext $admins): RedirectResponse
    {
        abort_unless($admins->current()?->isHrAdmin(), 403, 'Only HR Admin can approve CEO applications.');

        return $this->decideCeo($request, $admins, true);
    }

    public function rejectCeo(Request $request, AdminContext $admins): RedirectResponse
    {
        abort_unless($admins->current()?->isHrAdmin(), 403, 'Only HR Admin can reject CEO applications.');

        return $this->decideCeo($request, $admins, false);
    }

    private function decideCeo(Request $request, AdminContext $admins, bool $approve): RedirectResponse
    {
        $type = $this->param($request, 'type');
        $requestId = $this->param($request, 'requestId');
        if ($type === null || $requestId === null || trim($requestId) === '') {
            return $this->back('error', 'Missing required request parameters.');
        }
        $id = $this->int($requestId);
        if ($id === null) {
            return $this->back('error', 'Invalid request ID format.');
        }
        if (! $this->approvals->isCeoApplication($type, $id)) {
            return $this->back('error', 'This is not a CEO application. It must be decided by the applicant\'s own supervisor.');
        }
        if ($this->approvals->isExpired($type, $id)) {
            return $this->back('error', 'This application has expired and can no longer be approved or rejected.');
        }

        $approver = (int) $admins->current()->id;
        $ok = $approve ? $this->approvals->approve($type, $id, $approver) : $this->approvals->reject($type, $id, $approver);
        if ($ok) {
            $this->log->ceoRequestDecided($type, $id, $approve);
        }

        return $ok
            ? $this->back('success', 'CEO '.$type.' request #'.$id.' successfully '.($approve ? 'approved' : 'rejected').'.')
            : $this->back('error', 'Action failed. The record may have already been processed.');
    }

    private function back(string $key, string $message): RedirectResponse
    {
        return redirect()->route('admin.dashboard', [$key => $message]);
    }

    /** Integer.parseInt(text.trim()): optional sign and digits within 32 bits, otherwise null. */
    private function int(?string $text): ?int
    {
        $text = trim((string) $text);
        if (preg_match('/^[+-]?\d+$/D', $text) !== 1) {
            return null;
        }
        $value = (int) $text;

        return $value >= -2147483648 && $value <= 2147483647 ? $value : null;
    }
}
