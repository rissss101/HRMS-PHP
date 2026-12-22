<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

    public function isAdvance(): bool
    {
        return in_array(strtoupper((string) $this->claim_type), ['ADVANCE', 'CASH_ADV'], true);
    }

    /** Uniform type for the page: ADVANCE is shown as CASH_ADV. */
    public function uniformType(): string
    {
        return $this->isAdvance() ? 'CASH_ADV' : (string) $this->claim_type;
    }

    /** Still waiting for the first decision, so no advance receipt can be handed in yet (B8). */
    /** Finance blocked the payment (final): block_reason says why. */
    public function isPaymentBlocked(): bool
    {
        return strtoupper((string) $this->status) === 'BLOCKED';
    }

    public function isBeforeApproval(): bool
    {
        return in_array(strtoupper((string) $this->status), ['PENDING', 'PENDING_SV'], true);
    }

    /** Proposed date, or the purchase date when none (Claim.getProposedDate). */
    public function effectiveProposedDate(): ?\Illuminate\Support\Carbon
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
        if (! $this->isAdvance() || $this->hasReceipt()) {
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
