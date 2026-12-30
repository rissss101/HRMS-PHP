<?php

namespace Tests\Feature;

use App\Models\SuperAdmin;
use App\Models\User;
use App\Services\AdminContext;
use App\Services\SessionIdentity;
use Tests\LocalDatabaseTestCase;

// New on request (2026-12-30): one account per browser, a menu that follows that account, and the stale-tab guard.
class OneAccountPerBrowserTest extends LocalDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->startOfMinute()->addSeconds(10)); // the clock stands still, 10 seconds into a code
    }

    private function adminSignIn(SuperAdmin $admin): void
    {
        $key = $this->connectApp($admin);
        $this->post('/admin/login', ['username' => $admin->username, 'password' => self::PASSWORD])->assertRedirect(route('admin.authenticator'));
        $this->post(route('admin.authenticator.confirm'), ['code' => $this->appCode($key)])->assertRedirect(route('admin.dashboard'));
    }

    private function staffSignIn(User $user)
    {
        return $this->post('/auth/login', ['email' => $user->email, 'password' => self::PASSWORD]);
    }

    private function marker(): string
    {
        return app(SessionIdentity::class)->marker();
    }

    public function test_a_staff_sign_in_ends_the_admin_login_in_the_same_browser(): void
    {
        $admin = $this->admin('Superadmin');
        $ceo = $this->staff(['role_id' => 6, 'full_name' => 'Phpunit Ceo']);

        $this->adminSignIn($admin);
        $this->assertAuthenticatedAs($admin, 'admin');

        $this->staffSignIn($ceo)->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($ceo, 'web');
        $this->assertGuest('admin');
        $this->get('/admin/dashboard')->assertRedirect(route('admin.login'));
    }

    public function test_an_admin_sign_in_ends_the_staff_login_in_the_same_browser(): void
    {
        $finance = $this->staff(['department_id' => 2]);
        $admin = $this->admin('HR Admin');

        $this->staffSignIn($finance)->assertRedirect(route('dashboard'));
        $this->adminSignIn($admin);

        $this->assertAuthenticatedAs($admin, 'admin');
        $this->assertGuest('web');
        $this->get('/dashboard')->assertRedirect();
        $this->assertGuest('web');
    }

    public function test_admin_sign_out_ends_the_whole_session(): void
    {
        // A session from before this change could still hold both logins.
        $this->actingAs($this->staff(), 'web')->actingAs($this->admin('Superadmin'), 'admin');

        $this->post('/admin/logout')->assertRedirect(route('admin.login'));
        $this->assertGuest('web');
        $this->assertGuest('admin');
    }

    public function test_every_sign_in_issues_a_new_form_token(): void
    {
        $this->get('/auth')->assertOk();
        $before = session()->token();
        $this->staffSignIn($this->staff())->assertRedirect(route('dashboard'));
        $afterStaff = session()->token();
        $this->assertNotSame($before, $afterStaff, 'A form drawn before the staff sign-in must no longer be accepted');

        $this->adminSignIn($this->admin('Superadmin'));
        $this->assertNotSame($afterStaff, session()->token(), 'A form drawn before the admin sign-in must no longer be accepted');
    }

    public function test_the_staff_menu_follows_the_signed_in_account_only(): void
    {
        $ceo = $this->staff(['role_id' => 6]);

        // An admin login left in the same session (from before this change) no longer adds admin links.
        $this->actingAs($this->admin('Superadmin'), 'admin')->actingAs($ceo, 'web'); // web last: it stays the default guard
        $this->get('/dashboard')->assertOk()
            ->assertDontSee('id="nav-superadmin-history"', false)
            ->assertDontSee('id="nav-performance"', false);

        // A Superadmin who used the staff login keeps the admin pages: the account itself is an admin.
        $this->flushSession();
        app('auth')->forgetGuards();
        $super = $this->staff(['role_id' => 5]);
        $this->actingAs($super, 'web')->withSession([AdminContext::VIA_STAFF => true]);
        $this->get('/superadmin/history')->assertOk();
        $this->get('/admin/dashboard')->assertOk()->assertSee('id="nav-global-history"', false);
    }

    public function test_pages_carry_the_account_marker_and_the_check_says_which_account_is_signed_in(): void
    {
        $this->getJson(route('session.identity'))->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJson(['signedIn' => false, 'name' => null, 'home' => null]);
        $this->get('/auth')->assertDontSee('name="hrms-account"', false);

        $finance = $this->staff(['department_id' => 2, 'full_name' => 'Phpunit Finance']);
        $this->staffSignIn($finance);
        $financeMarker = $this->marker();
        $this->get('/dashboard')->assertSee('<meta name="hrms-account" content="'.$financeMarker.'"', false)
            ->assertSee('assets/js/session-guard.js', false);
        $this->getJson(route('session.identity'))
            ->assertJson(['account' => $financeMarker, 'signedIn' => true, 'name' => 'Phpunit Finance', 'home' => route('dashboard')]);
        $this->assertStringNotContainsString((string) $finance->id, $financeMarker);

        // Another tab signs in as an admin: the check now names that account, so the Finance tab can tell.
        $admin = $this->admin('HR Admin');
        $this->adminSignIn($admin);
        $now = $this->getJson(route('session.identity'))->assertJson(['signedIn' => true, 'name' => $admin->username, 'home' => route('admin.dashboard')]);
        $this->assertNotSame($financeMarker, $now->json('account'));
        $this->get('/admin/dashboard')->assertSee('<meta name="hrms-account" content="'.$now->json('account').'"', false);
    }

    public function test_the_check_works_on_the_onboarding_page(): void
    {
        $this->actingAs($this->staff(['is_onboarded' => 0, 'full_name' => 'Phpunit New']), 'web');

        $this->getJson(route('session.identity'))->assertOk()->assertJson(['signedIn' => true, 'name' => 'Phpunit New']);
        $this->get(route('onboarding.show'))->assertSee('name="hrms-account"', false);
    }

    /**
     * The Log Out form stands in for any form: from a page drawn before the account changed it carries an old token.
     * Laravel accepts such requests from the site's own pages without looking at the token; PreventStaleTabRequests does not.
     */
    public function test_a_form_from_an_out_of_date_tab_saves_nothing_and_says_why(): void
    {
        $ceo = $this->staff(['role_id' => 6, 'full_name' => 'Phpunit Ceo']);
        $this->actingAs($ceo, 'web')->withSession(['_token' => 'current-token-of-this-browser']);
        $old = ['_token' => 'token-of-a-page-drawn-for-the-finance-account'];
        $sameSite = ['Sec-Fetch-Site' => 'same-origin'];
        $message = 'Nothing was saved. This page was out of date because the account in this browser changed in another tab or window. You are now signed in as Phpunit Ceo. Please check and try again.';

        // A normal form: back to the signed-in account's own home page, with the message, and still signed in.
        $this->post('/logout', $old, $sameSite)->assertRedirect(route('dashboard', ['error' => $message]));
        $this->assertAuthenticatedAs($ceo, 'web');
        $this->get(route('dashboard', ['error' => $message]))->assertSee('Nothing was saved.');

        // A script (jQuery, or fetch, which the browser marks with Sec-Fetch-Mode): a JSON answer with the same message.
        $this->postJson('/logout', [], ['X-CSRF-TOKEN' => $old['_token']] + $sameSite)->assertStatus(419)
            ->assertJson(['success' => false, 'stale' => true, 'message' => $message, 'error' => $message]);
        $this->post('/logout', [], ['X-CSRF-TOKEN' => $old['_token'], 'Sec-Fetch-Mode' => 'cors'] + $sameSite)->assertStatus(419)->assertJson(['stale' => true]);
        $this->assertAuthenticatedAs($ceo, 'web');

        // The page's current token works, and a request without any token is judged by Laravel as before.
        $this->post(route('notifications.markRead'), ['_token' => 'current-token-of-this-browser'], $sameSite)->assertSuccessful();
        $this->post(route('notifications.markRead'), [], $sameSite)->assertSuccessful();

        // An admin goes to the admin dashboard.
        $this->flushSession();
        app('auth')->forgetGuards();
        $this->actingAs($this->admin('HR Admin'), 'admin')->withSession(['_token' => 'current-token-of-this-browser']);
        $this->post('/admin/logout', $old, $sameSite)->assertRedirectContains('/admin/dashboard?error=Nothing');
        $this->assertAuthenticated('admin');

        // Signed out (another tab signed out, or the session ran out): the login page, as before.
        $this->flushSession();
        app('auth')->forgetGuards();
        $this->withSession(['_token' => 'current-token-of-this-browser'])
            ->post('/logout', $old, $sameSite)->assertRedirect(route('login'))->assertSessionHas('error', 'Your session has expired. Please try again.');
    }
}
