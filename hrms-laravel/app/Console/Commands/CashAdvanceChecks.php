<?php

namespace App\Console\Commands;

use App\Services\CashAdvanceService;
use Illuminate\Console\Command;

// Replaces: hrms-java/.../util/CashAdvanceScheduler.java
class CashAdvanceChecks extends Command
{
    protected $signature = 'hrms:cash-advance-checks';

    protected $description = 'Finance transfer alert and missing receipt escalation for cash advances';

    public function handle(CashAdvanceService $advances): int
    {
        $advances->run();
        $this->info('Cash advance checks done.');

        return self::SUCCESS;
    }
}
