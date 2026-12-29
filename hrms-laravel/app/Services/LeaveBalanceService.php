<?php

namespace App\Services;

use App\Exceptions\InsufficientBalanceException;
use App\Exceptions\LeaveRuleException;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/*
 * Replaces: hrms-java/.../service/LeaveBalanceService.java (branch feature/el-to-ul-split).
 * The ONE place that reads or writes leave_balances.
 *  - total_used is never changed by +/-: it is recalculated from leave_requests (APPROVED, COMPLETED and
 *    PENDING_CANCELLATION, normalised type, year of start_date).
 *  - MEDICAL shares the MC row and UNPAID_LEAVE the UL row.
 *  - Superadmin overrides live in leave_balance_adjustments: allocation = default + carry + adjustments,
 *    or, after a CORRECT, the corrected value + later adjustments.
 *  - Callers that change a request do it in a DB::transaction with the recalculation.
 */
class LeaveBalanceService
{
    public const ALLOCATIONS = ['AL' => 18.0, 'MC' => 14.0, 'EL' => 3.0, 'HL' => 40.0, 'UL' => 90.0];
    public const ADJUSTABLE_TYPES = ['AL', 'MC', 'EL'];
    public const MAX_CARRY_FORWARD_DAYS = 3.0;

    private const CARRY_FORWARD_ACTION = 'LEAVE_CARRY_FORWARD';
    private const COUNTED = "('APPROVED','COMPLETED','PENDING_CANCELLATION')";
    public const LABELS = ['AL' => 'Annual Leave', 'MC' => 'Medical Leave', 'EL' => 'Emergency Leave', 'UL' => 'Unpaid Leave', 'HL' => 'Hajj Leave'];

    public function normalize(?string $type): string
    {
        $t = str_replace(' ', '_', strtoupper(trim((string) $type)));

        return match (true) {
            $t === 'AL' || str_contains($t, 'ANNUAL') => 'AL',
            $t === 'MC' || str_contains($t, 'MEDIC') => 'MC',
            $t === 'EL' || str_contains($t, 'EMERG') => 'EL',
            $t === 'UL' || str_contains($t, 'UNPAID') => 'UL',
            $t === 'HL' || str_contains($t, 'HAJJ') || str_contains($t, 'HOSP') => 'HL',
            default => throw new InvalidArgumentException("Unknown leave type: $type"),
        };
    }

    /** Creates the row if it is missing; an existing row is never touched. AL starts at 18 plus the carried days. */
    public function ensureRow(int $userId, string $type, int $year): void
    {
        $type = $this->normalize($type);
        $carry = $type === 'AL' ? $this->carryIn($userId, $year) : 0.0;

        DB::insert('INSERT INTO leave_balances (user_id, leave_type, year, total_allocated, total_used) VALUES (?, ?, ?, ?, 0)
                    ON DUPLICATE KEY UPDATE id = id',
            [$userId, $type, $year, $this->allocationFor($type, $carry, $this->adjustments($userId, $type, $year))]);
    }

    /**
     * Ensures the row, locks it, recalculates total_used and returns the fresh balance. The lock lasts until the
     * surrounding transaction ends. It is the per-employee mutex, so take it before locking a leave row.
     */
    public function lock(int $userId, string $type, int $year): Balance
    {
        $type = $this->normalize($type);
        $this->ensureRow($userId, $type, $year);

        $row = DB::selectOne('SELECT id, total_allocated, total_used FROM leave_balances WHERE user_id = ? AND leave_type = ? AND year = ? FOR UPDATE',
            [$userId, $type, $year]);
        $used = round($this->countedDays($userId, $type, $year, true), 1);

        if (abs($used - (float) $row->total_used) > 0.0001) {
            DB::update('UPDATE leave_balances SET total_used = ? WHERE id = ?', [$used, $row->id]);
        }

        return new Balance($type, (float) $row->total_allocated, $used, $this->adjustments($userId, $type, $year));
    }

