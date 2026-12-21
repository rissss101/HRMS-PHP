<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\User;
use Carbon\Carbon;

/*
 * Replaces: hrms-java/.../service/ReminderService.java
 *  - Asset handover: no assets 7 days after the hire date; repeats every 7 days.
 *  - Statutory details: a number missing 90 days after the hire date; repeats every 30 days.
 */
class ReminderService
{
    public function __construct(
        private NotificationService $notifications,
        private EmailService $email,
    ) {}

    /** Java starts a background thread; here it runs after the response has been sent. */
    public function checkLater(int $userId): void
    {
        dispatch(fn () => app(self::class)->run($userId))->afterResponse();
    }

    public function run(int $userId): void
    {
        $user = User::find($userId);

        if (! $user) {
            return;
        }

        $today = Carbon::today();
        $hireDate = Carbon::parse($user->hire_date ?? $user->created_at ?? $today)->startOfDay();
        $days = (int) $hireDate->diffInDays($today);
        $data = ['name' => $user->full_name ?? 'Employee', 'hireDate' => $hireDate->toDateString(), 'days' => $days];

        if ($days >= 7 && ! Asset::where('user_id', $userId)->exists() && $this->isDue($userId, 'ASSET_REMINDER', 7)) {
            $title = 'Action Required: Complete Your Asset Handover';
            $this->notifications->create($userId, 'ASSET_REMINDER', $title,
                'Please record your company-issued hardware assets in your HRMS profile.');
            $this->email->send($user->email, $title, view('mail.asset-reminder', $data + [
                'link' => $this->email->url('profile'),
            ])->render());
        }

        $missing = [
            'missingKwsp' => trim((string) $user->kwsp_number) === '',
            'missingSocso' => trim((string) $user->socso_number) === '',
            'missingTax' => trim((string) $user->tax_number) === '',
        ];

        if ($days >= 90 && in_array(true, $missing, true) && $this->isDue($userId, 'STATUTORY_REMINDER', 30)) {
            $this->notifications->create($userId, 'STATUTORY_REMINDER', 'Action Required: Complete Your Statutory Details',
                'Please complete your Statutory Information (EPF, SOCSO, and LHDN Tax Number) in your HRMS profile.');
            $this->email->send($user->email, 'Action Required: Complete Your Statutory Details (EPF, SOCSO, Tax Number)',
                view('mail.statutory-reminder', $data + $missing + ['link' => $this->email->url('profile')])->render());
        }
    }

    /** True when this reminder was never sent, or last sent at least $days calendar days ago. */
    private function isDue(int $userId, string $type, int $days): bool
    {
        $lastSent = $this->notifications->lastOfType($userId, $type)?->last_sent_at;

        return $lastSent === null || Carbon::parse($lastSent)->startOfDay()->diffInDays(Carbon::today()) >= $days;
    }
}
