<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\LocalDatabaseTestCase;

class ApprovalModuleTest extends LocalDatabaseTestCase
{
    private const EXPIRED = 'This application has expired and can no longer be approved or rejected.';

    private function supervisor(array $overrides = []): User
    {
        return $this->staff($overrides + ['role_id' => 2, 'full_name' => 'Boss Person']);
    }

    private function member(User $manager, array $overrides = []): User
    {
        return $this->staff($overrides + ['manager_id' => $manager->id, 'full_name' => 'Team Member']);
    }

    private function leave(int $userId, array $values = []): int
    {
        return DB::table('leave_requests')->insertGetId($values + [
            'user_id' => $userId, 'leave_type' => 'AL', 'start_date' => today()->addDay()->format('Y-m-d'),
            'end_date' => today()->addDays(2)->format('Y-m-d'), 'total_days' => 2.0, 'status' => 'PENDING', 'remarks' => 'Trip',
        ]);
    }

    private function claim(int $userId, array $values = []): int
    {
        return DB::table('claims')->insertGetId($values + [
            'user_id' => $userId, 'claim_type' => 'MEAL', 'amount' => '25.50', 'remarks' => 'Lunch',
            'status' => 'PENDING', 'purchase_date' => today()->format('Y-m-d'),
        ]);
    }

    private function activity(int $userId, array $values = []): int
    {
        return DB::table('activity_reports')->insertGetId($values + [
            'user_id' => $userId, 'category' => 'MEETING', 'activity_name' => 'Kickoff', 'activity_date' => today()->addDay()->format('Y-m-d'),
            'status' => 'PENDING',
        ]);
    }

    private function act(User $approver, string $route, array $data)
    {
        return $this->actingAs($approver, 'web')->post(route($route), $data);
    }

    public function test_page_needs_login_and_a_supervisor_or_management_role(): void
    {
        $this->get('/approvals')->assertRedirect(route('login', ['error' => 'Session expired. Please log in.']));

        $this->actingAs($this->staff())->get('/approvals')
            ->assertRedirect(route('dashboard', ['error' => 'Access denied. Supervisor or Management role required.']));

        $this->actingAs($this->supervisor())->get('/approvals')->assertOk()->assertSee('Approval Hub');
        $this->actingAs($this->staff(['role_id' => 6]))->get('/approvals')->assertOk(); // CEO
    }

    public function test_supervisor_sees_only_the_own_team_not_expired_and_escaped(): void
    {
        $boss = $this->supervisor();
        $mine = $this->member($boss, ['full_name' => 'Ann <b>Team</b>']);
        $stranger = $this->staff(['manager_id' => $this->supervisor()->id, 'full_name' => 'Stranger Danger']);

        $this->leave($mine->id);
        $this->leave($mine->id, ['start_date' => today()->subDays(5)->format('Y-m-d'), 'end_date' => today()->subDays(4)->format('Y-m-d')]);
        $this->leave($stranger->id);
        $this->claim($mine->id, ['claim_type' => 'ADVANCE', 'amount' => '120.00']);
        $this->activity($mine->id);

        $page = $this->actingAs($boss)->get('/approvals');
        $page->assertOk()
            ->assertSee('Ann &lt;b&gt;Team&lt;/b&gt;', false)->assertDontSee('Ann <b>Team</b>', false)
            ->assertDontSee('Stranger Danger')
            ->assertSee('Cash Advance')->assertSee('RM 120.00')->assertSee('(Advance: requires receipt after approval)')
            ->assertSee('name="selectedIds[]"', false)->assertSee('Pending Transfer (0)');
        $this->assertSame(1, substr_count($page->getContent(), 'class="leave-checkbox'));
        // the overdue request was swept to EXPIRED by the page load, as Java's lazy sweep does
        $this->assertSame(1, DB::table('leave_requests')->where('user_id', $mine->id)->where('status', 'EXPIRED')->count());
    }

