<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ReadsParameters;
use App\Http\Controllers\Controller;
use App\Models\SuperAdmin;
use App\Services\AdminActionNotifier;
use App\Services\AdminApprovalService;
use App\Services\AdminContext;
use App\Services\ApprovalService;
use App\Services\ClaimService;
use App\Services\ConflictDetectionService;
use App\Services\LeaveCancellationService;
use App\Services\LeaveSweepService;
use App\Services\PdfExport;
use App\Exceptions\InsufficientBalanceException;
use App\Exceptions\OverlappingLeaveException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/*
 * Replaces: hrms-java/.../controller/AdminApprovalsController.java (/admin/approvals, /admin/ceo-approvals, /admin/audit-amendments,
 *           /admin/audit) and the page web/admin/approvals.jsp.
 * One route and one method per "action" value of the Java servlet; messages and redirects are the Java ones.
 * Rules kept as they are (see "Module 8b result" in docs/MIGRATION_PLAN.md): bank decisions are Superadmin only, CEO decisions HR Admin only,
 * amendments Superadmin or HR Admin (activities and attendance edits Superadmin only).
 */
class ApprovalController extends Controller
{
    use ReadsParameters;

    public function __construct(private AdminApprovalService $admin, private ApprovalService $approvals, private AdminActionNotifier $log) {}

    public function index(Request $request, LeaveSweepService $sweep, AdminContext $admins, ConflictDetectionService $conflicts): View|RedirectResponse
    {
        $sweep->run();

        $who = $this->who($admins);
        if ($who === null) {
            return $this->loginRedirect();
        }
        if (! $who['super'] && ! $who['hr']) {
            abort(403, 'Access denied. Admin privileges required.');
        }

        // Old links (sidebar, e-mails, bookmarks, the status filter) still carry ?category=&status=. Keep the filter in the session
        // and show the clean address. A message typed into the address is not shown: messages only come from this page's own actions.
        if ($request->query() !== [] || '/'.ltrim($request->path(), '/') !== self::cleanPath($who['super'])) {
            if ($request->query() !== []) {
                $this->remember($who['super'], [
                    'category' => $this->query($request, 'category'),
                    'status' => $this->query($request, 'status'),
                ]);
            }
            session()->reflash();

            return redirect(self::cleanPath($who['super']));
        }
        $view = (array) session(self::VIEW_KEY.'.'.($who['super'] ? 'super' : 'hr'), []);

        $category = strtolower(trim((string) ($view['category'] ?? '')));
        if ($category === '') {
            $category = $who['super'] ? 'attendance' : 'claims';
        }
        $status = strtoupper(trim((string) ($view['status'] ?? '')));
        if ($status === '') {
            $status = $who['super'] ? 'ALL' : 'PENDING';
        }

        $counts = ['leaves' => 0, 'claims' => 0, 'activities' => 0];
        if ($who['hr']) {
            $leaves = $this->admin->leaves(true, $status);
            $claims = $this->admin->claims(true, $status);
            $activities = $this->admin->activities(true, $status);
            $counts = [
                'leaves' => $this->admin->leaves(true, 'PENDING')->count(),
                'claims' => $this->admin->claims(true, 'PENDING')->count(),
                'activities' => $this->admin->activities(true, 'PENDING')->count(),
            ];
        } else {
            $all = $status === 'ALL' ? null : $status;
            $leaves = $this->admin->leaves(false, $all ?? 'ALL');
            $claims = $this->admin->claims(false, $all ?? 'ALL');
            $activities = $this->admin->activities(false, $all ?? 'ALL');
        }
        $totalCeoPending = $counts['leaves'] + $counts['claims'] + $counts['activities'];
        // New (29 Dec 2026, B6): requests to cancel approved leave, decided by the Superadmin.
        $cancellations = app(LeaveCancellationService::class);
        $transfers = $this->approvals->pendingTransfers();
        $error = session('adminError');
        $success = session('adminSuccess');

        return view('admin.approvals.index', [
            'pageTitle' => $who['super'] ? 'Audit & Amendments' : 'Executive Approvals',
            'activePage' => 'approvals',
            'isSuperadmin' => $who['super'],
            'isHrAdmin' => $who['hr'],
            'currentCategory' => $category,
            'currentStatus' => $status,
            'ceoLeaves' => $leaves,
            'ceoClaims' => $claims,
            'ceoActivities' => $activities,
            'statutoryRequests' => $this->admin->statutoryRequests($status),
            'bankRequests' => $this->admin->bankRequests($status),
            'attendanceRequests' => $this->admin->attendanceRequests($status),
            'pendingLeavesCount' => $counts['leaves'],
            'pendingClaimsCount' => $counts['claims'],
            'pendingActivitiesCount' => $counts['activities'],
            'totalCeoPending' => $totalCeoPending,
            'pendingStatutoryCount' => $this->admin->pendingStatutoryCount(),
            'pendingBankCount' => $this->admin->pendingBankCount(),
            'pendingAttendanceCount' => $this->admin->pendingAttendanceCount(),
            'cancellationRequests' => $who['super'] ? $cancellations->waiting() : collect(),
            'pendingCancellationCount' => $who['super'] ? $cancellations->waitingCount() : 0,
            'pendingTransfers' => $transfers,
            'pendingTransfersCount' => $transfers->count(),
            'conflictFlags' => $conflicts->buildFlags($who['hr'] ? $leaves : collect(), $who['hr'] ? $claims : collect(), $who['hr'] ? $activities : collect()),
            'adminError' => $error,
            'adminSuccess' => $success,
            'mapsKey' => (string) config('services.google.maps_key'),
            'logoBase64' => PdfExport::logoBase64(),
        ]);
    }

