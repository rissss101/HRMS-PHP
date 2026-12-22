<?php

namespace App\Services;

use App\Exceptions\PayoutTotalChangedException;
use App\Models\Claim;
use App\Models\PayoutTransaction;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/*
 * Replaces: hrms-java/.../dao/claim/PayoutDAO.java
 * Rules ported as they are. Who may open the page is checked in PayoutController (P1: any staff member may, as in Java).
 * block() and recentBlocked() are new (stakeholders, 22 Dec 2026): Finance may block the payment of an approved claim.
 */
class PayoutService
{
    public const BLOCK_REASON_MAX = 1000;

    public function __construct(private NotificationService $notifications) {}

    /** Staff members with claims in AWAITING_PAYOUT, biggest total first. */
    public function staffWithPendingPayouts(): Collection
    {
        return collect(DB::select(
            "SELECT u.id AS user_id, u.full_name, u.email, COALESCE(d.name, 'Unassigned') AS department_name,
                    COUNT(c.id) AS claim_count, COALESCE(SUM(c.amount), 0.00) AS total_amount
             FROM claims c JOIN users u ON c.user_id = u.id LEFT JOIN departments d ON u.department_id = d.id
             WHERE c.status = 'AWAITING_PAYOUT'
             GROUP BY u.id, u.full_name, u.email, d.name
             ORDER BY total_amount DESC, u.full_name ASC"
        ));
    }

    /** @return Collection<int, Claim> */
    public function awaitingClaims(int $userId): Collection
    {
        $claims = Claim::query()->from('claims as c')
            ->join('users as u', 'c.user_id', '=', 'u.id')
            ->leftJoin('departments as d', 'u.department_id', '=', 'd.id')
            ->where('c.user_id', $userId)->where('c.status', 'AWAITING_PAYOUT')
            ->selectRaw("c.*, u.full_name AS employee_name, COALESCE(d.name, 'Unassigned') AS department_name")
            ->orderByRaw('COALESCE(c.purchase_date, c.proposed_date, DATE(c.created_at)) ASC, c.id ASC')
            ->get();

        $claims->filter(fn (Claim $c) => strcasecmp((string) $c->claim_type, 'PURCHASE') === 0)->load('items');
        $claims->filter(fn (Claim $c) => strcasecmp((string) $c->claim_type, 'MILEAGE') === 0)->load('tolls');

        return $claims;
    }

    /** @return Collection<int, Claim> */
    public function claimsForTransaction(int $transactionId): Collection
    {
        return Claim::query()->from('claims as c')
            ->join('users as u', 'c.user_id', '=', 'u.id')
            ->where('c.payout_transaction_id', $transactionId)
            ->selectRaw('c.*, u.full_name AS employee_name')
            ->orderBy('c.id')->get();
    }

    public function recent(int $limit): Collection
    {
        return collect(DB::select(
            "SELECT pt.*, u.full_name AS staff_name, COALESCE(d.name, 'Unassigned') AS department_name, p.full_name AS processed_by_name,
                    (SELECT COUNT(*) FROM claims c WHERE c.payout_transaction_id = pt.id) AS claim_count
             FROM payout_transactions pt JOIN users u ON pt.staff_id = u.id
             LEFT JOIN departments d ON u.department_id = d.id LEFT JOIN users p ON pt.processed_by = p.id
             ORDER BY pt.id DESC LIMIT ?",
            [$limit > 0 ? $limit : 20]
        ));
    }

    /**
     * One transaction: lock the claims, check they are the staff member's and in AWAITING_PAYOUT, record the payout,
     * set COMPLETED and tell the employee. A business-rule failure throws InvalidArgumentException / LogicException
     * (their messages are shown to the user, as in Java); anything else is a database error.
     *
     * @param  list<int>  $claimIds
     * @param  string  $shownTotal  the total the page showed; when the stored total differs nothing is paid (B51)
     *
     * @throws PayoutTotalChangedException
     */
    public function process(int $staffId, array $claimIds, string $receiptUrl, int $processedBy, string $shownTotal): PayoutTransaction
    {
        if ($staffId <= 0) {
            throw new InvalidArgumentException('Invalid staffId: '.$staffId);
        }
        if ($claimIds === []) {
            throw new InvalidArgumentException('No claimIds provided for payout processing.');
        }
        if (trim($receiptUrl) === '') {
            throw new InvalidArgumentException('Mandatory receipt URL / proof of payment is missing.');
        }

        return DB::transaction(function () use ($staffId, $claimIds, $receiptUrl, $processedBy, $shownTotal) {
            $marks = implode(',', array_fill(0, count($claimIds), '?'));
            $rows = DB::select("SELECT id, user_id, amount, status FROM claims WHERE id IN ($marks) FOR UPDATE", $claimIds);

            $total = '0.00';
            foreach ($rows as $row) {
                if ((int) $row->user_id !== $staffId) {
                    throw new InvalidArgumentException('Claim #'.$row->id.' belongs to user '.$row->user_id.', not '.$staffId);
                }
                if (strcasecmp((string) $row->status, 'AWAITING_PAYOUT') !== 0) {
                    throw new LogicException('Claim #'.$row->id.' is not in AWAITING_PAYOUT status (current: '.$row->status.')');
                }
                if ($row->amount !== null) {
                    $total = bcadd($total, (string) $row->amount, 2);
                }
            }
            if (count($rows) !== count($claimIds)) {
                throw new InvalidArgumentException('Some claim IDs were not found in the database (expected '.count($claimIds).', found '.count($rows).')');
            }

            if (bccomp($total, $shownTotal, 2) !== 0) {
                throw new PayoutTotalChangedException('The total has changed from RM '.$shownTotal.' to RM '.$total
                    .' since this page was opened. Please reload the page and check the claims again.');
            }

            $id = DB::table('payout_transactions')->insertGetId([
                'staff_id' => $staffId, 'total_amount' => $total, 'receipt_url' => trim($receiptUrl),
                'processed_by' => $processedBy, 'created_at' => now(),
            ]);

            $updated = DB::update("UPDATE claims SET status = 'COMPLETED', payout_transaction_id = ? WHERE id IN ($marks)", [$id, ...$claimIds]);
            if ($updated !== count($claimIds)) {
                throw new \RuntimeException('Expected to update '.count($claimIds).' claim rows, but updated '.$updated);
            }

            // Non-fatal in Java: a notification failure does not stop the payout.
            try {
                $this->notifications->create($staffId, 'PAYOUT_PROCESSED', 'Claim Payout Processed',
                    'Finance has processed a payout of RM '.$total.' for '.count($claimIds).' claim(s). Ref #'.$id.'.');
            } catch (\Throwable $e) {
                report($e);
            }

            return PayoutTransaction::findOrFail($id);
        });
    }

