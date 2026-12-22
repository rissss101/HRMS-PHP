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

        // The admin approvals page shows a clean address: actions keep the category/status in the session and flash the message.
        // assertLanding(['category' => …, 'status' => …, 'error' => …, 'success' => …]) checks exactly that.
        \Illuminate\Testing\TestResponse::macro('assertLanding', function (array $expected) {
            $location = (string) $this->headers->get('Location');
            $path = parse_url($location, PHP_URL_PATH);
            \PHPUnit\Framework\Assert::assertContains($path, ['/admin/audit-amendments', '/admin/approvals'], "Redirected to $location");
            \PHPUnit\Framework\Assert::assertNull(parse_url($location, PHP_URL_QUERY), "The address still carries a query: $location");
            $role = $path === '/admin/audit-amendments' ? 'super' : 'hr';
            \PHPUnit\Framework\Assert::assertSame(
                ['category' => $expected['category'] ?? null, 'status' => $expected['status'] ?? null],
                session('admin_approvals_view.'.$role));
            foreach (['error' => 'adminError', 'success' => 'adminSuccess'] as $key => $flash) {
                \PHPUnit\Framework\Assert::assertSame($expected[$key] ?? null, session($flash), "Flashed $flash");
            }

            return $this;
        });
        // assertLandingContains('error=Only%20Superadmin'): the old "address contains" check, now read from the flashed message.
        \Illuminate\Testing\TestResponse::macro('assertLandingContains', function (string $fragment) {
            $location = (string) $this->headers->get('Location');
            \PHPUnit\Framework\Assert::assertContains(parse_url($location, PHP_URL_PATH), ['/admin/audit-amendments', '/admin/approvals'], "Redirected to $location");
            \PHPUnit\Framework\Assert::assertNull(parse_url($location, PHP_URL_QUERY), "The address still carries a query: $location");
            [$key, $value] = array_pad(explode('=', $fragment, 2), 2, '');
            $flash = match ($key) { 'error' => 'adminError', 'success' => 'adminSuccess', default => null };
            if ($flash === null) { // a fragment of the message itself, e.g. 'Reason%20for%20Amendment'
                $message = (string) (session('adminError') ?? session('adminSuccess'));
                \PHPUnit\Framework\Assert::assertStringContainsString(rawurldecode($fragment), $message);

                return $this;
            }
            \PHPUnit\Framework\Assert::assertNotNull(session($flash), "No $flash was flashed");
            \PHPUnit\Framework\Assert::assertStringContainsString(rawurldecode($value), (string) session($flash));

            return $this;
        });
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