    /** A read (creating a missing row) that does not recalculate. */
    public function get(int $userId, string $type, int $year): Balance
    {
        $type = $this->normalize($type);
        $this->ensureRow($userId, $type, $year);
        $row = DB::selectOne('SELECT total_allocated, total_used FROM leave_balances WHERE user_id = ? AND leave_type = ? AND year = ?',
            [$userId, $type, $year]);

        return new Balance($type, (float) $row->total_allocated, round((float) $row->total_used, 1), $this->adjustments($userId, $type, $year));
    }

    /**
     * New on request (2026-12-29), for the Team Ranking chart: the days left of a year, read only. Nothing is created or
     * recalculated: a missing row counts with the allocation it would get, and the used days are counted from the leave.
     */
    public function remainingFor(int $userId, string $type, int $year): float
    {
        $type = $this->normalize($type);
        $allocated = DB::scalar('SELECT total_allocated FROM leave_balances WHERE user_id = ? AND leave_type = ? AND year = ?', [$userId, $type, $year]);
        $allocated ??= $this->allocationFor($type, $type === 'AL' ? $this->carryIn($userId, $year) : 0.0, $this->adjustments($userId, $type, $year));

        return round((float) $allocated - $this->countedDays($userId, $type, $year, false), 1);
    }

    /** All balances of a year for the pages, recalculated first. @return array<string, Balance> */
    public function forUser(int $userId, int $year): array
    {
        return DB::transaction(function () use ($userId, $year) {
            $balances = [];
            foreach (array_keys(self::ALLOCATIONS) as $type) {
                $balances[$type] = $this->lock($userId, $type, $year);
            }

            return $balances;
        });
    }

    /**
     * Refuses AL or MC that needs more days than are left. Emergency leave is split instead (EmergencyLeaveSplit);
     * unpaid and Hajj leave are not checked here. The request itself must not be counted yet.
     *
     * @param  int|null  $exceptPending  B88: when given, days of requests still awaiting approval are taken off too, except those
     *                                   of this request (0 for a new one). Null for an approval, which looks at approved leave only.
     */
    public function requireSufficient(int $userId, string $type, int $year, float $days, ?int $exceptPending = null): void
    {
        $type = $this->normalize($type);
        if ($type !== 'AL' && $type !== 'MC') {
            return;
        }
        $b = $this->lock($userId, $type, $year);
        $pending = $exceptPending === null ? 0.0 : $this->awaitingApproval($userId, $type, $year, $exceptPending);
        $free = round($b->remaining() - $pending, 1);

        if ($days > $free + 0.0001) {
            throw new InsufficientBalanceException('Insufficient '.self::LABELS[$type]." balance for $year: this request needs ".Balance::days($days)
                .' day(s) but only '.Balance::days(max(0, $free)).' day(s) remain ('.Balance::days($b->allocated).' allocated, '
                .Balance::days($b->used).' used'.($pending > 0 ? ', '.Balance::days($pending).' awaiting approval' : '').').');
        }
    }

    /** Days of undecided requests of the year (B88). A pending request whose dates have passed can only expire, so it holds nothing. */
    private function awaitingApproval(int $userId, string $type, int $year, int $exceptLeaveId): float
    {
        $aliases = $type === 'MC' ? "'MC','MEDICAL'" : "'AL'";

        return round((float) DB::scalar("SELECT COALESCE(SUM(COALESCE(total_days, DATEDIFF(end_date, start_date) + 1)), 0) FROM leave_requests
            WHERE user_id = ? AND leave_type IN ($aliases) AND start_date >= ? AND start_date <= ? AND id <> ?
              AND (status IN ('PENDING_VERIFICATION','INCOMPLETE') OR (status = 'PENDING' AND end_date >= CURRENT_DATE)) LOCK IN SHARE MODE",
            [$userId, "$year-01-01", "$year-12-31", $exceptLeaveId]), 1);
    }