    public function test_approve_leave_updates_status_balance_and_tells_the_applicant(): void
    {
        $boss = $this->supervisor();
        $user = $this->member($boss);
        $id = $this->leave($user->id);
        $year = (int) today()->addDay()->format('Y');

        $this->act($boss, 'approvals.approve', ['type' => 'leave', 'requestId' => (string) $id, 'action' => 'Approve'])
            ->assertRedirect(route('approvals.index', ['success' => 'true', 'type' => 'leave', 'action' => 'Approve']));

        $row = DB::table('leave_requests')->find($id);
        $this->assertSame('APPROVED', $row->status);
        $this->assertSame($boss->id, (int) $row->approved_by);
        $balance = DB::table('leave_balances')->where(['user_id' => $user->id, 'leave_type' => 'AL', 'year' => $year])->first();
        $this->assertSame('18.0', number_format((float) $balance->total_allocated, 1)); // Module 19: the AL default
        $this->assertSame('2.0', number_format((float) $balance->total_used, 1));
        $note = DB::table('notifications')->where('user_id', $user->id)->where('type', 'LEAVE_APPROVED')->first();
        $this->assertSame('Leave Request Approved', $note->title);
        $this->assertStringContainsString('Your AL leave request ('.today()->addDay()->format('Y-m-d').' to '.today()->addDays(2)->format('Y-m-d').') has been approved.', $note->message);

        // a second click finds nothing pending
        $this->act($boss, 'approvals.approve', ['type' => 'leave', 'requestId' => (string) $id])
            ->assertRedirect(route('approvals.index', ['type' => 'leave', 'error' => 'Action failed. The record may have already been processed.']));
        $this->assertSame('2.0', number_format((float) DB::table('leave_balances')->where(['user_id' => $user->id, 'leave_type' => 'AL', 'year' => $year])->value('total_used'), 1));
    }

    public function test_reject_leave_keeps_balance_and_toast_says_approved_like_java(): void
    {
        $boss = $this->supervisor();
        $user = $this->member($boss);
        $id = $this->leave($user->id);

        $response = $this->act($boss, 'approvals.reject', ['type' => 'leave', 'requestId' => (string) $id, 'action' => 'Reject']);
        $response->assertRedirect(route('approvals.index', ['success' => 'true', 'type' => 'leave', 'action' => 'Reject']));

        $this->assertSame('REJECTED', DB::table('leave_requests')->where('id', $id)->value('status'));
        $this->assertSame(0.0, (float) DB::table('leave_balances')->where('user_id', $user->id)->sum('total_used'));
        $this->assertSame('Leave Request Rejected', DB::table('notifications')->where('user_id', $user->id)->where('type', 'LEAVE_REJECTED')->value('title'));

        // B41, fixed 29 Dec 2026: the form sends "Reject" and the page now says "rejected" (Java said "approved")
        foreach (['leave' => 'Leave', 'claim' => 'Claim', 'activity' => 'Activity'] as $type => $label) {
            $this->actingAs($boss)->get(route('approvals.index', ['success' => 'true', 'type' => $type, 'action' => 'Reject']))
                ->assertSee("$label request rejected successfully.")->assertDontSee('approved successfully');
        }
        $this->actingAs($boss)->get(route('approvals.index', ['success' => 'true', 'type' => 'leave', 'action' => 'Approve']))
            ->assertSee('Leave request approved successfully.');
    }

    public function test_claims_move_to_the_java_statuses(): void
    {
        $boss = $this->supervisor();
        $user = $this->member($boss);
        $normal = $this->claim($user->id);
        $advance = $this->claim($user->id, ['claim_type' => 'ADVANCE', 'amount' => '300.00', 'status' => 'PENDING_SV']);
        $rejected = $this->claim($user->id, ['status' => 'PENDING_VERIFICATION']);

        foreach ([$normal, $advance] as $id) {
            $this->act($boss, 'approvals.approve', ['type' => 'claim', 'requestId' => (string) $id]);
        }
        $this->act($boss, 'approvals.reject', ['type' => 'claim', 'requestId' => (string) $rejected]);

        $this->assertSame('AWAITING_PAYOUT', DB::table('claims')->where('id', $normal)->value('status'));
        $this->assertSame('APPROVED', DB::table('claims')->where('id', $advance)->value('status'));
        $this->assertNotNull(DB::table('claims')->where('id', $advance)->value('stage1_approved_at'));
        $this->assertSame('REJECTED', DB::table('claims')->where('id', $rejected)->value('status'));

        $messages = DB::table('notifications')->where('user_id', $user->id)->pluck('message')->all();
        $this->assertContains('Your MEAL claim of RM 25.50 has been approved and is awaiting payout.', $messages);
        $this->assertContains('Your ADVANCE claim of RM 300.00 has been approved (Stage 1 - upload receipt after Proposed Use Date).', $messages);
        $this->assertContains('Your MEAL claim of RM 25.50 has been rejected.', $messages);

        // B43: a decided claim cannot be decided again (Java allowed APPROVED -> REJECTED or AWAITING_PAYOUT without a receipt)
        foreach (['APPROVED', 'INCOMPLETE', 'AWAITING_PAYOUT', 'COMPLETED', 'REJECTED'] as $status) {
            DB::table('claims')->where('id', $advance)->update(['status' => $status]);
            $this->act($boss, 'approvals.approve', ['type' => 'claim', 'requestId' => (string) $advance]);
            $this->act($boss, 'approvals.reject', ['type' => 'claim', 'requestId' => (string) $advance]);
            $this->assertSame($status, DB::table('claims')->where('id', $advance)->value('status'));
        }
    }

