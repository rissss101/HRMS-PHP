<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsParameters;
use App\Http\Controllers\Concerns\ReadsUploads;
use App\Exceptions\InsufficientBalanceException;
use App\Exceptions\OverlappingLeaveException;
use App\Models\User;
use App\Services\EmergencyLeaveSplit;
use App\Services\AdminContext;
use App\Services\HolidayService;
use App\Services\LeaveNotifier;
use App\Services\LeaveService;
use App\Services\LeaveSweepService;
use App\Services\NotificationService;
use App\Services\PdfExport;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

// Replaces: hrms-java/.../controller/leave/LeaveController.java
class LeaveController extends Controller
{
    use ReadsParameters, ReadsUploads;

    private const PAGE_SIZE = 5;
    private const NOTICE_DAYS = 3;
    private const UL_MAX_DAYS = 90;
    private const HL_MIN_DAYS = 30;
    private const HL_MAX_DAYS = 45;
    private const HL_MIN_TENURE_MONTHS = 36;

    public function __construct(private LeaveService $leaves, private HolidayService $holidays) {}

    public function index(Request $request, LeaveSweepService $sweep, AdminContext $admins): View|RedirectResponse
    {
        $sweep->run();

        $user = $this->staff();
        if ($user !== null && ! $user->is_onboarded) {
            return redirect()->route('onboarding.show');
        }
        // S6: an admin without a staff login has no leave of their own; 0 matches no rows.
        $userId = (int) ($user?->id ?? 0);
        $admin = $user ? null : $admins->current();

        $page = max(1, $this->integer($request->query('page')) ?? 1);
        $totalCount = $this->leaves->historyCount($userId);
        $year = today()->year;

        // A query value wins, so links with ?message= or ?error= still work.
        $value = fn (string $key) => is_string($request->query($key)) ? $request->query($key) : session($key);
        $hireDate = $user?->hire_date;

        return view('leave.index', [
            'pageTitle' => 'Leave Management',
            'balances' => $userId > 0 ? $this->leaves->balances($userId, $year) : [],
            'history' => $this->leaves->history($userId, $page, self::PAGE_SIZE),
            'currentPage' => $page,
            'totalPages' => (int) ceil($totalCount / self::PAGE_SIZE),
            'currentYear' => $year,
            'isHlEligible' => $hireDate && $this->monthsSince($hireDate) >= self::HL_MIN_TENURE_MONTHS,
            'errorMsg' => $value('error'),
            'successMsg' => $value('message'),
            'pdfUser' => [
                'moduleName' => 'Leave',
                'userName' => $user?->full_name ?? $admin?->username ?? 'Super Admin',
                'staffId' => 'EMP-'.($user?->id ?? $admin?->id),
                'department' => $user ? ((string) $user->sessionDepartment() ?: '—') : 'Management',
                'logoBase64' => PdfExport::logoBase64(),
            ],
        ]);
    }

    /** The live preview under the date fields. Signed-in users only (S9). */
    public function workingDays(Request $request): JsonResponse
    {
        $start = (string) $this->param($request, 'startDate');
        $end = (string) $this->param($request, 'endDate');
        $error = fn (string $message) => response()->json(['success' => false, 'error' => $message]);

        if ($start === '' || $end === '') {
            return $error('Start and end dates are required.');
        }
        $startDate = $this->date($start);
        $endDate = $this->date($end);

        if ($startDate === null || $endDate === null) {
            return $error('Invalid date format. Please use the date picker.');
        }
        if ($startDate > $endDate) {
            return $error('Start date cannot be after end date.');
        }

        return response()->json($this->leaves->preview($startDate, $endDate, $this->holidays));
    }

    /** What the question about emergency leave beyond the balance should say, before the form is sent. */
    public function emergencyPreview(Request $request, EmergencyLeaveSplit $split): JsonResponse
    {
        $user = $this->staff();
        $start = $this->date((string) $this->param($request, 'startDate'));
        $end = $this->date((string) $this->param($request, 'endDate'));

        if ($user === null || $start === null || $end === null) {
            return response()->json(['success' => false]);
        }
        $preview = $split->preview((int) $user->id, $start->year, $this->holidays->workingDays($start, $end));

        return response()->json(['success' => true, 'confirm' => $preview['ulDays'] > 0, 'token' => $preview['token'], 'message' => $preview['message']]);
    }

