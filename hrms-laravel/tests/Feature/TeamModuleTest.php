<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\LocalDatabaseTestCase;

class TeamModuleTest extends LocalDatabaseTestCase
{
    private function page($user, array $query = [], string $guard = 'web')
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, $guard)->get(route('team.index', $query));
    }

    public function test_guest_goes_to_login_with_expired_message(): void
    {
        $this->get(route('team.index'))->assertRedirect(route('login', ['error' => 'Session expired. Please log in.']));
    }

    public function test_plain_staff_is_sent_to_the_dashboard_with_the_java_message(): void
    {
        $this->page($this->staff())->assertRedirect(route('dashboard', ['error' => 'Access denied. Supervisor or Management role required.']));
    }

    public function test_hod_sees_only_direct_reports_everywhere(): void
    {
        $hod = $this->staff(['role_id' => 2]);
        $mine = $this->staff(['manager_id' => $hod->id, 'full_name' => "Mine O'Brien"]);
        $other = $this->staff(['full_name' => 'Not Mine']);
        $day = today()->format('Y-m-d');

        foreach ([$mine, $other] as $u) {
            DB::table('leave_requests')->insert(['user_id' => $u->id, 'leave_type' => 'AL', 'start_date' => $day, 'end_date' => $day, 'status' => 'PENDING', 'remarks' => 'r', 'total_days' => 1]);
            DB::table('claims')->insert(['user_id' => $u->id, 'claim_type' => 'MEAL', 'amount' => '1234.50', 'remarks' => 'x', 'status' => 'PENDING_SV', 'purchase_date' => $day]);
            DB::table('activity_reports')->insert(['user_id' => $u->id, 'category' => 'MEETING', 'activity_name' => 'Kickoff', 'activity_date' => $day, 'status' => 'PENDING']);
        }
        DB::table('attendance_logs')->insert(['user_id' => $mine->id, 'attendance_date' => $day, 'clock_in_time' => $day.' 08:50:00', 'status' => 'PRESENT', 'work_mode' => 'OFFICE']);

        $html = $this->page($hod)->assertOk()->getContent();

        $this->assertStringContainsString('Mine O&#039;Brien', $html);
        $this->assertStringNotContainsString('Not Mine', $html);
        $this->assertStringContainsString('1,234.50', $html);
        $this->assertStringContainsString('Kickoff', $html);
        $this->assertStringContainsString('Working', $html);
        $this->assertMatchesRegularExpression('/of 1 present/', $html);
        // the quote in a name must not break out of the script argument
        $this->assertStringNotContainsString("openLeaveModal('Mine O'Brien'", $html);
    }

    public function test_attendance_correction_gets_an_approve_form_that_returns_to_the_team_page(): void
    {
        $hod = $this->staff(['role_id' => 2]);
        $mine = $this->staff(['manager_id' => $hod->id]);
        $day = today()->format('Y-m-d');
        $logId = DB::table('attendance_logs')->insertGetId([
            'user_id' => $mine->id, 'attendance_date' => $day, 'clock_in_time' => $day.' 08:50:00', 'status' => 'MISSED_PUNCH',
            'work_mode' => 'OFFICE', 'correction_requested' => 1, 'proposed_clock_out' => $day.' 18:00:00', 'correction_reason' => 'Forgot',
        ]);

        $html = $this->page($hod)->assertOk()->getContent();
        // 2026-12-16: a supervisor sees the request but only a Superadmin can approve it
        $this->assertStringNotContainsString(route('attendance.approveCorrection'), $html);
        $this->assertStringContainsString('Awaiting Superadmin', $html);
        $this->assertStringContainsString('Forgot', $html);
        $this->assertStringNotContainsString('openAmendAttendanceModal.apply', $html); // not a superadmin

        $this->app['auth']->forgetGuards();
        $this->actingAs($hod, 'web')->post(route('attendance.approveCorrection'), [
            'logId' => (string) $logId, 'redirectUrl' => route('team.index', ['tab' => 'attendance']),
        ])->assertRedirectContains('/team?tab=attendance&error=');
        $this->assertSame(1, (int) DB::table('attendance_logs')->where('id', $logId)->value('correction_requested'));
    }

    public function test_admin_portal_sees_the_whole_organisation_with_amend_buttons(): void
    {
        $admin = $this->admin('Superadmin');
        $u = $this->staff(['full_name' => 'Someone Everywhere']);
        $day = today()->format('Y-m-d');
        DB::table('attendance_logs')->insert(['user_id' => $u->id, 'attendance_date' => $day, 'status' => 'PRESENT', 'work_mode' => 'OFFICE']);

        $html = $this->page($admin, [], 'admin')->assertOk()->getContent();

        $this->assertStringContainsString('Someone Everywhere', $html);
        $this->assertStringContainsString('openAmendAttendanceModal.apply', $html);
        $this->assertStringContainsString(route('attendance.amend'), $html);
    }

    public function test_ceo_scope_leaves_out_the_ceo_tier(): void
    {
        $ceo = $this->staff(['role_id' => 6]);
        $boss = $this->staff(['role_id' => 4, 'full_name' => 'Tier Boss']);
        $normal = $this->staff(['full_name' => 'Regular Person']);

        $html = $this->page($ceo)->assertOk()->getContent();

        $this->assertStringContainsString('Regular Person', $html);
        $this->assertStringNotContainsString('Tier Boss', $html);
    }
}
