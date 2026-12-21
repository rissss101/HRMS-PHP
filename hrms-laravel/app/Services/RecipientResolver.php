<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

// Replaces: the resolve*Email methods of hrms-java/.../util/EmailUtility.java
class RecipientResolver
{
    private const FALLBACK = 'hr@glosev.com';

    public function userEmail(int $userId): ?string
    {
        return $userId > 0 ? $this->email(DB::table('users')->where('id', $userId)->value('email')) : null;
    }

    /** Manager, then department supervisor, then the HR Admins (several addresses are separated by commas). */
    public function approverEmail(int $applicantUserId, ?int $managerId): string
    {
        if ($managerId > 0 && ($email = $this->userEmail($managerId))) {
            return $email;
        }

        $queries = [
            fn () => DB::selectOne('SELECT m.email FROM users u JOIN users m ON u.manager_id = m.id WHERE u.id = ?', [$applicantUserId]),
            fn () => DB::selectOne(
                'SELECT email FROM users WHERE department_id = (SELECT department_id FROM users WHERE id = ?) AND role_id = 2 AND id != ? LIMIT 1',
                [$applicantUserId, $applicantUserId]
            ),
        ];

        foreach ($queries as $query) {
            if ($email = $this->email($query()?->email)) {
                return $email;
            }
        }

        // B20: with no upper management the request goes to the HR Admins, who also approve CEO requests.
        $admins = DB::table('super_admins')->where('admin_role', 'HR Admin')->orderBy('id')->pluck('email')
            ->map(fn ($email) => $this->email($email))->filter()->unique()->values();

        return $admins->isNotEmpty() ? $admins->implode(', ') : self::FALLBACK;
    }

    public function hrEmail(): string
    {
        return $this->email(DB::table('users')->where('role_id', 3)->value('email')) ?? self::FALLBACK;
    }

    private function email(?string $value): ?string
    {
        return trim((string) $value) !== '' ? trim($value) : null;
    }
}
