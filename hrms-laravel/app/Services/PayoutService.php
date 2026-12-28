<?php

namespace App\Services;

use App\Exceptions\PayoutTotalChangedException;
use App\Models\CashAdvanceSettlement;
use App\Models\Claim;
use App\Models\PayoutTransaction;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/*
 * Replaces: hrms-java/.../dao/claim/PayoutDAO.java
 * Rules ported as they are. Who may open the page is checked in PayoutController (P1: any staff member may, as in Java).
 * block() and recentBlocked() are new (stakeholders, 22 Dec 2026): Finance may block the payment of an approved claim.
 * Cash advances (stakeholders, 28 Dec 2026): an approved advance is in the list until Finance has transferred it. After
 * the evidence is approved only the difference comes back: what the company still owes, or, below zero, what the staff
 * member has to return. Such a balance is always settled together with the other claims of that staff member.
 */
class PayoutService
{
    public const BLOCK_REASON_MAX = 1000;

    /** Claims (c) with their advance (s) that Finance has to settle: approved claims, and advances not transferred yet. */
    private const PAYABLE = "(c.status = 'AWAITING_PAYOUT' OR (c.status = 'APPROVED' AND c.claim_type IN ('ADVANCE', 'CASH_ADV') AND s.claim_id IS NOT NULL AND s.paid_at IS NULL))";

    /** The same amount as Claim::payoutAmount(). */
    private const AMOUNT = "IF(c.claim_type IN ('ADVANCE', 'CASH_ADV') AND s.actual_amount IS NOT NULL, s.actual_amount - c.amount, COALESCE(c.amount, 0))";

    public function __construct(private NotificationService $notifications) {}

    /** Staff members with claims to be settled, biggest total first. The total is below zero when they have to return money. */
    public function staffWithPendingPayouts(): Collection
    {
        return collect(DB::select(
            "SELECT u.id AS user_id, u.full_name, u.email, COALESCE(d.name, 'Unassigned') AS department_name,
                    COUNT(c.id) AS claim_count, COALESCE(SUM(".self::AMOUNT."), 0.00) AS total_amount
             FROM claims c JOIN users u ON c.user_id = u.id LEFT JOIN departments d ON u.department_id = d.id
             LEFT JOIN cash_advance_settlements s ON s.claim_id = c.id
             WHERE ".self::PAYABLE.'
             GROUP BY u.id, u.full_name, u.email, d.name
             ORDER BY total_amount DESC, u.full_name ASC'
        ));
    }

    /** @return Collection<int, Claim> */
    public function awaitingClaims(int $userId): Collection
    {
        $claims = Claim::query()->from('claims as c')
            ->join('users as u', 'c.user_id', '=', 'u.id')
            ->leftJoin('departments as d', 'u.department_id', '=', 'd.id')
            ->leftJoin('cash_advance_settlements as s', 's.claim_id', '=', 'c.id')
            ->where('c.user_id', $userId)->whereRaw(self::PAYABLE)
            ->selectRaw("c.*, u.full_name AS employee_name, COALESCE(d.name, 'Unassigned') AS department_name")
            ->orderByRaw('COALESCE(c.purchase_date, c.proposed_date, DATE(c.created_at)) ASC, c.id ASC')
            ->get()->load('advance');

        $claims->filter(fn (Claim $c) => strcasecmp((string) $c->claim_type, 'PURCHASE') === 0)->load('items');
        $claims->filter(fn (Claim $c) => strcasecmp((string) $c->claim_type, 'MILEAGE') === 0)->load('tolls');

        return $claims;
    }

