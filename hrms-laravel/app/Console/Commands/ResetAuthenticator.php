<?php

namespace App\Console\Commands;

use App\Models\SuperAdmin;
use App\Services\AuthenticatorService;
use Illuminate\Console\Command;

/*
 * New (26 Dec 2026), no Java original: for an admin portal account whose phone is lost. Those accounts have no page of their
 * own (staff have the "Reset authenticator" button in User Management), and a locked-out Superadmin could not open one.
 */
class ResetAuthenticator extends Command
{
    protected $signature = 'hrms:reset-authenticator {username : Username of the admin portal account}';

    protected $description = 'Let an admin portal account set up a new authenticator app at its next sign-in';

    public function handle(AuthenticatorService $authenticators): int
    {
        $username = (string) $this->argument('username');
        $admin = SuperAdmin::where('username', $username)->first();

        if ($admin === null) {
            $this->error('There is no admin portal account with the username "'.$username.'".');

            return self::FAILURE;
        }

        $this->info($authenticators->reset($admin, 'COMMAND LINE')
            ? 'Done. '.$username.' scans a new QR code at the next sign-in.'
            : $username.' has no authenticator app yet. Nothing changed.');

        return self::SUCCESS;
    }
}
