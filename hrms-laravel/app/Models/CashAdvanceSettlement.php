<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/*
 * New (28 Dec 2026), no Java original: what a cash advance is for, when Finance transferred it, and what was really spent.
 * One row per advance, in the new table cash_advance_settlements (hrms:add-cash-advance-table). The amount given stays in
 * claims.amount; the difference with actual_amount is what the company still owes, or what the staff member has to return.
 */
class CashAdvanceSettlement extends Model
{
    public const PURCHASE = 'PURCHASE';

    public const OUTSTATION = 'OUTSTATION';

    /** Days after the date of use in which the receipt must be handed in. */
    public const EVIDENCE_DAYS = [self::PURCHASE => 2, self::OUTSTATION => 14];

    /** The same periods as they are written to people. */
    public const EVIDENCE_PERIOD = [self::PURCHASE => '48 hours', self::OUTSTATION => '2 weeks'];

    public const LABELS = [self::PURCHASE => 'Purchase', self::OUTSTATION => 'Outstation'];

    protected $table = 'cash_advance_settlements';

    protected $primaryKey = 'claim_id';

    public $incrementing = false;

    protected $fillable = ['claim_id', 'purpose', 'paid_at', 'paid_transaction_id', 'actual_amount', 'evidence_from'];

    protected $casts = ['paid_at' => 'datetime', 'evidence_from' => 'date'];
}
