<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsParameters;
use App\Models\SuperAdmin;
use App\Models\User;
use App\Services\AdminActionNotifier;
use App\Services\AdminContext;
use App\Services\ApprovalService;
use App\Services\ConflictDetectionService;
use App\Services\LeaveSweepService;
use App\Services\PdfExport;
use App\Exceptions\InsufficientBalanceException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/*
 * Replaces: hrms-java/.../controller/ApprovalController.java (staff approval hub, /ApprovalController)
 *           and the page web/supervisor_approvals.jsp.
 * Who may open the hub and who may approve is exactly the Java rule (P3: an approver is not checked against the
 * applicant's manager; self-approval is possible). JSON keys: not used, the page is server-rendered.
 */
class ApprovalController extends Controller
{
    use ReadsParameters;

    private const ACCESS_DENIED = 'Access denied. Supervisor or Management role required.';

    private const APPROVER_ROLES = ['hod', 'ceo', 'boss', 'ceo/boss', 'supervisor', 'boss/supervisor'];

    public function __construct(private ApprovalService $approvals, private AdminActionNotifier $adminLog) {}

    public function index(Request $request, LeaveSweepService $sweep, AdminContext $admins, ConflictDetectionService $conflicts): View|RedirectResponse
    {
        $sweep->run(); // Java: "lazy sweep" = expireOverduePendingRequests()

        $who = $this->identity($admins);
        if (! $who['authorized']) {
            return redirect()->route('dashboard', ['error' => self::ACCESS_DENIED]);
        }

        $role = $who['role'];
        $userId = $who['id'];

        if ($who['hr']) {
            $leaves = $this->approvals->pendingLeaves('HR Admin', '', $userId);
            $claims = $this->approvals->pendingClaims('HR Admin', '', $userId);
            $activities = $this->approvals->pendingActivities('HR Admin', '', $userId);
        } elseif ($who['super']) {
            // The Superadmin queue no longer handles routine CEO requests.
            $leaves = $claims = $activities = collect();
        } else {
            // Everyone else, the CEO included (B16), sees the staff who report to them.
            $leaves = $this->approvals->pendingLeavesForManager($userId);
            $claims = $this->approvals->pendingClaimsForManager($userId);
            $activities = $this->approvals->pendingActivitiesForManager($userId);
        }

        $transfers = $this->approvals->pendingTransfers();

        // A query value wins: Java redirects with ?success=true&type=&action= and ?error=.
        $toast = null;
        $toastType = 'success';
        $type = $this->queryString($request, 'type');
        $action = $this->queryString($request, 'action');
        if ($this->queryString($request, 'success') === 'true') {
            $label = match (strtolower((string) $type)) {
                'leave' => 'Leave', 'claim' => 'Claim', 'activity' => 'Activity', default => 'Request',
            };
            // B41, fixed on request (29 Dec 2026): Java compared only with "rejected", but the form sends "Reject",
            // so every rejection was announced as "approved".
            $verb = in_array(strtolower((string) $action), ['reject', 'rejected'], true) ? 'rejected' : 'approved';
            $toast = in_array(strtolower((string) $action), ['bulkapprove', 'approvebatch'], true)
                ? "$label requests approved successfully."
                : "$label request $verb successfully.";
        } elseif (($error = $this->queryString($request, 'error')) !== null && $error !== '') {
            $toast = $error;
            $toastType = 'error';
        }

        return view('approvals.index', [
            'pageTitle' => 'Approval Hub',
            'pendingLeaves' => $leaves,
            'pendingClaims' => $claims,
            'pendingActivities' => $activities,
            'pendingTransfers' => $transfers,
            'pendingTransfersCount' => $transfers->count(),
            'conflictFlags' => $conflicts->buildFlags($leaves, $claims, $activities),
            'totalPending' => $leaves->count() + $claims->count() + $activities->count(),
            'activeTab' => match (strtolower((string) $this->queryString($request, 'type'))) {
                'claim', 'claims' => 'claims',
                'activity', 'activities' => 'activities',
                default => 'leaves',
            },
            'toast' => $toast,
            'toastType' => $toastType,
            'mapsKey' => (string) config('services.google.maps_key'),
            'logoBase64' => PdfExport::logoBase64(),
        ]);
    }

