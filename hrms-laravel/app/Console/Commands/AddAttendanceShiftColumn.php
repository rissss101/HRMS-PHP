<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * New requirement (29 Dec 2026), no Java original: every office has its own working hours and PDN has two shifts.
 * Adds attendance_logs.office_shift, the office and shift start chosen at clock-in, e.g. "PDN 08:00". Empty for WFH,
 * Outstation and every earlier record, which keep the 09:00 start.
 * Approved by the user for the Laravel database. Additive only: no column or row is changed or removed.
 * Safe to run again: nothing happens when the column is already there.
 */
class AddAttendanceShiftColumn extends Command
{
    private const SQL = 'ALTER TABLE attendance_logs ADD COLUMN office_shift VARCHAR(20) NULL AFTER work_mode';

    protected $signature = 'hrms:add-attendance-shift-column {--dry-run : Show the SQL without running it}';

    protected $description = 'Add the office_shift column to attendance_logs';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $this->info('Database: '.DB::connection()->getDatabaseName().($dry ? ' (dry run)' : ''));

        if (! Schema::hasTable('attendance_logs')) {
            $this->error('The attendance_logs table was not found; nothing was changed.');

            return self::FAILURE;
        }
        if (Schema::hasColumn('attendance_logs', 'office_shift')) {
            $this->line('attendance_logs.office_shift is already there. Nothing changed.');

            return self::SUCCESS;
        }

        $this->line(($dry ? 'Would run: ' : 'Running: ').self::SQL.';');
        if (! $dry) {
            DB::statement(self::SQL);
        }

        $this->info($dry ? 'Dry run finished; nothing was written.' : 'Done.');

        return self::SUCCESS;
    }
}
