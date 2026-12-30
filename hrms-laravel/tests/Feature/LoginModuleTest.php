<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Tests\LocalDatabaseTestCase;

class LoginModuleTest extends LocalDatabaseTestCase
{
    private function signIn(User $user, string $password = self::PASSWORD)
    {
        return $this->post('/auth/login', ['email' => $user->email, 'password' => $password]);
    }

    public function test_pages_render(): void
    {
        foreach (['/auth', '/auth.jsp', '/login', '/Auth', '/admin/login'] as $url) {
            $this->get($url)->assertOk();
        }

        $this->get('/auth?view=register&error='.urlencode('<script>x</script>'))
            ->assertOk()
            ->assertSee('data-initial-card="registerCard"', false)
            ->assertSee('data-email-domains="glosev.com"', false)
            ->assertDontSee('<script>x</script>', false);
    }

    public function test_login_upgrades_the_old_hash(): void
    {
        $user = $this->staff();

        $this->signIn($user)->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user, 'web');
        $this->assertStringStartsWith('$2', $user->fresh()->password_hash);
        $this->get('/dashboard')->assertOk()->assertSee('Log Out')->assertSee('Technical')->assertDontSee('Finance Payouts');
    }

    public function test_hash_is_kept_when_rehashing_is_off(): void
    {
        config(['hrms.rehash_passwords' => false]);
        $user = $this->staff();

        $this->signIn($user)->assertRedirect(route('dashboard'));
        $this->assertSame($user->password_hash, $user->fresh()->password_hash);
    }

    public function test_wrong_password_and_disabled_account_fail(): void
    {
        $this->signIn($this->staff(), 'nope')->assertSessionHas('error', 'Invalid credentials or disabled account');
        $this->signIn($this->staff(['account_status' => 'DISABLED']))->assertSessionHas('error', 'Invalid credentials or disabled account');
        $this->assertGuest('web');
    }

    public function test_sixth_attempt_is_blocked_for_a_minute(): void
    {
        $user = $this->staff();

        foreach (range(1, 5) as $i) {
            $this->signIn($user, 'nope');
        }

        $this->signIn($user)->assertSessionHas('error', fn ($m) => str_starts_with($m, 'Too many attempts.'));
        $this->assertGuest('web');

        $this->travel(61)->seconds();
        $this->signIn($user)->assertRedirect(route('dashboard'));
    }

    public function test_redirects_after_login(): void
    {
        $this->signIn($this->staff(['is_onboarded' => 0]))->assertRedirect(route('onboarding.show'));

        $super = $this->staff(['role_id' => 5]);
        $key = $this->connectApp($super);
        $this->signIn($super)->assertRedirect(route('auth.authenticator'));
        $this->post(route('auth.authenticator.confirm'), ['code' => $this->appCode($key)])->assertRedirect(route('admin.dashboard'));
        $this->get('/admin/dashboard')->assertOk()->assertSee('Superadmin Console');
        $this->post('/admin/logout')->assertRedirect(route('admin.login'));
        $this->assertGuest('web');
    }

    public function test_logout_ends_both_logins(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $this->actingAs($this->staff(), 'web');

        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest('web');
        $this->assertGuest('admin');
    }

    /** Changed on request (2026-12-30): one account per browser. An admin sign-in ends the staff login; sign-out ends both. */
    public function test_admin_login_replaces_the_staff_login_and_logout_ends_both(): void
    {
        $admin = $this->admin();
        $this->signIn($this->staff());

        $key = $this->connectApp($admin);
        $this->post('/admin/login', ['username' => $admin->username, 'password' => self::PASSWORD])
            ->assertRedirect(route('admin.authenticator'));
        $this->post(route('admin.authenticator.confirm'), ['code' => $this->appCode($key)])->assertRedirect(route('admin.dashboard'));
        $this->assertGuest('web');
        $this->get('/admin/dashboard')->assertOk()->assertSee('HR Admin Portal')->assertSee('Upload Payslips');

        $this->post('/admin/logout')->assertRedirect(route('admin.login'));
        $this->assertGuest('admin');
        $this->assertGuest('web');
        $this->get('/admin/dashboard')->assertRedirect(route('admin.login'));
    }

    public function test_registration_rules(): void
    {
        $valid = [
            'email' => 'phpunit.new@glosev.com', 'password' => self::PASSWORD, 'confirmPassword' => self::PASSWORD,
            'fullName' => 'New Person', 'roleId' => '1', 'departmentId' => '4', 'employmentType' => 'Permanent',
            'phone' => '0100000000', 'address' => 'Test address',
        ];
        $cases = [
            'Passwords do not match.' => ['confirmPassword' => 'other'],
            'Only @glosev.com emails are allowed.' => ['email' => 'someone@gmail.com'],
            // One password per rule, each breaking only that rule (2026-12-26: 14 characters, 2 numbers, 2 special characters).
            'Password must be at least 14 characters long.' => ['password' => 'Abcdefghi12!@', 'confirmPassword' => 'Abcdefghi12!@'],
            'Password must contain at least one uppercase letter.' => ['password' => 'abcdefghij12!@', 'confirmPassword' => 'abcdefghij12!@'],
            'Password must contain at least one lowercase letter.' => ['password' => 'ABCDEFGHIJ12!@', 'confirmPassword' => 'ABCDEFGHIJ12!@'],
            'Password must contain at least 2 numbers (0–9).' => ['password' => 'Abcdefghijk1!@', 'confirmPassword' => 'Abcdefghijk1!@'],
            'Password must contain at least 2 special characters (!@#$%...).' => ['password' => 'Abcdefghijk12!', 'confirmPassword' => 'Abcdefghijk12!'],
            'Invalid role selection. Please choose Staff or Supervisor.' => ['roleId' => '3'],
            'Intern duration must be between 2 and 6 months.' => ['employmentType' => 'Intern', 'internDuration' => '7'],
        ];

        foreach ($cases as $message => $change) {
            $this->post('/auth/register', $change + $valid)->assertSessionHas('error', $message);
        }

        $this->assertDatabaseMissing('users', ['email' => $valid['email']]);
    }

    /** 28 Dec 2026, on request: glosev.com and gmail.com unless .env says otherwise. */
    public function test_glosev_and_gmail_may_register_and_others_not(): void
    {
        $before = [$_ENV['ALLOWED_EMAIL_DOMAINS'] ?? null, $_SERVER['ALLOWED_EMAIL_DOMAINS'] ?? null];
        unset($_ENV['ALLOWED_EMAIL_DOMAINS'], $_SERVER['ALLOWED_EMAIL_DOMAINS']);
        config(['hrms.allowed_email_domains' => (require config_path('hrms.php'))['allowed_email_domains']]);
        [$_ENV['ALLOWED_EMAIL_DOMAINS'], $_SERVER['ALLOWED_EMAIL_DOMAINS']] = $before;

        $form = ['password' => self::PASSWORD, 'confirmPassword' => self::PASSWORD, 'fullName' => 'New Person', 'roleId' => '1', 'departmentId' => '4',
            'employmentType' => 'Permanent', 'phone' => '0100000000', 'address' => 'Test address'];
        foreach (['phpunit.new@glosev.com', 'phpunit.new@gmail.com'] as $email) {
            $this->post('/auth/register', ['email' => $email] + $form)->assertSessionMissing('error');
            $this->assertDatabaseHas('users', ['email' => $email]);
            $this->app['auth']->forgetGuards();
        }
        foreach (['phpunit.new@yahoo.com', 'phpunit.new@notgmail.com', 'phpunit.new@gmail.com.evil.test'] as $email) {
            $this->post('/auth/register', ['email' => $email] + $form)->assertSessionHas('error', 'Only @glosev.com or @gmail.com emails are allowed.');
            $this->assertDatabaseMissing('users', ['email' => $email]);
        }
        $this->get('/auth?view=register')->assertOk()->assertSee('data-email-domains="glosev.com,gmail.com"', false);
    }

    public function test_the_register_form_lists_every_password_rule(): void
    {
        $page = $this->get('/auth?view=register')->assertOk()->assertSee('At least 14 characters');

        foreach (['length', 'uppercase', 'lowercase', 'number', 'special', 'notCommon'] as $rule) {
            $page->assertSee('id="pwCheck-'.$rule.'"', false);
        }
    }

    /** The rule is for new passwords: staff who still have a shorter one can sign in. */
    public function test_an_existing_shorter_password_still_signs_in(): void
    {
        $user = $this->staff(['password_hash' => base64_encode(hash('sha256', 'Abcdef1!x', true))]);

        $this->signIn($user, 'Abcdef1!x')->assertRedirect(route('dashboard'));
    }

    public function test_register_then_activate(): void
    {
        $email = 'phpunit.new@glosev.com';

        $this->post('/auth/register', [
            'email' => $email, 'password' => self::PASSWORD, 'confirmPassword' => self::PASSWORD,
            'fullName' => 'New Person', 'roleId' => '1', 'departmentId' => '4', 'employmentType' => 'Permanent',
            'phone' => '0100000000', 'address' => 'Test address',
        ])->assertSessionHas('message', 'Registration submitted. After the Super Admin approves it, an activation link will be sent to your email.');

        $user = User::where('email', $email)->firstOrFail();
        $this->assertSame('DISABLED', $user->account_status);
        $this->assertSame(10001, (int) $user->manager_id); // the Technical department's supervisor
        $this->assertSame(User::AWAITING_APPROVAL, $user->activation_code);
        Mail::assertNothingSent(); // no link before the approval

        $this->assertNull(app(\App\Services\UserRegistrationService::class)->approve($user->id));
        $this->activateWithApp($user)->assertSessionHas('message', 'Account activated successfully. You may now log in.');
        $this->assertSame('ENABLED', $user->fresh()->account_status);
        $this->assertNull($user->fresh()->activation_code);
    }

    public function test_files_need_login_and_cannot_leave_the_folder(): void
    {
        $this->get('/Upload/Employees/10008/CV_document.pdf')->assertRedirect(route('login'));

        $this->actingAs($this->staff(['role_id' => 3]), 'web'); // Employees files: HR, Superadmin, owner

        foreach (['/Upload/Employees/10008/CV_document.pdf', '/uploads/Employees/10008/CV_document.pdf',
            '/Employees/10008/CV_document.pdf', '/claim/Upload/Employees/10008/CV_document.pdf'] as $url) {
            $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        }

        $this->get('/uploads/..%2F..%2F..%2F..%2F.env')->assertNotFound();
        $this->get('/uploads/nothing.pdf')->assertNotFound();
    }

    public function test_admin_can_open_files(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $this->get('/Upload/Employees/10008/CV_document.pdf')->assertOk();
    }
}