    public function approve(Request $request, AdminContext $admins): RedirectResponse
    {
        return $this->process($request, $admins, 'Approve');
    }

    public function reject(Request $request, AdminContext $admins): RedirectResponse
    {
        return $this->process($request, $admins, 'Reject');
    }

    public function bulkApprove(Request $request, AdminContext $admins): RedirectResponse
    {
        return $this->process($request, $admins, 'bulkApprove');
    }

    /** The old single servlet URL: the "action" field picks what to do, as in Java. */
    public function legacy(Request $request, AdminContext $admins): RedirectResponse
    {
        return $this->process($request, $admins, $this->param($request, 'action'));
    }

    /** Java doPost: the one flow behind approve, reject and bulk approve. */
    private function process(Request $request, AdminContext $admins, ?string $action): RedirectResponse
    {
        $who = $this->identity($admins);
        if (! $who['authorized']) {
            return $this->back(null, self::ACCESS_DENIED);
        }

        $type = $this->param($request, 'type'); // leave | claim | activity
        if ($action === null || trim($action) === '') {
            return $this->back(null, 'Invalid submission. Missing required action.');
        }
        $typeText = $type ?? '';
        $by = $who['id'];
        $success = false;

        if (in_array(strtolower($action), ['bulkapprove', 'approvebatch'], true)) {
            $ids = $this->selectedIds($request);
            if ($ids === []) {
                return $this->back($typeText, 'Please select at least one item to approve.');
            }

            $done = 0;
            $expired = 0;
            $refused = 0;
            $balanceError = null;
            foreach ($ids as $text) {
                $id = $this->parseInt($text);
                if ($id === null || $id <= 0) {
                    continue;
                }
                if ($this->approvals->refusal($type, $id, $by, $who['hr']) !== null) {
                    $refused++; // not this approver's to decide

                    continue;
                }
                if ($this->approvals->isExpired($type, $id)) {
                    $expired++;

                    continue;
                }
                try {
                    if ($this->approvals->approve($type, $id, $by)) {
                        $done++;
                        $this->logIfAdmin($admins, $type, $id, true);
                    }
                } catch (InsufficientBalanceException $e) {
                    $balanceError ??= $e->getMessage(); // that leave stays pending
                }
            }

            if ($done === 0 && $expired > 0) {
                return $this->back($typeText, 'This application has expired and can no longer be approved or rejected.');
            }
            if ($done === 0 && $refused > 0) {
                return $this->back($typeText, 'None of the selected requests can be decided by you. Only the applicant\'s own supervisor can approve them.');
            }
            if ($done === 0 && $balanceError !== null) {
                return $this->back($typeText, $balanceError);
            }
            $success = $done > 0;
        } else {
            $requestId = $this->param($request, 'requestId');
            if ($requestId === null || trim($requestId) === '') {
                $selected = $this->selectedIds($request);
                if (count($selected) === 1) {
                    $requestId = $selected[0];
                }
            }
            if ($requestId === null || trim($requestId) === '') {
                return $this->back($typeText, 'Missing required request ID.');
            }

            $id = $this->parseInt($requestId);
            if ($id === null) {
                return $this->back($typeText, 'Invalid record ID.');
            }

            if ($this->approvals->isCeoApplication($type, $id) && ! $who['hr']) {
                abort(403, 'Only HR Admin can approve CEO applications.');
            }
            if (($refusal = $this->approvals->refusal($type, $id, $by, $who['hr'])) !== null) {
                return $this->back($typeText, $refusal);
            }
            if ($this->approvals->isExpired($type, $id)) {
                return $this->back($typeText, 'This application has expired and can no longer be approved or rejected.');
            }

            if (strcasecmp($action, 'Approve') === 0) {
                try {
                    $success = $this->approvals->approve($type, $id, $by);
                } catch (InsufficientBalanceException $e) {
                    return $this->back($typeText, $e->getMessage());
                }
            } elseif (strcasecmp($action, 'Reject') === 0) {
                $success = $this->approvals->reject($type, $id, $by);
            } else {
                return $this->back($typeText, 'Unknown action: '.$action);
            }
            if ($success) {
                $this->logIfAdmin($admins, $type, $id, strcasecmp($action, 'Approve') === 0);
            }
        }

        return $success
            ? redirect()->route('approvals.index', ['success' => 'true', 'type' => $typeText, 'action' => $action]
                + (isset($balanceError) ? ['error' => 'Some requests were not approved: '.$balanceError] : []))
            : $this->back($typeText, 'Action failed. The record may have already been processed.');
    }

