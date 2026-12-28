<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\UserRegistrationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\LocalDatabaseTestCase;

/** 2026-12-21: a registration needs the Superadmin's approval before the activation link is sent; one CEO; no HOD means the CEO. */
class RegistrationApprovalTest extends LocalDatabaseTestCase
{
    private function register(array $change = []): User
    {
        $email = 'phpunit.'.uniqid().'@glosev.com';
        $this->post('/auth/register', $change + [
            'email' => $email, 'password' => self::PASSWORD, 'confirmPassword' => self::PASSWORD,
            'fullName' => 'Waiting Person', 'roleId' => '1', 'departmentId' => '4', 'employmentType' => 'Permanent',
            'phone' => '0100000000', 'address' => 'Test address',
        ])->assertSessionHas('message');

        return User::where('email', $email)->firstOrFail();
    }

    private function approve(User $user)
    {
        return $this->actingAs($this->admin('Superadmin'), 'admin')
            ->post(route('admin.users.approve'), ['userId' => (string) $user->id, 'returnUrl' => route('admin.users.index')]);
    }

    /** An empty department, so the result does not depend on the local rows. */
    private function department(): int
    {
        return DB::table('departments')->insertGetId(['name' => 'Php Unit Department '.uniqid()]);
    }

    private function onlyCeo(): User
    {
        DB::table('users')->update(['account_status' => 'DISABLED']);

        return $this->staff(['role_id' => 6, 'department_id' => 6, 'manager_id' => null]);
    }

