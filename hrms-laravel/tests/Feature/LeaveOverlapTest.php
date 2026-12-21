<?php

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\LocalDatabaseTestCase;

/** A staff member cannot hold two leave requests for the same date. */
class LeaveOverlapTest extends LocalDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response(['items' => []])]);
    }

    private function day(int $offset): string
    {
        return CarbonImmutable::create(2030, 3, 4)->addDays($offset)->format('Y-m-d'); // from a Monday
    }

    private function apply(int $from, int $to, string $type = 'AL')
    {
        return $this->post('/leave', ['leaveType' => $type, 'startDate' => $this->day($from), 'endDate' => $this->day($to), 'remarks' => 'x']);
    }

    public function test_the_same_day_cannot_be_applied_for_twice(): void
    {
        $user = $this->staff(['hire_date' => '2020-01-01']);
        $this->actingAs($user);
        $count = fn () => DB::table('leave_requests')->where('user_id', $user->id)->count();

        $this->apply(0, 1)->assertSessionHas('message');
        foreach ([[0, 0, 'AL'], [1, 2, 'AL'], [0, 3, 'UL'], [1, 1, 'MC'], [1, 1, 'EL']] as [$from, $to, $type]) {
            $this->apply($from, $to, $type);
            $this->assertStringContainsString('cannot apply for leave on the same day twice', (string) session('error'), "$type $from-$to");
        }
        $this->assertSame(1, $count());

        $this->apply(2, 2)->assertSessionHas('message'); // the next day is free

        // Once cancelled, the dates can be used again.
        $first = DB::table('leave_requests')->where('user_id', $user->id)->orderBy('id')->value('id');
        $this->post('/leave/cancel', ['leaveId' => (string) $first])->assertSessionHas('message');
        $this->apply(0, 1)->assertSessionHas('message');
        $this->assertSame(3, $count());
    }

    public function test_an_admin_amendment_cannot_move_onto_a_taken_day(): void
    {
        $user = $this->staff();
        $leave = fn (int $day) => DB::table('leave_requests')->insertGetId(['user_id' => $user->id, 'leave_type' => 'AL',
            'start_date' => $this->day($day), 'end_date' => $this->day($day), 'total_days' => 1, 'status' => 'APPROVED', 'remarks' => 'x']);
        $leave(0);
        $second = $leave(1);
        $this->actingAs($this->admin('Superadmin'), 'admin');
        $amend = fn (int $from, int $to) => $this->post(route('admin.approvals.legacy'), ['action' => 'amendLeave', 'leaveId' => (string) $second,
            'leaveType' => 'AL', 'startDate' => $this->day($from), 'endDate' => $this->day($to), 'totalDays' => (string) ($to - $from + 1),
            'remarks' => 'x', 'amendmentReason' => 'Asked']);

        $amend(0, 1)->assertRedirectContains('already%20has%20a%20leave%20application');
        $this->assertSame($this->day(1), DB::table('leave_requests')->where('id', $second)->value('start_date'));
        $amend(1, 2)->assertRedirectContains('success='); // its own day does not count against it
    }

    public function test_an_edit_cannot_move_onto_a_taken_day(): void
    {
        $user = $this->staff();
        $this->actingAs($user);
        $this->apply(0, 0);
        $this->apply(1, 1);
        $second = DB::table('leave_requests')->where('user_id', $user->id)->orderByDesc('id')->value('id');
        $edit = fn (int $from, int $to) => $this->post('/leave/update', ['leaveId' => (string) $second, 'leaveType' => 'AL',
            'startDate' => $this->day($from), 'endDate' => $this->day($to), 'remarks' => 'edited']);

        $edit(0, 1);
        $this->assertStringContainsString('cannot apply for leave on the same day twice', (string) session('error'));
        $edit(1, 2)->assertSessionHas('message'); // its own dates do not count against it
    }
}
