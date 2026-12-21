<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

/*
 * B24: bank account, KWSP, SOCSO and tax numbers are stored encrypted (Laravel AES-256 with APP_KEY).
 * Widens the columns to TEXT (approved for the Laravel database only) and encrypts the existing values.
 * Safe to run again: values that already decrypt are skipped. Prints counts, never the numbers.
 */
class EncryptFinancialData extends Command
{
    protected $signature = 'hrms:encrypt-financial-data {--dry-run : Count what would change without writing} {--no-backup : Do not write the backup file}';

    protected $description = 'Encrypt bank account, KWSP, SOCSO and tax numbers in the Laravel database';

    /** table => columns */
    private const COLUMNS = [
        'users' => ['account_number', 'kwsp_number', 'socso_number', 'tax_number'],
        'bank_change_requests' => ['account_number'],
        'statutory_change_requests' => ['kwsp_number', 'socso_number', 'tax_number'],
    ];

    public function handle(): int
    {
        if (blank(config('app.key'))) {
            $this->error('APP_KEY is empty; nothing can be encrypted safely.');

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        $this->info('Database: '.DB::connection()->getDatabaseName().($dry ? ' (dry run)' : ''));

        if (! $dry && ! $this->option('no-backup')) {
            $this->backup();
        }

        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                $this->widen($table, $column, $dry);
            }
        }

        foreach (self::COLUMNS as $table => $columns) {
            $this->encrypt($table, $columns, $dry);
        }

        $this->warn('Keep a safe copy of APP_KEY: without it these numbers cannot be read.');

        return self::SUCCESS;
    }

    /** The plain values, as JSON in storage/app/private/backups (delete it once you have checked the result). */
    private function backup(): void
    {
        $data = [];
        foreach (self::COLUMNS as $table => $columns) {
            $data[$table] = DB::table($table)->select(['id', ...$columns])->get();
        }

        $path = storage_path('app/private/backups/financial-before-encryption-'.date('Ymd-His').'.json');
        @mkdir(dirname($path), 0700, true);
        file_put_contents($path, json_encode($data));
        $this->line('Backup written to '.$path);
    }

    private function widen(string $table, string $column, bool $dry): void
    {
        $info = DB::selectOne(
            'SELECT DATA_TYPE AS type, COLUMN_COMMENT AS comment FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        );

        if ($info === null || strtolower($info->type) === 'text') {
            return;
        }
        $this->line("Widening $table.$column to TEXT");

        if (! $dry) {
            DB::statement("ALTER TABLE `$table` MODIFY `$column` TEXT NULL DEFAULT NULL COMMENT ".DB::getPdo()->quote($info->comment));
        }
    }

    private function encrypt(string $table, array $columns, bool $dry): void
    {
        $changed = 0;
        $skipped = 0;

        foreach (DB::table($table)->select(['id', ...$columns])->orderBy('id')->get() as $row) {
            $values = [];

            foreach ($columns as $column) {
                $value = $row->$column;

                if ($value === null || $value === '') {
                    continue;
                }
                if ($this->isEncrypted($value)) {
                    $skipped++;

                    continue;
                }
                $values[$column] = $dry ? $value : Crypt::encryptString($value);
            }

            if ($values !== []) {
                $changed += count($values);
                $dry || DB::table($table)->where('id', $row->id)->update($values);
            }
        }

        $this->line("$table: ".$changed.($dry ? ' value(s) would be encrypted' : ' value(s) encrypted').", $skipped already encrypted");
    }

    private function isEncrypted(string $value): bool
    {
        try {
            Crypt::decryptString($value);

            return true;
        } catch (DecryptException) {
            return false;
        } catch (Throwable) {
            return false;
        }
    }
}