    /**
     * B89: called after an administrator's amendment is stored. Refuses annual or medical leave that no longer fits the
     * balance; with $allowOver the amendment stands.
     *
     * @return float days over the balance, 0 when it fits
     */
    public function requireAmendmentFits(int $userId, string $type, int $year, bool $allowOver): float
    {
        $type = $this->normalize($type);
        if ($type !== 'AL' && $type !== 'MC') {
            return 0.0;
        }
        $b = $this->lock($userId, $type, $year);
        $over = round(max(0.0, -$b->remaining()), 1);

        if ($over > 0 && ! $allowOver) {
            throw new InsufficientBalanceException('Leave not amended: it would be '.Balance::days($over).' day(s) over the '.self::LABELS[$type]
                ." balance for $year (".Balance::days($b->allocated).' allocated, '.Balance::days($b->used)
                .' used with this change). Tick "Allow over balance" in the amendment form to save it anyway.');
        }

        return $over;
    }

    /** After a cancel or decision. EL and UL can be two halves of one split, so both are refreshed. */
    public function recalculate(int $userId, string $type, int $year): void
    {
        $type = $this->normalize($type);
        foreach ($type === 'EL' || $type === 'UL' ? ['EL', 'UL'] : [$type] as $each) {
            $this->lock($userId, $each, $year);
        }
    }

    /** Refuses to move days to unpaid leave beyond what is left, counting requests still awaiting approval. */
    public function requireUnpaidAvailable(int $userId, int $year, float $days, int $exceptLeaveId): void
    {
        $ul = $this->lock($userId, 'UL', $year);
        $pending = 0.0;
        foreach (DB::select("SELECT total_days FROM leave_requests WHERE user_id = ? AND leave_type IN ('UL','UNPAID_LEAVE')
            AND status IN ('PENDING','PENDING_VERIFICATION','INCOMPLETE') AND YEAR(start_date) = ? AND id <> ? LOCK IN SHARE MODE",
            [$userId, $year, $exceptLeaveId]) as $row) {
            $pending += (float) $row->total_days;
        }
        $free = round($ul->remaining() - $pending, 1);

        if ($days > $free + 0.0001) {
            throw new InsufficientBalanceException("Emergency Leave is used up and Unpaid Leave for $year has only "
                .Balance::days(max(0, $free)).' day(s) left, but '.Balance::days($days).' are needed.');
        }
    }

    /** Locks the balance of a leave request's owner before the leave row is locked. */
    public function lockForLeave(int $leaveId): void
    {
        $row = DB::selectOne('SELECT user_id, leave_type, YEAR(start_date) AS y FROM leave_requests WHERE id = ?', [$leaveId]);

        if ($row !== null && $row->leave_type !== null && (int) $row->y > 0) {
            $this->lock((int) $row->user_id, $row->leave_type, (int) $row->y);
        }
    }

    // ── Carry-forward (annual leave, previous year only, 3 days at most) ────────

    private function carryIn(int $userId, int $year): float
    {
        $previous = DB::selectOne("SELECT total_allocated FROM leave_balances WHERE user_id = ? AND leave_type = 'AL' AND year = ?", [$userId, $year - 1]);
        if ($previous === null) {
            return 0.0;
        }

        return min(self::MAX_CARRY_FORWARD_DAYS,
            max(0.0, round((float) $previous->total_allocated - $this->countedDays($userId, 'AL', $year - 1, false), 1)));
    }

