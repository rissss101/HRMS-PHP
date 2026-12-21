<?php

namespace App\Console\Commands;

use App\Services\LeaveSweepService;
use Illuminate\Console\Command;

// Replaces: the hourly job of hrms-java/.../util/ReminderScheduler.java
class MedicalLeaveChecks extends Command
{
    protected $signature = 'hrms:medical-leave-checks';

    protected $description = 'MC slip reminder after 24 hours, conversion after 48 hours, complete past approved leave';

    public function handle(LeaveSweepService $sweep): int
    {
        $sweep->medicalLeaveChecks();
        $this->info('Medical leave checks done.');

        return self::SUCCESS;
    }
}
