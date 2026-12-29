<?php

namespace App\Services;

use App\Exceptions\InsufficientBalanceException;
use App\Exceptions\OverlappingLeaveException;
use App\Models\LeaveRequest;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

// Replaces: hrms-java/.../dao/leave/LeaveDAO.java
class LeaveService
{
    public function __construct(private LeaveBalanceService $balanceService, private EmergencyLeaveSplit $split) {}

    /** The year's balances, recalculated from the leave records. @return array<string, Balance> */
    public function balances(int $userId, int $year): array
    {
        return $this->balanceService->forUser($userId, $year);
    }

    /** @return Collection<int, LeaveRequest> */
    public function history(int $userId, int $page, int $pageSize): Collection
    {
        return LeaveRequest::where('user_id', $userId)->orderByDesc('start_date')
            ->offset(($page - 1) * $pageSize)->limit($pageSize)->get();
    }

    public function historyCount(int $userId): int
    {
        return LeaveRequest::where('user_id', $userId)->count();
    }

    /** Calendar days of this year's unpaid leave, finished leave included (B4, B19). */
    public function unpaidDaysThisYear(int $userId, ?int $exceptId = null): int
    {
        return (int) DB::selectOne(
            "SELECT COALESCE(SUM(DATEDIFF(end_date, start_date) + 1), 0) AS days FROM leave_requests
             WHERE user_id = ? AND leave_type IN ('UL', 'UNPAID_LEAVE') AND id != ?
               AND status IN ('PENDING','PENDING_VERIFICATION','INCOMPLETE','APPROVED','COMPLETED')
               AND YEAR(start_date) = YEAR(CURDATE())",
            [$userId, $exceptId ?? 0]
        )->days;
    }

    /**
     * The refusal for dates the employee already has leave on, or null. Rejected (which includes leave the staff
     * member cancelled), expired and cancelled (approved by the Superadmin, since 29 Dec 2026) requests do not count. $exceptId is the request being edited.
     */
    public function overlapRefusal(int $userId, string $start, string $end, ?int $exceptId = null, bool $byAdmin = false): ?string
    {
        $other = LeaveRequest::where('user_id', $userId)->where('id', '!=', $exceptId ?? 0)
            ->whereNotIn('status', ['REJECTED', 'EXPIRED', 'CANCELLED'])
            ->where('start_date', '<=', $end)->where('end_date', '>=', $start)
            ->orderBy('start_date')->first();

        if ($other === null) {
            return null;
        }
        $from = substr((string) $other->getRawOriginal('start_date'), 0, 10);
        $to = substr((string) $other->getRawOriginal('end_date'), 0, 10);

        $what = 'a leave application for '.($from === $to ? $from : "$from to $to")." ({$other->leave_type}, status {$other->status})";

        return $byAdmin
            ? "This employee already has $what. The amendment cannot use the same day."
            : "You already have $what. You cannot apply for leave on the same day twice.";
    }

    /** Inside a transaction: one application at a time per employee, so two quick submits cannot both pass. */
    public function requireFreeDates(int $userId, string $start, string $end, ?int $exceptId = null, bool $byAdmin = false): void
    {
        DB::table('users')->where('id', $userId)->lockForUpdate()->value('id');

        if (($refusal = $this->overlapRefusal($userId, $start, $end, $exceptId, $byAdmin)) !== null) {
            throw new OverlappingLeaveException($refusal);
        }
    }

    public function hasAppliedForHajj(int $userId, ?int $exceptId = null): bool
    {
        return LeaveRequest::where('user_id', $userId)->where('leave_type', 'HL')
            ->whereNotIn('status', ['REJECTED', 'CANCELLED'])->where('id', '!=', $exceptId ?? 0)->exists(); // CANCELLED: 29 Dec 2026
    }

