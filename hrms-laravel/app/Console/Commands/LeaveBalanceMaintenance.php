<?php

namespace App\Console\Commands;

use App\Services\LeaveBalanceService;
use Illuminate\Console\Command;

// Replaces: runLeaveBalanceMaintenance() of hrms-java/.../util/ReminderScheduler.java
class LeaveBalanceMaintenance extends Command
{
    protected $signature = 'hrms:leave-balance-maintenance';

    protected $description = 'Carry annual leave forward when it is due and recalculate the used days of this year';

    public function handle(LeaveBalanceService $balances): int
    {
        if ($result = $balances->carryForwardIfDue()) {
            $this->info("Carry-forward {$result['year']}: {$result['created']} created, {$result['updated']} updated, {$result['unchanged']} unchanged");
        }
        $this->info('Balances corrected: '.$balances->reconcileYear((int) today()->year));

        return self::SUCCESS;
    }
}