    /** Days only move to unpaid leave when the employee agreed to exactly that number. */
    private function unconfirmedSplit(Request $request, ?User $user, CarbonImmutable $start, int $workingDays): ?string
    {
        if ($user === null) {
            return null;
        }
        $preview = app(EmergencyLeaveSplit::class)->preview((int) $user->id, $start->year, $workingDays);

        return $preview['ulDays'] <= 0 || $preview['token'] === (string) $this->param($request, 'confirmedUlDays')
            ? null : $preview['message'].' Please submit again and confirm.';
    }

    public function store(Request $request, LeaveNotifier $notifier): RedirectResponse
    {
        $user = $this->staff();
        $userId = (int) ($user?->id ?? 0);
        $type = (string) $this->param($request, 'leaveType');
        $startText = (string) $this->param($request, 'startDate');
        $endText = (string) $this->param($request, 'endDate');
        $remarks = trim((string) $this->param($request, 'remarks'));

        if ($type === '' || $startText === '' || $endText === '' || $remarks === '') {
            return $this->error('All fields are required. Please fill in the complete form.');
        }
        if (! in_array($type, ['AL', 'MC', 'EL', 'UL', 'HL'], true)) {
            return $this->error('Invalid leave type selected.');
        }
        $start = $this->date($startText);
        $end = $this->date($endText);

        if ($start === null || $end === null) {
            return $this->error('Invalid date format. Please use the date picker.');
        }
        if ($start > $end) {
            return $this->error('Start date cannot be after end date.');
        }
        if (($refusal = $this->noticeRefusal($type, $start)) !== null) {
            return $this->error($refusal);
        }

        $workingDays = $this->holidays->workingDays($start, $end);
        if ($workingDays <= 0) {
            return $this->error('Selected dates fall entirely on non-working days / public holidays.');
        }
        if (($refusal = $this->leaves->overlapRefusal($userId, $start->format('Y-m-d'), $end->format('Y-m-d'))) !== null) {
            return $this->error($refusal);
        }
        if (($refusal = $this->limitRefusal($type, $user, $start, $end, $workingDays)) !== null) {
            return $this->error($refusal);
        }

        if ($type === 'EL' && ($question = $this->unconfirmedSplit($request, $user, $start, $workingDays)) !== null) {
            return $this->error($question);
        }

        // A first attachment of the wrong type is ignored, as in Java.
        $slipUrl = null;
        $file = $this->upload($request, 'mcSlipFile', 'documentFile', 'file', 'attachment');

        if ($file !== null && $this->isImageOrPdf($file)) {
            try {
                $slipUrl = 'Leave/'.$this->leaves->storeSlip($file, 'mc_'.$userId.'_'.(int) (microtime(true) * 1000).'_'.$this->random());
            } catch (Throwable $e) {
                report($e);
            }
        }

        try {
            $leave = $this->leaves->submit(
                $userId, $type, $start->format('Y-m-d'), $end->format('Y-m-d'), $workingDays, $remarks, $slipUrl
            );
        } catch (InsufficientBalanceException|OverlappingLeaveException $e) {
            return $this->error($e->getMessage());
        }

        if ($leave === null || $user === null) {
            return $this->error('A database error occurred while saving your request. Please try again.');
        }

        $notifier->submitted(
            $user, $type, $start->format('Y-m-d'), $end->format('Y-m-d'), $workingDays, $type === 'MC' && $slipUrl === null, $leave->elSplit?->describe()
        );

        if ($leave->elSplit !== null) {
            return $this->success('Emergency Leave submitted. '.$leave->elSplit->describe());
        }

        return $this->success(match ($leave->status) {
            'APPROVED' => 'Emergency Leave submitted and automatically approved. Wishing you well.',
            'INCOMPLETE' => 'Medical Leave submitted. Please upload your MC slip within 48 hours to complete your application.',
            default => "Leave request submitted successfully and is pending approval. Working days charged: $workingDays.",
        });
    }

