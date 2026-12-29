<?php

namespace App\Services;

use App\Models\AttendanceLog;
use App\Models\Claim;
use App\Models\LeaveRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/*
 * New requirement (28 Dec 2026), no Java original: the "Team Ranking" chart of the Team page and the detail table of one person.
 * Both come from the same records, so a bar is always the sum of its table. Everything here only reads.
 */
class TeamRankingService
{
    public const TYPES = ['CLAIM' => 'Claim', 'LEAVE' => 'Leave', 'LATE' => 'Attendance (Late)'];

    /** In the order of the parts of a bar. */
    public const LEAVE_TYPES = ['AL' => 'Annual Leave', 'EL' => 'Emergency Leave', 'UL' => 'Unpaid Leave', 'MC' => 'Medical Leave', 'HL' => 'Hajj Leave'];

    private const COLUMNS = [
        'CLAIM' => ['Date', 'Claim Type', 'Description', 'Amount (RM)', 'Status'],
        'LEAVE' => ['Leave Type', 'From', 'To', 'Days', 'Reason', 'Status'],
        'LATE' => ['Date', 'Clock-In Time', 'Late By', 'Work Mode'],
    ];

    private const EMPTY = ['CLAIM' => 'No approved claims', 'LEAVE' => 'No approved leave', 'LATE' => 'No late clock-ins'];

    public function __construct(private AttendanceService $attendance, private HolidayService $holidays, private LeaveBalanceService $balances) {}

    /**
     * @param  array<int, object>  $members  id, full_name and department_name, from TeamService
     * @param  bool  $byDays  Attendance (Late) only: rank by the number of late days instead of the late time
     * @param  array  $period  from PerformanceService::period()
     */
    public function build(array $members, string $type, bool $byDays, array $period): array
    {
        $ids = array_map(fn ($m) => (int) $m->id, $members);
        $records = match ($type) {
            'CLAIM' => $this->claims($ids, $period['start'], $period['end']),
            'LEAVE' => $this->leave($ids, $period['start'], $period['end']),
            'LATE' => $this->late($ids, $period['start'], $period['end']),
        };
        $byPerson = $records->groupBy('userId');
        $year = (int) substr($period['start'], 0, 4);

        $rows = array_map(function ($m) use ($byPerson, $type, $byDays, $year) {
            $own = $byPerson->get((int) $m->id, collect());

            return [
                'userId' => (int) $m->id, 'name' => (string) $m->full_name, 'department' => (string) $m->department_name,
                ...match ($type) {
                    'CLAIM' => $this->claimSummary($own),
                    'LEAVE' => $this->leaveSummary($own, (int) $m->id, $year),
                    'LATE' => $this->lateSummary($own, $byDays),
                },
                'records' => $own->pluck('cells')->all(),
            ];
        }, $members);

        // Highest first; the same total gives the same rank, and the next one skips (1, 1, 3).
        usort($rows, fn ($a, $b) => [$b['value'], $a['name']] <=> [$a['value'], $b['name']]);
        foreach ($rows as $i => &$row) {
            $row['rank'] = $i > 0 && $rows[$i - 1]['value'] === $row['value'] ? $rows[$i - 1]['rank'] : $i + 1;
        }
        unset($row);

        return [
            'type' => $type, 'typeLabel' => self::TYPES[$type], 'periodLabel' => $period['label'],
            'columns' => self::COLUMNS[$type],
            'emptyText' => self::EMPTY[$type].' in '.$period['label'].'.',
            'rows' => $rows,
        ];
    }

    /**
     * Approved claims by claim date, as on Performance Summary, with one difference decided by the user: a cash advance
     * counts only once it is COMPLETED, by its date of use, with the amount really spent (old ones: the amount paid).
     */
    private function claims(array $ids, string $start, string $end): Collection
    {
        $advance = "claim_type IN ('ADVANCE', 'CASH_ADV')";
        $date = "CASE WHEN $advance THEN COALESCE(proposed_date, purchase_date, DATE(created_at)) ELSE COALESCE(purchase_date, proposed_date, DATE(created_at)) END";

        return Claim::query()->with('advance')->whereIn('user_id', $ids)
            ->whereRaw("(status = 'COMPLETED' OR (NOT $advance AND status IN ('APPROVED', 'AWAITING_PAYOUT')))")
            ->whereRaw("$date BETWEEN ? AND ?", [$start, $end])
            ->selectRaw("claims.*, DATE($date) AS counted_on")
            ->orderByRaw("$date DESC, id DESC")->get()
            ->toBase()->map(function (Claim $claim) {
                $amount = ClaimService::money((string) ($claim->isAdvance() ? $claim->advance?->actual_amount ?? $claim->amount : $claim->amount)) ?? '0.00';

                return ['userId' => (int) $claim->user_id, 'amount' => $amount, 'cells' => [
                    $claim->counted_on, $claim->typeLabel(), trim((string) $claim->remarks), number_format((float) $amount, 2), $this->status($claim->status),
                ]];
            });
    }