    // ── POST actions ───────────────────────────────────────────────────────────

    /** The old servlet URL: the "action" field picks the method, anything else is "Invalid approval action specified." */
    public function legacy(Request $request, AdminContext $admins): RedirectResponse
    {
        return match ($this->param($request, 'action')) {
            'approveCeoRequest' => $this->approveCeo($request, $admins),
            'rejectCeoRequest' => $this->rejectCeo($request, $admins),
            'amendActivity' => $this->amendActivity($request, $admins),
            'amendLeave' => $this->amendLeave($request, $admins),
            'amendClaim' => $this->amendClaim($request, $admins),
            'approveStatutory' => $this->approveStatutory($request, $admins),
            'rejectStatutory' => $this->rejectStatutory($request, $admins),
            'amendAttendance' => $this->amendAttendance($request, $admins),
            'approveBank' => $this->approveBank($request, $admins),
            'rejectBank' => $this->rejectBank($request, $admins),
            'approveAttendance' => $this->approveAttendance($request, $admins),
            'rejectAttendance' => $this->rejectAttendance($request, $admins),
            'approveCancellation' => $this->approveCancellation($request, $admins),
            'rejectCancellation' => $this->rejectCancellation($request, $admins),
            default => $this->session($admins) === null
                ? $this->loginRedirect()
                : $this->landing(['error' => 'Invalid approval action specified.']),
        };
    }

    public function approveCeo(Request $request, AdminContext $admins): RedirectResponse
    {
        return $this->decideCeo($request, $admins, true);
    }

    public function rejectCeo(Request $request, AdminContext $admins): RedirectResponse
    {
        return $this->decideCeo($request, $admins, false);
    }

