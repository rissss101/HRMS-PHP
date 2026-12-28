<?php

namespace App\Services;

use App\Models\ActivityReport;
use App\Models\CashAdvanceSettlement;
use App\Models\Claim;
use App\Models\LeaveRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use App\Exceptions\InsufficientBalanceException;
use Illuminate\Support\Facades\DB;
use Throwable;

/*
 * Replaces: the staff side of hrms-java/.../dao/ApprovalDAO.java (pending lists, approve / reject for leave,
 * claim and activity, the expiry guard and the CEO-application test) and ClaimDAO.getPendingTransferAdvances().
 * Permission rules are ported as they are: nothing here checks that the approver manages the applicant (P3).
 */
class ApprovalService
{

    public function __construct(private ApprovalNotifier $notifier, private ApproverRules $rules) {}

    // ── Pending lists ──────────────────────────────────────────────────────────

    /** Hierarchy filter by the approver's role; null means the role sees nothing (Superadmin, others). */
    private function applyRole(Builder $query, ?string $role, ?string $department, int $exclude = 0): bool
    {
        $role = trim((string) $role);
        $query->where('u.id', '<>', $exclude); // never your own application

        if (strcasecmp($role, 'HOD') === 0) {
            $query->whereIn('r.name', ['Staff', 'Intern', 'Permanent', 'Contract Staff'])->where('d.name', trim((string) $department));
        } elseif (in_array(strtolower($role), ['ceo', 'boss', 'ceo/boss'], true)) {
            $query->where('r.name', 'HOD'); // B16: no role is named HOD, so this list is empty
        } elseif (in_array(strtolower($role), ['hr admin', 'hr_admin', 'hr'], true)) {
            // Changed 22 Dec 2026 (stakeholders): only the CEO tier's own applications; staff with no supervisor go to the CEO.
            $query->whereRaw($this->rules->hrDecidesSql());
        } else {
            return false;
        }

        return true;
    }

    /** @return Collection<int, LeaveRequest> */
    public function pendingLeaves(?string $role, ?string $department, int $exclude = 0): Collection
    {
        $query = $this->leaveQuery()->join('roles as r', 'u.role_id', '=', 'r.id');

        return $this->applyRole($query, $role, $department, $exclude) ? $query->orderBy('lr.start_date')->get() : collect();
    }

    /** The applications this person decides: their direct reports, and for the CEO also the staff with no supervisor (22 Dec 2026). */
    private function forApprover(Builder $query, int $managerId): void
    {
        if ($managerId <= 0) {
            return;
        }
        if (! $this->rules->decidesUnassigned($managerId)) {
            $query->where('u.manager_id', $managerId);

            return;
        }
        $query->leftJoin('roles as ar_role', 'u.role_id', '=', 'ar_role.id')
            ->where('u.id', '<>', $managerId)
            ->where(fn ($q) => $q->where('u.manager_id', $managerId)->orWhereRaw($this->rules->ceoDecidesSql('u', 'ar_role')));
    }

    /** @return Collection<int, LeaveRequest> */
    public function pendingLeavesForManager(int $managerId): Collection
    {
        $query = $this->leaveQuery();
        $this->forApprover($query, $managerId);

        return $query->orderBy('lr.start_date')->get();
    }

