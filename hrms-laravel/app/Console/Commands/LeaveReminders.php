<?php

namespace App\Console\Commands;

use App\Services\ApprovalReminderService;
use App\Services\CashAdvanceService;
use App\Services\LeaveSweepService;
use Illuminate\Console\Command;

// Replaces: the daily 8:00 job of hrms-java/.../util/ReminderScheduler.java
class LeaveReminders extends Command
{
    protected $signature = 'hrms:leave-reminders';

    protected $description = 'Daily approval reminders, medical leave checks and cash advance checks';

    public function handle(ApprovalReminderService $reminders, LeaveSweepService $sweep, CashAdvanceService $advances): int
    {
        $reminders->run();
        $sweep->medicalLeaveChecks();
        $advances->run();
        $this->info('Daily reminders done.');

        return self::SUCCESS;
    }
}
