<?php

namespace Tests\Feature;

use App\Mail\HtmlNotification;
use App\Services\CashAdvanceService;
use App\Services\RecipientResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\LocalDatabaseTestCase;

class ScheduledJobsTest extends LocalDatabaseTestCase
{
    /** @param  array<string, mixed>|null  $settlement  its row in cash_advance_settlements; null: an advance from before 28 Dec 2026 */
    private function advance(int $userId, array $values, ?array $settlement = null): int
    {
        $id = DB::table('claims')->insertGetId($values + ['user_id' => $userId, 'claim_type' => 'ADVANCE',
            'amount' => 100, 'status' => 'APPROVED', 'proposed_date' => now()->subDays(3)->toDateString()]);
        if ($settlement !== null) {
            DB::table('cash_advance_settlements')->insert($settlement + ['claim_id' => $id, 'purpose' => 'PURCHASE']);
        }

        return $id;
    }

    private function claim(int $id): object
    {
        return DB::table('claims')->where('id', $id)->first();
    }

    private function sentTo(string $email, string $subjectStart): int
    {
        return Mail::sent(HtmlNotification::class,
            fn ($mail) => $mail->hasTo($email) && str_starts_with($mail->subject, $subjectStart))->count();
    }

    /** Changed on request (28 Dec 2026): Java sent three weekly warnings first. */
    public function test_an_advance_is_flagged_once_as_soon_as_its_deadline_has_passed(): void
    {
        $user = $this->staff();
        $paid = ['paid_at' => now()->subDays(20)];
        $late = [
            $this->advance($user->id, []), // from before the change: 48 hours, transferred
            $this->advance($user->id, [], $paid),
            $this->advance($user->id, ['proposed_date' => now()->subDays(15)->toDateString()], $paid + ['purpose' => 'OUTSTATION']),
        ];
        $onTime = [
            $this->advance($user->id, ['proposed_date' => now()->subDays(2)->toDateString()], $paid),
            $this->advance($user->id, ['proposed_date' => now()->subDays(14)->toDateString()], $paid + ['purpose' => 'OUTSTATION']),
            $this->advance($user->id, ['proposed_date' => now()->subDays(9)->toDateString()], ['paid_at' => now()->subDays(2)]), // transferred late
            $this->advance($user->id, ['proposed_date' => now()->subDays(9)->toDateString()], $paid + ['evidence_from' => now()->subDays(2)]), // sent back
            $this->advance($user->id, ['proposed_date' => now()->subDays(9)->toDateString()], ['paid_at' => null]), // no money received yet
            $this->advance($user->id, ['receipt_url' => 'Claim/r.pdf'], $paid),
        ];

        $this->artisan('hrms:cash-advance-checks')->assertSuccessful();
        $this->artisan('hrms:cash-advance-checks')->assertSuccessful();

        foreach ($late as $id) {
            $claim = $this->claim($id);
            $this->assertSame(['INCOMPLETE', 1, 3], [$claim->status, (int) $claim->performance_penalty, (int) $claim->escalation_level], "Advance #$id");
            $this->assertSame(1, $this->sentTo($user->email, "Notice: Cash Advance #$id Flagged as INCOMPLETE"));
            $this->assertSame(1, DB::table('audit_logs')->where('entity_type', 'CLAIM')->where('entity_id', $id)
                ->where('action', 'CASH_ADV_PERMANENT_INCOMPLETE')->count());
        }
        foreach ($onTime as $i => $id) {
            $this->assertSame('APPROVED', $this->claim($id)->status, "On time #$i");
        }
        $this->assertSame(3, DB::table('notifications')->where('user_id', $user->id)->where('type', 'like', 'CASH_ADV%')->count());
    }

    /** B77: only an advance that was approved (and so paid out) owes a receipt. */
    public function test_an_advance_that_was_not_approved_gets_no_receipt_warning(): void
    {
        $user = $this->staff();
        $ids = array_map(fn ($status) => $this->advance($user->id, ['status' => $status, 'escalation_level' => 3, 'last_escalation_date' => now()->subDays(9)->toDateString()]),
            ['PENDING', 'PENDING_SV', 'AWAITING_PAYOUT']);

        $this->artisan('hrms:cash-advance-checks')->assertSuccessful();

        foreach ($ids as $id) {
            $this->assertNotSame('INCOMPLETE', $this->claim($id)->status);
            $this->assertSame(0, (int) $this->claim($id)->performance_penalty);
        }
        $this->assertSame(0, DB::table('notifications')->where('user_id', $user->id)->where('type', 'like', 'CASH_ADV%')->count());
    }