    public function update(Request $request, LeaveNotifier $notifier): RedirectResponse
    {
        $userId = (int) ($this->staff()?->id ?? 0);
        $idText = trim((string) $this->param($request, 'leaveId'));

        if ($idText === '') {
            return $this->error('Invalid leave ID.');
        }
        if (($leaveId = $this->integer($idText)) === null) {
            return $this->error('Invalid leave ID format.');
        }
        if (($existing = $this->leaves->find($leaveId)) === null) {
            return $this->error('Leave request not found.');
        }
        abort_if((int) $existing->user_id !== $userId, 403, 'Unauthorized: You can only edit your own leave applications.');

        if (strcasecmp((string) $existing->status, 'PENDING') !== 0) {
            return $this->error('Editing is only permitted for requests in PENDING status.');
        }

        [$type, $startText, $endText, $remarks] = array_map(
            fn ($name) => trim((string) $this->param($request, $name)),
            ['leaveType', 'startDate', 'endDate', 'remarks']
        );

        if ($type === '' || $startText === '' || $endText === '' || $remarks === '') {
            return $this->error('All fields are required for editing your leave application.');
        }
        $start = $this->date($startText);
        $end = $this->date($endText);

        if ($start === null || $end === null) {
            return $this->error('Invalid date format.');
        }
        if ($start > $end) {
            return $this->error('Start date cannot be after end date.');
        }
        $workingDays = $this->holidays->workingDays($start, $end);
        if ($workingDays <= 0) {
            return $this->error('Selected dates fall entirely on non-working days / public holidays.');
        }

        // B26: an edit follows the same rules as a new application.
        if (! in_array($type, ['AL', 'MC', 'EL', 'UL', 'HL'], true)) {
            return $this->error('Invalid leave type selected.');
        }
        if (($refusal = $this->leaves->overlapRefusal($userId, $start->format('Y-m-d'), $end->format('Y-m-d'), $leaveId)) !== null
            || ($refusal = $this->noticeRefusal($type, $start)) !== null
            || ($refusal = $this->limitRefusal($type, $this->staff(), $start, $end, $workingDays, $leaveId)) !== null) {
            return $this->error($refusal);
        }

        if ($type === 'EL' && ($question = $this->unconfirmedSplit($request, $this->staff(), $start, $workingDays)) !== null) {
            return $this->error($question);
        }

        $slipUrl = null;
        $file = $this->upload($request, 'mcSlipFile');

        if ($file !== null && $this->isImageOrPdf($file)) {
            try {
                $slipUrl = 'Leave/'.$this->leaves->storeSlip($file, (string) Str::uuid(), '');
            } catch (Throwable $e) {
                report($e);
            }
        }

        $split = null;
        try {
            $saved = $this->leaves->updatePending(
                $leaveId, $userId, $type, $start->format('Y-m-d'), $end->format('Y-m-d'), $workingDays, $remarks, $slipUrl, $split
            );
        } catch (InsufficientBalanceException|OverlappingLeaveException $e) {
            return $this->error($e->getMessage());
        }

        if (! $saved) {
            return $this->error('Failed to update leave request. It may no longer be in PENDING status.');
        }
        if ($split !== null && $this->staff() !== null) {
            $notifier->splitByEdit($this->staff(), $split->describe());
        }

        return $this->success("Leave application #$leaveId successfully updated.".($split ? ' '.$split->describe() : ''));
    }

    public function uploadMcSlip(Request $request, LeaveNotifier $notifier): RedirectResponse
    {
        $user = $this->staff();
        $userId = (int) ($user?->id ?? 0);
        $idText = trim((string) $this->param($request, 'leaveId'));

        if ($idText === '') {
            return $this->error('Invalid leave ID.');
        }
        if (($leaveId = $this->integer($idText)) === null) {
            return $this->error('Invalid leave ID format.');
        }
        if (($file = $this->upload($request, 'mcSlipFile')) === null) {
            return $this->error('Please select an MC slip file to upload.');
        }
        if (! $this->isImageOrPdf($file)) {
            return $this->error('Invalid file type. Please upload a PDF, PNG, or JPG file.');
        }

        $url = 'Leave/'.$this->leaves->storeSlip($file, "mc_{$userId}_{$leaveId}_".$this->random());

        if ($user === null || ! $this->leaves->uploadMcSlip($leaveId, $userId, $url)) {
            return $this->error('Failed to upload MC slip. Please ensure the leave is in INCOMPLETE or PENDING status.');
        }
        $notifier->mcUploaded($user, $this->leaves->find($leaveId));

        return $this->success('MC slip uploaded successfully. Your request has been routed to your manager for final verification.');
    }

    public function requestCancellation(Request $request): RedirectResponse
    {
        if (($leaveId = $this->integer(trim((string) $this->param($request, 'leaveId')))) === null) {
            return $this->error('Invalid leave ID.');
        }

        return $this->leaves->requestCancellation($leaveId, (int) ($this->staff()?->id ?? 0))
            ? $this->success('Cancellation request submitted. An administrator will review and process it shortly.')
            : $this->error('Unable to submit cancellation request. The leave may not be in APPROVED status.');
    }