    /** @return Collection<int, Claim> each with paid_amount, its part of this transaction, and is_transfer (an advance handed out) */
    public function claimsForTransaction(int $transactionId): Collection
    {
        return Claim::query()->from('claims as c')
            ->join('users as u', 'c.user_id', '=', 'u.id')
            ->leftJoin('cash_advance_settlements as s', 's.claim_id', '=', 'c.id')
            ->where(fn ($q) => $q->where('c.payout_transaction_id', $transactionId)->orWhere('s.paid_transaction_id', $transactionId))
            ->selectRaw('c.*, u.full_name AS employee_name, COALESCE(s.paid_transaction_id = ?, 0) AS is_transfer,
                IF(s.paid_transaction_id = ?, c.amount, '.self::AMOUNT.') AS paid_amount', [$transactionId, $transactionId])
            ->orderBy('c.id')->get()->load('advance');
    }

    public function recent(int $limit): Collection
    {
        return collect(DB::select(
            "SELECT pt.*, u.full_name AS staff_name, COALESCE(d.name, 'Unassigned') AS department_name, p.full_name AS processed_by_name,
                    (SELECT COUNT(*) FROM claims c WHERE c.payout_transaction_id = pt.id)
                    + (SELECT COUNT(*) FROM cash_advance_settlements s WHERE s.paid_transaction_id = pt.id) AS claim_count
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
     * Cash advances (28 Dec 2026): an advance that is transferred now stays APPROVED until its evidence is settled. A total
     * of zero is settled without a bank slip; a total below zero is recorded as money the staff member paid back.
     *
     * @param  list<int>  $claimIds
     * @param  string  $receiptUrl  the bank slip, or the proof of the repayment; may be empty only when the total is zero
     * @param  string  $shownTotal  the total the page showed; when the stored total differs nothing is paid (B51)
     *
     * @throws PayoutTotalChangedException
     * @throws DomainException when a balance to return was left out (its message is shown)
     */
    public function process(int $staffId, array $claimIds, string $receiptUrl, int $processedBy, string $shownTotal): PayoutTransaction
    {
        if ($staffId <= 0) {
            throw new InvalidArgumentException('Invalid staffId: '.$staffId);
        }
        if ($claimIds === []) {
            throw new InvalidArgumentException('No claimIds provided for payout processing.');
        }
        if (trim($receiptUrl) === '' && bccomp($shownTotal, '0', 2) !== 0) {
            throw new InvalidArgumentException('Mandatory receipt URL / proof of payment is missing.');
        }

        return DB::transaction(function () use ($staffId, $claimIds, $receiptUrl, $processedBy, $shownTotal) {
            $claims = $this->lockPayable($staffId, $claimIds);
            $total = $claims->reduce(fn (string $sum, Claim $c) => bcadd($sum, $c->payoutAmount(), 2), '0.00');

            $owed = Claim::query()->with('advance')->where('user_id', $staffId)->where('status', 'AWAITING_PAYOUT')
                ->whereIn('claim_type', ['ADVANCE', 'CASH_ADV'])->lockForUpdate()->get()->filter(fn (Claim $c) => $c->isBalanceOwed());
            if (($left = $owed->first(fn (Claim $c) => ! in_array((int) $c->id, $claimIds, true))) !== null) {
                throw new DomainException('Cash Advance #'.$left->id.' has a balance of RM '.ltrim($left->payoutAmount(), '-')
                    .' to return, which has to be settled together with these claims. Please reload the page and check the claims again.');
            }

            if (bccomp($total, $shownTotal, 2) !== 0) {
                throw new PayoutTotalChangedException('The total has changed from RM '.$shownTotal.' to RM '.$total
                    .' since this page was opened. Please reload the page and check the claims again.');
            }

            $id = DB::table('payout_transactions')->insertGetId([
                'staff_id' => $staffId, 'total_amount' => $total, 'receipt_url' => trim($receiptUrl),
                'processed_by' => $processedBy, 'created_at' => now(),
            ]);

            [$transfers, $finished] = $claims->partition(fn (Claim $c) => $c->isAwaitingTransfer());
            if ($transfers->isNotEmpty()) {
                CashAdvanceSettlement::query()->whereIn('claim_id', $transfers->pluck('id'))->update(['paid_at' => now(), 'paid_transaction_id' => $id]);
            }
            $updated = Claim::query()->whereIn('id', $finished->pluck('id'))->update(['status' => 'COMPLETED', 'payout_transaction_id' => $id]);
            if ($updated !== $finished->count()) {
                throw new \RuntimeException('Expected to update '.$finished->count().' claim rows, but updated '.$updated);
            }

            // Non-fatal in Java: a notification failure does not stop the payout.
            try {
                [$title, $message] = $this->notice($claims, $total);
                $this->notifications->create($staffId, 'PAYOUT_PROCESSED', $title, $message.' Ref #'.$id.'.');
            } catch (\Throwable $e) {
                report($e);
            }

            return PayoutTransaction::findOrFail($id);
        });
    }

    /**
     * The claims, locked: all of them must exist, belong to the staff member and be waiting for Finance.
     *
     * @param  list<int>  $claimIds
     * @return Collection<int, Claim>
     */
    private function lockPayable(int $staffId, array $claimIds): Collection
    {
        $claims = Claim::query()->with('advance')->whereIn('id', $claimIds)->orderBy('id')->lockForUpdate()->get();

        foreach ($claims as $claim) {
            if ((int) $claim->user_id !== $staffId) {
                throw new InvalidArgumentException('Claim #'.$claim->id.' belongs to user '.$claim->user_id.', not '.$staffId);
            }
            if (strcasecmp((string) $claim->status, 'AWAITING_PAYOUT') !== 0 && ! $claim->isAwaitingTransfer()) {
                throw new LogicException('Claim #'.$claim->id.' is not in AWAITING_PAYOUT status (current: '.$claim->status.')');
            }
        }
        if ($claims->count() !== count($claimIds)) {
            throw new InvalidArgumentException('Some claim IDs were not found in the database (expected '.count($claimIds).', found '.$claims->count().')');
        }

        return $claims;
    }

    /** The in-app notice of a payout. @param Collection<int, Claim> $claims @return array{string, string} title and message */
    private function notice(Collection $claims, string $total): array
    {
        $count = $claims->count();
        $returned = $claims->filter(fn (Claim $c) => $c->isBalanceOwed())
            ->reduce(fn (string $sum, Claim $c) => bcsub($sum, $c->payoutAmount(), 2), '0.00');

        return match (bccomp($total, '0', 2)) {
            -1 => ['Repayment Recorded', 'Finance has recorded your repayment of RM '.ltrim($total, '-').' for '.$count.' claim(s).'],
            0 => ['Claims Settled', 'Finance has settled '.$count.' claim(s) against your cash advance balance of RM '.$returned.'. There is nothing left to pay or to return.'],
            default => ['Claim Payout Processed', 'Finance has processed a payout of RM '.$total.' for '.$count.' claim(s)'
                .(bccomp($returned, '0', 2) > 0 ? ', after deducting your cash advance balance of RM '.$returned : '').'.'],
        };
    }

    /**
     * Finance blocks the payment of approved claims (new, 22 Dec 2026). The same checks as a payout: the claims are
     * locked, must belong to the staff member and be AWAITING_PAYOUT. They become BLOCKED with the remark, who blocked
     * them and when. Final: a blocked claim is never paid. The staff member is told by ClaimNotifier (called by the
     * controller after the commit). A balance the staff member has to return cannot be blocked (28 Dec 2026).
     *
     * @param  list<int>  $claimIds
     * @return array{total:string, claims:list<array{id:int, label:string, amount:string}>}
     *
     * @throws DomainException when one of them is a balance to return (its message is shown)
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
            $claims = $this->lockPayable($staffId, $claimIds);
            if (($owed = $claims->first(fn (Claim $c) => $c->isBalanceOwed())) !== null) {
                throw new DomainException('Cash Advance #'.$owed->id.' is a balance the staff member has to return, so it cannot be blocked.');
            }
            $total = $claims->reduce(fn (string $sum, Claim $c) => bcadd($sum, $c->payoutAmount(), 2), '0.00');

            $updated = Claim::query()->whereIn('id', $claimIds)->update([
                'status' => 'BLOCKED', 'block_reason' => $reason, 'blocked_by' => $blockedBy, 'blocked_at' => now(),
            ]);
            if ($updated !== count($claimIds)) {
                throw new \RuntimeException('Expected to block '.count($claimIds).' claim rows, but updated '.$updated);
            }

            return [
                'total' => $total,
                'claims' => $claims->map(fn (Claim $c) => [
                    'id' => (int) $c->id, 'label' => $c->typeLabel(), 'amount' => $c->payoutAmount(),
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
            ->limit($limit > 0 ? $limit : 50)->get()->load('advance');
    }
}