    public function test_activity_decision_records_the_approver_and_notifies(): void
    {
        $boss = $this->supervisor();
        $user = $this->member($boss);
        $id = $this->activity($user->id);

        $this->act($boss, 'approvals.approve', ['type' => 'activity', 'requestId' => (string) $id])->assertRedirect();

        $row = DB::table('activity_reports')->find($id);
        $this->assertSame('APPROVED', $row->status);
        $this->assertSame($boss->id, (int) $row->amended_by_admin_id);
        $this->assertSame(
            "Your MEETING activity 'Kickoff' on ".today()->addDay()->format('Y-m-d').' has been approved.',
            DB::table('notifications')->where('user_id', $user->id)->where('type', 'ACTIVITY_APPROVED')->value('message')
        );
    }

    public function test_expired_requests_cannot_be_decided(): void
    {
        $boss = $this->supervisor();
        $user = $this->member($boss);
        $leave = $this->leave($user->id, ['start_date' => today()->subDays(3)->format('Y-m-d'), 'end_date' => today()->subDay()->format('Y-m-d')]);
        $activity = $this->activity($user->id, ['activity_date' => today()->subDay()->format('Y-m-d')]);

        $this->act($boss, 'approvals.approve', ['type' => 'leave', 'requestId' => (string) $leave])
            ->assertRedirect(route('approvals.index', ['type' => 'leave', 'error' => self::EXPIRED]));
        $this->act($boss, 'approvals.reject', ['type' => 'activity', 'requestId' => (string) $activity])
            ->assertRedirect(route('approvals.index', ['type' => 'activity', 'error' => self::EXPIRED]));

        $this->assertSame('EXPIRED', DB::table('leave_requests')->where('id', $leave)->value('status'));
        $this->assertSame('EXPIRED', DB::table('activity_reports')->where('id', $activity)->value('status'));
    }

    public function test_ceo_applications_can_only_be_approved_by_hr_admin(): void
    {
        $boss = $this->supervisor();
        $ceoLeave = $this->leave($this->staff(['role_id' => 6, 'manager_id' => null])->id); // no manager = CEO tier

        $this->act($boss, 'approvals.approve', ['type' => 'leave', 'requestId' => (string) $ceoLeave])->assertForbidden();
        $this->assertSame('PENDING', DB::table('leave_requests')->where('id', $ceoLeave)->value('status'));

        // bulk: skipped, and the page says why
        $this->act($boss, 'approvals.bulk', ['type' => 'leave', 'action' => 'bulkApprove', 'selectedIds' => [(string) $ceoLeave]])
            ->assertRedirect(route('approvals.index', ['type' => 'leave', 'error' => 'None of the selected requests can be decided by you. Only the applicant\'s own supervisor can approve them.']));

        // an HR admin from the admin portal can, and acts as user 0 (approved_by stays empty)
        $this->app['auth']->forgetGuards();
        $hr = $this->admin('HR Admin');
        $this->actingAs($hr, 'admin')->post(route('approvals.approve'), ['type' => 'leave', 'requestId' => (string) $ceoLeave])
            ->assertRedirect(route('approvals.index', ['success' => 'true', 'type' => 'leave', 'action' => 'Approve']));
        $row = DB::table('leave_requests')->find($ceoLeave);
        $this->assertSame('APPROVED', $row->status);
        $this->assertNull($row->approved_by);

        // a staff HR (role 3) counts as HR admin too
        $this->app['auth']->forgetGuards();
        $second = $this->leave($this->staff(['role_id' => 6, 'manager_id' => null])->id);
        $this->act($this->staff(['role_id' => 3]), 'approvals.approve', ['type' => 'leave', 'requestId' => (string) $second]);
        $this->assertSame('APPROVED', DB::table('leave_requests')->where('id', $second)->value('status'));
    }

