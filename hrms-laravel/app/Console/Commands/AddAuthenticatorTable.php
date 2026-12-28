<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/*
 * New requirement (26 Dec 2026), no Java original: signing in needs a code from an authenticator app.
 * Creates one new table, authenticators (see App\Services\AuthenticatorService). Approved by the user for the Laravel
 * database. No existing table or row is changed. Safe to run again: a table that is already there is left alone.
 */
class AddAuthenticatorTable extends Command
{
    protected $signature = 'hrms:add-authenticator-table {--dry-run : Show the SQL without running it}';

    protected $description = 'Create the table that holds the authenticator app keys';

    private const SQL = <<<'SQL'
        CREATE TABLE authenticators (
            id INT NOT NULL AUTO_INCREMENT,
            user_id INT NULL COMMENT 'staff account',
            super_admin_id INT NULL COMMENT 'admin portal account',
            secret TEXT NULL COMMENT 'key shared with the app, encrypted with APP_KEY',
            confirmed_at TIMESTAMP NULL DEFAULT NULL COMMENT 'NULL: the app must be set up at the next sign-in',
            last_used_step INT NULL COMMENT 'time step of the last accepted code, so a code works once',
            created_at TIMESTAMP NULL DEFAULT NULL,
            updated_at TIMESTAMP NULL DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_authenticators_user (user_id),
            UNIQUE KEY uq_authenticators_super_admin (super_admin_id),
            CONSTRAINT fk_authenticators_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
            CONSTRAINT fk_authenticators_super_admin FOREIGN KEY (super_admin_id) REFERENCES super_admins (id) ON DELETE CASCADE
        ) ENGINE=InnoDB
        SQL;

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $database = DB::connection()->getDatabaseName();
        $this->info('Database: '.$database.($dry ? ' (dry run)' : ''));

        $exists = DB::selectOne(
            "SELECT 1 AS found FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'authenticators'",
            [$database]
        ) !== null;

        if ($exists) {
            $this->line('The table authenticators already exists. Nothing changed.');

            return self::SUCCESS;
        }

        $this->line(($dry ? 'Would run: ' : 'Running: ').self::SQL);
        if (! $dry) {
            DB::statement(self::SQL);
        }

        $this->info($dry ? 'Dry run finished; nothing was written.' : 'Done.');

        return self::SUCCESS;
    }
}
