<?php

namespace App\Services;

use App\Models\SuperAdmin;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/*
 * Replaces: the period, category and aggregation code of hrms-java/.../controller/admin/AdminPerformanceController.java.
 */
class PerformanceService
{
    /** 9 hour shift plus a 30 minute buffer. */
    private const OT_THRESHOLD_MINUTES = 570;

    private const CATEGORIES = [
        'CLAIMS' => ['Claims Approved', 'RM'],
        'ATTENDANCE_OT' => ['Attendance (OT)', 'Hours'],
        'ATTENDANCE_LATES' => ['Attendance (Lates)', 'Lates'],
        'LEAVES' => ['Leaves Taken', 'Leaves'],
        'ACTIVITIES' => ['Activities', 'Activities'],
        'CASH_ADVANCES' => ['Cash Advances Requested', 'Advances'],
        'INCOMPLETE_ADVANCES' => ['Missing Receipts / Incomplete Advances', 'Incomplete'],
        'MEDICAL_CLAIMS' => ['Medical Claims', 'RM'],
        'ACCOMMODATION_MILEAGE' => ['Accommodation/Mileage Claims', 'RM'],
        'UNPLANNED_LEAVES' => ['Unplanned Leaves', 'Leaves'],
    ];

    private const APPROVED_CLAIM = "status IN ('APPROVED', 'AWAITING_PAYOUT', 'COMPLETED')";

    public function category(?string $raw): string
    {
        $u = strtoupper(trim((string) $raw));
        $has = fn (string ...$needles) => array_filter($needles, fn ($n) => str_contains($u, $n)) !== [];

        return match (true) {
            $u === '' => 'CLAIMS',
            $u === 'ADVANCE' || $has('CASH_ADVANCE', 'ADVANCE_REQUEST', 'CASH ADVANCE') => 'CASH_ADVANCES',
            $has('INCOMPLETE', 'MISSING_RECEIPT', 'MISSING RECEIPT', 'ESCALATION') => 'INCOMPLETE_ADVANCES',
            $has('MEDICAL', 'MED_CLAIM') => 'MEDICAL_CLAIMS',
            $has('ACCOMMODATION', 'MILEAGE') => 'ACCOMMODATION_MILEAGE',
            $has('UNPLANNED', 'MC_EL', 'EMERGENCY') => 'UNPLANNED_LEAVES',
            $has('OT', 'OVERTIME') => 'ATTENDANCE_OT',
            $has('LATE') => 'ATTENDANCE_LATES',
            $has('LEAVE') => 'LEAVES',
            $has('CLAIM') => 'CLAIMS',
            $has('ACTIVIT') => 'ACTIVITIES',
            default => 'CLAIMS',
        };
    }

