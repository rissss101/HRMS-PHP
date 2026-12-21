<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Throwable;

/*
 * Replaces: the SQL embedded in hrms-java/HRMS/web/dashboard.jsp (leave balances, supervisor
 * pending counts, absence list). Like the JSP, a failing query leaves the defaults / empty list.
 */
class DashboardService
{
    public function __construct(private LeaveSweepService $sweep) {}

    /** @return array<string, array{total: string, used: string, left: string, plural: bool, pct: int, breakdown: string}> keys AL, MC, EL */
    public function leaveBalances(int $userId): array
    {
        $balances = [];
        try {
            if ($userId > 0) {
                $balances = app(LeaveBalanceService::class)->forUser($userId, (int) today()->year);
            }
        } catch (Throwable $e) {
            report($e);
        }

        $out = [];
        foreach (['AL', 'MC', 'EL'] as $code) {
            $b = $balances[$code] ?? null;
            $total = $b?->allocated ?? 0.0;
            $used = $b?->used ?? 0.0;
            $out[$code] = [
                'total' => Balance::days($total), 'used' => Balance::days($used), 'left' => Balance::days(max(0, $total - $used)),
                'plural' => $used != 1, 'pct' => $total > 0 ? (int) (($used * 100.0) / $total) : 0, 'breakdown' => $b?->breakdown() ?? '',
            ];
        }

        return $out;
    }

    /** @return array{leaves: int, claims: int, activity: int} */
    public function pendingCounts(): array
    {
        $c = ['leaves' => 0, 'claims' => 0, 'activity' => 0];
        try {
            $this->sweep->run();
        } catch (Throwable) {
        }
        try {
            $c['leaves'] = (int) DB::scalar("SELECT COUNT(*) FROM leave_requests WHERE status='PENDING' AND end_date >= CURRENT_DATE()");
            $c['claims'] = (int) DB::scalar("SELECT COUNT(*) FROM claims WHERE status='PENDING_SV'");
            $c['activity'] = (int) DB::scalar("SELECT COUNT(*) FROM activity_reports WHERE status='PENDING' AND activity_date >= CURRENT_DATE()");
        } catch (Throwable) {
        }

        return $c;
    }

    public function activityList(): array
    {
        try {
            return DB::select("SELECT u.full_name, lr.start_date AS activity_date,
                       CONCAT(lt.label, ' Leave') AS reason, 'LEAVE' AS source_type
                FROM leave_requests lr
                JOIN users u ON lr.user_id = u.id
                JOIN (SELECT 'AL' AS code, 'Annual' AS label UNION ALL
                      SELECT 'MC','Medical' UNION ALL
                      SELECT 'EL','Emergency' UNION ALL
                      SELECT 'UL','Unpaid' UNION ALL
                      SELECT 'HL','Hajj') lt ON lr.leave_type = lt.code
                WHERE lr.status = 'APPROVED'
                UNION ALL
                SELECT u.full_name, ar.activity_date,
                       COALESCE(ar.activity_details, ar.category) AS reason, 'ACTIVITY' AS source_type
                FROM activity_reports ar
                JOIN users u ON ar.user_id = u.id
                WHERE ar.status = 'APPROVED'
                  AND ar.category IN ('OUTSTATION','SUPPORT')
                ORDER BY activity_date DESC LIMIT 10");
        } catch (Throwable) {
            return [];
        }
    }
}
