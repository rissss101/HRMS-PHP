<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\LocalDatabaseTestCase;

class DashboardTest extends LocalDatabaseTestCase
{
    public function test_guest_is_sent_to_login_with_expired_message(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login', ['error' => 'Session expired. Please log in.']));
    }

    public function test_staff_sees_greeting_balances_and_no_supervisor_section(): void
    {
        $u = $this->staff(['full_name' => 'Aisha Binti Rahman']);
        DB::table('leave_balances')->insert(['user_id' => $u->id, 'leave_type' => 'AL', 'total_allocated' => 10, 'total_used' => 1, 'year' => (int) date('Y')]);
        // used days are recalculated from the leave records
        DB::table('leave_requests')->insert(['user_id' => $u->id, 'leave_type' => 'AL', 'start_date' => date('Y').'-01-05', 'end_date' => date('Y').'-01-05', 'total_days' => 1, 'status' => 'COMPLETED', 'remarks' => 'x']);

        $html = $this->actingAs($u, 'web')->get(route('dashboard'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/Good (Morning|Afternoon|Evening), Aisha!/', $html);
        $this->assertStringContainsString('Staff ID: '.$u->id, $html);
        $this->assertStringContainsString('of 10 remaining', $html);
        $this->assertStringContainsString('1 day used', $html);
        $this->assertStringContainsString('of 14 remaining', $html); // MC default
        $this->assertStringContainsString('of 3 remaining', $html);  // EL default
        $this->assertStringNotContainsString('Supervisor Overview', $html);
        $this->assertStringNotContainsString('Upload Payslip', $html);
    }

    public function test_supervisor_sees_company_wide_pending_counts(): void
    {
        $sv = $this->staff(['role_id' => 2]);
        $before = (int) DB::scalar("SELECT COUNT(*) FROM claims WHERE status='PENDING_SV'");
        $other = $this->staff();
        DB::table('claims')->insert(['user_id' => $other->id, 'claim_type' => 'MEAL', 'amount' => '5.00', 'remarks' => 'x', 'status' => 'PENDING_SV', 'purchase_date' => today()->format('Y-m-d')]);

        $html = $this->actingAs($sv, 'web')->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('Supervisor Overview', $html);
        $n = $before + 1;
        $this->assertStringContainsString("{$n} awaiting review", $html);
        $this->assertStringContainsString("{$n} expense claim".($n !== 1 ? 's' : '').' pending', $html);
        $this->assertStringContainsString(route('approvals.index'), $html);
    }

    public function test_absence_list_shows_approved_leave_and_activity_only(): void
    {
        $u = $this->staff(['full_name' => 'Zed Absent']);
        $day = today()->addYears(20)->format('Y-m-d');
        DB::table('leave_requests')->insert(['user_id' => $u->id, 'leave_type' => 'AL', 'start_date' => $day, 'end_date' => $day, 'status' => 'APPROVED', 'remarks' => 'trip', 'total_days' => 1]);
        DB::table('leave_requests')->insert(['user_id' => $u->id, 'leave_type' => 'AL', 'start_date' => $day, 'end_date' => $day, 'status' => 'PENDING', 'remarks' => 'nope', 'total_days' => 1]);

        $html = $this->actingAs($u, 'web')->get(route('dashboard'))->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'Zed Absent'));
        $this->assertStringContainsString('Annual Leave', $html);
        $this->assertStringContainsString(today()->addYears(20)->format('d M Y'), $html);
    }

    public function test_toast_is_escaped_and_error_wins(): void
    {
        $u = $this->staff();
        $html = $this->actingAs($u, 'web')->get(route('dashboard', ['error' => '<b>Bad</b>', 'message' => 'Fine']))->getContent();

        $this->assertStringContainsString('&lt;b&gt;Bad&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>Bad</b>', $html);
        $this->assertStringContainsString('bg-error-container', $html);
    }

    public function test_unread_notifications_are_listed(): void
    {
        $u = $this->staff();
        DB::table('notifications')->insert(['user_id' => $u->id, 'type' => 'T', 'title' => 'Update bank', 'message' => 'Please update', 'is_read' => 0]);

        $html = $this->actingAs($u, 'web')->get(route('dashboard'))->getContent();

        $this->assertStringContainsString('Update bank', $html);
        $this->assertStringContainsString('Update Profile', $html);
    }
}
