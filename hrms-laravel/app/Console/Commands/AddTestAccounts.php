<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Local development only: inserts HR and CEO test accounts. Never changes existing rows.
class AddTestAccounts extends Command
{
    protected $signature = 'hrms:test-accounts';

    protected $description = 'Add HR and CEO test accounts to the local development database';

    public function handle(): int
    {
        if (! app()->environment('local') || DB::connection()->getDatabaseName() !== 'hrms_db_laravel') {
            $this->error('Refused: this command only runs with APP_ENV=local against hrms_db_laravel.');

            return self::FAILURE;
        }

        $password = 'Test-'.Str::random(10).'7!';
        $legacyHash = base64_encode(hash('sha256', $password, true)); // the format existing staff have
        $added = [];

        foreach ([['test.ceo@glosev.com', 'Test CEO', 6, 6], ['test.hr@glosev.com', 'Test HR', 3, 1]] as [$email, $name, $roleId, $departmentId]) {
            if (DB::table('users')->where('email', $email)->exists()) {
                continue;
            }

            DB::table('users')->insert([
                'email' => $email,
                'password_hash' => $legacyHash,
                'full_name' => $name,
                'phone_number' => '0100000000',
                'address' => 'Local test account',
                'role_id' => $roleId,
                'department_id' => $departmentId,
                'employment_type' => 'Permanent',
                'hire_date' => now()->toDateString(),
                'is_onboarded' => 1,
                'account_status' => 'ENABLED',
                'manager_id' => $roleId === 6 ? null : DB::table('users')->where('email', 'test.ceo@glosev.com')->value('id'),
            ]);
            $added[] = $email;
        }

        if (! DB::table('super_admins')->where('username', 'test_hradmin')->exists()) {
            DB::table('super_admins')->insert([
                'username' => 'test_hradmin',
                'password_hash' => password_hash($password, PASSWORD_BCRYPT),
                'email' => 'test.hradmin@glosev.com',
                'admin_role' => 'HR Admin',
            ]);
            $added[] = 'test_hradmin (admin portal)';
        }

        if (! $added) {
            $this->info('The test accounts already exist. Nothing changed.');

            return self::SUCCESS;
        }

        $this->info('Added: '.implode(', ', $added));
        $this->info('Password for the accounts just added: '.$password);

        return self::SUCCESS;
    }
}