    private function decideCeo(Request $request, AdminContext $admins, bool $approve): RedirectResponse
    {
        $who = $this->who($admins);
        if ($who === null) {
            return $this->loginRedirect();
        }
        $type = $this->param($request, 'type');

        // Java: an "attendance" type is handed to the attendance handlers.
        if ($type !== null && strtolower($type) === 'attendance') {
            return $approve ? $this->approveAttendance($request, $admins) : $this->rejectAttendance($request, $admins);
        }

        if (! $who['hr']) {
            abort(403, 'Only HR Admin can approve CEO applications.');
        }
        $idText = $this->param($request, 'requestId');
        if ($type === null || trim($type) === '' || $idText === null || trim($idText) === '') {
            return $this->landing(['error' => 'Missing required request parameters.']);
        }
        $id = $this->int($idText);
        if ($id === null) {
            return $this->landing(['error' => 'Invalid request ID format.']);
        }

        $category = $this->param($request, 'currentCategory');
        $category = $category !== null && trim($category) !== '' ? $category : $type;

        if (($refusal = $this->approvals->refusal($type, $id, 0, true)) !== null) {
            return $this->landing(['category' => $category, 'error' => $refusal === 'You can only approve or reject applications of staff who report to you.'
                ? 'This is not a CEO application. It must be decided by the applicant\'s own supervisor.' : $refusal]);
        }
        if ($this->approvals->isExpired($type, $id)) {
            return $this->landing(['category' => $category, 'status' => 'EXPIRED',
                'error' => 'This application has expired and can no longer be approved or rejected.']);
        }

        try {
            $done = $approve ? $this->approvals->approve($type, $id, $who['id']) : $this->approvals->reject($type, $id, $who['id']);
        } catch (InsufficientBalanceException $e) {
            return $this->landing(['category' => $category, 'error' => $e->getMessage()]);
        }
        if (! $done) {
            return $this->landing(['category' => $category, 'error' => 'Action failed. The record may have already been processed.']);
        }
        $this->log->ceoRequestDecided($type, $id, $approve);

        return $this->landing(['category' => $category, 'status' => 'PENDING',
            'success' => 'CEO '.$type.' request #'.$id.' successfully '.($approve ? 'approved' : 'rejected').'.']);
    }

    public function amendActivity(Request $request, AdminContext $admins): RedirectResponse
    {
        $who = $this->who($admins);
        if ($who === null) {
            return $this->loginRedirect();
        }
        if (! $who['super'] && ! $who['hr']) {
            abort(403, 'Only Admin/Superadmin can amend applications.');
        }
        $id = $this->int($this->param($request, 'activityId'));
        if ($id === null) {
            return $this->go('activities', null, 'Error amending activity: '.$this->numberError($this->param($request, 'activityId')));
        }

        $before = $this->log->activity($id);
        $done = $this->admin->amendActivity($id, $this->param($request, 'activityName'), $this->param($request, 'activityDate'),
            $this->param($request, 'startTime'), $this->param($request, 'endTime'), $this->param($request, 'location'),
            $this->param($request, 'clientName'), $this->param($request, 'activityDetails'), $who['id']);

        if ($done) {
            $this->log->activityAmended($before);
        }

        return $done ? $this->go('activities', 'ALL', null, "Activity record #$id successfully amended.")
            : $this->go('activities', null, "Failed to amend activity #$id.");
    }

    public function amendLeave(Request $request, AdminContext $admins): RedirectResponse
    {
        $who = $this->who($admins);
        if ($who === null) {
            return $this->loginRedirect();
        }
        if (! $who['super'] && ! $who['hr']) {
            abort(403, 'Only Admin/Superadmin can amend applications.');
        }
        $reason = trim((string) $this->param($request, 'amendmentReason'));
        if ($reason === '') {
            return $this->go('leaves', 'APPROVED', 'Reason for Amendment is mandatory.');
        }
        $id = $this->int($this->param($request, 'leaveId'));
        if ($id === null) {
            return $this->go('leaves', null, 'Error amending leave: '.$this->numberError($this->param($request, 'leaveId')));
        }
        $days = $this->int($this->param($request, 'totalDays')) ?? 1;
        $start = $this->date($this->param($request, 'startDate'));
        $end = $this->date($this->param($request, 'endDate'));

        $split = null;
        try {
            $done = $start !== null && $end !== null && $this->admin->amendLeave($id, $who['id'], $this->param($request, 'leaveType'), $start, $end, $days,
                (string) $this->param($request, 'remarks'), $reason, $split, $this->param($request, 'allowOverBalance') === '1');
        } catch (InsufficientBalanceException|OverlappingLeaveException $e) {
            return $this->go('leaves', 'APPROVED', $e->getMessage());
        }

        return $done ? $this->go('leaves', 'APPROVED', null, "Approved Leave #$id successfully amended and balance reconciled.".($split ? ' '.$split->describe() : ''))
            : $this->go('leaves', null, "Failed to amend leave #$id. Record must be in APPROVED status.");
    }