    public function period(?string $filterType, ?string $dateTarget, CarbonImmutable $today, ?string $subdivision): array
    {
        $type = strtoupper(trim((string) $filterType)) ?: 'QUARTERLY';
        $target = strtoupper(trim((string) $dateTarget));

        if ($type === 'MONTHLY') {
            $start = preg_match('/^([1-9]\d{3})-(0[1-9]|1[0-2])$/', $target, $m)
                ? CarbonImmutable::create((int) $m[1], (int) $m[2], 1)
                : $today->startOfMonth();
            $end = $start->endOfMonth()->startOfDay();
            $labels = [];
            for ($week = 1; $week <= (int) ceil($end->day / 7); $week++) {
                $labels[] = "Week $week (".(($week - 1) * 7 + 1).'-'.min($week * 7, $end->day).' '.$start->format('M').')';
            }

            return $this->periodOf($type, $start->format('Y-m'), $start->format('F Y'), $start, $end, 'WEEK', $labels, 1);
        }

        if ($type === 'QUARTERLY') {
            if ($target === '') {
                [$year, $quarter] = [$today->year, $today->quarter];
            } elseif (preg_match('/^([1-9]\d{3})-Q([+-]?\d{1,4})$/', $target, $m)) {
                [$year, $quarter] = [(int) $m[1], (int) $m[2]];
            } else {
                throw new InvalidArgumentException('Quarter must be formatted as YYYY-Qn.');
            }
            if ($quarter < 1 || $quarter > 4) {
                throw new InvalidArgumentException('Quarter must be between Q1 and Q4.');
            }
            $start = CarbonImmutable::create($year, ($quarter - 1) * 3 + 1, 1);
            $weekly = strcasecmp((string) $subdivision, 'WEEK') === 0;
            $labels = $weekly
                ? array_map(fn ($w) => "Week $w", range(1, 13))
                : array_map(fn ($i) => $start->addMonths($i)->format('M'), [0, 1, 2]);

            return $this->periodOf($type, "$year-Q$quarter", "Q$quarter $year", $start, $start->addMonths(3)->subDay(),
                $weekly ? 'WEEK' : 'MONTH', $labels, $start->month);
        }

        if ($type === 'YEARLY') {
            $year = preg_match('/^[1-9]\d{3}$/', $target) ? (int) $target : $today->year;
            $start = CarbonImmutable::create($year, 1, 1);

            return $this->periodOf($type, (string) $year, "Year $year", $start, CarbonImmutable::create($year, 12, 31), 'MONTH',
                array_map(fn ($i) => $start->addMonths($i)->format('M'), range(0, 11)), 1);
        }

        throw new InvalidArgumentException('filterType must be MONTHLY, QUARTERLY or YEARLY.');
    }

    private function periodOf(string $type, string $target, string $label, CarbonImmutable $start, CarbonImmutable $end, string $subdivision, array $labels, int $startMonth): array
    {
        return ['filterType' => $type, 'target' => $target, 'label' => $label, 'start' => $start->toDateString(), 'end' => $end->toDateString(),
            'subdivision' => $subdivision, 'labels' => $labels, 'startMonth' => $startMonth];
    }

    /**
     * Changed on request (2026-12-21, P10): HR Admin, Superadmin, CEO and HOD. A HOD sees only the staff who report to them,
     * as on the Team page and in the AI review. False = no access, null = everyone, a number = that manager's direct reports.
     */
    public function scopeFor(?SuperAdmin $admin, ?User $user): int|null|false
    {
        if ($admin?->isHrAdmin() || $admin?->isSuperadmin() || $user?->isSuperadmin() || $user?->isCeo()) {
            return null;
        }

        return $user?->isHod() ? (int) $user->id : false;
    }