    private function claimSummary(Collection $own): array
    {
        $total = $own->reduce(fn (string $sum, array $r) => bcadd($sum, $r['amount'], 2), '0.00');
        $count = $this->count($own->count(), 'claim');
        $text = 'RM '.number_format((float) $total, 2);

        return ['value' => (float) $total, 'valueText' => $text, 'note' => $count, 'parts' => [], 'totals' => [["Total ($count)", $text]]];
    }

    /** Leave that is approved, taken, or approved with a cancellation still open: the days the leave balance counts as used. */
    private function leave(array $ids, string $start, string $end): Collection
    {
        return LeaveRequest::query()->whereIn('user_id', $ids)
            ->whereIn('status', ['APPROVED', 'COMPLETED', 'PENDING_CANCELLATION'])
            ->where('start_date', '<=', $end)->where('end_date', '>=', $start)
            ->orderByDesc('start_date')->orderByDesc('id')->get()
            ->toBase()->map(function (LeaveRequest $leave) use ($start, $end) {
                $code = $this->balances->normalize($leave->leave_type);
                $total = (float) $leave->total_days;
                $days = $this->daysInside($leave, $total, $start, $end);

                return ['userId' => (int) $leave->user_id, 'code' => $code, 'days' => $days, 'cells' => [
                    self::LEAVE_TYPES[$code], $leave->start_date->format('Y-m-d'), $leave->end_date->format('Y-m-d'),
                    Balance::days($days).($days < $total ? ' of '.Balance::days($total) : ''), trim((string) $leave->remarks), $this->status($leave->status),
                ]];
            });
    }

    /** Leave that crosses the start or end of the period counts with its working days inside the period only. */
    private function daysInside(LeaveRequest $leave, float $total, string $start, string $end): float
    {
        $from = $leave->start_date->toImmutable();
        $to = $leave->end_date->toImmutable();
        $first = $from->max(CarbonImmutable::parse($start));
        $last = $to->min(CarbonImmutable::parse($end));
        if ($first->eq($from) && $last->eq($to)) {
            return $total;
        }

        // The share of the days that were deducted, because a Superadmin can amend them.
        $all = $this->holidays->workingDays($from, $to);
        $share = $all > 0
            ? $this->holidays->workingDays($first, $last) / $all
            : ($first->diffInDays($last) + 1) / ($from->diffInDays($to) + 1);

        return round($total * $share, 1);
    }

    /**
     * Changed on request (2026-12-29): each type also carries the days left of the year of the period ("balance"), shown
     * in brackets in the bar and the details, e.g. "AL 16 (2)". The line under the name keeps the used days only.
     */
    private function leaveSummary(Collection $own, int $userId, int $year): array
    {
        $days = $own->groupBy('code')->map(fn (Collection $r) => round($r->sum('days'), 1));
        $parts = $totals = [];
        foreach (self::LEAVE_TYPES as $code => $label) {
            if (($days[$code] ?? 0) > 0) {
                $left = $this->balances->remainingFor($userId, $code, $year);
                $text = $this->count($days[$code], 'day').' ('.Balance::days($left).' left)';
                $parts[] = ['code' => $code, 'label' => $label, 'value' => $days[$code], 'balance' => $left, 'text' => $text];
                $totals[] = [$label, $text];
            }
        }
        $total = round($days->sum(), 1);
        $text = $this->count($total, 'day');

        return [
            'value' => $total, 'valueText' => $text,
            'note' => implode(' · ', array_map(fn ($p) => $p['code'].' '.Balance::days($p['value']), $parts)),
            'parts' => $parts, 'totals' => [...$totals, ['Total', $text]],
        ];
    }

    private function late(array $ids, string $start, string $end): Collection
    {
        return $this->attendance->lateLogs($ids, $start, $end)->toBase()->map(fn (AttendanceLog $log) => [
            'userId' => (int) $log->user_id, 'minutes' => $log->late_minutes, 'cells' => [
                $log->attendance_date->format('Y-m-d'), $log->clock_in_time->format('h:i A'), AttendanceLog::durationText($log->late_minutes),
                ['WFH' => 'WFH', 'OUTSTATION' => 'Outstation'][strtoupper($log->mode())] ?? 'Office',
            ],
        ]);
    }

    /** Both figures are always shown: the one that ranks at the bar, the other under the name. */
    private function lateSummary(Collection $own, bool $byDays): array
    {
        $minutes = (int) $own->sum('minutes');
        $time = AttendanceLog::durationText($minutes);
        $days = $this->count($own->count(), 'late day');

        return [
            'value' => $byDays ? $own->count() : $minutes,
            'valueText' => $byDays ? $days : $time,
            'note' => $byDays ? "$time late in total" : $days,
            'parts' => [], 'totals' => [["Total ($days)", $time]],
        ];
    }

    private function count(int|float $n, string $word): string
    {
        return Balance::days($n).' '.$word.($n == 1 ? '' : 's');
    }

    private function status(?string $status): string
    {
        return Str::headline(strtolower((string) $status));
    }
}
