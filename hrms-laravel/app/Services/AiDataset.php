<?php

namespace App\Services;

use App\Services\AnalyticsMetrics as M;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/*
 * Replaces: the data loading of hrms-java/.../service/GeminiAnalyticsService.java (loadSingleDataset and the
 * load* queries). Read only; payroll tables are never queried.
 */
class AiDataset
{
    public const LOOKAHEAD_DAYS = 60;

    private const MAX_ROWS = 200;
    private const ACTIVE = "account_status IN ('ENABLED','ACTIVE')";

    public function load(int $targetUserId, CarbonImmutable $today): array
    {
        $employee = DB::selectOne('SELECT u.id, u.full_name, u.email, u.department_id, d.name AS department_name, r.name AS role_name
            FROM users u LEFT JOIN roles r ON u.role_id = r.id LEFT JOIN departments d ON u.department_id = d.id
            WHERE u.id = ? AND u.'.self::ACTIVE, [$targetUserId]);

        if ($employee === null) {
            throw new InvalidArgumentException('Target employee not found or inactive.');
        }

        $from = $today->subDays(AiReview::LOOKBACK_DAYS - 1)->toDateString();
        $to = $today->addDays(self::LOOKAHEAD_DAYS)->toDateString();
        $names = array_values(array_filter(array_map(fn ($r) => trim((string) $r->full_name), DB::select('SELECT full_name FROM users'))));

        return [
            'targetUserId' => $targetUserId,
            'realName' => $employee->full_name,
            'email' => $employee->email,
            'dept' => trim((string) $employee->department_name) ?: 'Technical Support',
            'role' => trim((string) $employee->role_name) ?: 'Staff',
            'from' => $from,
            'staffNames' => $names,
            'leaves' => $this->leaves([$targetUserId], $from, $to, self::MAX_ROWS),
            'claims' => $this->claims([$targetUserId], $from, self::MAX_ROWS),
            'activities' => $this->activities($targetUserId, $from, $to),
            'attendances' => $this->attendance([$targetUserId], $from, $to, self::MAX_ROWS),
            'baseline' => $this->baseline((int) $employee->department_id, $targetUserId, $from, $today->toDateString()),
        ];
    }

    /** Anonymous averages of the department colleagues, or null when the department is too small. */
    private function baseline(int $departmentId, int $targetUserId, string $from, string $today): ?array
    {
        if ($departmentId <= 0) {
            return null;
        }
        $peers = array_map(fn ($r) => (int) $r->id, DB::select('SELECT id FROM users WHERE department_id = ? AND id <> ? AND '.self::ACTIVE, [$departmentId, $targetUserId]));

        if (count($peers) < M::MIN_BASELINE_PEOPLE) {
            return null;
        }
        $group = function (array $rows) {
            $out = [];
            foreach ($rows as $row) {
                $out[$row['userId']][] = $row;
            }

            return $out;
        };
        $attendance = $group($this->attendance($peers, $from, $today, null));
        $leaves = $group($this->leaves($peers, $from, $today, null));
        $claims = $group($this->claims($peers, $from, null));

        return M::baseline(array_map(fn ($id) => M::monthlyTrend($attendance[$id] ?? [], $leaves[$id] ?? [], $claims[$id] ?? [], $from, $today), $peers));
    }

    private function in(array $users): string
    {
        return implode(',', array_fill(0, count($users), '?'));
    }

    private function upper(?string $value, string $default): string
    {
        return strtoupper(trim((string) $value) ?: $default);
    }

    private function leaves(array $users, string $from, string $to, ?int $limit): array
    {
        $rows = DB::select('SELECT user_id, leave_type, start_date, end_date, COALESCE(total_days, DATEDIFF(end_date, start_date) + 1) AS total_days,
            status, remarks, is_converted_to_al FROM leave_requests WHERE user_id IN ('.$this->in($users).') AND end_date >= ? AND start_date <= ?
            ORDER BY start_date DESC'.($limit ? " LIMIT $limit" : ''), [...$users, $from, $to]);

        return array_map(fn ($r) => [
            'userId' => (int) $r->user_id, 'type' => trim((string) $r->leave_type) ?: 'AL', 'start' => $r->start_date, 'end' => $r->end_date,
            'days' => (int) $r->total_days, 'status' => $this->upper($r->status, 'PENDING'), 'remarks' => $r->remarks, 'converted' => (bool) $r->is_converted_to_al,
        ], $rows);
    }

    private function claims(array $users, string $from, ?int $limit): array
    {
        $rows = DB::select('SELECT user_id, claim_type, trip_type, amount, COALESCE(proposed_date, purchase_date, DATE(created_at)) AS claim_date,
            status, remarks, performance_penalty FROM claims WHERE user_id IN ('.$this->in($users).") AND (status IS NULL OR status <> 'DRAFT')
            AND COALESCE(proposed_date, purchase_date, DATE(created_at)) >= ? ORDER BY claim_date DESC".($limit ? " LIMIT $limit" : ''), [...$users, $from]);

        return array_map(fn ($r) => [
            'userId' => (int) $r->user_id, 'category' => $this->upper($r->claim_type, 'OTHERS'), 'tripType' => $r->trip_type, 'amount' => $r->amount,
            'date' => $r->claim_date, 'status' => $this->upper($r->status, 'PENDING_SV'), 'remarks' => $r->remarks, 'penalty' => (bool) $r->performance_penalty,
        ], $rows);
    }

    private function activities(int $userId, string $from, string $to): array
    {
        $rows = DB::select('SELECT category, activity_name, activity_date, start_time, end_time, status FROM activity_reports
            WHERE user_id = ? AND activity_date BETWEEN ? AND ? ORDER BY activity_date DESC LIMIT '.self::MAX_ROWS, [$userId, $from, $to]);

        return array_map(fn ($r) => [
            'category' => $this->upper($r->category, 'SUPPORT'), 'name' => $r->activity_name, 'date' => $r->activity_date,
            'start' => $r->start_time, 'end' => $r->end_time, 'status' => $this->upper($r->status, 'PENDING'),
        ], $rows);
    }

    private function attendance(array $users, string $from, string $to, ?int $limit): array
    {
        $rows = DB::select('SELECT user_id, attendance_date, clock_in_time, clock_out_time, total_hours, work_mode, status, remarks
            FROM attendance_logs WHERE user_id IN ('.$this->in($users).') AND attendance_date >= ? AND attendance_date <= ?
            ORDER BY attendance_date DESC'.($limit ? " LIMIT $limit" : ''), [...$users, $from, $to]);

        return array_map(fn ($r) => [
            'userId' => (int) $r->user_id, 'date' => $r->attendance_date, 'in' => $r->clock_in_time, 'out' => $r->clock_out_time,
            'hours' => (float) $r->total_hours, 'workMode' => $this->upper($r->work_mode, 'OFFICE'), 'status' => $this->upper($r->status, 'PRESENT'),
            'remarks' => $r->remarks,
        ], $rows);
    }
}
