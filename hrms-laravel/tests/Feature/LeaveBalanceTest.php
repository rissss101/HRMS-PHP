<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Balance;
use App\Services\LeaveBalanceService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\LocalDatabaseTestCase;

/** Module 19: Emergency-to-Unpaid split, strict balances, carry-forward, Manage Leave. */
class LeaveBalanceTest extends LocalDatabaseTestCase
{
    private CarbonImmutable $monday;

    protected function setUp(): void
    {
        parent::setUp();
        $this->monday = CarbonImmutable::create(2030, 3, 1)->next(CarbonImmutable::MONDAY);
        Http::preventStrayRequests();
        Http::fake(['www.googleapis.com/*' => Http::response(['items' => [
            ['summary' => 'Test Holiday', 'start' => ['date' => $this->day(2)]],
        ]])]);
    }

    private function day(int $offset): string
    {
        return $this->monday->addDays($offset)->format('Y-m-d');
    }

    private function row(User $user, array $values = []): int
    {
        return DB::table('leave_requests')->insertGetId($values + [
            'user_id' => $user->id, 'leave_type' => 'AL', 'start_date' => $this->day(0), 'end_date' => $this->day(1),
            'total_days' => 2, 'status' => 'PENDING', 'remarks' => 'x',
        ]);
    }

    /** [type, status, days] of every request of the user, oldest first. */
    private function requests(User $user): array
    {
        return DB::table('leave_requests')->where('user_id', $user->id)->orderBy('id')->get()
            ->map(fn ($r) => [$r->leave_type, $r->status, (float) $r->total_days])->all();
    }

    private function emergency(User $user, array $extra = [], int $from = 0, int $to = 4)
    {
        return $this->actingAs($user, 'web')->post('/leave', $extra + [
            'leaveType' => 'EL', 'startDate' => $this->day($from), 'endDate' => $this->day($to), 'remarks' => 'Urgent',
        ]);
    }

    private function preview(int $from, int $to): array
    {
        return $this->getJson('/leave/el-preview?startDate='.$this->day($from).'&endDate='.$this->day($to))->assertOk()->json();
    }

    private function balance(User $user, string $type, int $year = 2030): Balance
    {
        return app(LeaveBalanceService::class)->get((int) $user->id, $type, $year);
    }

    public function test_emergency_leave_over_the_balance_becomes_unpaid_after_confirmation(): void
    {
        $user = $this->staff();
        $this->actingAs($user, 'web');
        $preview = $this->preview(0, 4); // 4 working days, 3 days of EL
        $this->assertTrue($preview['confirm']);

        $this->emergency($user);
        $this->assertStringContainsString('confirm', session('error'));
        $this->assertSame([], $this->requests($user));

        $this->emergency($user, ['confirmedUlDays' => (string) $preview['token']])->assertSessionHas('message');
        $rows = $this->requests($user);
        $this->assertEqualsCanonicalizing([['EL', 'APPROVED', 3.0], ['UL', 'PENDING', 1.0]], $rows);
        $this->assertSame(3.0, $this->balance($user, 'EL')->used);
        $this->assertSame(0.0, $this->balance($user, 'EL')->remaining());
    }

    public function test_emergency_leave_with_no_balance_is_all_unpaid(): void
    {
        $user = $this->staff();
        DB::table('leave_balances')->insert(['user_id' => $user->id, 'leave_type' => 'EL', 'year' => 2030, 'total_allocated' => 0, 'total_used' => 0]);
        $this->actingAs($user, 'web');

        $this->emergency($user, ['confirmedUlDays' => (string) $this->preview(0, 1)['token']], 0, 1)->assertSessionHas('message');

        $this->assertSame([['UL', 'PENDING', 2.0]], $this->requests($user));
    }

    public function test_emergency_leave_within_the_balance_is_not_split(): void
    {
        $user = $this->staff();
        $this->actingAs($user, 'web');
        $this->assertFalse($this->preview(0, 3)['confirm']); // 3 working days, the holiday is free

        $this->emergency($user, [], 0, 3)->assertSessionHas('message');

        $this->assertSame([['EL', 'APPROVED', 3.0]], $this->requests($user));
    }

    public function test_approval_is_refused_over_the_balance(): void
    {
        $boss = $this->staff(['role_id' => 2]);
        $user = $this->staff(['manager_id' => $boss->id]);
        DB::table('leave_balances')->insert(['user_id' => $user->id, 'leave_type' => 'AL', 'year' => 2030, 'total_allocated' => 1, 'total_used' => 0]);
        $id = $this->row($user);

        $this->actingAs($boss, 'web')->post(route('approvals.approve'), ['type' => 'leave', 'requestId' => (string) $id, 'action' => 'Approve']);

        $this->assertSame('PENDING', DB::table('leave_requests')->where('id', $id)->value('status'));
        $this->assertSame(0.0, $this->balance($user, 'AL')->used);
    }

