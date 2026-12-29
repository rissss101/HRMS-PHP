<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureOnboarded;
use Illuminate\Support\Facades\DB;
use Tests\LocalDatabaseTestCase;

// New rule on request (29 December 2026): staff who have not finished onboarding see only the onboarding page.
class OnboardingGateTest extends LocalDatabaseTestCase
{
    public function test_every_other_page_sends_a_new_user_back_to_onboarding(): void
    {
        $new = $this->staff(['is_onboarded' => 0]);

        $pages = ['/dashboard', '/dashboard.jsp', '/attendance', '/Attendance', '/activity', '/Payroll', '/my-payroll', '/team',
            '/leave', '/claims', '/profile', '/approvals', '/finance/payouts', '/HrDirectory', '/admin/users', '/admin/dashboard',
            '/UploadPayslips', '/superadmin/history', '/calendar', '/', '/Upload/Employees/1/IC_document.pdf'];
        foreach ($pages as $page) {
            $this->actingAs($new)->get($page)->assertRedirect(route('onboarding.show'));
        }

        $this->actingAs($new)->get('/onboarding')->assertOk()->assertSee('onboardingLogout');
        $this->actingAs($new)->get('/onboarding.jsp')->assertOk();
    }

    public function test_a_new_user_cannot_save_anything_else(): void
    {
        $new = $this->staff(['is_onboarded' => 0]);
        $before = DB::table('activity_reports')->count();

        $this->actingAs($new)->post('/activity', ['activityDate' => today()->format('Y-m-d'), 'description' => 'x'])
            ->assertRedirect(route('onboarding.show'));
        $this->assertSame($before, DB::table('activity_reports')->count());

        $this->actingAs($new)->postJson('/attendance/clock-in', ['latitude' => 3.1, 'longitude' => 101.6])
            ->assertForbidden()->assertExactJson(['success' => false, 'error' => EnsureOnboarded::BLOCKED]);
        $this->assertSame(0, DB::table('attendance_logs')->where('user_id', $new->id)->count());

        $this->actingAs($new)->getJson('/api/notifications')->assertForbidden();
    }

    public function test_back_to_the_sign_in_pages_logs_the_user_out(): void
    {
        foreach (['/auth', '/auth/authenticator', '/login.jsp'] as $page) {
            $this->actingAs($this->staff(['is_onboarded' => 0]))->get($page)
                ->assertRedirect(route('login'))->assertSessionHas('message', EnsureOnboarded::LOGGED_OUT);
            $this->assertGuest('web');
            $this->get('/dashboard')->assertRedirect(route('login', ['error' => 'Session expired. Please log in.']));
        }
    }

    public function test_log_out_from_onboarding_says_why(): void
    {
        $this->actingAs($this->staff(['is_onboarded' => 0]))->post('/logout')
            ->assertRedirect(route('login'))->assertSessionHas('message', EnsureOnboarded::LOGGED_OUT);
        $this->assertGuest('web');

        $this->actingAs($this->staff())->post('/logout')->assertSessionHas('message', 'You have been logged out.');
    }

    public function test_onboarded_staff_are_not_affected(): void
    {
        $user = $this->staff();

        foreach (['/dashboard', '/attendance', '/activity', '/Payroll', '/profile'] as $page) {
            $this->actingAs($user)->get($page)->assertOk();
        }
        $this->actingAs($user)->get('/onboarding')->assertRedirect(route('dashboard'));
    }

    public function test_the_back_button_is_caught_in_the_browser(): void
    {
        $login = $this->get('/auth')->assertSee("addEventListener('pageshow'", false)->assertSee('event.persisted', false);
        $this->assertStringContainsString('no-store', (string) $login->headers->get('Cache-Control'));
        $this->actingAs($this->staff(['is_onboarded' => 0]))->get('/onboarding')
            ->assertSee('history.pushState', false)->assertSee("addEventListener('popstate'", false);
    }
}
