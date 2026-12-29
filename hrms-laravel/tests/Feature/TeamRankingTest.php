<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AttendanceService;
use Illuminate\Support\Facades\DB;
use Tests\LocalDatabaseTestCase;

/** Team Ranking on the Team page (new on request, 2026-12-28). The dates are far in the future: no local records there. */
class TeamRankingTest extends LocalDatabaseTestCase
{
    private User $hod;

    private User $aina;

    private User $zul;

    protected function setUp(): void
    {
        parent::setUp();
        $this->hod = $this->staff(['role_id' => 2]);
        $this->aina = $this->staff(['manager_id' => $this->hod->id, 'full_name' => 'Aina']);
        $this->zul = $this->staff(['manager_id' => $this->hod->id, 'full_name' => 'Zul']);
        $this->actingAs($this->hod, 'web');
    }

    private function ranking(string $type, string $filter = 'MONTHLY', string $target = '2031-03', array $more = []): array
    {
        return $this->getJson(route('team.ranking', ['type' => $type, 'filterType' => $filter, 'dateTarget' => $target] + $more))->assertOk()->json();
    }

    private function claim(User $who, string $type, string $amount, string $status, string $day, ?string $actual = null): void
    {
        $id = DB::table('claims')->insertGetId(['user_id' => $who->id, 'claim_type' => $type, 'amount' => $amount, 'status' => $status,
            'purchase_date' => $day, 'proposed_date' => $type === 'ADVANCE' ? $day : null, 'remarks' => "$type $amount"]);
        if ($actual !== null) {
            DB::table('cash_advance_settlements')->insert(['claim_id' => $id, 'purpose' => 'PURCHASE', 'actual_amount' => $actual]);
        }
    }

    private function leave(User $who, string $type, string $from, string $to, string $days, string $status = 'APPROVED'): void
    {
        DB::table('leave_requests')->insert(['user_id' => $who->id, 'leave_type' => $type, 'start_date' => $from, 'end_date' => $to,
            'total_days' => $days, 'status' => $status, 'remarks' => 'family']);
    }

    private function clockIn(User $who, string $at, string $status): void
    {
        DB::table('attendance_logs')->insert(['user_id' => $who->id, 'attendance_date' => substr($at, 0, 10), 'clock_in_time' => $at, 'status' => $status]);
    }

    private function brief(array $data): array
    {
        return array_map(fn ($r) => [$r['rank'], $r['name'], $r['valueText'], $r['note']], $data['rows']);
    }

    public function test_claims_rank_by_approved_amount_and_advances_count_only_when_completed(): void
    {
        $this->claim($this->aina, 'MEAL', '30.10', 'AWAITING_PAYOUT', '2031-03-01');
        $this->claim($this->aina, 'MILEAGE', '1000.20', 'COMPLETED', '2031-03-31');
        $this->claim($this->aina, 'MEAL', '999.00', 'PENDING_SV', '2031-03-05');
        $this->claim($this->aina, 'MEAL', '999.00', 'REJECTED', '2031-03-05');
        $this->claim($this->aina, 'MEAL', '999.00', 'BLOCKED', '2031-03-05');
        $this->claim($this->aina, 'MEAL', '5.00', 'COMPLETED', '2031-04-01'); // the next month
        foreach (['PENDING_SV', 'APPROVED', 'PENDING_VERIFICATION', 'AWAITING_PAYOUT', 'INCOMPLETE'] as $open) {
            $this->claim($this->zul, 'ADVANCE', '5000.00', $open, '2031-03-10');
        }
        $this->claim($this->zul, 'ADVANCE', '500.00', 'COMPLETED', '2031-03-10', '420.00');
        $this->claim($this->zul, 'ADVANCE', '100.00', 'COMPLETED', '2031-03-11'); // settled before the actual amount existed

        $data = $this->ranking('CLAIM');
        $this->assertSame([[1, 'Aina', 'RM 1,030.30', '2 claims'], [2, 'Zul', 'RM 520.00', '2 claims']], $this->brief($data));
        $this->assertSame(['2031-03-31', 'Mileage Claim', 'MILEAGE 1000.20', '1,000.20', 'Completed'], $data['rows'][0]['records'][0]);
        $this->assertSame([['2031-03-11', 'Cash Advance', 'ADVANCE 100.00', '100.00', 'Completed'], ['2031-03-10', 'Cash Advance', 'ADVANCE 500.00', '420.00', 'Completed']],
            $data['rows'][1]['records']);
        $this->assertSame([['Total (2 claims)', 'RM 520.00']], $data['rows'][1]['totals']);
        $this->assertSame('RM 1,035.30', $this->ranking('CLAIM', 'YEARLY', '2031')['rows'][0]['valueText']);
        $this->assertSame('RM 5.00', $this->ranking('CLAIM', 'QUARTERLY', '2031-Q2')['rows'][0]['valueText']);
    }

