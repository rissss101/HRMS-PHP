<?php

namespace Tests\Feature;

use App\Models\Authenticator;
use App\Models\SuperAdmin;
use App\Models\User;
use App\Services\AuthenticatorService;
use App\Services\UserRegistrationService;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\LocalDatabaseTestCase;

// New on request (2026-12-26): a code from an authenticator app at activation and at every sign-in (AuthenticatorService).
class AuthenticatorTest extends LocalDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->startOfMinute()->addSeconds(10)); // the clock stands still, 10 seconds into a code
    }

    /** A registration the Superadmin has approved, so its activation link was e-mailed. */
    private function approved(): User
    {
        $email = 'phpunit.'.uniqid().'@glosev.com';
        $this->post('/auth/register', [
            'email' => $email, 'password' => self::PASSWORD, 'confirmPassword' => self::PASSWORD,
            'fullName' => 'New Person', 'roleId' => '1', 'departmentId' => '4', 'employmentType' => 'Permanent',
            'phone' => '0100000000', 'address' => 'Test address',
        ])->assertSessionHas('message');
        $user = User::where('email', $email)->firstOrFail();
        $this->assertNull(app(UserRegistrationService::class)->approve($user->id));

        return $user;
    }

    private function password(User|SuperAdmin $account)
    {
        return $account instanceof SuperAdmin
            ? $this->post('/admin/login', ['username' => $account->username, 'password' => self::PASSWORD])
            : $this->post('/auth/login', ['email' => $account->email, 'password' => self::PASSWORD]);
    }

    private function code(string $code, string $portal = 'auth')
    {
        return $this->post(route($portal.'.authenticator.confirm'), ['code' => $code]);
    }

    // ── Activation ───────────────────────────────────────────────────────────

    public function test_activation_shows_a_qr_code_and_needs_the_code_of_the_app(): void
    {
        $user = $this->approved();
        $link = $this->activationLink($user);

        $page = $this->get($link)->assertSee('Set Up Your Authenticator')->assertSee($user->email)->assertSee('Activate Account')
            ->assertSee('src="data:image/svg+xml;base64,', false)
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer');
        $key = $this->scan($page);
        // The address both apps read: account name, key and issuer.
        $page->assertSee('otpauth://totp/Glosev%20HRMS:'.rawurlencode($user->email).'?secret='.$key.'&issuer=Glosev%20HRMS');
        $this->assertSame($key, $this->scan($this->get($link)), 'A refresh must not change the QR code');
        $this->assertStringNotContainsString($key, json_encode(session()->all())); // encrypted in the session file too

        foreach (['000000', '', 'abcdef', '12345', $this->appCode($key, -3), $this->appCode($key, 3)] as $wrong) {
            $this->post($link, ['code' => $wrong])->assertRedirect($link)->assertSessionHas('error', AuthenticatorService::WRONG_CODE);
        }
        $this->post($link)->assertSessionHas('error', AuthenticatorService::WRONG_CODE);
        $this->assertSame('DISABLED', $user->fresh()->account_status);
        $this->assertNull(Authenticator::where('user_id', $user->id)->sole()->confirmed_at);

        $code = $this->appCode($key);
        $this->post($link, ['code' => substr($code, 0, 3).' '.substr($code, 3)]) // as the apps show it
            ->assertRedirect(route('login'))->assertSessionHas('message', 'Account activated successfully. You may now log in.');
        $this->assertSame('ENABLED', $user->fresh()->account_status);
        $this->assertSame($key, Authenticator::where('user_id', $user->id)->sole()->secret);
        $this->assertStringNotContainsString($key, DB::table('authenticators')->where('user_id', $user->id)->value('secret')); // encrypted
    }

    public function test_the_activation_link_cannot_be_changed_stretched_or_used_twice(): void
    {
        $user = $this->approved();
        $other = $this->approved();
        $link = $this->activationLink($user);

        foreach ([
            '/auth/activate/'.$user->id,                                                          // typed in, no signature
            str_replace('/activate/'.$user->id.'?', '/activate/'.$other->id.'?', $link),          // someone else's account
            preg_replace('/fp=[0-9a-f]+/', 'fp='.str_repeat('0', 32), $link),
            preg_replace('/expires=\d+/', 'expires='.now()->addYear()->timestamp, $link),
            preg_replace('/signature=[0-9a-f]+/', 'signature='.str_repeat('a', 64), $link),
        ] as $url) {
            $this->get($url)->assertRedirect(route('login'))->assertSessionHas('error', UserRegistrationService::INVALID_LINK);
            $this->post($url, ['code' => '123456'])->assertSessionHas('error', UserRegistrationService::INVALID_LINK);
        }

        $this->activateWithApp($user)->assertSessionHas('message');
        $key = Authenticator::where('user_id', $user->id)->sole()->secret;
        $this->get($link)->assertSessionHas('error', UserRegistrationService::INVALID_LINK);
        $this->post($link, ['code' => '123456'])->assertSessionHas('error', UserRegistrationService::INVALID_LINK);
        $this->assertSame($key, Authenticator::where('user_id', $user->id)->sole()->secret);
    }

    public function test_the_activation_link_works_for_seven_days(): void
    {
        $user = $this->approved();
        $link = $this->activationLink($user);

        $this->travel(6)->days();
        $this->get($link)->assertOk();
        $this->travel(2)->days();
        $this->get($link)->assertSessionHas('error', UserRegistrationService::INVALID_LINK);
    }

    /** Several test accounts are activated in one browser: each page keeps its own key. */
    public function test_two_activation_pages_in_one_browser_do_not_mix(): void
    {
        [$first, $second] = [$this->approved(), $this->approved()];
        [$firstLink, $secondLink] = [$this->activationLink($first), $this->activationLink($second)];
        $firstKey = $this->scan($this->get($firstLink));
        $secondKey = $this->scan($this->get($secondLink));
        $this->assertNotSame($firstKey, $secondKey);

        $this->post($firstLink, ['code' => $this->appCode($secondKey)])->assertSessionHas('error', AuthenticatorService::WRONG_CODE);
        $this->post($firstLink, ['code' => $this->appCode($firstKey)])->assertSessionHas('message');
        $this->post($secondLink, ['code' => $this->appCode($secondKey)])->assertSessionHas('message');
    }

    /** Someone who opened the link in another browser has a key that is worth nothing. */
    public function test_the_key_belongs_to_the_browser_that_saw_the_qr_code(): void
    {
        $user = $this->approved();
        $link = $this->activationLink($user);
        $earlier = $this->scan($this->get($link));
        $this->flushSession();

        $this->post($link, ['code' => $this->appCode($earlier)])->assertRedirect($link)->assertSessionHas('error', AuthenticatorService::SCAN_AGAIN);
        $this->assertNotSame($earlier, $this->scan($this->get($link)));
        $this->post($link, ['code' => $this->appCode($earlier)])->assertSessionHas('error', AuthenticatorService::WRONG_CODE);
        $this->assertSame('DISABLED', $user->fresh()->account_status);
    }

    // ── Signing in ───────────────────────────────────────────────────────────

    public function test_the_password_alone_opens_nothing(): void
    {
        $user = $this->staff();
        $key = $this->connectApp($user);

        $this->password($user)->assertRedirect(route('auth.authenticator'));
        $this->assertGuest('web');
        $this->get('/dashboard')->assertRedirect(route('login', ['error' => 'Session expired. Please log in.']));

        $this->get(route('auth.authenticator'))->assertOk()->assertSee('Enter Your Code')->assertSee($user->email)
            ->assertSee('data-initial-card="authenticatorCard"', false)->assertDontSee('id="authenticatorKey"', false)->assertDontSee($key);
        $this->code('000000')->assertRedirect(route('auth.authenticator'))->assertSessionHas('error', AuthenticatorService::WRONG_CODE);
        $this->assertGuest('web');

        $this->code($this->appCode($key))->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user, 'web');
        $this->get(route('auth.authenticator'))->assertRedirect(route('dashboard')); // the Back button
    }

    public function test_every_sign_in_asks_for_a_new_code(): void
    {
        $user = $this->staff();
        $key = $this->connectApp($user);
        $this->password($user);
        $this->code($this->appCode($key))->assertRedirect(route('dashboard'));
        $this->post('/logout');

        $this->password($user)->assertRedirect(route('auth.authenticator'));
        $this->code($this->appCode($key))->assertSessionHas('error', AuthenticatorService::USED_CODE); // still on the phone's screen
        $this->code($this->appCode($key, -1))->assertSessionHas('error', AuthenticatorService::USED_CODE);
        $this->assertGuest('web');

        $this->travel(30)->seconds();
        $this->code($this->appCode($key))->assertRedirect(route('dashboard'));
    }

    public function test_the_phone_clock_may_differ_by_one_code(): void
    {
        foreach ([[-2, false], [-1, true], [0, true], [1, true], [2, false]] as [$steps, $accepted]) {
            $user = $this->staff();
            $key = $this->connectApp($user);
            $this->password($user);
            $response = $this->code($this->appCode($key, $steps));
            $accepted
                ? $response->assertRedirect(route('dashboard'))
                : $response->assertSessionHas('error', AuthenticatorService::WRONG_CODE);
            $this->post('/logout');
        }
    }

    public function test_five_wrong_codes_block_the_account_from_every_address(): void
    {
        $user = $this->staff();
        $key = $this->connectApp($user);
        $this->password($user);

        foreach (range(1, 5) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.$i])->code('000000')->assertSessionHas('error', AuthenticatorService::WRONG_CODE);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])->code($this->appCode($key))
            ->assertSessionHas('error', fn ($m) => str_starts_with($m, 'Too many attempts. Please try again in '));
        $this->assertGuest('web');

        $this->travel(301)->seconds();
        $this->code($this->appCode($key))->assertRedirect(route('dashboard'));
    }

    public function test_the_code_must_follow_the_password_within_15_minutes(): void
    {
        $user = $this->staff();
        $key = $this->connectApp($user);
        $expired = 'Your sign-in has expired. Please sign in again.';

        $this->get(route('auth.authenticator'))->assertRedirect(route('login'))->assertSessionHas('error', $expired); // no password given
        $this->code($this->appCode($key))->assertSessionHas('error', $expired);

        $this->password($user);
        $this->travel(16)->minutes();
        $this->code($this->appCode($key))->assertRedirect(route('login'))->assertSessionHas('error', $expired);
        $this->assertGuest('web');

        $this->password($user);
        DB::table('users')->where('id', $user->id)->update(['account_status' => 'DISABLED']); // switched off in between
        $this->code($this->appCode($key))->assertSessionHas('error', $expired);
        $this->assertGuest('web');
    }

    /** As agreed on 2026-12-26: the staff accounts from before are test accounts and are left as they are. */
    public function test_staff_from_before_sign_in_with_the_password_only(): void
    {
        $this->password($this->staff())->assertRedirect(route('dashboard'));
    }

    // ── Admin portal ─────────────────────────────────────────────────────────

    public function test_the_admin_portal_sets_up_the_app_at_the_first_sign_in(): void
    {
        $admin = $this->admin('Superadmin');

        $this->password($admin)->assertRedirect(route('admin.authenticator'));
        $this->get('/admin/dashboard')->assertRedirect(route('admin.login'));
        $page = $this->get(route('admin.authenticator'))->assertSee('Set Up Your Authenticator')->assertSee($admin->username)
            ->assertSee('otpauth://totp/Glosev%20HRMS%20Admin:'.$admin->username)->assertHeader('Cache-Control', 'no-store, private');
        $key = $this->scan($page);
        $this->code('000000', 'admin')->assertRedirect(route('admin.authenticator'))->assertSessionHas('error', AuthenticatorService::WRONG_CODE);
        $this->assertGuest('admin');
        $this->code($this->appCode($key), 'admin')->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin, 'admin');
        $this->post('/admin/logout');

        // From then on: only the code.
        $this->password($admin)->assertRedirect(route('admin.authenticator'));
        $this->get(route('admin.authenticator'))->assertSee('Enter Your Code')->assertDontSee('id="authenticatorKey"', false);
        $this->code($this->appCode($key, 1), 'admin')->assertRedirect(route('admin.dashboard'));
    }

    /** The password of a staff account must not open the admin account that happens to have the same id, or the other way round. */
    public function test_the_two_portals_do_not_share_a_waiting_sign_in(): void
    {
        $user = $this->staff();
        $this->connectApp($user);
        $admin = $this->admin('Superadmin');
        DB::table('super_admins')->where('id', $admin->id)->update(['id' => $user->id]);

        $this->password($user)->assertRedirect(route('auth.authenticator'));
        $this->get(route('admin.authenticator'))->assertRedirect(route('admin.login'));
        $this->code('000000', 'admin')->assertRedirect(route('admin.login'));

        $this->flushSession();
        $this->password($admin)->assertRedirect(route('admin.authenticator'));
        $this->get(route('auth.authenticator'))->assertRedirect(route('login'));
    }

    public function test_a_superadmin_in_the_staff_login_must_set_up_an_app(): void
    {
        $super = $this->staff(['role_id' => 5]);

        $this->password($super)->assertRedirect(route('auth.authenticator'));
        $this->get('/admin/dashboard')->assertRedirect(route('admin.login'));
        $key = $this->scan($this->get(route('auth.authenticator')));
        $this->code($this->appCode($key))->assertRedirect(route('admin.dashboard'));
        $this->get('/admin/dashboard')->assertOk();
    }

    // ── Lost phone ───────────────────────────────────────────────────────────

    public function test_the_superadmin_resets_the_authenticator_of_a_lost_phone(): void
    {
        $user = $this->staff(['full_name' => 'Lost Phone']);
        $old = $this->connectApp($user);
        $without = $this->staff();
        $reset = route('admin.users.authenticator.reset');
        $post = fn (User $of) => $this->post($reset, ['userId' => (string) $of->id, 'returnUrl' => route('admin.users.index')]);

        // HR Admin and staff cannot do it, and HR Admin has no button.
        $this->actingAs($this->staff(), 'web');
        $post($user)->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin('HR Admin'), 'admin')->get(route('admin.users.index'))->assertOk()->assertDontSee($reset);
        $post($user)->assertForbidden();
        $this->app['auth']->forgetGuards();

        $super = $this->admin('Superadmin');
        $html = $this->actingAs($super, 'admin')->get(route('admin.users.index'))->assertOk()->assertSee('Reset authenticator')->getContent();
        $this->assertSame(Authenticator::whereNotNull('user_id')->whereNotNull('confirmed_at')->count(), substr_count($html, 'action="'.$reset.'"')); // only where one is set up
        $post($user)->assertRedirectContains('/admin/users?success=The%20authenticator%20of%20Lost%20Phone%20was%20reset');
        $this->assertSame($super->username, DB::table('audit_logs')->where('entity_type', 'USER')->where('entity_id', $user->id)
            ->where('action', 'AUTHENTICATOR_RESET')->value('performed_by'));
        $post($user)->assertRedirectContains('error=This%20account%20has%20no%20authenticator');
        $post($without)->assertRedirectContains('error=This%20account%20has%20no%20authenticator');

        // The password alone still opens nothing; the old app is worthless; a new QR code is shown.
        $this->app['auth']->forgetGuards();
        $this->password($user)->assertRedirect(route('auth.authenticator'));
        $new = $this->scan($this->get(route('auth.authenticator')));
        $this->assertNotSame($old, $new);
        $this->code($this->appCode($old))->assertSessionHas('error', AuthenticatorService::WRONG_CODE);
        $this->code($this->appCode($new))->assertRedirect(route('dashboard'));
    }

    public function test_the_command_resets_an_admin_portal_account(): void
    {
        $admin = $this->admin('Superadmin');
        $this->artisan('hrms:reset-authenticator', ['username' => $admin->username])
            ->expectsOutput($admin->username.' has no authenticator app yet. Nothing changed.')->assertSuccessful();

        $this->connectApp($admin);
        $this->artisan('hrms:reset-authenticator', ['username' => $admin->username])
            ->expectsOutput('Done. '.$admin->username.' scans a new QR code at the next sign-in.')->assertSuccessful();
        $this->password($admin);
        $this->scan($this->get(route('admin.authenticator')));

        $this->artisan('hrms:reset-authenticator', ['username' => 'nobody'])->assertFailed();
    }

    // ── E-mail recipients ────────────────────────────────────────────────────

    /** The one test inbox of 23 December 2026 is gone: every message goes to the person it is for, whatever is left in .env. */
    public function test_all_mails_of_a_registration_go_to_the_person_who_registered(): void
    {
        foreach (['MAIL_TO_ADDRESS' => 'inbox@example.test', 'APP_ENV' => 'local'] as $name => $value) {
            $before[$name] = $_ENV[$name] ?? null;
            $_ENV[$name] = $_SERVER[$name] = $value;
        }
        $settings = require config_path('mail.php');
        foreach ($before as $name => $value) {
            if ($value === null) {
                unset($_ENV[$name], $_SERVER[$name]);
            } else {
                $_ENV[$name] = $_SERVER[$name] = $value;
            }
        }
        $this->assertArrayNotHasKey('to', $settings);

        config(['mail' => ['default' => 'array'] + $settings]);
        Mail::swap(new MailManager($this->app));
        $user = $this->approved();
        preg_match('/href="([^"]*\/auth\/activate\/[^"]*)"/', Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage()->getHtmlBody(), $match);
        $link = html_entity_decode($match[1]);
        $this->post($link, ['code' => $this->appCode($this->scan($this->get($link)))])->assertSessionHas('message');

        $sent = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertSame(['Activate your Glosev HRMS Account', 'Glosev HRMS Registration Successful'],
            $sent->map(fn ($m) => $m->getOriginalMessage()->getSubject())->all());
        foreach ($sent as $message) {
            $this->assertSame([$user->email], array_map(fn ($a) => $a->getAddress(), $message->getEnvelope()->getRecipients()));
        }
    }
}
