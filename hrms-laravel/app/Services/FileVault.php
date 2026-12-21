<?php

namespace App\Services;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/*
 * New in Laravel (B24, no Java equivalent): encrypts uploaded files at rest.
 * Stored file = MAGIC header + Crypt::encryptString(contents) (AES-256-CBC + HMAC, key = APP_KEY).
 * Files without the header are treated as plain, so old files keep working until the
 * hrms:encrypt-files command has converted them. File names and paths do not change.
 */
class FileVault
{
    public const MAGIC = "HRMSENC1\n";

    /** Folders inside the uploads disk that hold personal documents. Media (login image) stays plain. */
    public const PROTECTED_FOLDERS = ['Claim', 'Leave', 'Employees', 'Payroll', 'Payout', 'activities'];

    public static function isProtectedPath(string $relativePath): bool
    {
        $first = strtok(str_replace('\\', '/', ltrim($relativePath, '/\\')), '/');

        return in_array($first, self::PROTECTED_FOLDERS, true);
    }

    /** Saves an upload to the uploads disk, encrypted when the folder is a protected one. */
    public function store(UploadedFile $file, string $directory, string $name): bool
    {
        $path = trim($directory, '/').'/'.$name;
        $contents = file_get_contents($file->getRealPath());

        if ($contents === false) {
            return false;
        }

        if (self::isProtectedPath($path)) {
            $contents = $this->encrypt($contents);
        }

        return Storage::disk('uploads')->put($path, $contents);
    }

    public function encrypt(string $plain): string
    {
        return self::MAGIC.Crypt::encryptString($plain);
    }

    public function isEncrypted(string $stored): bool
    {
        return str_starts_with($stored, self::MAGIC);
    }

    /** Plain contents of a stored file (decrypts only if it carries the header). */
    public function read(string $absolutePath): string
    {
        $stored = file_get_contents($absolutePath);

        if ($stored === false) {
            throw new RuntimeException('Could not read the file.');
        }

        if (! $this->isEncrypted($stored)) {
            return $stored;
        }

        try {
            return Crypt::decryptString(substr($stored, strlen(self::MAGIC)));
        } catch (DecryptException $e) {
            report($e);

            throw new RuntimeException('The file could not be decrypted.');
        }
    }
}
