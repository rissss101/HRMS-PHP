<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/*
 * New requirement (29 Dec 2026), no Java original: the Superadmin approves leave cancellation requests (B6), and an
 * approved cancellation gets its own status. Adds the value CANCELLED to leave_requests.status.
 * Approved by the user for the Laravel database. Additive only: no value or row is changed or removed.
 * Safe to run again: nothing happens when the value is already there.
 */
class AddLeaveCancelledStatus extends Command
{
    protected $signature = 'hrms:add-leave-cancelled-status {--dry-run : Show the SQL without running it}';

    protected $description = 'Add the CANCELLED status to leave_requests.status';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $database = DB::connection()->getDatabaseName();
        $this->info('Database: '.$database.($dry ? ' (dry run)' : ''));

        $status = DB::selectOne(
            "SELECT COLUMN_TYPE AS type, COLUMN_DEFAULT AS def, IS_NULLABLE AS nullable FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'leave_requests' AND COLUMN_NAME = 'status'",
            [$database]
        );
        if ($status === null || ! str_starts_with(strtolower((string) $status->type), 'enum(')) {
            $this->error('leave_requests.status was not found or is not an ENUM; nothing was changed.');

            return self::FAILURE;
        }

        preg_match_all("/'((?:[^']|'')*)'/", (string) $status->type, $found);
        $values = array_map(fn ($v) => str_replace("''", "'", $v), $found[1]);
        if (in_array('CANCELLED', $values, true)) {
            $this->line('leave_requests.status already allows CANCELLED. Nothing changed.');

            return self::SUCCESS;
        }

        $list = implode(',', array_map(fn ($v) => DB::getPdo()->quote($v), [...$values, 'CANCELLED']));
        $sql = 'ALTER TABLE leave_requests MODIFY status ENUM('.$list.')'
            .($status->nullable === 'YES' ? ' NULL' : ' NOT NULL')
            .($status->def !== null ? ' DEFAULT '.DB::getPdo()->quote((string) $status->def) : '');
        $this->line(($dry ? 'Would run: ' : 'Running: ').$sql.';');
        if (! $dry) {
            DB::statement($sql);
        }

        $this->info($dry ? 'Dry run finished; nothing was written.' : 'Done.');

        return self::SUCCESS;
    }
}