    public function test_hr_admin_queue_lists_ceo_tier_requests_and_superadmin_queue_is_empty(): void
    {
        $ceo = $this->staff(['role_id' => 6, 'manager_id' => null, 'full_name' => 'The Chief']);
        $this->leave($ceo->id);
        $teamMember = $this->member($this->supervisor(), ['full_name' => 'Regular Joe']);
        $this->leave($teamMember->id);

        $this->actingAs($this->admin('HR Admin'), 'admin')->get('/approvals')
            ->assertOk()->assertSee('The Chief')->assertDontSee('Regular Joe');
        $this->actingAs($this->admin('Superadmin'), 'admin')->get('/approvals')
            ->assertOk()->assertDontSee('The Chief')->assertSee('No pending leave requests.');
    }

    public function test_bulk_approve_counts_and_messages(): void
    {
        $boss = $this->supervisor();
        $user = $this->member($boss);
        $a = $this->leave($user->id);
        $b = $this->leave($user->id, ['leave_type' => 'EL']);

        $this->act($boss, 'approvals.bulk', ['type' => 'leave', 'action' => 'bulkApprove'])
            ->assertRedirect(route('approvals.index', ['type' => 'leave', 'error' => 'Please select at least one item to approve.']));

        $this->act($boss, 'approvals.bulk', ['type' => 'leave', 'action' => 'bulkApprove', 'selectedIds' => [(string) $a, 'abc', (string) $b, '0']])
            ->assertRedirect(route('approvals.index', ['success' => 'true', 'type' => 'leave', 'action' => 'bulkApprove']));
        $this->assertSame(2, DB::table('leave_requests')->where('user_id', $user->id)->where('status', 'APPROVED')->count());

        // a comma list in one field is accepted too
        $c = $this->leave($user->id);
        $d = $this->leave($user->id);
        $this->act($boss, 'approvals.bulk', ['type' => 'leave', 'selectedIds' => "$c, $d"]);
        $this->assertSame(4, DB::table('leave_requests')->where('user_id', $user->id)->where('status', 'APPROVED')->count());

        // every item expired: the expiry message
        $old = $this->leave($user->id, ['start_date' => today()->subDays(3)->format('Y-m-d'), 'end_date' => today()->subDay()->format('Y-m-d')]);
        $this->act($boss, 'approvals.bulk', ['type' => 'leave', 'selectedIds' => [(string) $old]])
            ->assertRedirect(route('approvals.index', ['type' => 'leave', 'error' => self::EXPIRED]));

        // the page shows the bulk toast
        $this->actingAs($boss)->get(route('approvals.index', ['success' => 'true', 'type' => 'claim', 'action' => 'ApproveBatch']))
            ->assertSee('Claim requests approved successfully.');
    }

    public function test_form_errors_and_the_old_servlet_url(): void
    {
        $boss = $this->supervisor();
        $user = $this->member($boss);
        $id = $this->leave($user->id);

        $this->actingAs($boss)->post('/ApprovalController', ['type' => 'leave'])
            ->assertRedirect(route('approvals.index', ['error' => 'Invalid submission. Missing required action.']));
        $this->actingAs($boss)->post('/ApprovalController', ['type' => 'leave', 'action' => 'Approve'])
            ->assertRedirect(route('approvals.index', ['type' => 'leave', 'error' => 'Missing required request ID.']));
        $this->actingAs($boss)->post('/ApprovalController', ['type' => 'leave', 'action' => 'Approve', 'requestId' => '12x'])
            ->assertRedirect(route('approvals.index', ['type' => 'leave', 'error' => 'Invalid record ID.']));
        $this->actingAs($boss)->post('/ApprovalController', ['type' => 'leave', 'action' => 'Maybe', 'requestId' => (string) $id])
            ->assertRedirect(route('approvals.index', ['type' => 'leave', 'error' => 'Unknown action: Maybe']));
        // a single ticked box is taken as the id
        $this->actingAs($boss)->post('/ApprovalController', ['type' => 'leave', 'action' => 'Approve', 'selectedIds' => [(string) $id]])
            ->assertRedirect(route('approvals.index', ['success' => 'true', 'type' => 'leave', 'action' => 'Approve']));

        $this->actingAs($this->staff())->post('/ApprovalController', ['type' => 'leave', 'action' => 'Approve', 'requestId' => (string) $id])
            ->assertRedirect(route('approvals.index', ['error' => 'Access denied. Supervisor or Management role required.']));
    }