    /**
     * SETS every user's annual leave allocation of the year to 18 + carry + adjustments, creating missing rows.
     * Safe to run any number of times.
     *
     * @return array{year: int, created: int, updated: int, unchanged: int, lines: string[]}
     */
    public function carryForward(int $year): array
    {
        return $this->committedRead(function () use ($year) {
            $result = ['year' => $year, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'lines' => []];
            $users = DB::select("SELECT DISTINCT user_id FROM leave_balances WHERE leave_type = 'AL' AND year IN (?, ?) ORDER BY user_id", [$year - 1, $year]);

            foreach ($users as $row) {
                $userId = (int) $row->user_id;
                $hasPrevious = DB::selectOne("SELECT 1 AS found FROM leave_balances WHERE user_id = ? AND leave_type = 'AL' AND year = ?", [$userId, $year - 1]) !== null;
                $carry = $hasPrevious
                    ? min(self::MAX_CARRY_FORWARD_DAYS, max(0.0, $this->lock($userId, 'AL', $year - 1)->remaining())) : 0.0;
                $existing = DB::selectOne("SELECT total_allocated FROM leave_balances WHERE user_id = ? AND leave_type = 'AL' AND year = ?", [$userId, $year]);

                // Lock the row before reading the adjustments: manual changes are written under the same lock.
                $this->lock($userId, 'AL', $year);
                $adjustments = $this->adjustments($userId, 'AL', $year);
                $allocated = $this->allocationFor('AL', $carry, $adjustments);
                $this->setAllocated($userId, 'AL', $year, $allocated);

                $how = $adjustments['fixed'] !== null ? 'set by administrator'
                    : '18 + '.Balance::days($carry).' carried'.($adjustments['delta'] == 0 ? '' : ', adjusted '.Balance::days($adjustments['delta']));

                if ($existing === null) {
                    $result['created']++;
                    $result['lines'][] = "user $userId: created AL $year = ".Balance::days($allocated)." ($how)";
                } elseif (abs((float) $existing->total_allocated - $allocated) > 0.0001) {
                    $result['updated']++;
                    $result['lines'][] = "user $userId: AL $year ".Balance::days((float) $existing->total_allocated).' -> '.Balance::days($allocated)." ($how)";
                } else {
                    $result['unchanged']++;
                }
            }

            DB::insert("INSERT INTO audit_logs (entity_type, entity_id, action, user_id, performed_by, details) VALUES ('SYSTEM', 0, ?, NULL, 'SYSTEM', ?)",
                [self::CARRY_FORWARD_ACTION, "year=$year;created={$result['created']};updated={$result['updated']};unchanged={$result['unchanged']}"]);

            return $result;
        });
    }

    /** The daily job: carries forward once per year, on 1 January or the first run after it. Null when not due. */
    public function carryForwardIfDue(): ?array
    {
        $year = CarbonImmutable::today()->year;

        if ($this->hasCarriedForward($year)
            || DB::selectOne("SELECT 1 AS found FROM leave_balances WHERE leave_type = 'AL' AND year = ? LIMIT 1", [$year - 1]) === null) {
            return null;
        }

        return $this->carryForward($year);
    }

    private function hasCarriedForward(int $year): bool
    {
        return DB::selectOne("SELECT 1 AS found FROM audit_logs WHERE entity_type = 'SYSTEM' AND action = ? AND details LIKE ? LIMIT 1",
            [self::CARRY_FORWARD_ACTION, "year=$year;%"]) !== null;
    }

    /** Recalculates total_used of every row of the year. @return int rows that changed */
    public function reconcileYear(int $year): int
    {
        return DB::transaction(function () use ($year) {
            $keys = [];
            foreach (DB::select('SELECT DISTINCT user_id, leave_type FROM leave_balances WHERE year = ?', [$year]) as $row) {
                $keys[$row->user_id.'|'.$this->normalize($row->leave_type)] = true;
            }
            foreach (DB::select('SELECT DISTINCT user_id, leave_type FROM leave_requests WHERE start_date >= ? AND start_date <= ? AND status IN '.self::COUNTED,
                ["$year-01-01", "$year-12-31"]) as $row) {
                $keys[$row->user_id.'|'.$this->normalize($row->leave_type)] = true;
            }

            $changed = 0;
            foreach (array_keys($keys) as $key) {
                [$userId, $type] = explode('|', $key);
                $this->ensureRow((int) $userId, $type, $year);
                $before = (float) DB::scalar('SELECT total_used FROM leave_balances WHERE user_id = ? AND leave_type = ? AND year = ?', [$userId, $type, $year]);
                $changed += abs($this->lock((int) $userId, $type, $year)->used - $before) > 0.0001 ? 1 : 0;
            }

            return $changed;
        });
    }

