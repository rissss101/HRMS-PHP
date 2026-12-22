<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/*
 * New requirement (stakeholders, 22 Dec 2026), no Java original: Finance may block the payment of an approved claim.
 * Adds the status BLOCKED to claims.status and three columns for the block: block_reason, blocked_by, blocked_at.
 * Approved by the user for the Laravel database. Additive only: no value or row is changed or removed.
 * Safe to run again: anything already there is skipped.
 */
class AddPaymentBlock extends Command
{
    protected $signature = 'hrms:add-payment-block {--dry-run : Show what would change without writing}';

    protected $description = 'Add the BLOCKED claim status and the block remark columns to the claims table';

    /** column => definition, added after payout_transaction_id in this order */
    private const COLUMNS = [
        'block_reason' => 'TEXT NULL',
        'blocked_by' => 'INT NULL',
        'blocked_at' => 'TIMESTAMP NULL DEFAULT NULL',
    ];

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $database = DB::connection()->getDatabaseName();
        $this->info('Database: '.$database.($dry ? ' (dry run)' : ''));

        $status = DB::selectOne(
            "SELECT COLUMN_TYPE AS type, COLUMN_DEFAULT AS def, IS_NULLABLE AS nullable FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'claims' AND COLUMN_NAME = 'status'",
            [$database]
        );
        if ($status === null || ! str_starts_with(strtolower((string) $status->type), 'enum(')) {
            $this->error('claims.status was not found or is not an ENUM; nothing was changed.');

            return self::FAILURE;
        }

        preg_match_all("/'((?:[^']|'')*)'/", (string) $status->type, $found);
        $values = array_map(fn ($v) => str_replace("''", "'", $v), $found[1]);
        if (in_array('BLOCKED', $values, true)) {
            $this->line('claims.status already allows BLOCKED.');
        } else {
            $list = implode(',', array_map(fn ($v) => DB::getPdo()->quote($v), [...$values, 'BLOCKED']));
            $sql = 'ALTER TABLE claims MODIFY status ENUM('.$list.')'
                .($status->nullable === 'YES' ? ' NULL' : ' NOT NULL')
                .($status->def !== null ? ' DEFAULT '.DB::getPdo()->quote((string) $status->def) : '');
            $this->line(($dry ? 'Would run: ' : 'Running: ').$sql);
            if (! $dry) {
                DB::statement($sql);
            }
        }

        $after = 'payout_transaction_id';
        foreach (self::COLUMNS as $column => $definition) {
            $exists = DB::selectOne(
                "SELECT 1 AS found FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'claims' AND COLUMN_NAME = ?",
                [$database, $column]
            ) !== null;
            if ($exists) {
                $this->line("claims.$column already exists.");
            } else {
                $sql = "ALTER TABLE claims ADD COLUMN $column $definition AFTER $after";
                $this->line(($dry ? 'Would run: ' : 'Running: ').$sql);
                if (! $dry) {
                    DB::statement($sql);
                }
            }
            $after = $column;
        }

        $this->info($dry ? 'Dry run finished; nothing was written.' : 'Done.');

        return self::SUCCESS;
    }
}
