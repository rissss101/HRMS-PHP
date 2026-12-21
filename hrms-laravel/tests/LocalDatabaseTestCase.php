<?php

namespace Tests;

use App\Models\SuperAdmin;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Runs against the local MySQL copy (the schema has no migrations). Every test is
 * wrapped in a transaction that is rolled back.
 */
abstract class LocalDatabaseTestCase extends TestCase
{
    protected const PASSWORD = 'Abcdef1!x';

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'mysql', 'database.connections.mysql.database' => 'hrms_db_laravel']);
        DB::purge();
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        Mail::fake();
        config(['hrms.rehash_passwords' => true, 'hrms.allowed_email_domains' => ['glosev.com']]);
    }

    protected function staff(array $overrides = []): User
    {
        $email = 'phpunit.'.uniqid().'@glosev.com';
        foreach (['account_number', 'kwsp_number', 'socso_number', 'tax_number'] as $column) {
            if (isset($overrides[$column])) {
                $overrides[$column] = \Illuminate\Support\Facades\Crypt::encryptString($overrides[$column]); // B24
            }
        }
        DB::table('users')->insert($overrides + [
            'email' => $email,
            'password_hash' => base64_encode(hash('sha256', self::PASSWORD, true)),
            'full_name' => 'Php Unit',
            'phone_number' => '0100000000',
            'address' => 'Test address',
            'role_id' => 1,
            'department_id' => 4,
            'is_onboarded' => 1,
            'account_status' => 'ENABLED',
        ]);

        return User::where('email', $email)->firstOrFail();
    }

    protected function admin(string $role = 'HR Admin'): SuperAdmin
    {
        $name = 'phpunit_'.uniqid();
        DB::table('super_admins')->insert([
            'username' => $name, 'password_hash' => password_hash(self::PASSWORD, PASSWORD_BCRYPT),
            'email' => $name.'@glosev.com', 'admin_role' => $role,
        ]);

        return SuperAdmin::where('username', $name)->firstOrFail();
    }

}