    // ── Staff leave quota (Superadmin) ──────────────────────────────────────────

    /** Read only: a missing row is shown with the allocation it would be created with. @return array<int, array<string, Balance>> */
    public function quotas(array $userIds, int $year): array
    {
        $quotas = [];
        foreach ($userIds as $userId) {
            foreach (array_keys(self::ALLOCATIONS) as $type) {
                $adjustments = $this->adjustments($userId, $type, $year);
                $row = DB::selectOne('SELECT total_allocated, total_used FROM leave_balances WHERE user_id = ? AND leave_type = ? AND year = ?', [$userId, $type, $year]);
                $quotas[$userId][$type] = $row !== null
                    ? new Balance($type, (float) $row->total_allocated, round((float) $row->total_used, 1), $adjustments)
                    : new Balance($type, $this->allocationFor($type, $type === 'AL' ? $this->carryIn($userId, $year) : 0.0, $adjustments),
                        round($this->countedDays($userId, $type, $year, false), 1), $adjustments, false);
            }
        }

        return $quotas;
    }

    /**
     * Changes one allocation by hand, with its history row.
     *
     * @param  string  $action  ADD, DEDUCT or CORRECT
     * @param  float  $expectedOld  the allocation the Superadmin was shown
     */
    public function adjust(int $userId, string $type, int $year, string $action, int $days, float $expectedOld,
        bool $allowNegative, string $reason, string $adjustedBy): Balance
    {
        try {
            $type = $this->normalize($type);
        } catch (InvalidArgumentException) {
            throw new LeaveRuleException('Unknown leave type.');
        }
        $reason = trim($reason);

        $refusal = match (true) {
            ! in_array($type, self::ADJUSTABLE_TYPES, true) => self::LABELS[$type].' cannot be edited.',
            ! in_array($action, ['ADD', 'DEDUCT', 'CORRECT'], true) => 'Choose Add, Deduct or Correct.',
            $days <= 0 || $days > 365 => 'Enter a whole number of days between 1 and 365.',
            $year < 2000 || $year > 2100 => 'The year must be between 2000 and 2100.',
            mb_strlen($reason) < 5 || mb_strlen($reason) > 255 => 'Give a reason of 5 to 255 characters.',
            default => null,
        };
        if ($refusal !== null) {
            throw new LeaveRuleException($refusal);
        }

        try {
            return $this->committedRead(function () use ($userId, $type, $year, $action, $days, $expectedOld, $allowNegative, $reason, $adjustedBy) {
                if (DB::selectOne('SELECT 1 AS found FROM users WHERE id = ?', [$userId]) === null) {
                    throw new LeaveRuleException('That staff member does not exist.');
                }
                $before = $this->lock($userId, $type, $year);
                $old = $before->allocated;

                if (abs($old - $expectedOld) > 0.0001) {
                    throw new LeaveRuleException('This balance changed while you were editing it (now '.Balance::days($old).'). Please check and try again.');
                }
                $target = round(match ($action) {
                    'ADD' => $old + $days, 'DEDUCT' => $old - $days, default => (float) $days,
                }, 1);

                if ($target < 0) {
                    throw new LeaveRuleException('The allocation cannot go below 0 (it is '.Balance::days($old).').');
                }
                if ($target > 365) {
                    throw new LeaveRuleException('The allocation cannot exceed 365 days.');
                }
                if ($action !== 'ADD' && $type === 'EL' && $target < $before->used - 0.0001) {
                    throw new LeaveRuleException('Emergency Leave cannot be set below the '.Balance::days($before->used).' day(s) already used.');
                }
                if ($action !== 'ADD' && ! $allowNegative && $target < $before->used - 0.0001) {
                    throw new LeaveRuleException('That leaves '.Balance::days($target).' allocated but '.Balance::days($before->used)
                        .' already used. Tick "allow negative remaining" to do it anyway.');
                }

                $this->setAllocated($userId, $type, $year, $target);
                DB::insert('INSERT INTO leave_balance_adjustments (user_id, leave_type, year, action, old_allocated, new_allocated, delta, reason, adjusted_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [$userId, $type, $year, $action, $old, $target, round($target - $old, 1), $reason, $adjustedBy]);

                // Days carried into the next year depend on this one, if that carry-forward has already run.
                if ($type === 'AL' && $this->hasCarriedForward($year + 1)) {
                    $carry = $this->carryIn($userId, $year + 1);
                    $this->lock($userId, 'AL', $year + 1);
                    $this->setAllocated($userId, 'AL', $year + 1, $this->allocationFor('AL', $carry, $this->adjustments($userId, 'AL', $year + 1)));
                }

                return $this->lock($userId, $type, $year);
            });
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1146) {
                throw new LeaveRuleException('The database is not ready: run DB Patch/create_leave_balance_adjustments.sql first.');
            }
            throw $e;
        }
    }