    public function cancel(Request $request): RedirectResponse
    {
        if (($leaveId = $this->integer(trim((string) $this->param($request, 'leaveId')))) === null) {
            return $this->error('Invalid leave ID.');
        }

        return $this->leaves->cancel($leaveId, (int) ($this->staff()?->id ?? 0))
            ? $this->success('Leave request cancelled. Your leave balance has been updated.')
            : $this->error('Unable to cancel. Only PENDING leave requests can be cancelled by the user.');
    }

    /** Every type except medical and emergency leave needs 3 days' notice. */
    private function noticeRefusal(string $type, CarbonImmutable $start): ?string
    {
        if ($type === 'MC' || $type === 'EL') {
            return null;
        }
        $earliest = CarbonImmutable::today()->addDays(self::NOTICE_DAYS);

        return $start < $earliest
            ? 'Leave requests must be submitted at least '.self::NOTICE_DAYS.' day(s) in advance. '
                .'Earliest allowed start date: '.$earliest->format('Y-m-d').'. '
                .'Note: This notice period does not apply to Medical (MC) or Emergency (EL) Leave.'
            : null;
    }

    /** The unpaid-leave allowance and the Hajj leave rules. $exceptId is the request being edited. */
    private function limitRefusal(string $type, ?User $user, CarbonImmutable $start, CarbonImmutable $end, int $workingDays, ?int $exceptId = null): ?string
    {
        if ($type === 'UL') {
            $used = $this->leaves->unpaidDaysThisYear((int) ($user?->id ?? 0), $exceptId);

            if ($used + $workingDays > self::UL_MAX_DAYS) {
                return "Unpaid Leave (UL) limit reached. You have used $used days this year. Maximum is "
                    .self::UL_MAX_DAYS.' days. Remaining allowance: '.max(0, self::UL_MAX_DAYS - $used).' day(s).';
            }
        }

        return $type === 'HL' ? $this->hajjRefusal($user, $start, $end, $exceptId) : null;
    }

    /** Hajj leave: 30 to 45 calendar days, once, after 36 months of service. */
    private function hajjRefusal(?User $user, CarbonImmutable $start, CarbonImmutable $end, ?int $exceptId): ?string
    {
        $days = (int) $start->diffInDays($end) + 1;

        if ($days < self::HL_MIN_DAYS || $days > self::HL_MAX_DAYS) {
            return 'Hajj Leave must be between '.self::HL_MIN_DAYS.' and '.self::HL_MAX_DAYS
                ." calendar days. You requested $days days.";
        }
        if ($this->leaves->hasAppliedForHajj((int) ($user?->id ?? 0), $exceptId)) {
            return 'Hajj Leave (HL) is a one-time entitlement. You have already submitted a Hajj Leave request.';
        }
        if (! $user?->hire_date) {
            return 'Your hire date is not recorded. Please contact HR.';
        }
        $months = $this->monthsSince($user->hire_date);

        if ($months < self::HL_MIN_TENURE_MONTHS) {
            return "Hajj Leave requires a minimum of 3 years (36 months) of service. Your tenure is $months month(s). "
                .'You will be eligible in approximately '.(self::HL_MIN_TENURE_MONTHS - $months).' more month(s).';
        }

        return null;
    }

    /** Whole months, counted as Java's ChronoUnit.MONTHS does. */
    private function monthsSince(string $date): int
    {
        $from = CarbonImmutable::parse($date);
        $today = CarbonImmutable::today();
        $packed = fn (CarbonImmutable $d) => ($d->year * 12 + $d->month) * 32 + $d->day;

        return intdiv($packed($today) - $packed($from), 32);
    }

    /** LocalDate.parse(): yyyy-MM-dd naming a real day. */
    private function date(string $value): ?CarbonImmutable
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return CarbonImmutable::parse($value)->startOfDay();
    }

    private function integer(mixed $value): ?int
    {
        return is_string($value) && preg_match('/^[+-]?\d{1,9}$/D', $value) ? (int) $value : null;
    }

    private function random(): string
    {
        return bin2hex(random_bytes(4));
    }

    private function staff(): ?User
    {
        return auth('web')->user();
    }

    private function success(string $message): RedirectResponse
    {
        return redirect()->route('leave.index')->with('message', $message);
    }

    private function error(string $message): RedirectResponse
    {
        return redirect()->route('leave.index')->with('error', $message);
    }
}
