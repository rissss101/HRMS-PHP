<?php

namespace Tests\Feature;

use App\Mail\HtmlNotification;
use App\Models\Authenticator;
use App\Models\SuperAdmin;
use App\Models\User;
use App\Services\AuthenticatorService;
use App\Services\RecipientResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\LocalDatabaseTestCase;

// New (28 Dec 2026): My Profile of the admin portal (ProfileController, AdminProfileService).
class AdminProfileTest extends LocalDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfMinute()->addSeconds(10)); // the clock stands still, 10 seconds into a code
    }

    private function send(SuperAdmin $admin, string $route, array $data)
    {
        $response = $this->actingAs($admin, 'admin')->post(route($route), $data);
        (fn () => $this->terminatingCallbacks = [])->call($this->app); // see ClaimEmailsTest::sendOnce

        return $response;
    }

    private function mailsTo(string $email, string $subject)
    {
        return Mail::sent(HtmlNotification::class, fn ($m) => $m->hasTo($email) && str_starts_with($m->subject, $subject));
    }

    private function audits(SuperAdmin $admin, string $action): array
    {
        return DB::table('audit_logs')->where('entity_type', 'SUPER_ADMIN')->where('entity_id', $admin->id)->where('action', $action)->get()->all();
    }

    public function test_the_page_opens_for_both_roles_and_the_reminder_stays_until_an_address_is_saved(): void
    {
        $this->get('/admin/profile')->assertRedirect(route('admin.login'));

        foreach (['Superadmin', 'HR Admin'] as $role) {
            $this->app['auth']->forgetGuards();
            $admin = $this->admin($role);
            $key = $this->connectApp($admin);

            $this->actingAs($admin, 'admin')->get('/admin/dashboard')->assertOk()->assertSee('id="emailReminder"', false)->assertSee('id="nav-my-profile"', false);
            $this->get('/admin/profile')->assertOk()->assertSee('No email set yet')->assertDontSee('id="emailReminder"', false)
                ->assertHeader('Cache-Control', 'no-store, private');

            $this->send($admin, 'admin.profile.email', ['email' => 'phpunit.new@example.com', 'code' => $this->appCode($key)])->assertSessionHas('adminSuccess');
            $this->get('/admin/dashboard')->assertOk()->assertDontSee('id="emailReminder"', false);
            $this->get('/admin/profile')->assertSee('Notifications on')->assertSee('value="phpunit.new@example.com"', false);
        }
    }

    /** Changed on request (28 Dec 2026): three buttons under the account box, and only the chosen form on the page. */
    public function test_each_setting_has_its_own_view(): void
    {
        $admin = $this->admin('HR Admin');
        $this->connectApp($admin);
        $this->actingAs($admin, 'admin');
        $forms = ['email' => 'emailForm', 'password' => 'passwordForm', 'authenticator' => 'moveForm'];

        foreach (['/admin/profile' => 'email', '/admin/profile/email' => 'email', '/admin/profile/password' => 'password', '/admin/profile/authenticator' => 'authenticator'] as $url => $shown) {
            $page = $this->get($url)->assertOk()->assertSee('Notification Email')->assertSee('Reset Password')->assertSee('Authenticator Setting');
            $this->assertSame(1, preg_match_all('/id="button-(\w+)"\s+aria-current="page"/', $page->getContent(), $pressed));
            $this->assertSame([$shown], $pressed[1]);
            $this->assertSame(1, preg_match('/<label for="(?:email|password|move)Code"[^>]*>([^<]*)</', $page->getContent(), $label));
            $this->assertSame($shown === 'authenticator' ? 'Code from the phone that is connected now' : 'Code from your authenticator app', $label[1]);
            foreach ($forms as $section => $form) {
                $section === $shown ? $page->assertSee('id="'.$form.'"', false) : $page->assertDontSee('id="'.$form.'"', false);
            }
        }
        $this->get('/admin/profile/other')->assertNotFound();
        $this->send($admin, 'admin.profile.password', [])->assertRedirect('/admin/profile/password');
        $this->send($admin, 'admin.profile.authenticator', ['code' => '000000'])->assertRedirect('/admin/profile/authenticator');
    }

    public function test_changing_the_address_needs_the_code_and_tells_the_old_and_the_new_address(): void
    {
        $admin = $this->admin('Superadmin');
        $key = $this->connectApp($admin);
        $old = $admin->email;
        $new = 'phpunit.'.uniqid().'@example.com';

        foreach (['', 'nonsense', 'a@example.com, b@example.com', "a@example.com\nBcc: b@example.com", str_repeat('a', 150).'@example.com'] as $bad) {
            $this->send($admin, 'admin.profile.email', ['email' => $bad, 'code' => $this->appCode($key)])
                ->assertRedirect('/admin/profile/email')->assertSessionHas('profileError.form', 'email');
        }
        foreach (['', '000000', $this->appCode($key, -5)] as $wrong) {
            $this->send($admin, 'admin.profile.email', ['email' => $new, 'code' => $wrong])->assertSessionHas('profileError.text', AuthenticatorService::WRONG_CODE);
        }
        $this->assertSame($old, $admin->fresh()->email);
        $this->assertSame([], $this->audits($admin, RecipientResolver::ADMIN_EMAIL_SET));
        $this->assertCount(0, $this->mailsTo($old, ''));

        $code = $this->appCode($key); // the refused addresses above did not use the code up
        $this->send($admin, 'admin.profile.email', ['email' => " $new ", 'code' => $code])->assertRedirect('/admin/profile/email')->assertSessionHas('adminSuccess');
        $this->assertSame($new, $admin->fresh()->email);
        $this->assertStringContainsString("old: $old | new: $new", $this->audits($admin, RecipientResolver::ADMIN_EMAIL_SET)[0]->details);

        $notice = $this->mailsTo($old, 'Security Notice')->sole()->htmlBody;
        $this->assertStringContainsString('p***@example.com', $notice);
        $this->assertStringNotContainsString($new, $notice); // the old address may belong to someone who left
        $this->assertStringContainsString("$old &rarr; <strong>$new</strong>",
            $this->mailsTo($new, "[Superadmin] Notification E-mail Changed: {$admin->username}")->sole()->htmlBody);

        // The same code never works twice, and saving the same address again is refused before the code is checked.
        $this->send($admin, 'admin.profile.email', ['email' => $old, 'code' => $code])->assertSessionHas('profileError.text', AuthenticatorService::USED_CODE);
        $this->send($admin, 'admin.profile.email', ['email' => $new, 'code' => ''])->assertSessionHas('profileError.text', 'This is already your notification e-mail.');
    }

    public function test_several_accounts_may_share_one_address_and_each_role_gets_its_own_e_mail(): void
    {
        $shared = 'phpunit.shared.'.uniqid().'@example.com';
        $admins = [$this->admin('Superadmin'), $this->admin('Superadmin'), $this->admin('HR Admin')];
        foreach ($admins as $admin) {
            $this->app['auth']->forgetGuards();
            $this->send($admin, 'admin.profile.email', ['email' => $shared, 'code' => $this->appCode($this->connectApp($admin))])->assertSessionHas('adminSuccess');
        }

        $resolver = app(RecipientResolver::class);
        $this->assertSame(1, count(array_keys($resolver->adminEmails(true), $shared, true)));
        $this->assertSame(1, count(array_keys($resolver->adminEmails(false), $shared, true)));

        $subject = "Notification E-mail Changed: {$admins[2]->username}";
        $super = $this->mailsTo($shared, "[Superadmin] $subject")->sole()->htmlBody;
        $hr = $this->mailsTo($shared, "[HR Admin] $subject")->sole()->htmlBody;
        $this->assertStringContainsString('SUPERADMIN SECURITY LOG', $super);
        $this->assertStringContainsString('This was done by the <strong>HR Admin</strong>', $super);
        $this->assertStringContainsString('HR ADMIN SECURITY LOG', $hr);
        $this->assertStringContainsString('the same kind as yours. If you do not recognise it', $hr);
    }

    public function test_the_password_needs_the_current_one_the_rules_and_the_code(): void
    {
        $admin = $this->admin('HR Admin');
        $key = $this->connectApp($admin);
        $new = 'Zyxwvutsrq98#$';
        $form = fn (array $values = []) => $values + ['currentPassword' => self::PASSWORD, 'newPassword' => $new, 'confirmPassword' => $new, 'code' => $this->appCode($key)];

        foreach ([
            [['currentPassword' => 'wrong'], 'Your current password is not correct.'],
            [['confirmPassword' => 'other'], 'The two new passwords are not the same.'],
            [['newPassword' => 'Short12!@', 'confirmPassword' => 'Short12!@'], 'Password must be at least 14 characters long.'],
            [['newPassword' => self::PASSWORD, 'confirmPassword' => self::PASSWORD], 'Please choose a password that is different from the current one.'],
            [['code' => '000000'], AuthenticatorService::WRONG_CODE],
        ] as [$values, $message]) {
            $this->send($admin, 'admin.profile.password', $form($values))->assertSessionHas('profileError', ['form' => 'password', 'text' => $message]);
        }
        $this->assertTrue(password_verify(self::PASSWORD, $admin->fresh()->password_hash));

        $this->send($admin, 'admin.profile.password', $form())->assertSessionHas('adminSuccess');
        $this->assertTrue(password_verify($new, $admin->fresh()->password_hash));
        $this->assertCount(1, $this->audits($admin, 'PASSWORD_CHANGED'));

        // The new password signs in, the old one does not.
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->post('/admin/login', ['username' => $admin->username, 'password' => self::PASSWORD])->assertSessionHas('error');
        $this->post('/admin/login', ['username' => $admin->username, 'password' => $new])->assertRedirect(route('admin.authenticator'));
    }

    public function test_guessing_the_current_password_is_blocked_after_five_tries(): void
    {
        $admin = $this->admin();
        $key = $this->connectApp($admin);
        $form = ['newPassword' => 'Zyxwvutsrq98#$', 'confirmPassword' => 'Zyxwvutsrq98#$', 'code' => $this->appCode($key)];
        for ($i = 0; $i < 5; $i++) {
            $this->send($admin, 'admin.profile.password', $form + ['currentPassword' => "guess$i"])->assertSessionHas('profileError.text', 'Your current password is not correct.');
        }
        $response = $this->send($admin, 'admin.profile.password', $form + ['currentPassword' => self::PASSWORD]);
        $this->assertStringStartsWith('Too many attempts.', $response->getSession()->get('profileError')['text']);
        $this->assertTrue(password_verify(self::PASSWORD, $admin->fresh()->password_hash));
    }

    public function test_moving_to_a_new_phone_keeps_the_old_one_until_the_new_one_works(): void
    {
        $admin = $this->admin('Superadmin');
        $old = $this->connectApp($admin);
        $secret = fn () => Authenticator::where('super_admin_id', $admin->id)->sole()->secret;

        $this->send($admin, 'admin.profile.authenticator', ['code' => '000000'])->assertSessionHas('profileError.form', 'authenticator');
        $this->get('/admin/profile/authenticator')->assertDontSee('id="authenticatorKey"', false);
        $this->send($admin, 'admin.profile.authenticator.confirm', ['code' => $this->appCode($old)])
            ->assertSessionHas('profileError.text', 'The time to connect the new phone is over. Please start again.');

        $this->send($admin, 'admin.profile.authenticator', ['code' => $this->appCode($old)])->assertSessionMissing('profileError');
        $new = $this->scan($this->get('/admin/profile/authenticator'));
        $this->assertNotSame($old, $new);
        $this->send($admin, 'admin.profile.authenticator.confirm', ['code' => $this->appCode($old, 1)])->assertSessionHas('profileError.text', AuthenticatorService::WRONG_CODE);
        $this->assertSame($old, $secret());

        // Cancel, start again: another key.
        $this->send($admin, 'admin.profile.authenticator.cancel', []);
        $this->get('/admin/profile/authenticator')->assertDontSee('id="authenticatorKey"', false);
        $this->travel(30)->seconds();
        $this->send($admin, 'admin.profile.authenticator', ['code' => $this->appCode($old)])->assertSessionMissing('profileError');
        $second = $this->scan($this->get('/admin/profile/authenticator'));
        $this->assertNotSame($new, $second);

        $this->send($admin, 'admin.profile.authenticator.confirm', ['code' => $this->appCode($second)])->assertSessionHas('adminSuccess');
        $this->assertSame($second, $secret());
        $this->assertCount(1, $this->audits($admin, 'AUTHENTICATOR_MOVED'));
        $this->travel(30)->seconds();
        $this->send($admin, 'admin.profile.email', ['email' => 'phpunit@example.com', 'code' => $this->appCode($old)])->assertSessionHas('profileError.text', AuthenticatorService::WRONG_CODE);
        $this->send($admin, 'admin.profile.email', ['email' => 'phpunit@example.com', 'code' => $this->appCode($second)])->assertSessionHas('adminSuccess');
    }

    public function test_a_superadmin_from_the_staff_login_cannot_change_an_admin_account(): void
    {
        $staff = $this->staff(['role_id' => 5, 'full_name' => 'Staff Superadmin']);
        $this->assertInstanceOf(User::class, $staff);
        $this->actingAs($staff, 'web')->withSession(['admin_via_staff' => true]);

        $this->get('/admin/profile')->assertOk()->assertSee('id="staffAccountNote"', false)->assertDontSee('id="emailForm"', false);
        $this->get('/admin/dashboard')->assertOk()->assertDontSee('id="emailReminder"', false);
        foreach (['email', 'password', 'authenticator', 'authenticator.confirm', 'authenticator.cancel'] as $action) {
            $this->post(route("admin.profile.$action"), ['email' => 'x@example.com', 'code' => '000000'])->assertForbidden();
        }
    }
}