    private function leaveQuery(): Builder
    {
        return LeaveRequest::query()->from('leave_requests as lr')
            ->join('users as u', 'lr.user_id', '=', 'u.id')
            ->leftJoin('departments as d', 'u.department_id', '=', 'd.id')
            ->whereIn('lr.status', ['PENDING', 'PENDING_VERIFICATION'])
            ->whereRaw('lr.end_date >= CURRENT_DATE()')
            ->selectRaw('lr.id, u.full_name AS employee_name, d.name AS department_name, lr.leave_type, lr.start_date, lr.end_date,
                COALESCE(lr.total_days, DATEDIFF(lr.end_date, lr.start_date) + 1) AS total_days, lr.remarks, lr.status, lr.mc_slip_url');
    }

    /** @return Collection<int, Claim> */
    public function pendingClaims(?string $role, ?string $department, int $exclude = 0): Collection
    {
        $query = $this->claimQuery()->join('roles as r', 'u.role_id', '=', 'r.id');

        return $this->applyRole($query, $role, $department, $exclude) ? $this->withDetails($query->orderBy('c.id')->get()) : collect();
    }

    /** @return Collection<int, Claim> */
    public function pendingClaimsForManager(int $managerId): Collection
    {
        $query = $this->claimQuery();
        $this->forApprover($query, $managerId);

        return $this->withDetails($query->orderBy('c.id')->get());
    }

    private function claimQuery(): Builder
    {
        return Claim::query()->from('claims as c')
            ->join('users as u', 'c.user_id', '=', 'u.id')
            ->leftJoin('departments as d', 'u.department_id', '=', 'd.id')
            ->whereIn('c.status', ['PENDING', 'PENDING_SV', 'PENDING_VERIFICATION'])
            ->selectRaw('c.id, u.full_name AS employee_name, d.name AS department_name, c.claim_type, c.amount, c.remarks, c.status,
                c.receipt_url, c.purchase_date, c.proposed_date, c.origin, c.destination, c.location, c.total_distance, c.trip_type, c.trip_breakdown');
    }

    /** Tolls for every claim, line items for purchase claims (as the Java DAO loads them). */
    private function withDetails(Collection $claims): Collection
    {
        $claims->load(['tolls', 'advance']);
        $claims->filter(fn (Claim $claim) => strcasecmp((string) $claim->claim_type, 'PURCHASE') === 0)->load('items');

        return $claims;
    }

    /** @return Collection<int, ActivityReport> */
    public function pendingActivities(?string $role, ?string $department, int $exclude = 0): Collection
    {
        $query = $this->activityQuery()->join('roles as r', 'u.role_id', '=', 'r.id');

        return $this->applyRole($query, $role, $department, $exclude) ? $query->orderByDesc('ar.activity_date')->get() : collect();
    }

    /** @return Collection<int, ActivityReport> */
    public function pendingActivitiesForManager(int $managerId): Collection
    {
        $query = $this->activityQuery();
        $this->forApprover($query, $managerId);

        return $query->orderByDesc('ar.activity_date')->get();
    }

    private function activityQuery(): Builder
    {
        return ActivityReport::query()->from('activity_reports as ar')
            ->join('users as u', 'ar.user_id', '=', 'u.id')
            ->leftJoin('departments as d', 'u.department_id', '=', 'd.id')
            ->where('ar.status', 'PENDING')
            ->whereRaw('ar.activity_date >= CURRENT_DATE()')
            ->selectRaw('ar.id, u.full_name AS employee_name, d.name AS department_name, ar.category, ar.activity_name, ar.activity_date,
                ar.start_time, ar.end_time, ar.location, ar.client_name, ar.activity_details, ar.document_url, ar.status');
    }

    /**
     * Approved cash advances that Finance has not transferred yet and that are to be used within two days (replaces
     * ClaimDAO.getPendingTransferAdvances). Changed 28 Dec 2026: Java listed them only when the date was exactly two days
     * away, and could not tell whether the money had been transferred.
     */
    public function pendingTransfers(): Collection
    {
        return collect(DB::select(
            "SELECT c.*, u.full_name AS employee_name, d.name AS department_name
             FROM claims c JOIN cash_advance_settlements s ON s.claim_id = c.id
             JOIN users u ON c.user_id = u.id LEFT JOIN departments d ON u.department_id = d.id
             WHERE c.claim_type IN ('ADVANCE', 'CASH_ADV') AND c.status = 'APPROVED' AND s.paid_at IS NULL
               AND COALESCE(c.proposed_date, c.purchase_date) <= DATE_ADD(CURRENT_DATE, INTERVAL 2 DAY)
             ORDER BY COALESCE(c.proposed_date, c.purchase_date) ASC, c.id ASC"
        ));
    }

    // ── Routers ────────────────────────────────────────────────────────────────

    /** Java approve(type, id, by): a missing or unknown type tries leave, then claim, then activity (B9). */
    public function approve(?string $type, int $id, int $approvedBy): bool
    {
        return match (strtolower(trim((string) $type))) {
            'leave' => $this->updateLeave($id, 'APPROVED', $approvedBy),
            'claim' => $this->updateClaim($id, true),
            'activity' => $this->updateActivity($id, 'APPROVED', $approvedBy),
            default => $this->updateLeave($id, 'APPROVED', $approvedBy)
                || $this->updateClaim($id, true)
                || $this->updateActivity($id, 'APPROVED', $approvedBy),
        };
    }

    /** A missing or unknown type rejects nothing. */
    public function reject(?string $type, int $id, int $approvedBy): bool
    {
        return match (strtolower(trim((string) $type))) {
            'leave' => $this->updateLeave($id, 'REJECTED', $approvedBy),
            'claim' => $this->updateClaim($id, false),
            'activity' => $this->updateActivity($id, 'REJECTED', $approvedBy),
            default => false,
        };
    }

    // ── Leave ──────────────────────────────────────────────────────────────────

    public function updateLeave(int $leaveId, string $newStatus, int $approvedBy): bool
    {
        if ($leaveId <= 0) {
            return false;
        }

        $row = DB::selectOne('SELECT user_id, leave_type, total_days, start_date, end_date, status FROM leave_requests WHERE id = ?', [$leaveId]);
        $current = $row?->status;
        $end = $row?->end_date;

        // Expired or past-dated: mark it expired and refuse.
        if (strcasecmp((string) $current, 'EXPIRED') === 0 || ($end !== null && $end < today()->format('Y-m-d'))) {
            if (in_array(strtoupper((string) $current), ['PENDING', 'PENDING_VERIFICATION'], true)) {
                DB::update("UPDATE leave_requests SET status = 'EXPIRED' WHERE id = ?", [$leaveId]);
            }

            return false;
        }

        if ($row === null || ! in_array($current, ['PENDING', 'PENDING_VERIFICATION'], true)) {
            return false;
        }

        $approving = strcasecmp($newStatus, 'APPROVED') === 0;
        $split = null;

        try {
            $done = DB::transaction(function () use ($leaveId, $newStatus, $approvedBy, $approving, &$split) {
                $balances = app(LeaveBalanceService::class);
                $balances->lockForLeave($leaveId); // the balance row first, then the leave row
                $row = DB::selectOne('SELECT user_id, leave_type, total_days, start_date, status FROM leave_requests WHERE id = ? FOR UPDATE', [$leaveId]);

                if ($row === null || ! in_array($row->status, ['PENDING', 'PENDING_VERIFICATION'], true)) {
                    return false;
                }
                $userId = (int) $row->user_id;
                $year = $row->start_date !== null ? (int) substr($row->start_date, 0, 4) : (int) today()->year;

                if ($approving) {
                    $balances->requireSufficient($userId, $row->leave_type, $year, $row->total_days !== null ? (float) $row->total_days : 1.0);
                }
                $by = $approvedBy > 0 && DB::table('users')->where('id', $approvedBy)->exists() ? $approvedBy : null;
                if (DB::update("UPDATE leave_requests SET status = ?, approved_by = ? WHERE id = ? AND status IN ('PENDING', 'PENDING_VERIFICATION')",
                    [$newStatus, $by, $leaveId]) === 0) {
                    return false;
                }
                $balances->recalculate($userId, $row->leave_type, $year);
                if ($approving) {
                    $split = app(EmergencyLeaveSplit::class)->enforce($leaveId, $newStatus, 0, "approver #$approvedBy");
                }

                return true;
            });
        } catch (InsufficientBalanceException $e) {
            throw $e; // shown to the approver
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        if ($done && (int) $row->user_id > 0) {
            $this->notifier->leave((int) $row->user_id, (string) $row->leave_type, $row->start_date, $row->end_date, $approving, $split?->describe());
        }

        return $done;
    }

    // ── Claim ──────────────────────────────────────────────────────────────────

    /**
     * New (28 Dec 2026): the approver decides the evidence of a cash advance. The money was already transferred, so only
     * the difference with the amount really spent goes to Finance; without one the advance is complete. Evidence that is
     * not accepted goes back to the staff member, who has to hand it in again: the money is still with them.
     *
     * @return string|null SETTLED, COMPANY_OWES, STAFF_OWES or RETURNED; null for evidence from before the actual amount was asked for
     */
    private function decideEvidence(int $claimId, bool $approve): ?string
    {
        $claim = Claim::with('advance')->findOrFail($claimId);
        $difference = $claim->advanceDifference();
        if ($difference === null) {
            return null;
        }

        if (! $approve) {
            DB::table('audit_logs')->insert([
                'entity_type' => 'CLAIM', 'entity_id' => $claimId, 'action' => 'CASH_ADV_EVIDENCE_RETURNED', 'user_id' => $claim->user_id,
                'performed_by' => 'APPROVER', 'details' => "Evidence of Cash Advance #$claimId returned (actual amount RM {$claim->advance->actual_amount}, file {$claim->receipt_url}).",
            ]);
            $claim->update(['status' => 'APPROVED', 'receipt_url' => null]);
            $claim->advance->update(['actual_amount' => null, 'evidence_from' => today()]);

            return 'RETURNED';
        }

        $sign = bccomp($difference, '0', 2);
        $claim->update(['status' => $sign === 0 ? 'COMPLETED' : 'AWAITING_PAYOUT']);

        return $sign === 0 ? 'SETTLED' : ($sign > 0 ? 'COMPANY_OWES' : 'STAFF_OWES');
    }

    /** B43: the row is locked while it is decided, and only a claim that is waiting for a decision can be decided. */
    public function updateClaim(int $claimId, bool $approve): bool
    {
        if ($claimId <= 0) {
            return false;
        }

        $row = null;
        $stageOne = false;
        $evidence = null;

        try {
            $done = DB::transaction(function () use ($claimId, $approve, &$row, &$stageOne, &$evidence) {
                $row = DB::selectOne('SELECT user_id, claim_type, amount, status FROM claims WHERE id = ? FOR UPDATE', [$claimId]);
                $status = strtoupper((string) $row?->status);
                if (! in_array($status, ['PENDING', 'PENDING_SV', 'PENDING_VERIFICATION'], true)) {
                    return false;
                }

                $advance = in_array(strtoupper((string) $row->claim_type), ['ADVANCE', 'CASH_ADV'], true);
                $stageOne = $approve && $advance && $status !== 'PENDING_VERIFICATION';

                if ($advance && $status === 'PENDING_VERIFICATION' && ($evidence = $this->decideEvidence($claimId, $approve)) !== null) {
                    return true;
                }

                if ($stageOne) { // without this row the advance would not reach the payout list
                    CashAdvanceSettlement::firstOrCreate(['claim_id' => $claimId], ['purpose' => CashAdvanceSettlement::PURCHASE]);
                }

                // Finance is e-mailed at once (28 Dec 2026), so an advance needed within two days gets no second reminder.
                return ($stageOne
                    ? DB::update("UPDATE claims SET status = 'APPROVED', stage1_approved_at = CURRENT_TIMESTAMP,
                        transfer_notified = IF(COALESCE(proposed_date, purchase_date) <= DATE_ADD(CURRENT_DATE, INTERVAL 2 DAY), 1, transfer_notified) WHERE id = ?", [$claimId])
                    : DB::update('UPDATE claims SET status = ? WHERE id = ?', [$approve ? 'AWAITING_PAYOUT' : 'REJECTED', $claimId])) > 0;
            });
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        if ($done && $evidence !== null) {
            $this->notifier->advanceEvidence($claimId, $evidence);
        } elseif ($done && (int) $row->user_id > 0) {
            $this->notifier->claim((int) $row->user_id, $row->claim_type, $row->amount, $approve, $stageOne, $claimId);
        }

        return $done;
    }

    // ── Activity ───────────────────────────────────────────────────────────────

    public function updateActivity(int $activityId, string $newStatus, int $approvedBy): bool
    {
        if ($activityId <= 0) {
            return false;
        }

        $row = DB::selectOne('SELECT user_id, category, activity_name, activity_date, status FROM activity_reports WHERE id = ?', [$activityId]);
        if ($row !== null) {
            $past = $row->activity_date !== null && $row->activity_date < today()->format('Y-m-d');
            if (strcasecmp((string) $row->status, 'EXPIRED') === 0 || $past) {
                if (strcasecmp((string) $row->status, 'PENDING') === 0) {
                    DB::update("UPDATE activity_reports SET status = 'EXPIRED' WHERE id = ?", [$activityId]);
                }

                return false;
            }
        }

        try {
            // The column holds the approver's user id when that user exists (B33: it is shown as an admin name elsewhere).
            $by = $approvedBy > 0 && DB::table('users')->where('id', $approvedBy)->exists() ? $approvedBy : null;
            $affected = DB::update("UPDATE activity_reports SET status = ?, amended_by_admin_id = ? WHERE id = ? AND status = 'PENDING'", [$newStatus, $by, $activityId]);
        } catch (Throwable $e) {
            report($e);

            return false;
        }

        if ($affected > 0 && $row !== null && (int) $row->user_id > 0) {
            $this->notifier->activity((int) $row->user_id, $row->category, $row->activity_name, $row->activity_date, strcasecmp($newStatus, 'APPROVED') === 0);
        }

        return $affected > 0;
    }

    // ── Guards ─────────────────────────────────────────────────────────────────

    /** True when a leave or activity is past its date or already expired; marks a pending one as EXPIRED. Claims never expire here. */
    public function isExpired(?string $type, int $id): bool
    {
        if ($id <= 0) {
            return false;
        }
        $type = $type !== null ? strtolower($type) : 'leave';
        $today = today()->format('Y-m-d');

        if ($type === 'leave') {
            $row = DB::selectOne('SELECT status, end_date FROM leave_requests WHERE id = ?', [$id]);
            if ($row !== null && (strcasecmp((string) $row->status, 'EXPIRED') === 0 || ($row->end_date !== null && $row->end_date < $today))) {
                if (in_array(strtoupper((string) $row->status), ['PENDING', 'PENDING_VERIFICATION'], true)) {
                    DB::update("UPDATE leave_requests SET status = 'EXPIRED' WHERE id = ?", [$id]);
                }

                return true;
            }
        } elseif ($type === 'activity') {
            $row = DB::selectOne('SELECT status, activity_date FROM activity_reports WHERE id = ?', [$id]);
            if ($row !== null && (strcasecmp((string) $row->status, 'EXPIRED') === 0 || ($row->activity_date !== null && $row->activity_date < $today))) {
                if (strcasecmp((string) $row->status, 'PENDING') === 0) {
                    DB::update("UPDATE activity_reports SET status = 'EXPIRED' WHERE id = ?", [$id]);
                }

                return true;
            }
        }

        return false;
    }

    /**
     * Changed on request (2026-12-16, P3; 2026-12-22): who may approve or reject a request. Null when allowed, otherwise the reason.
     * Nobody decides their own application; a CEO-tier applicant is decided by HR Admin; staff with no supervisor by the CEO;
     * everyone else only by their own manager (users.manager_id). See ApproverRules.
     */
    public function refusal(?string $type, int $id, int $approverId, bool $hr): ?string
    {
        $table = match (strtolower(trim((string) $type))) {
            'leave', 'leaves' => 'leave_requests',
            'claim', 'claims' => 'claims',
            'activity', 'activities' => 'activity_reports',
            default => null,
        };
        if ($table === null) {
            return 'Invalid submission. Missing request type.';
        }
        $row = DB::selectOne("SELECT t.user_id, u.manager_id FROM $table t JOIN users u ON u.id = t.user_id WHERE t.id = ?", [$id]);
        if ($row === null) {
            return null; // nothing to decide: the update itself reports the failure
        }
        if ($approverId > 0 && (int) $row->user_id === $approverId) {
            return 'You cannot approve or reject your own application.';
        }
        if ($this->isCeoApplication($type, $id)) {
            return $hr ? null : 'Only HR Admin can approve CEO applications.';
        }
        if ((int) $row->manager_id <= 0) {
            return $approverId > 0 && $this->rules->decidesUnassigned($approverId)
                ? null
                : 'Only the CEO can approve or reject applications of staff who have no supervisor.';
        }

        return $approverId > 0 && (int) $row->manager_id === $approverId
            ? null
            : 'You can only approve or reject applications of staff who report to you.';
    }

    /**
     * A CEO application, decided by HR Admin: the applicant is CEO tier (or the active CEO). A missing type checks all three tables.
     * Java also counted every applicant with no manager; since 22 Dec 2026 those go to the CEO (ApproverRules).
     */
    public function isCeoApplication(?string $type, int $id): bool
    {
        if ($id <= 0) {
            return false;
        }
        if ($type === null) {
            return $this->isCeoApplication('leave', $id) || $this->isCeoApplication('claim', $id) || $this->isCeoApplication('activity', $id);
        }

        $table = match (strtolower(trim($type))) {
            'leave', 'leaves' => 'leave_requests',
            'claim', 'claims' => 'claims',
            'activity', 'activities' => 'activity_reports',
            default => null,
        };
        if ($table === null) {
            return false;
        }

        $userId = DB::table($table)->where('id', $id)->value('user_id');

        return $userId !== null && $this->rules->hrDecides((int) $userId);
    }
}