    public function test_leave_is_split_by_type_and_counts_only_the_days_inside_the_period(): void
    {
        $this->leave($this->aina, 'AL', '2031-03-10', '2031-03-12', '3');
        $this->leave($this->aina, 'EL', '2031-03-17', '2031-03-17', '0.5', 'COMPLETED');
        $this->leave($this->aina, 'UNPAID_LEAVE', '2031-03-18', '2031-03-18', '1');
        $this->leave($this->aina, 'MEDICAL', '2031-03-19', '2031-03-20', '2', 'PENDING_CANCELLATION');
        $this->leave($this->aina, 'AL', '2031-03-25', '2031-03-26', '2', 'REJECTED');
        $this->leave($this->zul, 'AL', '2031-07-28', '2031-08-06', '8'); // Mon to Wed: 4 working days in July, 4 in August

        $row = $this->ranking('LEAVE')['rows'][0];
        $this->assertSame(['Aina', '6.5 days', 'AL 3 · EL 0.5 · UL 1 · MC 2'], [$row['name'], $row['valueText'], $row['note']]);
        $this->assertSame(['AL', 'EL', 'UL', 'MC'], array_column($row['parts'], 'code'));
        // 2026-12-29: the days left of the year in brackets (AL 18, EL 3, UL 90, MC 14); the line under the name is unchanged.
        $this->assertEquals([15, 2.5, 89, 12], array_column($row['parts'], 'balance'));
        $this->assertSame([['Annual Leave', '3 days (15 left)'], ['Emergency Leave', '0.5 days (2.5 left)'], ['Unpaid Leave', '1 day (89 left)'],
            ['Medical Leave', '2 days (12 left)'], ['Total', '6.5 days']], $row['totals']);
        $this->assertCount(4, $row['records']);

        $july = $this->ranking('LEAVE', 'MONTHLY', '2031-07')['rows'][0];
        $august = $this->ranking('LEAVE', 'MONTHLY', '2031-08')['rows'][0];
        $this->assertSame(['4 days', '4 of 8'], [$july['valueText'], $july['records'][0][3]]);
        $this->assertSame('4 days', $august['valueText']);
        // The bracket is the whole year: July shows 4 days used of the period but 10 left of 18 (8 taken in the year).
        $this->assertEquals([4, 10], [$july['parts'][0]['value'], $july['parts'][0]['balance']]);
        $this->assertSame(0, DB::table('leave_balances')->where('user_id', $this->zul->id)->count()); // the chart writes nothing
        $this->assertSame('8 days', $this->ranking('LEAVE', 'QUARTERLY', '2031-Q3')['rows'][0]['valueText']);
    }

    public function test_lateness_shows_time_and_days_and_ranks_by_either(): void
    {
        $this->clockIn($this->aina, '2031-03-03 10:30:59', 'LATE');          // 90 minutes from 9:00
        $this->clockIn($this->zul, '2031-03-03 09:15:01', 'LATE');           // 15
        $this->clockIn($this->zul, '2031-03-04 09:20:00', 'MISSED_PUNCH');   // 20, late as well
        $this->clockIn($this->zul, '2031-03-05 11:00:00', 'PRESENT');        // amended by a Superadmin: not late
        $this->clockIn($this->zul, '2031-03-06 09:10:00', 'MISSED_PUNCH');   // in time

        $time = $this->ranking('LATE');
        $this->assertSame([[1, 'Aina', '1h 30m', '1 late day'], [2, 'Zul', '35 mins', '2 late days']], $this->brief($time));
        $this->assertSame([[1, 'Zul', '2 late days', '35 mins late in total'], [2, 'Aina', '1 late day', '1h 30m late in total']],
            $this->brief($this->ranking('LATE', more: ['rankBy' => 'DAYS'])));
        $this->assertSame([['2031-03-04', '09:20 AM', '20 mins', 'Office'], ['2031-03-03', '09:15 AM', '15 mins', 'Office']], $time['rows'][1]['records']);
        $this->assertSame([['Total (2 late days)', '35 mins']], $time['rows'][1]['totals']);
    }