    /** New (28 Dec 2026): HR Admin may decide the CEO's requests here too; the admins are e-mailed as for the admin portal's own page. */
    private function logIfAdmin(AdminContext $admins, ?string $type, int $id, bool $approved): void
    {
        if ($admins->current()?->isHrAdmin() && $this->approvals->isCeoApplication($type, $id)) {
            $this->adminLog->ceoRequestDecided($type, $id, $approved);
        }
    }

    /**
     * Who is acting and what they may do (Java doGet / doPost header).
     * An admin without a staff login acts as user 0 with the role "Super Admin" or "HR Admin".
     *
     * @return array{id: int, role: string, department: string, super: bool, hr: bool, authorized: bool}
     */
    private function identity(AdminContext $admins): array
    {
        /** @var User|null $staff */
        $staff = auth('web')->user();
        $admin = $admins->current();

        if ($staff !== null) {
            $role = (string) $staff->roleName();
            $department = (string) $staff->sessionDepartment();
        } else {
            $role = $admin?->isSuperadmin() ? 'Super Admin' : 'HR Admin';
            $department = '';
        }

        $super = ($admin instanceof SuperAdmin && $admin->isSuperadmin()) || ($staff?->isSuperadmin() ?? false)
            || in_array(strtolower(trim($role)), ['super admin', 'superadmin', 'super_admin', 'app admin'], true);
        $hr = ($admin instanceof SuperAdmin && $admin->isHrAdmin()) || ($staff?->isHrAdmin() ?? false)
            || in_array(strtolower(trim($role)), ['hr admin', 'hr_admin', 'hr'], true);
        $authorized = $hr || $super || in_array(strtolower(trim($role)), self::APPROVER_ROLES, true) || (int) $staff?->role_id === 2;

        return [
            'id' => (int) ($staff?->id ?? 0),
            'role' => $role,
            'department' => $department,
            'super' => $super,
            'hr' => $hr,
            'authorized' => $authorized,
        ];
    }

    /** selectedIds as an array of strings, or a comma list when a single value was sent. */
    private function selectedIds(Request $request): array
    {
        $value = $request->input('selectedIds');
        if (is_array($value)) {
            return array_values(array_filter($value, 'is_string'));
        }
        if (is_string($value) && trim($value) !== '') {
            return explode(',', $value);
        }

        return [];
    }

    /** Integer.parseInt(text.trim()): an optional sign and digits, within 32 bits; otherwise null. */
    private function parseInt(string $text): ?int
    {
        $text = trim($text);
        if (preg_match('/^[+-]?\d+$/D', $text) !== 1) {
            return null;
        }
        if (strlen(ltrim(ltrim($text, '+-'), '0')) > 10) {
            return null;
        }
        $number = (int) $text;

        return ($number < -2147483648 || $number > 2147483647) ? null : $number;
    }

    private function queryString(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) ? $value : null;
    }

    private function back(?string $type, string $message): RedirectResponse
    {
        $query = ['error' => $message];
        if ($type !== null && $type !== '') {
            $query = ['type' => $type] + $query;
        }

        return redirect()->route('approvals.index', $query);
    }
}