    public function test_the_link_is_mailed_only_after_approval(): void
    {
        $this->withoutSavedAdminEmails(); // the admins' own notice is covered by AdminNotificationsTest
        config(['mail.default' => 'array']);
        Mail::swap(new \Illuminate\Mail\MailManager($this->app));
        $sent = fn () => Mail::mailer('array')->getSymfonyTransport()->messages();

        $user = $this->register();
        $this->assertCount(0, $sent());

        $this->approve($user)->assertRedirectContains('/admin/users?success=Registration%20approved');
        $this->assertCount(1, $sent());
        $mail = $sent()->first()->getOriginalMessage();
        $this->assertSame($user->email, $mail->getTo()[0]->getAddress());
        $this->assertStringContainsString($user->email, $mail->getHtmlBody()); // says which account it is for
        $this->assertStringNotContainsString($user->fresh()->activation_code, $mail->getHtmlBody());
        $this->assertSame(1, preg_match('/href="([^"]*\/auth\/activate\/[^"]*)"/', $mail->getHtmlBody(), $match));
        $link = html_entity_decode($match[1]);
        $this->assertStringStartsWith(rtrim(config('app.url'), '/').'/auth/activate/'.$user->id.'?', $link);

        // The link opens the QR code for this account, and the first code of the app activates it.
        $key = $this->scan($this->get($link)->assertSee('data-initial-card="authenticatorCard"', false)->assertSee($user->email));
        $this->post($link, ['code' => $this->appCode($key)])->assertRedirect(route('login'))
            ->assertSessionHas('message', 'Account activated successfully. You may now log in.');
        $this->assertCount(2, $sent()); // "Registration Successful"

        $this->app['auth']->forgetGuards();
        $this->post('/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertRedirect(route('auth.authenticator'));
        $this->assertGuest('web');
        $this->post(route('auth.authenticator.confirm'), ['code' => $this->appCode($key, 1)])->assertRedirect(route('onboarding.show'));
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_an_unapproved_registration_cannot_get_in(): void
    {
        $user = $this->register();

        $this->post('/auth/activate/'.$user->id, ['code' => '000000'])->assertSessionHas('error', UserRegistrationService::INVALID_LINK);
        $this->get('/auth/activate/'.$user->id)->assertSessionHas('error', UserRegistrationService::INVALID_LINK);
        $this->post('/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertSessionHas('error', 'Invalid credentials or disabled account');

        // The enable buttons do not skip the approval or the activation.
        $super = $this->admin('Superadmin');
        $this->actingAs($super, 'admin')->post(route('admin.users.toggle'), ['userId' => (string) $user->id, 'status' => 'ACTIVE'])
            ->assertRedirectContains('error=This%20registration%20is%20not%20activated%20yet');
        $this->actingAs($super, 'admin')->post(route('admin.users.status'), ['userId' => (string) $user->id, 'status' => 'ACTIVE'])
            ->assertRedirectContains('error=This%20registration%20is%20not%20activated%20yet');
        $this->assertSame('DISABLED', $user->fresh()->account_status);
    }

    public function test_only_the_superadmin_approves(): void
    {
        $user = $this->register();
        $send = fn () => $this->post(route('admin.users.approve'), ['userId' => (string) $user->id]);

        $send()->assertRedirect();
        $this->actingAs($this->staff(['role_id' => 6]), 'web');
        $send()->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin('HR Admin'), 'admin');
        $send()->assertForbidden();

        $this->assertSame(User::AWAITING_APPROVAL, $user->fresh()->activation_code);
    }

    public function test_pages_show_the_waiting_registration(): void
    {
        $user = $this->register(['fullName' => 'Zzz Waiting']);
        $waiting = app(\App\Services\AdminService::class)->pendingActivations();
        $this->assertGreaterThan(0, $waiting);

        // HR Admin sees the status but cannot approve, and has no Activations page (2026-12-22).
        $this->actingAs($this->admin('HR Admin'), 'admin')->get(route('admin.users.index'))->assertOk()
            ->assertSee('Awaiting approval')->assertDontSee(route('admin.users.approve'));
        $this->get(route('admin.activations'))->assertRedirect(route('admin.dashboard', ['error' => 'Only Superadmin can review new registrations.']));

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin('Superadmin'), 'admin');
        // Users page: a status badge and a Review link to the Activations page, where the approval happens.
        $this->get(route('admin.users.index'))->assertOk()->assertSee('Awaiting approval')->assertSee(route('admin.activations'))
            ->assertDontSee(route('admin.users.approve'))->assertDontSee('Coming soon');
        $html = $this->get(route('admin.activations'))->assertOk()->assertSee('Zzz Waiting')->assertSee(route('admin.users.approve'))->getContent();
        $this->assertMatchesRegularExpression('/id="nav-activations"\s+aria-current="page"/', $html); // its own menu item is highlighted
        $this->assertLessThan(strpos($html, 'id="section-link-sent"'), strpos($html, 'Zzz Waiting')); // under "Waiting for your approval"
        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Zzz Waiting')->assertSee(route('admin.users.approve'));

        $this->approve($user);
        $html = $this->get(route('admin.activations'))->assertSee('Resend Link')->getContent();
        $this->assertGreaterThan(strpos($html, 'id="section-link-sent"'), strpos($html, 'Zzz Waiting')); // moved to "Approved, not activated yet"
        $this->get(route('admin.users.index'))->assertSee('Link sent')->assertSee(route('admin.activations').'#section-link-sent');
        $this->get(route('admin.dashboard'))->assertSee('Link sent')->assertSee('Resend Link');
    }

    public function test_resending_replaces_the_link_and_active_accounts_are_refused(): void
    {
        $user = $this->register();
        $this->approve($user);
        $old = $this->activationLink($user);
        $this->get($old)->assertOk();
        $this->approve($user)->assertRedirectContains('success=');
        $this->assertNotSame($old, $this->activationLink($user));
        $this->get($old)->assertSessionHas('error', UserRegistrationService::INVALID_LINK);
        $this->activateWithApp($user)->assertSessionHas('message');

        $this->approve($this->staff())->assertRedirectContains('error=This%20account%20has%20no%20registration');
        $this->approve($this->staff(['account_status' => 'DISABLED']))->assertRedirectContains('error=This%20account%20has%20no%20registration');
    }

    public function test_a_failed_mail_leaves_the_registration_waiting(): void
    {
        $user = $this->register();
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('smtp down'));

        $this->approve($user)->assertRedirectContains('error=Failed%20to%20send%20activation%20email');
        $this->assertSame(User::AWAITING_APPROVAL, $user->fresh()->activation_code);
    }