    public function test_a_decision_needs_the_request_type(): void
    {
        $boss = $this->supervisor();
        $user = $this->member($boss);
        $claim = $this->claim($user->id);

        // B9 closed (2026-12-16): without a type the approver cannot be checked, so nothing is decided
        foreach (['approvals.approve', 'approvals.reject'] as $route) {
            $this->act($boss, $route, ['requestId' => (string) $claim])
                ->assertRedirect(route('approvals.index', ['error' => 'Invalid submission. Missing request type.']));
        }
        $this->assertSame('PENDING', DB::table('claims')->where('id', $claim)->value('status'));    }

    public function test_conflict_alerts_are_shown_next_to_the_request(): void
    {
        $boss = $this->supervisor();
        $applicant = $this->member($boss, ['full_name' => 'Applicant One']);
        $start = today()->addDays(3)->format('Y-m-d');
        $end = today()->addDays(4)->format('Y-m-d');

        foreach ([1, 2] as $n) {
            $mate = $this->staff(['full_name' => "Mate $n"]);
            $this->leave($mate->id, ['start_date' => $start, 'end_date' => $end, 'status' => 'APPROVED']);
        }
        $this->leave($applicant->id, ['start_date' => $start, 'end_date' => $end]);
        $this->claim($applicant->id, ['purchase_date' => $start, 'amount' => '40.00']);
        $this->activity($applicant->id, ['activity_date' => $end]);

        $dept = DB::table('departments')->where('id', 4)->value('name');
        $page = $this->actingAs($boss)->get('/approvals')->assertOk();
        // the department may hold other people on leave in the dev data, so only the pattern is fixed
        $this->assertMatchesRegularExpression('/\d+ other '.preg_quote(e($dept), '/').' staff already on leave\/outstation during this period/', $page->getContent());
        $page
            ->assertSee('1 claim(s) (RM 40.00) dated within this leave period.')
            ->assertSee('1 activity report(s) logged on dates within this leave.')
            ->assertSee("Claim dated $start falls on pending Annual Leave ($start to $end).", false)
            ->assertSee("Activity on $end overlaps the applicant&#039;s pending Annual Leave.", false);
    }

    public function test_pending_transfer_tab_lists_cash_advances_due_in_two_days(): void
    {
        $boss = $this->supervisor();
        $user = $this->member($boss, ['full_name' => 'Advance Taker']);
        $this->claim($user->id, ['claim_type' => 'ADVANCE', 'status' => 'APPROVED', 'amount' => '500', 'proposed_date' => today()->addDays(2)->format('Y-m-d')]);
        $this->claim($user->id, ['claim_type' => 'ADVANCE', 'status' => 'APPROVED', 'amount' => '70', 'proposed_date' => today()->addDays(5)->format('Y-m-d')]);
        $this->claim($user->id, ['claim_type' => 'ADVANCE', 'status' => 'APPROVED', 'amount' => '80', 'proposed_date' => today()->addDays(1)->format('Y-m-d')]);
        foreach (DB::table('claims')->where('user_id', $user->id)->get() as $claim) { // the RM 80 was transferred already
            DB::table('cash_advance_settlements')->insert(['claim_id' => $claim->id, 'purpose' => 'PURCHASE', 'paid_at' => $claim->amount === '80.00' ? now() : null]);
        }

        $this->actingAs($boss)->get('/approvals')->assertOk()
            ->assertSee('Pending Transfer (1)')->assertSee('RM 500.00')->assertDontSee('RM 70.00')->assertDontSee('RM 80.00');
    }

    public function test_page_markup_has_csrf_forms_and_no_leftover_blade(): void
    {
        $boss = $this->supervisor();
        $user = $this->member($boss);
        $this->leave($user->id);
        $this->claim($user->id, ['claim_type' => 'MILEAGE', 'origin' => 'KL', 'destination' => 'Ipoh', 'total_distance' => '200']);

        $html = $this->actingAs($boss)->get('/approvals')->assertOk()->getContent();
        $this->assertGreaterThanOrEqual(4, substr_count($html, 'name="_token"')); // 3 bulk forms + the single-action form (+ the log-out form)
        $this->assertStringContainsString(route('approvals.bulk'), $html);
        $this->assertStringContainsString('data-reject="'.route('approvals.reject').'"', $html);
        $this->assertStringNotContainsString('@foreach', $html);
        $this->assertStringContainsString('Mileage Verification', $html);
    }
}