    public function amendClaim(Request $request, AdminContext $admins): RedirectResponse
    {
        $who = $this->who($admins);
        if ($who === null) {
            return $this->loginRedirect();
        }
        if (! $who['super'] && ! $who['hr']) {
            abort(403, 'Only Admin/Superadmin can amend applications.');
        }
        $reason = trim((string) $this->param($request, 'amendmentReason'));
        if ($reason === '') {
            return $this->go('claims', 'APPROVED', 'Reason for Amendment is mandatory.');
        }
        $id = $this->int($this->param($request, 'claimId'));
        $amount = ClaimService::money($this->param($request, 'amount'));
        if ($id === null || $amount === null) {
            return $this->go('claims', null, 'Invalid request ID format.');
        }
        $date = $this->date($this->param($request, 'purchaseDate'), true);

        try {
            $done = $date !== false && $this->admin->amendClaim($id, $who['id'], $this->param($request, 'claimType'), $amount, $date,
                (string) $this->param($request, 'remarks'), $reason);
        } catch (\LogicException $e) { // a transferred cash advance (new, 28 Dec 2026)
            return $this->go('claims', null, $e->getMessage());
        }

        return $done ? $this->go('claims', 'APPROVED', null, "Approved Claim #$id successfully amended with audit trail recorded.")
            : $this->go('claims', null, "Failed to amend claim #$id. Record must be in APPROVED/COMPLETED status.");
    }

    public function approveStatutory(Request $request, AdminContext $admins): RedirectResponse
    {
        return $this->decideChange($request, $admins, 'statutory', true);
    }

    public function rejectStatutory(Request $request, AdminContext $admins): RedirectResponse
    {
        return $this->decideChange($request, $admins, 'statutory', false);
    }

    public function approveBank(Request $request, AdminContext $admins): RedirectResponse
    {
        return $this->decideChange($request, $admins, 'bank', true);
    }

    public function rejectBank(Request $request, AdminContext $admins): RedirectResponse
    {
        return $this->decideChange($request, $admins, 'bank', false);
    }

    private function decideChange(Request $request, AdminContext $admins, string $kind, bool $approve): RedirectResponse
    {
        $who = $this->who($admins);
        if ($who === null) {
            return $this->loginRedirect();
        }
        $bank = $kind === 'bank';
        if ($bank && ! $who['super']) {
            abort(403, 'Only Superadmin can approve or reject banking detail amendments.');
        }
        $idText = $this->param($request, 'requestId');
        $id = $this->int($idText);
        $label = $bank ? 'Bank amendment' : 'Statutory change';
        $prefix = $bank ? 'Error processing bank amendment request: ' : 'Error processing request: ';
        if ($id === null) {
            return $this->go($kind, null, $prefix.$this->numberError($idText));
        }
        $remarks = $this->param($request, 'remarks');

        $done = match (true) {
            $bank && $approve => $this->admin->approveBank($id, $who['id'], $remarks),
            $bank => $this->admin->rejectBank($id, $who['id'], $remarks),
            $approve => $this->admin->approveStatutory($id, $who['id'], $remarks),
            default => $this->admin->rejectStatutory($id, $who['id'], $remarks),
        };
        if (! $done) {
            return $this->go($kind, null, "Failed to process $kind ".($bank ? 'amendment' : 'change').' request #'.$id.'.');
        }
        $this->log->detailsRequestDecided($bank, $id, $approve, $remarks);

        $text = $approve
            ? ($bank ? "$label request #$id approved and employee active profile updated." : "$label request #$id approved and employee records updated.")
            : "$label request #$id rejected.";

        return $this->go($kind, 'ALL', null, $text);
    }

    public function approveCancellation(Request $request, AdminContext $admins): RedirectResponse
    {
        return $this->decideCancellation($request, $admins, true);
    }