    /**
     * The JSON payload of /api/admin/performance.
     *
     * @param  list<int>  $selected  empty means everyone in scope
     * @param  int|null  $managerId  only this manager's direct reports; null means everyone
     */
    public function aggregate(array $period, string $category, array $selected, ?int $managerId = null): array
    {
        [$label, $unit] = self::CATEGORIES[$category];
        $roster = array_map(fn ($r) => [
            'id' => (int) $r->id,
            'name' => $r->full_name ?? 'Staff '.$r->id,
            'departmentId' => (int) $r->department_id,
            'department' => $r->department_name,
        ], DB::select("SELECT u.id, u.full_name, COALESCE(u.department_id, 0) AS department_id, COALESCE(d.name, '-') AS department_name
            FROM users u LEFT JOIN departments d ON d.id = u.department_id
            WHERE u.account_status IN ('ENABLED', 'ACTIVE') ".($managerId !== null ? 'AND u.manager_id = ? ' : '').'ORDER BY u.full_name ASC',
            $managerId !== null ? [$managerId] : []));

        $targets = array_values(array_filter($roster, fn ($e) => $selected === [] || in_array($e['id'], $selected, true)));
        $summaries = $this->summaries($period['start'], $period['end']);
        $series = $this->series($period, $category, $selected === [] ? [] : array_column($targets, 'id'), $targets === []);

        $datasets = [];
        foreach ($targets as $e) {
            $values = $series[$e['id']] ?? array_fill(0, count($period['labels']), 0.0);
            $datasets[] = ['userId' => $e['id'], 'label' => $e['name'], 'departmentId' => $e['departmentId'], 'department' => $e['department'],
                'data' => array_map(fn ($v) => $this->value($v, $unit), $values), 'total' => $this->value(array_sum($values), $unit)];
        }

        $rows = [];
        foreach ($roster as $e) {
            $s = $summaries[$e['id']] ?? null;
            $row = [
                'userId' => $e['id'], 'name' => $e['name'], 'departmentId' => $e['departmentId'], 'department' => $e['department'],
                'ot' => round(($s->ot_minutes ?? 0) / 60, 1),
                'lates' => (int) ($s->late_count ?? 0),
                'daysLogged' => (int) ($s->days_logged ?? 0),
                'leaves' => (int) ($s->leave_count ?? 0),
                'leaveDays' => round((float) ($s->leave_days ?? 0), 1),
                'claims' => (int) ($s->claim_count ?? 0),
                'claimAmount' => round((float) ($s->claim_amount ?? 0), 2),
                'activities' => (int) ($s->activity_count ?? 0),
                'outstation' => (int) ($s->outstation_count ?? 0),
                'advances' => (int) ($s->advance_count ?? 0),
                'incompleteAdvances' => (int) ($s->incomplete_count ?? 0),
                'medicalClaims' => round((float) ($s->medical_amount ?? 0), 2),
                'mileageClaims' => round((float) ($s->mileage_amount ?? 0), 2),
                'unplannedLeaves' => (int) ($s->unplanned_count ?? 0),
            ];
            $row['hasRecords'] = array_filter(array_slice($row, 4), fn ($v) => $v > 0) !== [];
            $rows[$e['id']] = $row;
        }

        $chosen = array_intersect_key($rows, array_flip(array_column($targets, 'id')));
        $sum = fn (string $field) => array_sum(array_column($chosen, $field));
        $totals = [
            'ot' => round($sum('ot'), 1),
            'lates' => $sum('lates'),
            'daysLogged' => $sum('daysLogged'),
            'leaves' => $sum('leaves'),
            'leaveDays' => $this->value($sum('leaveDays'), 'Leaves'),
            'claims' => $sum('claims'),
            'claimAmount' => round($sum('claimAmount'), 2),
            'activities' => $sum('activities'),
            'advances' => $sum('advances'),
            'incompleteAdvances' => $sum('incompleteAdvances'),
            'medicalClaims' => round($sum('medicalClaims'), 2),
            'mileageClaims' => round($sum('mileageClaims'), 2),
            'unplannedLeaves' => $sum('unplannedLeaves'),
        ];
        // Java writes leave days as a whole number (unit "Leaves")
        foreach ($rows as &$row) {
            $row['leaveDays'] = $this->value($row['leaveDays'], 'Leaves');
        }
        unset($row);

        return [
            'filterType' => $period['filterType'], 'dateTarget' => $period['target'], 'periodLabel' => $period['label'],
            'subdivision' => $period['subdivision'], 'startDate' => $period['start'], 'endDate' => $period['end'],
            'category' => $category, 'categoryLabel' => $label, 'unit' => $unit, 'labels' => $period['labels'],
            'datasets' => $datasets,
            'totals' => $totals,
            'allEmployees' => array_map(fn ($e) => $e + ['selected' => $selected === [] || in_array($e['id'], $selected, true)], $roster),
            'employeeSummaries' => array_values($rows),
        ];
    }

    private function value(float|int $v, string $unit): float|int
    {
        return match ($unit) {
            'RM' => round($v, 2),
            'Hours' => round($v, 1),
            default => (int) round($v),
        };
    }