    public function test_a_disabled_user_cannot_return_with_an_unused_link(): void
    {
        $user = $this->register();
        $this->approve($user);
        $link = $this->activationLink($user);
        $this->actingAs($this->admin('Superadmin'), 'admin')->post(route('admin.users.toggle'), ['userId' => (string) $user->id, 'status' => 'INACTIVE']);

        $this->get($link)->assertSessionHas('error', UserRegistrationService::INVALID_LINK);
        $this->assertSame('DISABLED', $user->fresh()->account_status);

        // Switched on by the Superadmin later, the account still needs an authenticator app.
        $this->post(route('admin.users.toggle'), ['userId' => (string) $user->id, 'status' => 'ACTIVE'])->assertRedirectContains('success=');
        $this->post('/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertRedirect(route('auth.authenticator'));
        $this->scan($this->get(route('auth.authenticator')));
    }

    public function test_a_second_hod_of_a_department_is_stopped_at_approval_and_activation(): void
    {
        $department = $this->department();
        $hod = ['roleId' => '2', 'departmentId' => (string) $department];
        [$first, $second, $third] = [$this->register($hod), $this->register($hod), $this->register($hod)];
        $this->approve($first);
        $this->approve($second);
        $this->activateWithApp($first)->assertSessionHas('message');

        $this->activateWithApp($second)->assertSessionHas('error', UserRegistrationService::HOD_EXISTS);
        $this->approve($third)->assertRedirectContains('error=This%20department%20already');
        $this->assertSame('DISABLED', $second->fresh()->account_status);
    }

    public function test_staff_report_to_the_ceo_until_the_department_has_a_hod(): void
    {
        $ceo = $this->onlyCeo();
        $department = (string) $this->department();
        $early = $this->register(['departmentId' => $department]);
        $this->approve($early);
        $this->activateWithApp($early);
        $late = $this->register(['departmentId' => $department]);
        $this->assertSame($ceo->id, (int) $early->fresh()->manager_id);

        $hod = $this->register(['roleId' => '2', 'departmentId' => $department]);
        $this->approve($hod);
        $this->activateWithApp($hod);
        $this->assertSame($ceo->id, (int) $hod->fresh()->manager_id);
        $this->assertSame($hod->id, (int) $early->fresh()->manager_id);

        $this->approve($late); // registered before the HOD existed
        $this->activateWithApp($late);
        $this->assertSame($hod->id, (int) $late->fresh()->manager_id);

        // The HOD leaves: their staff report to the CEO again, and come back when the HOD returns.
        $this->actingAs($this->admin('Superadmin'), 'admin');
        $this->post(route('admin.users.toggle'), ['userId' => (string) $hod->id, 'status' => 'INACTIVE']);
        $this->assertSame([$ceo->id, $ceo->id], [(int) $early->fresh()->manager_id, (int) $late->fresh()->manager_id]);
        $this->post(route('admin.users.toggle'), ['userId' => (string) $hod->id, 'status' => 'ACTIVE'])->assertRedirectContains('success=');
        $this->assertSame($hod->id, (int) $early->fresh()->manager_id);

        $this->post(route('admin.users.role'), ['userId' => (string) $hod->id, 'roleId' => '1']);
        $this->assertSame($ceo->id, (int) $early->fresh()->manager_id);
        $this->assertSame($ceo->id, (int) $hod->fresh()->manager_id);
    }

    public function test_there_is_one_ceo(): void
    {
        $ceo = $this->onlyCeo();
        $person = $this->staff();
        $this->actingAs($this->admin('Superadmin'), 'admin')->post(route('admin.users.role'), ['userId' => (string) $person->id, 'roleId' => '6'])
            ->assertRedirect(route('admin.dashboard', ['error' => 'There is already an active CEO. The company has only one.']));

        // A Supervisor who registers in Management is not a second CEO.
        $this->assertSame($ceo->id, app(UserRegistrationService::class)->managerIdForNewUser(2, 6));
    }

    public function test_hr_staff_read_everyone_and_the_hr_hod_approves_hr_staff(): void
    {
        $hod = $this->staff(['role_id' => 2, 'department_id' => 1, 'full_name' => 'Hr Head Person']);
        $member = $this->staff(['department_id' => 1, 'manager_id' => $hod->id]);
        $colleague = $this->staff(['department_id' => 1, 'manager_id' => $hod->id]);

        $this->actingAs($member, 'web')->get(route('hr.directory'))->assertOk()->assertSee('Hr Head Person');

        $leave = DB::table('leave_requests')->insertGetId(['user_id' => $member->id, 'leave_type' => 'UL', 'start_date' => '2030-03-04',
            'end_date' => '2030-03-05', 'total_days' => 2, 'status' => 'PENDING', 'remarks' => 'x']);
        foreach ([[$colleague, 'PENDING'], [$hod, 'APPROVED']] as [$by, $status]) {
            $this->app['auth']->forgetGuards();
            $this->actingAs($by, 'web')->post(route('approvals.approve'), ['type' => 'leave', 'requestId' => (string) $leave]);
            $this->assertSame($status, DB::table('leave_requests')->where('id', $leave)->value('status'));
        }
    }
}