    public function rejectCancellation(Request $request, AdminContext $admins): RedirectResponse
    {
        return $this->decideCancellation($request, $admins, false);
    }

    /** New (29 Dec 2026, B6): the Superadmin approves or rejects a request to cancel an approved leave. */
    private function decideCancellation(Request $request, AdminContext $admins, bool $approve): RedirectResponse
    {
        $who = $this->who($admins);
        if ($who === null) {
            return $this->loginRedirect();
        }
        if (! $who['super']) {
            abort(403, 'Only Superadmin can approve or reject leave cancellation requests.');
        }
        $idText = $this->param($request, 'requestId');
        $id = $this->int($idText);
        if ($id === null) {
            return $this->go('cancellations', null, 'Error processing cancellation request: '.$this->numberError($idText));
        }

        if (($error = app(LeaveCancellationService::class)->decide($id, $approve)) !== null) {
            return $this->go('cancellations', null, $error);
        }

        return $this->go('cancellations', null, null, $approve
            ? "Cancellation of leave #$id approved. The leave is now Cancelled and its days are back in the staff member's balance."
            : "Cancellation request for leave #$id rejected. The leave stays approved.");
    }

    public function approveAttendance(Request $request, AdminContext $admins): RedirectResponse
    {
        return $this->decideAttendance($request, $admins, true);
    }

    public function rejectAttendance(Request $request, AdminContext $admins): RedirectResponse
    {
        return $this->decideAttendance($request, $admins, false);
    }

    private function decideAttendance(Request $request, AdminContext $admins, bool $approve): RedirectResponse
    {
        $who = $this->who($admins);
        if ($who === null) {
            return $this->loginRedirect();
        }
        if (! $who['super']) {
            return $this->go('attendance', null, 'Only Superadmin can approve or reject attendance corrections.');
        }
        $idText = $this->param($request, 'attendance_log_id') ?? $this->param($request, 'logId') ?? $this->param($request, 'requestId');
        $id = $this->int($idText);
        if ($id === null) {
            return $this->go('attendance', null, 'Error processing attendance amendment request: '.$this->numberError($idText));
        }

        $base = $this->admin->attendanceDate($id);
        $in = $this->admin->parseDateTimeOrTime($base, $this->param($request, 'requestedClockIn') ?? $this->param($request, 'clockInTime'));
        $out = $this->admin->parseDateTimeOrTime($base, $this->param($request, 'requestedClockOut') ?? $this->param($request, 'clockOutTime'));
        $remarks = $this->param($request, 'remarks') ?? $this->param($request, 'amendmentReason');

        $before = $this->log->attendance($id);
        $done = $approve ? $this->admin->approveAttendance($id, $in, $out, $who['id'], $remarks) : $this->admin->rejectAttendance($id, $who['id'], $remarks);
        if ($done) {
            $this->log->attendanceChanged('Attendance Correction '.($approve ? 'Approved' : 'Rejected'), $before, $remarks);
        }

        return $done
            ? $this->go('attendance', 'ALL', null, "Attendance amendment request #$id ".($approve ? 'approved and timeline updated.' : 'rejected.'))
            : $this->go('attendance', null, "Failed to process attendance amendment request #$id.");
    }