    public function test_finance_is_told_once_two_days_before(): void
    {
        $user = $this->staff(['full_name' => 'Advance Person']);
        $id = $this->advance($user->id, ['proposed_date' => now()->addDays(2)->toDateString()], []);
        $paid = $this->advance($user->id, ['proposed_date' => now()->addDays(2)->toDateString()], ['paid_at' => now()]);

        $this->artisan('hrms:cash-advance-checks');
        $this->artisan('hrms:cash-advance-checks');

        $this->assertSame(1, (int) $this->claim($id)->transfer_notified);
        $this->assertSame(0, (int) $this->claim($paid)->transfer_notified, 'already transferred');
        $this->assertCount(1, Mail::sent(HtmlNotification::class,
            fn ($mail) => str_starts_with($mail->subject, 'Action Required: Cash Advance for Advance Person')));
    }

    /**
     * The daily check runs at 08:15, so an advance approved later that day, two days before its use date, is missed by
     * it (the next day it is only one day away). Opening the claims page runs the sweep, which now includes the cash
     * advance checks, as Java's ApprovalDAO.expireOverduePendingRequests() does.
     */
    public function test_an_advance_approved_after_the_daily_check_alerts_finance_once_when_the_claims_page_opens(): void
    {
        $this->travelTo(today()->setTime(8, 15));
        $this->artisan('hrms:cash-advance-checks')->assertSuccessful(); // the 08:15 run, before the approval

        $this->travelTo(today()->setTime(8, 40));
        $user = $this->staff(['full_name' => 'Late Approval Person']);
        $id = $this->advance($user->id, [
            'proposed_date' => now()->addDays(2)->toDateString(), 'stage1_approved_at' => now()->toDateTimeString(),
        ], []);
        $subject = 'Action Required: Cash Advance for Late Approval Person';
        $this->assertSame(0, (int) $this->claim($id)->transfer_notified);

        $this->actingAs($user, 'web')->get(route('claim.index'))->assertOk();
        $this->actingAs($user, 'web')->get(route('claim.index'))->assertOk();

        $this->assertSame(1, (int) $this->claim($id)->transfer_notified);
        $this->assertSame(1, $this->sentTo(explode(', ', app(RecipientResolver::class)->financeEmail())[0], $subject));
        $this->assertCount(1, Mail::sent(HtmlNotification::class, fn ($mail) => str_starts_with($mail->subject, $subject)));
        $this->assertSame(1, DB::table('audit_logs')->where('entity_type', 'CLAIM')->where('entity_id', $id)
            ->where('action', 'FINANCE_TRANSFER_ALERT')->count());
    }

    public function test_a_failure_in_the_cash_advance_checks_does_not_stop_the_claims_page(): void
    {
        Exceptions::fake();
        $this->mock(CashAdvanceService::class, fn ($mock) => $mock->shouldReceive('run')->once()->andThrow(new RuntimeException('cash advance checks failed')));

        $this->actingAs($this->staff(), 'web')->get(route('claim.index'))->assertOk();

        Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'cash advance checks failed');
    }

    public function test_pending_requests_remind_the_approver_once_a_day(): void
    {
        $manager = $this->staff(['role_id' => 2]);
        $user = $this->staff(['manager_id' => $manager->id, 'full_name' => 'Remind Me']);
        DB::table('leave_requests')->insert(['user_id' => $user->id, 'leave_type' => 'AL', 'total_days' => 1, 'status' => 'PENDING',
            'start_date' => now()->addDays(3)->toDateString(), 'end_date' => now()->addDays(3)->toDateString()]);

        $this->artisan('hrms:leave-reminders')->assertSuccessful();
        $this->artisan('hrms:leave-reminders')->assertSuccessful();

        $this->assertSame(1, $this->sentTo($manager->email, '[HIGH PRIORITY] Reminder: Pending Leave Request from Remind Me'));
    }

    public function test_the_jobs_are_scheduled(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('hrms:medical-leave-checks')->assertSuccessful();
        $this->artisan('hrms:medical-leave-checks')->assertSuccessful();
    }
}
