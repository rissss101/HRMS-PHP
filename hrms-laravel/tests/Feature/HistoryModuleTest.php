<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\LocalDatabaseTestCase;

class HistoryModuleTest extends LocalDatabaseTestCase
{
    public function test_only_a_superadmin_may_open_the_history(): void
    {
        $this->get('/superadmin/history')->assertRedirect(route('admin.login', ['error' => 'Session expired. Please log in as Superadmin.']));

        foreach ([1, 3, 6] as $role) {
            $this->actingAs($this->staff(['role_id' => $role]), 'web')->get('/superadmin/history')->assertForbidden();
            $this->app['auth']->forgetGuards();
        }

        $this->actingAs($this->admin('HR Admin'), 'admin')->get('/superadmin/history')->assertForbidden();
        $this->app['auth']->forgetGuards();

        $this->actingAs($this->admin('Superadmin'), 'admin')->get('/SuperadminHistory')->assertOk();
        $this->app['auth']->forgetGuards();

        $this->actingAs($this->staff(['role_id' => 5]), 'web')->get('/admin/history')->assertOk();
    }

    public function test_every_kind_of_record_is_listed_and_escaped(): void
    {
        $staff = $this->staff(['full_name' => 'History <b>Person</b>']);
        DB::table('leave_requests')->insert(['user_id' => $staff->id, 'leave_type' => 'AL', 'start_date' => '2090-03-01',
            'end_date' => '2090-03-02', 'total_days' => 2, 'status' => 'APPROVED', 'remarks' => 'leave-marker']);
        DB::table('claims')->insert(['user_id' => $staff->id, 'claim_type' => 'MEAL', 'amount' => 1234.5,
            'status' => 'PENDING', 'remarks' => 'claim-marker', 'created_at' => '2030-04-05 10:00:00']);
        DB::table('activity_reports')->insert(['user_id' => $staff->id, 'category' => 'MEETING', 'activity_name' => 'activity-marker',
            'activity_date' => '2090-05-06', 'location' => 'Somewhere', 'status' => 'PENDING']);
        DB::table('attendance_logs')->insert(['user_id' => $staff->id, 'attendance_date' => '2090-06-07',
            'clock_in_time' => '2090-06-07 08:00:00', 'clock_out_time' => '2090-06-07 19:30:00', 'total_hours' => 11.5,
            'status' => 'LATE', 'work_mode' => 'OFFICE', 'remarks' => 'attendance-marker']);

        $this->actingAs($this->admin('Superadmin'), 'admin')
            ->get('/superadmin/history?category=claims&dateFilter=this_month&staffFilter=%22%3E%3Cscript%3E')
            ->assertOk()
            ->assertSee('leave-marker')->assertSee('Annual Leave (AL)')
            ->assertSee('claim-marker')->assertSee('RM 1,234.50')->assertSee('2030-04-05')
            ->assertSee('activity-marker')->assertSee('All Day')
            ->assertSee('attendance-marker')->assertSee('2h')
            ->assertSee('History &lt;b&gt;Person&lt;/b&gt;', false)
            ->assertDontSee('<b>Person</b>', false)
            ->assertDontSee('"><script>', false)
            ->assertSee('<option value="claim" selected', false)
            ->assertSee('<option value="THIS_MONTH" selected', false);
    }
}