    public function test_carry_forward_runs_once_and_keeps_adjustments(): void
    {
        $user = $this->staff();
        $service = app(LeaveBalanceService::class);
        $admin = $this->admin('Superadmin');
        $this->row($user, ['status' => 'COMPLETED', 'start_date' => '2029-03-05', 'end_date' => '2029-03-20', 'total_days' => 16]);
        DB::table('leave_balances')->insert(['user_id' => $user->id, 'leave_type' => 'AL', 'year' => 2029, 'total_allocated' => 18, 'total_used' => 0]);

        $service->carryForward(2030);
        $this->assertSame(20.0, $this->balance($user, 'AL')->allocated); // 18 + the 2 days left of 2029
        $service->adjust((int) $user->id, 'AL', 2030, 'ADD', 4, 20.0, false, 'Long service', $admin->username);
        $service->carryForward(2030);

        $this->assertSame(24.0, $this->balance($user, 'AL')->allocated);
    }

    public function test_quota_adjustment_is_superadmin_only_and_recorded(): void
    {
        $user = $this->staff();
        $data = ['tab' => 'quota', 'action' => 'adjust', 'year' => '2030', 'userId' => (string) $user->id, 'leaveType' => 'MC',
            'adjustment' => 'ADD', 'days' => '2', 'reason' => 'Special case', 'expectedOld' => '14'];

        $this->post(route('admin.leave.manage.update'), $data)->assertRedirect();
        $this->actingAs($this->admin('HR Admin'), 'admin')->post(route('admin.leave.manage.update'), $data)->assertForbidden();
        $this->assertSame(0, DB::table('leave_balance_adjustments')->where('user_id', $user->id)->count());

        $this->actingAs($this->admin('Superadmin'), 'admin')->post(route('admin.leave.manage.update'), $data);

        $this->assertNull(session('manageLeave.error'));
        $this->assertSame(16.0, $this->balance($user, 'MC')->allocated);
        $this->assertSame(1, DB::table('leave_balance_adjustments')->where('user_id', $user->id)->count());
        $this->get(route('admin.leave.manage', ['tab' => 'quota', 'year' => 2030, 'history' => $user->id]))
            ->assertOk()->assertSee('Special case')->assertSee('quotaModal', false);
    }

    public function test_adding_a_holiday_offers_and_applies_a_recalculation(): void
    {
        $user = $this->staff();
        $id = $this->row($user, ['status' => 'APPROVED']);
        $this->actingAs($this->admin('Superadmin'), 'admin');
        $post = fn (array $data) => $this->post(route('admin.leave.manage.update'), $data + ['year' => 2030]);

        $post(['action' => 'add', 'date' => $this->day(1), 'name' => 'Special Day', 'note' => ''])->assertRedirect(); $this->assertNull(session('manageLeave.error'));
        $this->assertSame(1, DB::table('public_holidays')->where('holiday_date', $this->day(1))->count());

        $this->get(route('admin.leave.manage', ['year' => 2030, 'review' => $this->day(1)]))->assertOk()
            ->assertSee('Special Day')
            ->assertSee('name="newDays_'.$id.'" value="1"', false);

        $post(['action' => 'recalculate', 'leaveId' => [(string) $id], 'newDays_'.$id => '1']);

        $this->assertSame(1.0, (float) DB::table('leave_requests')->where('id', $id)->value('total_days'));
        $this->assertSame(1.0, $this->balance($user, 'AL')->used);
    }

    public function test_a_google_holiday_can_be_removed_and_restored(): void
    {
        $this->actingAs($this->admin('Superadmin'), 'admin');
        $post = fn (string $action) => $this->post(route('admin.leave.manage.update'),
            ['action' => $action, 'date' => $this->day(2), 'year' => 2030, 'confirm' => 'yes']);
        $working = fn () => $this->getJson('/leave/working-days?startDate='.$this->day(2).'&endDate='.$this->day(2));

        $this->get(route('admin.leave.manage', ['year' => 2030]))->assertOk()->assertSee('Test Holiday');
        $post('removeGoogle');
        $this->actingAs($this->staff(), 'web');
        $working()->assertJson(['workingDays' => 1]);
        $post('restore');
        $working()->assertJson(['workingDays' => 0]);
    }

    public function test_the_admin_amend_dialog_can_count_working_days(): void
    {
        $this->actingAs($this->admin('HR Admin'), 'admin')
            ->getJson('/leave/working-days?startDate='.$this->day(0).'&endDate='.$this->day(4))
            ->assertOk()->assertJson(['success' => true, 'workingDays' => 4]);
    }

    public function test_balance_maintenance_page_access(): void
    {
        $this->get(route('admin.leave.balance'))->assertRedirect();
        $this->actingAs($this->admin('HR Admin'), 'admin')->get(route('admin.leave.balance'))->assertOk();
    }
}
