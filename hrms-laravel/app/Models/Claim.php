<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

// Replaces: hrms-java/.../model/Claim.java
class Claim extends Model
{
    public const MILEAGE_RATE_PER_KM = '0.65';

    protected $table = 'claims';

    public $timestamps = false; // created_at is filled by the database

    protected $fillable = [
        'user_id', 'claim_type', 'amount', 'remarks', 'status', 'purchase_date', 'proposed_date',
        'origin', 'destination', 'location', 'total_distance', 'trip_type', 'trip_breakdown', 'receipt_url',
    ];

    protected $casts = [
        'purchase_date' => 'date',
        'proposed_date' => 'date',
        'stage1_approved_at' => 'datetime',
        'created_at' => 'datetime',
        'last_amended_at' => 'datetime',
        'blocked_at' => 'datetime',
        'last_escalation_date' => 'date',
        'escalation_level' => 'integer',
    ];

    public function tolls(): HasMany
    {
        return $this->hasMany(ClaimToll::class, 'claim_id')->orderBy('id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ClaimItem::class, 'claim_id')->orderBy('id');
    }

    /** New (28 Dec 2026): purpose, transfer and actual amount of a cash advance. Advances closed before then have none. */
    public function advance(): HasOne
    {
        return $this->hasOne(CashAdvanceSettlement::class, 'claim_id');
    }

    public function isAdvance(): bool
    {
        return in_array(strtoupper((string) $this->claim_type), ['ADVANCE', 'CASH_ADV'], true);
    }

    /** Uniform type for the page: ADVANCE is shown as CASH_ADV. */
    public function uniformType(): string
    {
        return $this->isAdvance() ? 'CASH_ADV' : (string) $this->claim_type;
    }

    /** Finance blocked the payment (final): block_reason says why. */
    public function isPaymentBlocked(): bool
    {
        return strtoupper((string) $this->status) === 'BLOCKED';
    }

    /** Still waiting for the first decision, so no advance receipt can be handed in yet (B8). */
    public function isBeforeApproval(): bool
    {
        return in_array(strtoupper((string) $this->status), ['PENDING', 'PENDING_SV'], true);
    }

    /** Proposed date, or the purchase date when none (Claim.getProposedDate). */
    public function effectiveProposedDate(): ?Carbon
    {
        return $this->proposed_date ?? $this->purchase_date;
    }

    public function hasReceipt(): bool
    {
        return trim((string) $this->receipt_url) !== '';
    }

    /** Approved or incomplete cash advance with no receipt yet, whose use date has come. */
    public function canUploadAdvanceReceipt(): bool
    {
        if (! $this->isAdvance() || $this->hasReceipt() || $this->isAwaitingTransfer()) {
            return false;
        }
        if (! in_array(strtoupper((string) $this->status), ['APPROVED', 'INCOMPLETE'], true)) {
            return false;
        }
        $date = $this->proposed_date ?? $this->purchase_date;

        return $date === null || ! today()->lt($date->copy()->startOfDay());
    }

    /** Approved cash advance still waiting for its proposed date. */
    public function isAwaitingProposedDate(): bool
    {
        if (! $this->isAdvance() || $this->hasReceipt()) {
            return false;
        }
        if (! in_array(strtoupper((string) $this->status), ['APPROVED', 'INCOMPLETE'], true)) {
            return false;
        }
        $date = $this->proposed_date ?? $this->purchase_date;

        return $date !== null && today()->lt($date->copy()->startOfDay());
    }

    // ── Cash advance (new, 28 Dec 2026) ─────────────────────────────────────────

    /** Approved, but Finance has not transferred the money yet: it is in the payout list. */
    public function isAwaitingTransfer(): bool
    {
        return $this->isAdvance() && strtoupper((string) $this->status) === 'APPROVED'
            && $this->advance !== null && $this->advance->paid_at === null;
    }

    /** What the money is for. An advance made before the purpose existed counts as Purchase. */
    public function advancePurpose(): string
    {
        return $this->advance?->purpose === CashAdvanceSettlement::OUTSTATION ? CashAdvanceSettlement::OUTSTATION : CashAdvanceSettlement::PURCHASE;
    }

    public function advancePurposeLabel(): string
    {
        return CashAdvanceSettlement::LABELS[$this->advancePurpose()];
    }

    /**
     * The last day to hand in the receipt: 2 days (Purchase) or 14 days (Outstation) after the date of use. It never
     * counts from before the money was transferred, and it starts again when the approver sent the evidence back.
     */
    public function evidenceDueDate(): ?Carbon
    {
        $use = $this->effectiveProposedDate();
        if (! $this->isAdvance() || $use === null) {
            return null;
        }
        $from = collect([$use, $this->advance?->paid_at, $this->advance?->evidence_from])->filter()
            ->map(fn (Carbon $date) => $date->copy()->startOfDay())->max();

        return $from->addDays(CashAdvanceSettlement::EVIDENCE_DAYS[$this->advancePurpose()]);
    }

    /** What was really spent minus the advance: above zero the company still owes it, below zero the staff member returns it. */
    public function advanceDifference(): ?string
    {
        $actual = $this->isAdvance() ? $this->advance?->actual_amount : null;

        return $actual === null ? null : bcsub((string) $actual, (string) ($this->amount ?? '0'), 2);
    }

    /** What Finance pays for this claim: its amount, but for a cash advance with evidence only the difference (may be negative). */
    public function payoutAmount(): string
    {
        return $this->advanceDifference() ?? \App\Services\ClaimService::money((string) $this->amount) ?? '0.00';
    }

    /** A cash advance of which the staff member still has to return a part. */
    public function isBalanceOwed(): bool
    {
        return strtoupper((string) $this->status) === 'AWAITING_PAYOUT' && bccomp($this->advanceDifference() ?? '0', '0', 2) < 0;
    }

    /** The legs of a one-way mileage claim with stops (new, 28 Dec 2026); empty for every other claim. @return list<array{origin: string, destination: string, distanceKm: string, amount: string}> */
    public function tripLegs(): array
    {
        return $this->isRoundTrip() ? [] : app(\App\Services\ClaimService::class)->stopLegs($this->trip_breakdown);
    }

    public function isRoundTrip(): bool
    {
        return strcasecmp((string) $this->trip_type, 'ROUND_TRIP') === 0;
    }

    /** Short label used by the history table. */
    public function historyLabel(): string
    {
        return match ((string) $this->claim_type) {
            'MILEAGE' => 'Mileage',
            'PURCHASE' => 'Purchase',
            'MEAL' => 'Meal',
            'OFFICE_STATIONARY' => 'Office (Stationary)',
            'OFFICE_FOOD' => 'Office (Food)',
            'OTHERS' => 'Others',
            'ACCOMMODATION' => 'Accommodation',
            'MEDICAL', 'MC_EXPENSE' => 'Medical',
            'CASH_ADV', 'ADVANCE' => 'Cash Advance',
            default => (string) $this->claim_type,
        };
    }

    /** Claim.getClaimTypeLabel(): the label used by the approval hub. */
    public function typeLabel(): string
    {
        return match ((string) $this->claim_type) {
            '' => '-',
            'MILEAGE' => 'Mileage Claim',
            'PURCHASE' => 'Purchase Claim',
            'OFFICE_STATIONARY' => 'Office (Stationary)',
            'OFFICE_FOOD' => 'Office (Food)',
            'OTHERS' => 'Others',
            'MEAL' => 'Meal Claim',
            'ACCOMMODATION' => 'Accommodation Claim',
            'MEDICAL' => 'Medical Claim',
            'ADVANCE', 'CASH_ADV' => 'Cash Advance',
            'MC_EXPENSE' => 'Medical Expense',
            default => (string) $this->claim_type,
        };
    }

    /** Claim.getTotalTolls(): the listed tolls, else what a mileage claim costs above distance x rate (never below zero). */
    public function totalTolls(): string
    {
        if ($this->tolls->isNotEmpty()) {
            $sum = '0';
            foreach ($this->tolls as $toll) {
                $sum = bcadd($sum, (string) ($toll->amount ?? '0'), 4);
            }

            return \App\Services\ClaimService::money($sum) ?? '0.00';
        }
        if (strcasecmp((string) $this->claim_type, 'MILEAGE') === 0 && $this->total_distance !== null && $this->amount !== null) {
            $cost = \App\Services\ClaimService::money(bcmul((string) $this->total_distance, self::MILEAGE_RATE_PER_KM, 4)) ?? '0.00';
            $rest = bcsub((string) $this->amount, $cost, 2);
            if (bccomp($rest, '0', 2) > 0) {
                return \App\Services\ClaimService::money($rest) ?? '0.00';
            }
        }

        return '0.00';
    }

    /** Claim.getItemsTotal(): the purchase line items added up. */
    public function itemsTotal(): string
    {
        $sum = '0';
        foreach ($this->items as $item) {
            $sum = bcadd($sum, (string) ($item->item_amount ?? '0'), 4);
        }

        return \App\Services\ClaimService::money($sum) ?? '0.00';
    }
}