    public function amendAttendance(Request $request, AdminContext $admins, \App\Services\AttendanceService $attendance): RedirectResponse
    {
        $who = $this->who($admins);
        if ($who === null) {
            return $this->loginRedirect();
        }
        if (! $who['super']) {
            abort(403, 'Only Superadmin can amend attendance records.');
        }
        $idText = $this->param($request, 'logId');
        $id = $this->int($idText);
        if ($id === null) {
            return $this->go('attendance', null, 'Error amending attendance: '.$this->numberError($idText));
        }
        $reason = trim((string) $this->param($request, 'amendmentReason'));
        if ($reason === '') {
            return $this->go('attendance', 'ALL', 'Reason for Amendment is mandatory.');
        }

        $in = $this->param($request, 'clockInTime');
        $out = $this->param($request, 'clockOutTime');
        $inTime = $in !== null && trim($in) !== '' ? $attendance->parseDateTime($in) : null;
        $outTime = $out !== null && trim($out) !== '' ? $attendance->parseDateTime($out) : null;
        $status = $this->param($request, 'status');
        $mode = $this->param($request, 'workMode');

        $before = $this->log->attendance($id);
        $done = $attendance->amend($id, $inTime, $outTime, $status !== null && trim($status) !== '' ? $status : null,
            $mode !== null && trim($mode) !== '' ? $mode : null, $reason,
            session(AdminContext::VIA_STAFF) ? $who['id'] : null); // S6: the column points at users, so an admin account is stored as NULL

        if ($done) {
            $this->log->attendanceChanged('Attendance Record Amended', $before, $reason);
        }

        return $done ? $this->go('attendance', 'ALL', null, "Attendance record #$id successfully amended.")
            : $this->go('attendance', null, "Failed to amend attendance #$id.");
    }

    // ── helpers ────────────────────────────────────────────────────────────────

    private function session(AdminContext $admins): ?SuperAdmin
    {
        return $admins->current();
    }

    /** @return array{id: int, super: bool, hr: bool}|null null when nobody is signed in to the admin portal */
    private function who(AdminContext $admins): ?array
    {
        $admin = $admins->current();
        if ($admin === null) {
            return null;
        }

        return ['id' => (int) $admin->id, 'super' => $admin->isSuperadmin(), 'hr' => $admin->isHrAdmin()];
    }

    private function loginRedirect(): RedirectResponse
    {
        return redirect()->route('admin.login', ['error' => 'Session expired. Please log in again.']);
    }

    /** Redirect back to the page: ($category, $status, $error, $success). */
    private function go(string $category, ?string $status, ?string $error = null, ?string $success = null): RedirectResponse
    {
        $query = ['category' => $category];
        if ($status !== null) {
            $query['status'] = $status;
        }
        if ($error !== null) {
            $query['error'] = $error;
        }
        if ($success !== null) {
            $query['success'] = $success;
        }

        return $this->landing($query);
    }

    /** Session key that remembers the category and status filter, per admin role. */
    private const VIEW_KEY = 'admin_approvals_view';

    /** The address shown in the browser: only the page name, never the filter or a message (changed on request, see MIGRATION_PLAN). */
    public static function cleanPath(bool $super): string
    {
        return $super ? '/admin/audit-amendments' : '/admin/approvals';
    }

    /**
     * Back to the page. Java put category, status and the message in the address; here the filter goes into the session and the
     * message is flashed, then the browser lands on the clean address. Keys: category, status, error, success.
     */
    private function landing(array $values): RedirectResponse
    {
        $super = (bool) app(AdminContext::class)->current()?->isSuperadmin();
        $this->remember($super, $values);

        return redirect(self::cleanPath($super));
    }

    private function remember(bool $super, array $values): void
    {
        $text = fn (string $key) => isset($values[$key]) && is_string($values[$key]) && $values[$key] !== '' ? $values[$key] : null;
        session()->put(self::VIEW_KEY.'.'.($super ? 'super' : 'hr'), ['category' => $text('category'), 'status' => $text('status')]);
        if (($error = $text('error')) !== null) {
            session()->flash('adminError', $error);
        }
        if (($success = $text('success')) !== null) {
            session()->flash('adminSuccess', $success);
        }
    }

    private function query(Request $request, string $name): ?string
    {
        $value = $request->query($name);

        return is_string($value) ? $value : null;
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

    private function numberError(?string $text): string
    {
        return 'invalid record ID.'; // Java showed its internal NumberFormatException text here
    }

    /**
     * A yyyy-MM-dd date. Empty gives null when $optional, otherwise null too (a required date missing means the amendment fails).
     * Returns false for text that is not a date when $optional.
     */
    private function date(?string $value, bool $optional = false): string|null|false
    {
        $value = trim((string) $value);
        if ($value === '') {
            return $optional ? null : null;
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return $value;
        }

        return $optional ? false : null;
    }
}
