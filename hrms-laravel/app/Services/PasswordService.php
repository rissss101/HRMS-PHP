<?php

namespace App\Services;

use Illuminate\Support\Facades\Hash;

// Replaces: hrms-java/.../util/PasswordUtil.java
class PasswordService
{
    /** Mirrors COMMON_PASSWORDS in public/assets/js/auth.js. */
    private const BLACKLIST = [
        'password', 'password1', 'password12', 'password123',
        'admin', 'admin123', 'admin1234',
        'qwerty', 'qwert', 'qwerty123',
        '123456', '1234567', '12345678', '123456789',
        'letmein', 'welcome', 'iloveyou', 'monkey',
        'dragon', 'master', 'sunshine', 'princess',
        'glosev', 'glosev123', 'hrms', 'hrms123',
    ];

    /**
     * The rules for a new password: at registration, at reset and on the admin's My Profile. Null when it is good enough,
     * otherwise the message. Changed on request (2026-12-26): Java asked for 8 characters with one number and one special
     * character. Signing in does not check them, so existing passwords keep working. Mirrored by pwChecks in
     * public/assets/js/auth.js.
     */
    public static function ruleError(string $password): ?string
    {
        return match (true) {
            mb_strlen($password) < 14 => 'Password must be at least 14 characters long.',
            ! preg_match('/[A-Z]/', $password) => 'Password must contain at least one uppercase letter.',
            ! preg_match('/[a-z]/', $password) => 'Password must contain at least one lowercase letter.',
            preg_match_all('/[0-9]/', $password) < 2 => 'Password must contain at least 2 numbers (0–9).',
            preg_match_all('/[!@#$%^&*()\-_=+\[\]{};\':",.\/<>?\\\\|`~]/', $password) < 2 => 'Password must contain at least 2 special characters (!@#$%...).',
            in_array(strtolower($password), self::BLACKLIST, true) => 'This password is too common. Please choose a stronger one.',
            default => null,
        };
    }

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
