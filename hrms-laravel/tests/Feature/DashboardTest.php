<?php

namespace Tests\Feature;

use App\Models\User;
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

    public function test_late_attendance_box_adds_up_the_late_time_of_this_year(): void
    {
        $u = $this->staff();
        $year = today()->year;
        $this->clockedIn($u->id, "$year-01-05", '09:20:45', 'LATE');         // 20 minutes: the page shows 09:20 AM
        $this->clockedIn($u->id, "$year-02-03", '11:05:00', 'LATE');         // 2 hours 5 minutes
        $this->clockedIn($u->id, "$year-12-31", '10:00:00', 'MISSED_PUNCH'); // 1 hour: late, and forgot to clock out

        $this->assertLateBox($u, '3h 25m', '3 late days, counted from 9:00 AM');
    }

    public function test_late_attendance_box_leaves_out_every_other_day(): void
    {
        $u = $this->staff();
        $year = today()->year;
        $this->clockedIn($u->id, "$year-01-05", '09:16:00', 'LATE');         // the only day that counts
        $this->clockedIn($u->id, "$year-01-06", '09:15:00', 'MISSED_PUNCH'); // within the grace time
        $this->clockedIn($u->id, "$year-01-07", '08:50:00', 'LATE');         // corrected to an early time, still marked LATE
        $this->clockedIn($u->id, "$year-01-08", null, 'LATE');
        foreach (['PRESENT', 'HALF_DAY', 'ON_LEAVE', 'ACTIVITY', 'ABSENT'] as $i => $status) {
            $this->clockedIn($u->id, "$year-02-0".($i + 1), '14:00:00', $status);
        }
        $this->clockedIn($u->id, ($year - 1).'-12-31', '11:00:00', 'LATE');
        $this->clockedIn($u->id, ($year + 1).'-01-01', '11:00:00', 'LATE');
        $this->clockedIn($this->staff()->id, "$year-01-05", '11:00:00', 'LATE');

        $this->assertLateBox($u, '16 mins', '1 late day, counted from 9:00 AM');
    }

    public function test_late_attendance_box_without_late_days(): void
    {
        $this->assertLateBox($this->staff(), '0 hrs', 'No late days');
    }

    private function clockedIn(int $userId, string $date, ?string $time, string $status): void
    {
        DB::table('attendance_logs')->insert(['user_id' => $userId, 'attendance_date' => $date,
            'clock_in_time' => $time === null ? null : "$date $time", 'status' => $status]);
    }

    private function assertLateBox(User $user, string $time, string $days): void
    {
        $html = $this->actingAs($user, 'web')->get(route('dashboard'))->assertOk()->getContent();

        $this->assertSame(1, preg_match('~aria-label="Late attendance this year">(.*?)</section>~s', $html, $box));
        $this->assertSame("Late Attendance $time total in ".today()->year." schedule $days",
            trim(preg_replace('/(\s|&nbsp;)+/', ' ', strip_tags($box[1])))); // "schedule" is the icon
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
        DB::table('notifications')->insert(['user_id' => $u->id, 'type' => 'STATUTORY_REMINDER', 'title' => 'Update bank', 'message' => 'Please update', 'is_read' => 0]);

        $html = $this->actingAs($u, 'web')->get(route('dashboard'))->getContent();

        $this->assertStringContainsString('Update bank', $html);
        $this->assertStringContainsString('Update Profile', $html);
    }
}