    // ── Internals ───────────────────────────────────────────────────────────────

    /** Reads what others committed while waiting for a row lock, as Java does. */
    private function committedRead(callable $work): mixed
    {
        if (DB::transactionLevel() === 0) {
            DB::statement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        }

        return DB::transaction($work);
    }

    /** @return array{fixed: ?float, delta: float} */
    private function adjustments(int $userId, string $type, int $year): array
    {
        $result = ['fixed' => null, 'delta' => 0.0];
        try {
            $rows = DB::select('SELECT action, new_allocated, delta FROM leave_balance_adjustments WHERE user_id = ? AND leave_type = ? AND year = ? ORDER BY id',
                [$userId, $type, $year]);
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) !== 1146) {
                throw $e;
            }

            return $result; // the table is not there yet, so there are no adjustments
        }

        foreach ($rows as $row) {
            if ($row->action === 'CORRECT') {
                $result = ['fixed' => (float) $row->new_allocated, 'delta' => 0.0];
            } else {
                $result['delta'] = round($result['delta'] + (float) $row->delta, 1);
            }
        }

        return $result;
    }

    private function allocationFor(string $type, float $carry, array $adjustments): float
    {
        return max(0.0, round(($adjustments['fixed'] ?? self::ALLOCATIONS[$type] + $carry) + $adjustments['delta'], 1));
    }

    private function setAllocated(int $userId, string $type, int $year, float $allocated): void
    {
        DB::update('UPDATE leave_balances SET total_allocated = ? WHERE user_id = ? AND leave_type = ? AND year = ?', [$allocated, $userId, $type, $year]);
    }

    private function countedDays(int $userId, string $type, int $year, bool $lock): float
    {
        $aliases = ['MC' => ['MC', 'MEDICAL'], 'UL' => ['UL', 'UNPAID_LEAVE']][$type] ?? [$type];
        $marks = implode(',', array_fill(0, count($aliases), '?'));

        return (float) DB::scalar("SELECT COALESCE(SUM(COALESCE(total_days, DATEDIFF(end_date, start_date) + 1)), 0) FROM leave_requests
            WHERE user_id = ? AND leave_type IN ($marks) AND start_date >= ? AND start_date <= ? AND status IN ".self::COUNTED.($lock ? ' LOCK IN SHARE MODE' : ''),
            [$userId, ...$aliases, "$year-01-01", "$year-12-31"]);
    }
}
