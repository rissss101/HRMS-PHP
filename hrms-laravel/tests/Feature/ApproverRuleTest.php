<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\LocalDatabaseTestCase;

/** 2026-12-16: an application is decided only by the applicant's own supervisor (HR Admin for CEO-level), never by the applicant. */
class ApproverRuleTest extends LocalDatabaseTestCase
{
    private function leave(int $userId): int
    {
        return DB::table('leave_requests')->insertGetId([
            'user_id' => $userId, 'leave_type' => 'UL', 'start_date' => '2030-03-04', 'end_date' => '2030-03-05',
            'total_days' => 2, 'status' => 'PENDING', 'remarks' => 'x',
        ]);
    }

    private function decide(User $by, int $id, string $route = 'approvals.approve')
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($by, 'web')->post(route($route), ['type' => 'leave', 'requestId' => (string) $id]);
    }

    public function test_only_the_applicants_own_supervisor_decides(): void
    {
        $boss = $this->staff(['role_id' => 2]);
        $otherBoss = $this->staff(['role_id' => 2]);
        $member = $this->staff(['manager_id' => $boss->id]);
        $id = $this->leave($member->id);

        $this->decide($otherBoss, $id, 'approvals.reject')->assertRedirect(route('approvals.index',
            ['type' => 'leave', 'error' => 'You can only approve or reject applications of staff who report to you.']));
        $this->assertSame('PENDING', DB::table('leave_requests')->where('id', $id)->value('status'));

        $this->decide($boss, $id)->assertRedirect(route('approvals.index', ['success' => 'true', 'type' => 'leave', 'action' => 'Approve']));
        $this->assertSame('APPROVED', DB::table('leave_requests')->where('id', $id)->value('status'));
    }

    public function test_nobody_approves_their_own_application(): void
    {
        $boss = $this->staff(['role_id' => 2]);
        $self = $this->staff(['role_id' => 2, 'manager_id' => $boss->id]);
        $own = $this->leave($self->id);
        $this->decide($self, $own)->assertRedirect(route('approvals.index',
            ['type' => 'leave', 'error' => 'You cannot approve or reject your own application.']));

        // An HR staff member with no manager is CEO-level, but still cannot decide their own application.
        $hr = $this->staff(['role_id' => 3, 'department_id' => 1, 'manager_id' => null]);
        $this->decide($hr, $this->leave($hr->id))->assertRedirectContains('error=You%20cannot%20approve');
        $this->actingAs($hr, 'web')->get(route('approvals.index'))->assertOk()->assertDontSee('name="selectedIds[]" value="'.$own.'"', false);
    }

    public function test_the_ceo_sees_and_decides_the_supervisors_who_report_to_them(): void
    {
        $ceo = $this->staff(['role_id' => 6, 'department_id' => 6, 'manager_id' => null]);
        $supervisor = $this->staff(['role_id' => 2, 'manager_id' => $ceo->id, 'full_name' => 'Reports To Ceo']);
        $id = $this->leave($supervisor->id);

        $this->actingAs($ceo, 'web')->get(route('approvals.index'))->assertOk()->assertSee('Reports To Ceo');
        $this->decide($ceo, $id)->assertRedirectContains('success=true');
    }

    public function test_hr_admin_decides_ceo_level_applications_only(): void
    {
        $boss = $this->staff(['role_id' => 2]);
        $ordinary = $this->leave($this->staff(['manager_id' => $boss->id])->id);
        $ceoLevel = $this->leave($this->staff(['role_id' => 6, 'manager_id' => null])->id);
        $this->actingAs($this->admin('HR Admin'), 'admin');

        $this->post(route('admin.approvals.ceo.approve'), ['type' => 'leave', 'requestId' => (string) $ordinary])
            ->assertLandingContains('error=This%20is%20not%20a%20CEO%20application');
        $this->assertSame('PENDING', DB::table('leave_requests')->where('id', $ordinary)->value('status'));

        $this->post(route('admin.approvals.ceo.approve'), ['type' => 'leave', 'requestId' => (string) $ceoLevel])->assertLandingContains('success=');
        $this->assertSame('APPROVED', DB::table('leave_requests')->where('id', $ceoLevel)->value('status'));
    }

    public function test_a_file_over_the_limit_returns_to_the_page_with_a_message(): void
    {
        \Illuminate\Support\Facades\Storage::fake('uploads');
        $user = $this->staff();
        $id = $this->leave($user->id);

        $this->actingAs($user, 'web')->from(route('leave.index'))
            ->post(route('leave.mcSlip'), ['leaveId' => (string) $id, 'mcSlipFile' => \Illuminate\Http\UploadedFile::fake()->create('slip.pdf', 11 * 1024, 'application/pdf')])
            ->assertRedirect(route('leave.index').'?error='.rawurlencode('Upload failed: the file is too large. Maximum 10 MB per file (25 MB for payslips and payout slips).'));
    }

    public function test_hr_admin_cannot_decide_attendance_corrections(): void
    {
        $day = today()->subDays(2)->format('Y-m-d');
        $log = DB::table('attendance_logs')->insertGetId([
            'user_id' => $this->staff()->id, 'attendance_date' => $day, 'clock_in_time' => $day.' 09:00:00', 'status' => 'MISSED_PUNCH',
            'work_mode' => 'OFFICE', 'correction_requested' => 1, 'proposed_clock_out' => $day.' 18:00:00', 'correction_reason' => 'Forgot',
        ]);

        $this->actingAs($this->admin('HR Admin'), 'admin')
            ->post(route('admin.approvals.attendance.approve'), ['attendance_log_id' => (string) $log])
            ->assertLandingContains('error=Only%20Superadmin');
        $this->assertSame(1, (int) DB::table('attendance_logs')->where('id', $log)->value('correction_requested'));
        $this->followingRedirects()->get(route('admin.approvals.index', ['category' => 'attendance', 'status' => 'ALL']))->assertSee('Superadmin only');
    }
}
