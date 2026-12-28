<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/*
 * New requirement (28 Dec 2026), no Java original: a cash advance has a purpose, is paid through Finance Payouts before
 * it is used, and is settled on the amount really spent (see App\Models\CashAdvanceSettlement).
 * Creates one new table, cash_advance_settlements, and gives every open advance a row in it. Approved by the user for the
 * Laravel database. No existing table or row is changed. Safe to run again: a table that is already there is left alone.
 */
class AddCashAdvanceTable extends Command
{
    protected $signature = 'hrms:add-cash-advance-table {--dry-run : Show the SQL without running it}';

    protected $description = 'Create the table that holds the purpose, transfer and actual amount of cash advances';

    private const TABLE = <<<'SQL'
        CREATE TABLE cash_advance_settlements (
            claim_id INT NOT NULL COMMENT 'claims.id of the cash advance',
            purpose VARCHAR(20) NOT NULL COMMENT 'PURCHASE or OUTSTATION',
            paid_at TIMESTAMP NULL DEFAULT NULL COMMENT 'when Finance transferred the advance, NULL: not yet',
            paid_transaction_id INT NULL COMMENT 'payout_transactions.id of that transfer, NULL: paid before this table existed',
            actual_amount DECIMAL(10,2) NULL COMMENT 'what was really spent, entered with the receipt',
            evidence_from DATE NULL COMMENT 'day the approver sent the evidence back, the deadline counts again from here',
            created_at TIMESTAMP NULL DEFAULT NULL,
            updated_at TIMESTAMP NULL DEFAULT NULL,
            PRIMARY KEY (claim_id),
            KEY idx_cash_advance_paid_transaction (paid_transaction_id),
            CONSTRAINT fk_cash_advance_claim FOREIGN KEY (claim_id) REFERENCES claims (id) ON DELETE CASCADE,
            CONSTRAINT fk_cash_advance_transaction FOREIGN KEY (paid_transaction_id) REFERENCES payout_transactions (id) ON DELETE SET NULL
        ) ENGINE=InnoDB
        SQL;

    /*
     * Advances made before this change have no purpose: they count as Purchase, the 48-hour rule they were made under.
     * Finance was told to transfer them two days before the date of use, so a flagged one, and an approved one that is
     * due by then, count as already transferred. The rest go to the payout list. Closed advances need no row.
     */
    private const ROWS = <<<'SQL'
        INSERT INTO cash_advance_settlements (claim_id, purpose, paid_at, created_at, updated_at)
        SELECT id, 'PURCHASE',
            CASE WHEN status = 'INCOMPLETE' OR (status = 'APPROVED' AND COALESCE(proposed_date, purchase_date) <= DATE_ADD(CURRENT_DATE, INTERVAL 2 DAY))
                THEN COALESCE(stage1_approved_at, NOW()) END,
            NOW(), NOW()
        FROM claims WHERE claim_type = 'ADVANCE' AND status IN ('PENDING', 'PENDING_SV', 'APPROVED', 'INCOMPLETE')
        SQL;

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $database = DB::connection()->getDatabaseName();
        $this->info('Database: '.$database.($dry ? ' (dry run)' : ''));

        $exists = DB::selectOne(
            "SELECT 1 AS found FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'cash_advance_settlements'",
            [$database]
        ) !== null;

        if ($exists) {
            $this->line('The table cash_advance_settlements already exists. Nothing changed.');

            return self::SUCCESS;
        }

        foreach ([self::TABLE, self::ROWS] as $sql) {
            $this->line(($dry ? 'Would run: ' : 'Running: ').$sql.';');
        }
        if (! $dry) {
            DB::statement(self::TABLE);
            $this->line(DB::affectingStatement(self::ROWS).' open cash advance(s) added.');
        }

        $this->info($dry ? 'Dry run finished; nothing was written.' : 'Done.');

        return self::SUCCESS;
    }
}
