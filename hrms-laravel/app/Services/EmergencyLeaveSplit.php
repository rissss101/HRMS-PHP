<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/*
 * Replaces: hrms-java/.../service/EmergencyLeaveSplit.java (branch feature/el-to-ul-split).
 * Emergency leave beyond the balance is recorded as unpaid leave. Every path that charges EL writes the request
 * and then calls enforce() in the same transaction, after lockBalances().
 */
class EmergencyLeaveSplit
{
    public const AUDIT_ACTION = 'EL_TO_UL';

    public function __construct(private LeaveBalanceService $balances, private HolidayService $holidays) {}

    /** Locks are always taken in the order EL balance, UL balance, leave rows. */
    public function lockBalances(int $userId, int $year): void
    {
        $this->balances->lock($userId, 'EL', $year);
        $this->balances->lock($userId, 'UL', $year);
    }

    /**
     * How a new request would be charged, for the question asked before it is sent.
     *
     * @return array{ulDays: float, token: string, message: string}
     */
    public function preview(int $userId, int $year, float $requested): array
    {
        $left = DB::transaction(fn () => $this->wholeDays($this->balances->lock($userId, 'EL', $year)->remaining()));
        $unpaid = $requested - min($left, $requested);

        return [
            'ulDays' => $unpaid,
            'token' => Balance::days($unpaid),
            'message' => match (true) {
                $unpaid <= 0 => '',
                $left <= 0 => 'You have no EL days left. All '.Balance::days($unpaid).' day(s) will be recorded as Unpaid Leave.',
                default => 'You have '.Balance::days($left).' EL day(s) left. The other '.Balance::days($unpaid).' day(s) will be recorded as Unpaid Leave.',
            },
        ];
    }

    /**
     * Splits the request if it charges more EL than the balance has.
     *
     * @param  string  $ulStatus  status of the unpaid part
     * @param  float  $keepElDays  days already charged as EL before this change; they stay EL
     */
    public function enforce(int $leaveId, string $ulStatus, float $keepElDays, string $performedBy): ?LeaveSplit
    {
        $row = DB::selectOne('SELECT user_id, leave_type, status, start_date, end_date, total_days, remarks FROM leave_requests WHERE id = ? FOR UPDATE', [$leaveId]);

        if ($row === null || $this->balances->normalize($row->leave_type) !== 'EL') {
            return null;
        }
        $userId = (int) $row->user_id;
        $start = CarbonImmutable::parse($row->start_date);
        $end = CarbonImmutable::parse($row->end_date);
        $days = (float) $row->total_days;
        $year = $start->year;

        $el = $this->balances->lock($userId, 'EL', $year);
        $counted = in_array($row->status, ['APPROVED', 'COMPLETED', 'PENDING_CANCELLATION'], true);
        $keep = max($this->wholeDays($el->allocated - ($el->used - ($counted ? $days : 0))), min($keepElDays, $days));

        if ($days <= $keep + 0.0001) {
            return null;
        }
        $unpaid = $days - $keep;
        $this->balances->requireUnpaidAvailable($userId, $year, $unpaid, $leaveId);

        if ($keep <= 0) {
            DB::update("UPDATE leave_requests SET leave_type = 'UL', status = ?, remarks = ?, approved_by = IF(? = 'PENDING', NULL, approved_by) WHERE id = ?",
                [$ulStatus, $this->note($row->remarks, '[Emergency Leave recorded as Unpaid Leave: no EL left]'), $ulStatus, $leaveId]);
            $split = new LeaveSplit(0, $leaveId, 0, $unpaid, $ulStatus, $start->toDateString(), $end->toDateString());
        } else {
            // The EL part takes the first working days; the unpaid part starts on the next one.
            $working = [];
            for ($day = $start; $day <= $end; $day = $day->addDay()) {
                if ($this->holidays->workingDays($day, $day) > 0) {
                    $working[] = $day->toDateString();
                }
            }
            $taken = min((int) $keep, count($working));
            $elEnd = $taken > 0 ? $working[$taken - 1] : $start->toDateString();
            $ulStart = $working[$taken] ?? $end->toDateString();

            DB::insert("INSERT INTO leave_requests (user_id, leave_type, start_date, end_date, total_days, status, remarks, mc_slip_url, approved_by)
                SELECT user_id, 'UL', ?, ?, ?, ?, ?, mc_slip_url, IF(? = 'PENDING', NULL, approved_by) FROM leave_requests WHERE id = ?",
                [$ulStart, $end->toDateString(), $unpaid, $ulStatus, $this->note($row->remarks, "[EL split: Unpaid part of Emergency Leave #$leaveId]"), $ulStatus, $leaveId]);
            $ulId = (int) DB::getPdo()->lastInsertId();

            DB::update('UPDATE leave_requests SET end_date = ?, total_days = ?, remarks = ? WHERE id = ?',
                [$elEnd, $keep, $this->note($row->remarks, "[EL split: the rest is Unpaid Leave #$ulId]"), $leaveId]);
            $split = new LeaveSplit($leaveId, $ulId, $keep, $unpaid, $ulStatus, $ulStart, $end->toDateString());
        }

        $this->balances->lock($userId, 'EL', $year);
        $this->balances->lock($userId, 'UL', $year);
        DB::insert("INSERT INTO audit_logs (entity_type, entity_id, action, user_id, performed_by, details) VALUES ('LEAVE', ?, ?, NULL, ?, ?)", [
            $leaveId, self::AUDIT_ACTION, $performedBy,
            'original: EL '.$start->toDateString().' to '.$end->toDateString().', '.Balance::days($days).' day(s) | EL: '.Balance::days($split->elDays)
                .' day(s)'.($split->elId === 0 ? '' : " (#{$split->elId})").' | UL: '.Balance::days($split->ulDays)." day(s) (#{$split->ulId}, $ulStatus)",
        ]);

        return $split;
    }

    private function note(?string $remarks, string $note): string
    {
        return trim((string) $remarks) === '' ? $note : "$remarks $note";
    }

    private function wholeDays(float $remaining): float
    {
        return max(0.0, floor($remaining + 0.0001));
    }
}
