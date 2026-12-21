<?php

namespace App\Services;

use Illuminate\Support\Facades\Hash;

// Replaces: hrms-java/.../util/PasswordUtil.java
class PasswordService
{
    /** Accepts bcrypt and the old unsalted SHA-256/Base64 format. */
    public function check(string $password, string $storedHash): bool
    {
        if ($this->isBcrypt($storedHash)) {
            return password_verify($password, $storedHash);
        }

        return hash_equals($storedHash, $this->legacyHash($password));
    }

    /** The hash to store for a new password. */
    public function make(string $password): string
    {
        return config('hrms.rehash_passwords') ? Hash::make($password) : $this->legacyHash($password);
    }

    public function shouldUpgrade(string $storedHash): bool
    {
        return config('hrms.rehash_passwords') && ! $this->isBcrypt($storedHash);
    }

    private function isBcrypt(string $hash): bool
    {
        return str_starts_with($hash, '$2');
    }

    private function legacyHash(string $password): string
    {
        return base64_encode(hash('sha256', $password, true));
    }
}