    /**
     * Saves a new application. Emergency leave is approved at once, and what exceeds its balance becomes pending
     * unpaid leave; medical leave without a slip waits as INCOMPLETE. Returns null when the database refuses it.
     *
     * @throws InsufficientBalanceException when the balance cannot cover the request
     * @throws OverlappingLeaveException when the employee already has leave on one of the dates
     */
    public function submit(
        int $userId, string $type, string $start, string $end, int $workingDays, string $remarks, ?string $slipUrl,
    ): ?LeaveRequest {
        $status = match ($type) {
            'EL' => 'APPROVED',
            'MC' => trim((string) $slipUrl) !== '' ? 'PENDING' : 'INCOMPLETE',
            default => 'PENDING',
        };
        $days = $workingDays > 0 ? $workingDays : 1;
        $year = (int) substr($start, 0, 4);

        try {
            return DB::transaction(function () use ($userId, $type, $start, $end, $days, $year, $remarks, $slipUrl, $status) {
                $this->requireFreeDates($userId, $start, $end);
                if ($type === 'EL') {
                    $this->split->lockBalances($userId, $year);
                }
                $this->balanceService->requireSufficient($userId, $type, $year, $days, 0);

                $leave = LeaveRequest::create([
                    'user_id' => $userId,
                    'leave_type' => $type,
                    'start_date' => $start,
                    'end_date' => $end,
                    'total_days' => $days,
                    'status' => $status,
                    'remarks' => $remarks,
                    'mc_slip_url' => $slipUrl,
                ]);
                $this->balanceService->lock($userId, $type, $year);

                if ($type === 'EL') {
                    $leave->elSplit = $this->split->enforce((int) $leave->id, 'PENDING', 0, "employee #$userId");
                    if ($leave->elSplit?->elId === 0) {
                        $leave->status = 'PENDING';
                    }
                }

                return $leave;
            });
        } catch (InsufficientBalanceException|OverlappingLeaveException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    public function uploadMcSlip(int $leaveId, int $userId, string $slipUrl): bool
    {
        return $this->attempt(fn () => LeaveRequest::where('id', $leaveId)->where('user_id', $userId)
            ->whereIn('status', ['INCOMPLETE', 'PENDING'])
            ->update(['mc_slip_url' => $slipUrl, 'status' => 'PENDING_VERIFICATION']) > 0);
    }

    public function requestCancellation(int $leaveId, int $userId): bool
    {
        return $this->attempt(fn () => DB::transaction(function () use ($leaveId, $userId) {
            $leave = DB::selectOne("SELECT leave_type, start_date FROM leave_requests
                WHERE id = ? AND user_id = ? AND status = 'APPROVED' AND start_date > CURRENT_DATE() FOR UPDATE", [$leaveId, $userId]);

            if ($leave === null || DB::update("UPDATE leave_requests SET status = 'PENDING_CANCELLATION'
                WHERE id = ? AND user_id = ? AND status = 'APPROVED'", [$leaveId, $userId]) === 0) {
                return false;
            }
            $this->balanceService->recalculate($userId, $leave->leave_type, (int) substr((string) $leave->start_date, 0, 4));

            return true;
        }));
    }

    /** A PENDING request, or an approved one not yet started, becomes REJECTED; the balance is recalculated. */
    public function cancel(int $leaveId, int $userId): bool
    {
        $cancellable = "id = ? AND user_id = ? AND status IN ('PENDING', 'APPROVED')
                        AND (status = 'PENDING' OR start_date > CURRENT_DATE())";

        return $this->attempt(fn () => DB::transaction(function () use ($cancellable, $leaveId, $userId) {
            $leave = DB::selectOne("SELECT leave_type, start_date FROM leave_requests WHERE $cancellable FOR UPDATE", [$leaveId, $userId]);

            if ($leave === null || DB::update("UPDATE leave_requests SET status = 'REJECTED' WHERE $cancellable", [$leaveId, $userId]) === 0) {
                return false;
            }
            $this->balanceService->recalculate($userId, $leave->leave_type, (int) substr((string) $leave->start_date, 0, 4));

            return true;
        }));
    }

    public function find(int $leaveId): ?LeaveRequest
    {
        return LeaveRequest::find($leaveId);
    }

    /**
     * The owner's edit of a PENDING request. The type and slip change only when given. The new dates are held to
     * the balance; an edit into emergency leave is split like a new request.
     *
     * @throws InsufficientBalanceException|OverlappingLeaveException
     */
    public function updatePending(
        int $leaveId, int $userId, string $type, string $start, string $end, int $workingDays, string $remarks, ?string $slipUrl,
        ?LeaveSplit &$split = null,
    ): bool {
        $days = $workingDays > 0 ? $workingDays : 1;
        $year = (int) substr($start, 0, 4);
        $type = trim($type);
        $values = ['start_date' => $start, 'end_date' => $end, 'total_days' => $days, 'remarks' => $remarks];
        if ($type !== '') {
            $values['leave_type'] = $type;
        }
        if (trim((string) $slipUrl) !== '') {
            $values['mc_slip_url'] = trim($slipUrl);
        }

        try {
            return DB::transaction(function () use ($leaveId, $userId, $type, $year, $days, $values, &$split) {
                $this->requireFreeDates($userId, $values['start_date'], $values['end_date'], $leaveId);
                if ($type === 'EL') {
                    $this->split->lockBalances($userId, $year);
                }
                $pending = LeaveRequest::where('id', $leaveId)->where('user_id', $userId)->where('status', 'PENDING');
                $current = (clone $pending)->lockForUpdate()->first();

                // Saving without changes is still a success, as with the Java driver.
                if ($current === null) {
                    return false;
                }
                $this->balanceService->requireSufficient($userId, $type !== '' ? $type : $current->leave_type, $year, $days, $leaveId);
                $pending->update($values);
                $split = $this->split->enforce($leaveId, 'PENDING', 0, "employee #$userId");

                return true;
            });
        } catch (InsufficientBalanceException|OverlappingLeaveException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    /** Working days, calendar days and the holidays in a date range, for the form preview. */
    public function preview(CarbonInterface $start, CarbonInterface $end, HolidayService $holidays): array
    {
        $calendarDays = (int) $start->diffInDays($end) + 1;
        $weekends = 0;
        for ($day = $start->toImmutable(); $day <= $end; $day = $day->addDay()) {
            $weekends += $day->isWeekend() ? 1 : 0;
        }

        $inRange = $holidays->between($start, $end);
        $workingDays = $holidays->workingDays($start, $end);

        return [
            'success' => true,
            'workingDays' => $workingDays,
            'calendarDays' => $calendarDays,
            'weekendsCount' => $weekends,
            'holidaysCount' => count($inRange),
            'holidays' => array_map(fn ($date, $name) => ['date' => $date, 'name' => $name], array_keys($inRange), array_values($inRange)),
            'displayRemark' => $workingDays > 0
                ? "Total leave days deducted: $workingDays day(s)"
                : 'Selected dates fall entirely on non-working days / public holidays.',
        ];
    }

    /**
     * Saves a slip in the private uploads folder under Leave/ and returns the file name.
     * Only a plain extension is taken from the name the browser sends (S4).
     */
    public function storeSlip(UploadedFile $file, string $name, string $fallbackExtension = '.bin'): string
    {
        $original = (string) $file->getClientOriginalName();
        $extension = preg_match("/\.[A-Za-z0-9]{1,10}$/D", $original, $match) ? $match[0] : $fallbackExtension;

        if (! app(FileVault::class)->store($file, 'Leave', $name.$extension)) {
            throw new RuntimeException('The upload could not be saved.');
        }

        return $name.$extension;
    }

    private function attempt(callable $callback): bool
    {
        try {
            return (bool) $callback();
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }
}