    /**
     * Finance blocks the payment of approved claims (new, 22 Dec 2026). The same checks as a payout: the claims are
     * locked, must belong to the staff member and be AWAITING_PAYOUT. They become BLOCKED with the remark, who blocked
     * them and when. Final: a blocked claim is never paid. The staff member is told by ClaimNotifier (called by the
     * controller after the commit).
     *
     * @param  list<int>  $claimIds
     * @return array{total:string, claims:list<array{id:int, label:string, amount:string}>}
     */
    public function block(int $staffId, array $claimIds, string $reason, int $blockedBy): array
    {
        $reason = trim($reason);
        if ($staffId <= 0 || $claimIds === []) {
            throw new InvalidArgumentException('A staff member and at least one claim are required.');
        }
        if ($reason === '') {
            throw new InvalidArgumentException('A remark is required to block a payment.');
        }

        return DB::transaction(function () use ($staffId, $claimIds, $reason, $blockedBy) {
            $claims = Claim::query()->whereIn('id', $claimIds)->orderBy('id')->lockForUpdate()->get();
            if ($claims->count() !== count($claimIds)) {
                throw new InvalidArgumentException('Some claim IDs were not found in the database (expected '.count($claimIds).', found '.$claims->count().')');
            }

            $total = '0.00';
            foreach ($claims as $claim) {
                if ((int) $claim->user_id !== $staffId) {
                    throw new InvalidArgumentException('Claim #'.$claim->id.' belongs to user '.$claim->user_id.', not '.$staffId);
                }
                if (strcasecmp((string) $claim->status, 'AWAITING_PAYOUT') !== 0) {
                    throw new LogicException('Claim #'.$claim->id.' is not in AWAITING_PAYOUT status (current: '.$claim->status.')');
                }
                $total = bcadd($total, (string) ($claim->amount ?? '0'), 2);
            }

            $marks = implode(',', array_fill(0, count($claimIds), '?'));
            $updated = DB::update(
                "UPDATE claims SET status = 'BLOCKED', block_reason = ?, blocked_by = ?, blocked_at = ?
                 WHERE id IN ($marks) AND status = 'AWAITING_PAYOUT'",
                [$reason, $blockedBy, now(), ...$claimIds]
            );
            if ($updated !== count($claimIds)) {
                throw new \RuntimeException('Expected to block '.count($claimIds).' claim rows, but updated '.$updated);
            }

            return [
                'total' => $total,
                'claims' => $claims->map(fn (Claim $c) => [
                    'id' => (int) $c->id, 'label' => $c->typeLabel(), 'amount' => ClaimService::money((string) $c->amount) ?? '0.00',
                ])->values()->all(),
            ];
        });
    }

    /** Blocked claims, newest block first, for the Finance page. */
    public function recentBlocked(int $limit): Collection
    {
        return Claim::query()->from('claims as c')
            ->join('users as u', 'c.user_id', '=', 'u.id')
            ->leftJoin('departments as d', 'u.department_id', '=', 'd.id')
            ->leftJoin('users as b', 'c.blocked_by', '=', 'b.id')
            ->where('c.status', 'BLOCKED')
            ->selectRaw("c.*, u.full_name AS employee_name, COALESCE(d.name, 'Unassigned') AS department_name, b.full_name AS blocked_by_name")
            ->orderByDesc('c.blocked_at')->orderByDesc('c.id')
            ->limit($limit > 0 ? $limit : 50)->get();
    }
}