    /** The dashboard box and the chart of the same year show the same figure. */
    public function test_the_dashboard_box_and_the_yearly_ranking_agree(): void
    {
        $this->travelTo('2031-06-01 12:00:00');
        $this->clockIn($this->aina, '2031-01-02 09:40:00', 'LATE');
        $this->clockIn($this->aina, '2031-12-31 09:30:00', 'MISSED_PUNCH');
        $this->clockIn($this->aina, '2030-12-31 12:00:00', 'LATE');
        $this->assertSame(['days' => 2, 'minutes' => 70], app(AttendanceService::class)->lateThisYear($this->aina->id));
        $this->assertSame('1h 10m', $this->ranking('LATE', 'YEARLY', '2031')['rows'][0]['valueText']);
    }

    public function test_everyone_is_listed_and_equal_totals_share_a_rank(): void
    {
        $mei = $this->staff(['manager_id' => $this->hod->id, 'full_name' => 'Mei']);
        $this->staff(['manager_id' => $this->hod->id, 'full_name' => 'Ben']);
        $this->staff(['manager_id' => $this->hod->id, 'full_name' => 'Gone', 'account_status' => 'DISABLED']);
        $this->claim($this->zul, 'MEAL', '10.00', 'COMPLETED', '2031-03-01');
        $this->claim($mei, 'MEAL', '10.00', 'COMPLETED', '2031-03-01');

        $this->assertSame([[1, 'Mei'], [1, 'Zul'], [3, 'Aina'], [3, 'Ben']], array_map(fn ($r) => [$r['rank'], $r['name']], $this->ranking('CLAIM')['rows']));
    }

    public function test_who_sees_whom(): void
    {
        $stranger = $this->staff(['full_name' => 'Other Team']);
        $names = fn () => array_column($this->ranking('CLAIM')['rows'], 'name');
        $this->assertSame(['Aina', 'Zul'], $names());

        $this->actingAs($this->staff(['role_id' => 6]), 'web');
        $this->assertSame([], array_diff(['Aina', 'Zul', 'Other Team'], $names()));

        $this->actingAs($stranger, 'web')->getJson(route('team.ranking', ['type' => 'CLAIM']))->assertForbidden()
            ->assertExactJson(['error' => 'Access denied. Supervisor or Management role required.']);
        $this->app['auth']->forgetGuards();
        $this->getJson(route('team.ranking'))->assertUnauthorized();
    }

    /** New on request (2026-12-29): those who see everyone can narrow the chart to one department; an HOD cannot. */
    public function test_the_ceo_can_choose_a_department(): void
    {
        $ceo = $this->staff(['role_id' => 6]);
        $sales = $this->staff(['full_name' => 'Sales Person', 'department_id' => 3]);
        $finance = $this->staff(['full_name' => 'Finance Person', 'department_id' => 2]);
        $this->actingAs($ceo, 'web');
        $names = fn (array $more) => array_column($this->ranking('CLAIM', 'MONTHLY', '2031-03', $more)['rows'], 'name');

        $this->assertContains('Sales Person', $names([]));
        $this->assertContains('Finance Person', $names([]));
        $sales = $names(['department' => 'Sales']);
        $this->assertContains('Sales Person', $sales);
        $this->assertNotContains('Finance Person', $sales);
        $this->assertSame([], $names(['department' => 'Nowhere']));
        $this->get(route('team.index'))->assertOk()->assertSee('id="rankingDepartment"', false)->assertSee('All departments');

        $this->actingAs($this->hod, 'web');
        $this->assertSame(['Aina', 'Zul'], $names(['department' => 'Sales'])); // ignored for an HOD
        $this->get(route('team.index'))->assertOk()->assertDontSee('id="rankingDepartment"', false);
    }

    public function test_a_wrong_choice_is_refused_and_the_page_has_the_chart(): void
    {
        $this->getJson(route('team.ranking', ['type' => 'SALARY']))->assertStatus(400)->assertExactJson(['error' => 'Invalid type or period selected.']);
        $this->getJson(route('team.ranking', ['type' => 'CLAIM', 'filterType' => 'QUARTERLY', 'dateTarget' => 'x']))->assertStatus(400);
        $this->get(route('team.index'))->assertOk()->assertSee('id="teamRanking"', false)->assertSee('Attendance (Late)')->assertSee('assets/js/team-ranking.js');
    }
}
