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

    /**
     * Whoever decides (ApproverRules, 22 Dec 2026): the manager; for staff with no supervisor the CEO; then the HR Admins
     * (several addresses are separated by commas). Java's step "the department's supervisor" is gone: that person could not
     * decide the request, so the e-mail went to someone who had nothing to act on.
     */
    public function approverEmail(int $applicantUserId, ?int $managerId): string
    {
        if ($managerId > 0 && ($email = $this->userEmail($managerId))) {
            return $email;
        }
        $approver = app(ApproverRules::class)->approverUserId($applicantUserId);
        if ($approver !== null && ($email = $this->userEmail($approver))) {
            return $email;
        }

        // B20: the CEO tier, or nobody to send it to: the HR Admins, who approve CEO requests.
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
