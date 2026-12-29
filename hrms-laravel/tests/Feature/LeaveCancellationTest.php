<?php

namespace Tests\Feature;

use App\Mail\HtmlNotification;
use App\Models\User;
use App\Services\LeaveService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\LocalDatabaseTestCase;

// New on request (29 December 2026), fixes B6: the Superadmin decides requests to cancel approved leave.
class LeaveCancellationTest extends LocalDatabaseTestCase
{
    private string $start;

    private string $end;

    protected function setUp(): void
    {
        parent::setUp();
        $this->start = today()->addDays(10)->format('Y-m-d');
        $this->end = today()->addDays(12)->format('Y-m-d');
    }

    /** An approved annual leave of three days, with its balance; the staff member asks to cancel it. */
    private function requested(User $user, array $values = []): int
    {
        $id = (int) DB::table('leave_requests')->insertGetId($values + [
            'user_id' => $user->id, 'leave_type' => 'AL', 'start_date' => $this->start, 'end_date' => $this->end,
            'total_days' => 3, 'status' => 'APPROVED', 'remarks' => 'Family trip',
        ]);
        DB::table('leave_balances')->updateOrInsert(
            ['user_id' => $user->id, 'leave_type' => 'AL', 'year' => (int) substr($this->start, 0, 4)],
            ['total_allocated' => 14, 'total_used' => 3]
        );
        if (($values['status'] ?? 'APPROVED') === 'APPROVED') {
            $this->actingAs($user)->post('/leave/request-cancellation', ['leaveId' => (string) $id])->assertSessionHas('message');
            $this->assertSame('PENDING_CANCELLATION', $this->statusOf($id));
        }

        return $id;
    }

    private function statusOf(int $id): string
    {
        return (string) DB::table('leave_requests')->where('id', $id)->value('status');
    }

    private function used(User $user): float
    {
        return (float) DB::table('leave_balances')->where('user_id', $user->id)->where('leave_type', 'AL')
            ->where('year', (int) substr($this->start, 0, 4))->value('total_used');
    }

    private function decide(string $action, int $id, string $role = 'Superadmin')
    {
        return $this->actingAs($this->admin($role), 'admin')
            ->post(route('admin.approvals.legacy'), ['action' => $action, 'requestId' => (string) $id, 'currentCategory' => 'cancellations']);
    }

    private function mailed(User $user, string $subject): bool
    {
        return Mail::sent(HtmlNotification::class, fn ($m) => $m->hasTo($user->email) && $m->subject === $subject)->isNotEmpty();
    }

    public function test_the_superadmin_sees_the_waiting_requests_in_their_own_tab(): void
    {
        $user = $this->staff(['full_name' => 'Cancel Tester']);
        $id = $this->requested($user);

        $this->actingAs($this->admin('Superadmin'), 'admin')->get('/admin/audit-amendments')->assertOk()
            ->assertSee('LEAVE CANCELLATIONS')->assertSee('section-cancellations', false)->assertSee('data-cancellation="'.$id.'"', false)
            ->assertSee('Cancel Tester')->assertSee('value="approveCancellation"', false)->assertSee('value="rejectCancellation"', false);

        $this->actingAs($this->admin('HR Admin'), 'admin')->get('/admin/approvals')->assertOk()
            ->assertDontSee('LEAVE CANCELLATIONS')->assertDontSee('section-cancellations', false);
    }

    public function test_approving_cancels_the_leave_and_gives_the_days_back(): void
    {
        $user = $this->staff();
        $id = $this->requested($user);
        $this->assertSame(3.0, $this->used($user));

        $this->decide('approveCancellation', $id)->assertLanding(['category' => 'cancellations',
            'success' => "Cancellation of leave #$id approved. The leave is now Cancelled and its days are back in the staff member's balance."]);

        $this->assertSame('CANCELLED', $this->statusOf($id));
        $this->assertSame(0.0, $this->used($user));
        $notice = DB::table('notifications')->where('user_id', $user->id)->where('type', 'LEAVE_CANCELLATION_APPROVED')->first();
        $this->assertSame('Leave Cancellation Approved', $notice->title);
        $this->assertStringContainsString("Annual Leave ($this->start to $this->end) has been approved", $notice->message);
        $this->assertTrue($this->mailed($user, 'Leave Cancellation Approved'));

        // The staff member sees "Cancelled", and the days are free for a new application.
        $this->actingAs($user)->get('/leave')->assertSee('Cancelled');
        $this->assertNull(app(LeaveService::class)->overlapRefusal($user->id, $this->start, $this->end));

        // A second decision on the same request is refused.
        $this->decide('rejectCancellation', $id)->assertLandingContains('error=This cancellation request was already processed.');
        $this->assertSame('CANCELLED', $this->statusOf($id));
    }

    public function test_rejecting_keeps_the_leave_approved(): void
    {
        $user = $this->staff();
        $id = $this->requested($user);

        $this->decide('rejectCancellation', $id)->assertLanding(['category' => 'cancellations',
            'success' => "Cancellation request for leave #$id rejected. The leave stays approved."]);

        $this->assertSame('APPROVED', $this->statusOf($id));
        $this->assertSame(3.0, $this->used($user));
        $this->assertSame('Leave Cancellation Rejected',
            DB::table('notifications')->where('user_id', $user->id)->where('type', 'LEAVE_CANCELLATION_REJECTED')->value('title'));
        $this->assertTrue($this->mailed($user, 'Leave Cancellation Rejected'));
    }

    public function test_only_the_superadmin_decides(): void
    {
        $user = $this->staff();
        $id = $this->requested($user);

        $this->actingAs($user, 'web')->post(route('admin.approvals.cancellation.approve'), ['requestId' => (string) $id])
            ->assertRedirect(route('admin.login'));
        $this->decide('approveCancellation', $id, 'HR Admin')->assertForbidden();
        $this->assertSame('PENDING_CANCELLATION', $this->statusOf($id));
    }

    public function test_a_leave_that_ended_undecided_counts_as_taken(): void
    {
        $user = $this->staff();
        $past = ['start_date' => today()->subDays(5)->format('Y-m-d'), 'end_date' => today()->subDays(3)->format('Y-m-d'), 'status' => 'PENDING_CANCELLATION'];
        $swept = $this->requested($user, $past);
        $late = $this->requested($user, $past);

        // Opening the page runs the sweep: the first one becomes Completed and leaves the list.
        $this->actingAs($this->admin('Superadmin'), 'admin')->get('/admin/audit-amendments')->assertDontSee('data-cancellation="'.$swept.'"', false);
        $this->assertSame('COMPLETED', $this->statusOf($swept));

        // A decision that arrives too late (the page was open overnight) completes it too, and says so.
        DB::table('leave_requests')->where('id', $late)->update(['status' => 'PENDING_CANCELLATION']);
        $this->decide('approveCancellation', $late)
            ->assertLandingContains("error=Leave #$late has already ended, so it counts as taken. Its status is now Completed.");
        $this->assertSame('COMPLETED', $this->statusOf($late));
    }

    public function test_a_cancelled_hajj_leave_does_not_count_as_used(): void
    {
        $user = $this->staff();
        $id = $this->requested($user, ['leave_type' => 'HL', 'status' => 'CANCELLED']);

        $this->assertFalse(app(LeaveService::class)->hasAppliedForHajj($user->id));
        $this->assertSame('CANCELLED', $this->statusOf($id));
    }
}
