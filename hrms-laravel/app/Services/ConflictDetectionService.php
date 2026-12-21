<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/*
 * Replaces: hrms-java/.../service/ConflictDetectionService.java — the "Smart Conflict Alerts" shown on the approval hub.
 * Deterministic checks only. Up to two "AI:" lines per row come from today's cached analysis (AiInsightService).
 * Result keys: "leave_{id}", "claim_{id}", "activity_{id}" => list of messages.
 */
class ConflictDetectionService
{
    private const ACTIVE_LEAVE = "('APPROVED','PENDING','PENDING_VERIFICATION')";

    private const DEPT_THRESHOLD = 2;

    private const MAX_AI_FLAGS_PER_ROW = 2;

    /** @return array<string, list<string>> */
    public function buildFlags(Collection $leaves, Collection $claims, Collection $activities): array
    {
        $flags = [];
        if ($leaves->isEmpty() && $claims->isEmpty() && $activities->isEmpty()) {
            return $flags;
        }

        $ai = $this->cachedAiConflicts();

        foreach ([['leave', $leaves, 'checkLeave'], ['claim', $claims, 'checkClaim'], ['activity', $activities, 'checkActivity']] as [$name, $rows, $method]) {
            foreach ($rows as $row) {
                if ((int) $row->id <= 0) {
                    continue;
                }
                try {
                    $this->$method((int) $row->id, $flags, $ai);
                } catch (Throwable $e) {
                    report($e); // Java logs the failure and goes on with the next row
                }
            }
        }

        return $flags;
    }

    /** Today's cached AI conflicts by applicant user id. @return array<int, list<string>> */
    private function cachedAiConflicts(): array
    {
        return AiInsightService::cachedConflicts();
    }

    private function checkLeave(int $id, array &$flags, array $ai): void
    {
        $lr = DB::selectOne(
            'SELECT lr.user_id, u.department_id, d.name AS dept, lr.start_date, lr.end_date
             FROM leave_requests lr JOIN users u ON lr.user_id = u.id LEFT JOIN departments d ON u.department_id = d.id WHERE lr.id = ?',
            [$id]
        );
        if ($lr === null) {
            return;
        }
        $key = "leave_$id";
        $userId = (int) $lr->user_id;

        if ($lr->department_id !== null) {
            $away = $this->countDeptAway((int) $lr->department_id, $userId, $lr->start_date, $lr->end_date);
            if ($away >= self::DEPT_THRESHOLD) {
                $this->add($flags, $key, $away.' other '.($lr->dept ?? 'department').' staff already on leave/outstation during this period — possible understaffing.');
            }
        }

        $claim = DB::selectOne(
            "SELECT COUNT(*) AS n, COALESCE(SUM(amount),0) AS total FROM claims
             WHERE user_id = ? AND (status IS NULL OR status NOT IN ('REJECTED','DRAFT')) AND claim_type <> 'MC_EXPENSE'
               AND COALESCE(purchase_date, DATE(created_at)) BETWEEN ? AND ?",
            [$userId, $lr->start_date, $lr->end_date]
        );
        if ($claim !== null && (int) $claim->n > 0) {
            $this->add($flags, $key, (int) $claim->n.' claim(s) (RM '.(ClaimService::money((string) $claim->total) ?? '0.00').') dated within this leave period.');
        }

        $act = DB::selectOne(
            "SELECT COUNT(*) AS n FROM activity_reports WHERE user_id = ? AND status IN ('APPROVED','PENDING') AND activity_date BETWEEN ? AND ?",
            [$userId, $lr->start_date, $lr->end_date]
        );
        if ($act !== null && (int) $act->n > 0) {
            $this->add($flags, $key, (int) $act->n.' activity report(s) logged on dates within this leave.');
        }

        $this->addAi($flags, $key, $ai[$userId] ?? null);
    }