    /** @return array<int, object> */
    private function summaries(string $s, string $e): array
    {
        $approved = self::APPROVED_CLAIM;
        $minutes = 'CASE WHEN clock_in_time IS NOT NULL AND clock_out_time IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, clock_in_time, clock_out_time)
            WHEN clock_in_time IS NULL AND total_hours > 0 THEN ROUND(total_hours * 60) ELSE 0 END';
        $bought = 'COALESCE(purchase_date, proposed_date, DATE(created_at))';
        $proposed = 'COALESCE(proposed_date, purchase_date, DATE(created_at))';
        $threshold = self::OT_THRESHOLD_MINUTES;

        $sql = "SELECT u.id AS user_id, att.ot_minutes, att.late_count, att.days_logged, lv.leave_count, lv.leave_days, cl.claim_count, cl.claim_amount,
                ac.activity_count, ac.outstation_count, adv.advance_count, inc.incomplete_count, med.medical_amount, mil.mileage_amount, unp.unplanned_count
            FROM users u
            LEFT JOIN (SELECT user_id, SUM(GREATEST(0, $minutes - $threshold)) AS ot_minutes, SUM(CASE WHEN status = 'LATE' THEN 1 ELSE 0 END) AS late_count,
                COUNT(*) AS days_logged FROM attendance_logs WHERE attendance_date BETWEEN ? AND ? GROUP BY user_id) att ON att.user_id = u.id
            LEFT JOIN (SELECT user_id, COUNT(*) AS leave_count, SUM(COALESCE(total_days, DATEDIFF(end_date, start_date) + 1)) AS leave_days
                FROM leave_requests WHERE status IN ('APPROVED', 'COMPLETED') AND start_date <= ? AND end_date >= ? GROUP BY user_id) lv ON lv.user_id = u.id
            LEFT JOIN (SELECT user_id, COUNT(*) AS claim_count, SUM(amount) AS claim_amount FROM claims
                WHERE $approved AND $bought BETWEEN ? AND ? GROUP BY user_id) cl ON cl.user_id = u.id
            LEFT JOIN (SELECT user_id, COUNT(*) AS activity_count, SUM(CASE WHEN category IN ('OUTSTATION', 'SUPPORT') THEN 1 ELSE 0 END) AS outstation_count
                FROM activity_reports WHERE status IN ('APPROVED', 'COMPLETED') AND activity_date BETWEEN ? AND ? GROUP BY user_id) ac ON ac.user_id = u.id
            LEFT JOIN (SELECT user_id, COUNT(*) AS advance_count FROM claims WHERE claim_type = 'ADVANCE' AND $approved AND $proposed BETWEEN ? AND ?
                GROUP BY user_id) adv ON adv.user_id = u.id
            LEFT JOIN (SELECT user_id, COUNT(*) AS incomplete_count FROM claims WHERE claim_type = 'ADVANCE'
                AND (escalation_level >= 3 OR status = 'INCOMPLETE' OR performance_penalty = 1) AND $proposed BETWEEN ? AND ? GROUP BY user_id) inc ON inc.user_id = u.id
            LEFT JOIN (SELECT user_id, SUM(amount) AS medical_amount FROM claims WHERE claim_type IN ('MEDICAL', 'MC_EXPENSE')
                AND status IN ('PENDING', 'PENDING_SV', 'PENDING_VERIFICATION', 'APPROVED', 'AWAITING_PAYOUT', 'COMPLETED') AND $bought BETWEEN ? AND ?
                GROUP BY user_id) med ON med.user_id = u.id
            LEFT JOIN (SELECT user_id, SUM(amount) AS mileage_amount FROM claims WHERE claim_type IN ('ACCOMMODATION', 'MILEAGE') AND $approved
                AND $bought BETWEEN ? AND ? GROUP BY user_id) mil ON mil.user_id = u.id
            LEFT JOIN (SELECT user_id, COUNT(*) AS unplanned_count FROM leave_requests WHERE leave_type IN ('MC', 'EL') AND status IN ('APPROVED', 'COMPLETED')
                AND start_date BETWEEN ? AND ? GROUP BY user_id) unp ON unp.user_id = u.id
            WHERE u.account_status IN ('ENABLED', 'ACTIVE')";

        // Parameter order: the leave overlap takes (end, start), everything else (start, end)
        $rows = DB::select($sql, [$s, $e, $e, $s, $s, $e, $s, $e, $s, $e, $s, $e, $s, $e, $s, $e, $s, $e]);

        return array_column($rows, null, 'user_id');
    }

