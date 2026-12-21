<?php

namespace App\Console\Commands;

use App\Services\FileVault;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/*
 * B24: encrypts the files already in the uploads folder (Claim, Leave, Employees, Payroll, Payout).
 * New uploads are encrypted automatically. Safe to run again: files with the header are skipped.
 * Names and paths do not change, so the paths stored in the database keep working.
 */
class EncryptUploadedFiles extends Command
{
    protected $signature = 'hrms:encrypt-files {--dry-run : Count what would change without writing} {--no-backup : Do not copy the plain files first}';

    protected $description = 'Encrypt personal documents already stored in the uploads folder';

    public function handle(FileVault $vault): int
    {
        if (blank(config('app.key'))) {
            $this->error('APP_KEY is empty; nothing can be encrypted safely.');

            return self::FAILURE;
        }

        $root = realpath(Storage::disk('uploads')->path(''));

        if ($root === false) {
            $this->error('The uploads folder does not exist.');

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        $todo = [];
        $already = 0;

        foreach (FileVault::PROTECTED_FOLDERS as $folder) {
            if (! is_dir($root.'/'.$folder)) {
                continue;
            }

            foreach (File::allFiles($root.'/'.$folder, true) as $item) {
                $path = $item->getRealPath();
                $handle = fopen($path, 'rb');
                $head = $handle ? fread($handle, strlen(FileVault::MAGIC)) : '';
                $handle && fclose($handle);

                if ($head === FileVault::MAGIC) {
                    $already++;
                } else {
                    $todo[] = $path;
                }
            }
        }

        $this->info(($dry ? '(dry run) ' : '').count($todo).' file(s) to encrypt, '.$already.' already encrypted.');

        if ($dry || $todo === []) {
            return self::SUCCESS;
        }

        if (! $this->option('no-backup')) {
            $backup = storage_path('app/private/backups/uploads-before-encryption-'.date('Ymd-His'));

            foreach ($todo as $path) {
                $target = $backup.substr($path, strlen($root));
                File::ensureDirectoryExists(dirname($target));
                File::copy($path, $target);
            }

            $this->warn('Plain copies saved in '.$backup.' - delete them once you have checked the files open.');
        }

        $done = 0;

        foreach ($todo as $path) {
            $plain = file_get_contents($path);

            if ($plain !== false && file_put_contents($path, $vault->encrypt($plain)) !== false) {
                $done++;
            } else {
                $this->error('Could not encrypt '.substr($path, strlen($root) + 1));
            }
        }

        $this->info($done.' file(s) encrypted.');

        return $done === count($todo) ? self::SUCCESS : self::FAILURE;
    }
}