    private function checkClaim(int $id, array &$flags, array $ai): void
    {
        $c = DB::selectOne('SELECT user_id, claim_type, COALESCE(purchase_date, DATE(created_at)) AS claim_date FROM claims WHERE id = ?', [$id]);
        if ($c === null) {
            return;
        }
        $key = "claim_$id";
        $userId = (int) $c->user_id;

        if ($c->claim_date !== null) {
            $leave = DB::selectOne(
                'SELECT leave_type, status, start_date, end_date FROM leave_requests
                 WHERE user_id = ? AND status IN '.self::ACTIVE_LEAVE.' AND ? BETWEEN start_date AND end_date
                 ORDER BY (status = \'APPROVED\') DESC LIMIT 1',
                [$userId, $c->claim_date]
            );
            if ($leave !== null) {
                $legitMedical = strcasecmp((string) $c->claim_type, 'MC_EXPENSE') === 0 && strcasecmp((string) $leave->leave_type, 'MC') === 0;
                if (! $legitMedical) {
                    $this->add($flags, $key, "Claim dated {$c->claim_date} falls on ".(strcasecmp((string) $leave->status, 'APPROVED') === 0 ? 'approved ' : 'pending ')
                        .$this->leaveLabel($leave->leave_type)." ({$leave->start_date} to {$leave->end_date}).");
                }
            }
        }

        $this->addAi($flags, $key, $ai[$userId] ?? null);
    }

    private function checkActivity(int $id, array &$flags, array $ai): void
    {
        $a = DB::selectOne(
            'SELECT ar.user_id, ar.category, ar.activity_date, u.department_id, d.name AS dept
             FROM activity_reports ar JOIN users u ON ar.user_id = u.id LEFT JOIN departments d ON u.department_id = d.id WHERE ar.id = ?',
            [$id]
        );
        if ($a === null || $a->activity_date === null) {
            return;
        }
        $key = "activity_$id";
        $userId = (int) $a->user_id;

        $leave = DB::selectOne(
            'SELECT leave_type, status FROM leave_requests WHERE user_id = ? AND status IN '.self::ACTIVE_LEAVE.'
             AND ? BETWEEN start_date AND end_date ORDER BY (status = \'APPROVED\') DESC LIMIT 1',
            [$userId, $a->activity_date]
        );
        if ($leave !== null) {
            $this->add($flags, $key, "Activity on {$a->activity_date} overlaps the applicant's "
                .(strcasecmp((string) $leave->status, 'APPROVED') === 0 ? 'approved ' : 'pending ').$this->leaveLabel($leave->leave_type).'.');
        }

        if (strcasecmp((string) $a->category, 'OUTSTATION') === 0 && $a->department_id !== null) {
            $away = $this->countDeptAway((int) $a->department_id, $userId, $a->activity_date, $a->activity_date);
            if ($away >= self::DEPT_THRESHOLD) {
                $this->add($flags, $key, $away.' other '.($a->dept ?? 'department')." staff already on leave/outstation on {$a->activity_date} — possible understaffing.");
            }
        }

        $this->addAi($flags, $key, $ai[$userId] ?? null);
    }

    /** Distinct colleagues (not the applicant) of the same department who are away between $from and $to. */
    private function countDeptAway(int $deptId, int $excludeUserId, string $from, string $to): int
    {
        $row = DB::selectOne(
            'SELECT COUNT(DISTINCT x.uid) AS n FROM (
                SELECT l.user_id AS uid FROM leave_requests l JOIN users u ON l.user_id = u.id
                WHERE u.department_id = ? AND l.user_id <> ? AND l.status IN '.self::ACTIVE_LEAVE.' AND l.start_date <= ? AND l.end_date >= ?
                UNION
                SELECT a.user_id AS uid FROM activity_reports a JOIN users u2 ON a.user_id = u2.id
                WHERE u2.department_id = ? AND a.user_id <> ? AND a.category = \'OUTSTATION\'
                  AND a.status IN (\'APPROVED\',\'PENDING\') AND a.activity_date BETWEEN ? AND ?
            ) x',
            [$deptId, $excludeUserId, $to, $from, $deptId, $excludeUserId, $from, $to]
        );

        return (int) ($row->n ?? 0);
    }

    private function add(array &$flags, string $key, string $message): void
    {
        $flags[$key] ??= [];
        if (! in_array($message, $flags[$key], true)) {
            $flags[$key][] = $message;
        }
    }

    /** @param list<string>|null $messages */
    private function addAi(array &$flags, string $key, ?array $messages): void
    {
        foreach (array_slice($messages ?? [], 0, self::MAX_AI_FLAGS_PER_ROW) as $message) {
            $this->add($flags, $key, 'AI: '.$message);
        }
    }

    private function leaveLabel(?string $type): string
    {
        if ($type === null) {
            return 'leave';
        }

        return match (strtoupper($type)) {
            'AL' => 'Annual Leave',
            'MC' => 'Medical Leave',
            'EL' => 'Emergency Leave',
            'UL' => 'Unpaid Leave',
            'HL' => 'Hajj Leave',
            default => $type.' leave',
        };
    }
}