    /** @return array<int, list<float>> one value per chart label */
    private function series(array $period, string $category, array $ids, bool $nobody): array
    {
        if ($nobody) {
            return [];
        }
        $bought = 'COALESCE(purchase_date, proposed_date, DATE(created_at))';
        $proposed = 'COALESCE(proposed_date, purchase_date, DATE(created_at))';
        $approvedWork = "status IN ('APPROVED', 'COMPLETED')";
        $threshold = self::OT_THRESHOLD_MINUTES;
        $ot = "SUM(GREATEST(0, CASE WHEN clock_in_time IS NOT NULL AND clock_out_time IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, clock_in_time, clock_out_time)
            WHEN clock_in_time IS NULL AND total_hours > 0 THEN ROUND(total_hours * 60) ELSE 0 END - $threshold)) / 60.0";

        // [table, date column, value, filter]
        [$table, $date, $value, $where] = match ($category) {
            'ATTENDANCE_OT' => ['attendance_logs', 'attendance_date', $ot, '1=1'],
            'ATTENDANCE_LATES' => ['attendance_logs', 'attendance_date', 'COUNT(*)', "status = 'LATE'"],
            'LEAVES' => ['leave_requests', 'start_date', 'COUNT(*)', $approvedWork],
            'UNPLANNED_LEAVES' => ['leave_requests', 'start_date', 'COUNT(*)', "leave_type IN ('MC', 'EL') AND $approvedWork"],
            'CLAIMS' => ['claims', $bought, 'SUM(amount)', self::APPROVED_CLAIM],
            'CASH_ADVANCES' => ['claims', $proposed, 'COUNT(*)', "claim_type = 'ADVANCE' AND ".self::APPROVED_CLAIM],
            'INCOMPLETE_ADVANCES' => ['claims', $proposed, 'COUNT(*)', "claim_type = 'ADVANCE' AND (escalation_level >= 3 OR status = 'INCOMPLETE' OR performance_penalty = 1)"],
            // B7: AWAITING_PAYOUT counts here too, as in the summary table and the RM 300 limit
            'MEDICAL_CLAIMS' => ['claims', $bought, 'SUM(amount)', "claim_type IN ('MEDICAL', 'MC_EXPENSE') AND status IN ('PENDING', 'PENDING_SV', 'PENDING_VERIFICATION', 'APPROVED', 'AWAITING_PAYOUT', 'COMPLETED')"],
            'ACCOMMODATION_MILEAGE' => ['claims', $bought, 'SUM(amount)', "claim_type IN ('ACCOMMODATION', 'MILEAGE') AND ".self::APPROVED_CLAIM],
            'ACTIVITIES' => ['activity_reports', 'activity_date', 'COUNT(*)', $approvedWork],
        };

        $weekly = $period['subdivision'] === 'WEEK';
        $bucket = $weekly ? "FLOOR(DATEDIFF($date, ?) / 7) + 1" : "MONTH($date)";
        $sql = "SELECT user_id, $bucket AS sub_period, $value AS val FROM $table WHERE $where AND $date BETWEEN ? AND ?"
            .($ids ? ' AND user_id IN ('.implode(',', array_fill(0, count($ids), '?')).')' : '')
            .' GROUP BY user_id, sub_period';
        $bindings = [...($weekly ? [$period['start']] : []), $period['start'], $period['end'], ...$ids];

        $out = [];
        foreach (DB::select($sql, $bindings) as $row) {
            $index = (int) $row->sub_period - ($weekly ? 1 : $period['startMonth']);
            if ($index >= 0 && $index < count($period['labels'])) {
                $out[(int) $row->user_id] ??= array_fill(0, count($period['labels']), 0.0);
                $out[(int) $row->user_id][$index] = round((float) $row->val, 2);
            }
        }

        return $out;
    }
}
