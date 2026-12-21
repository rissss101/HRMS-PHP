<?php

namespace Tests\Feature;

use App\Mail\HtmlNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\LocalDatabaseTestCase;

class ScheduledJobsTest extends LocalDatabaseTestCase
{
    private function advance(int $userId, array $values): int
    {
        return DB::table('claims')->insertGetId($values + ['user_id' => $userId, 'claim_type' => 'ADVANCE',
            'amount' => 100, 'status' => 'APPROVED', 'proposed_date' => now()->subDays(3)->toDateString()]);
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

    public function test_the_receipt_escalation_climbs_once_a_week_and_ends_incomplete(): void
    {
        $user = $this->staff();
        $id = $this->advance($user->id, []);

        $this->artisan('hrms:cash-advance-checks')->assertSuccessful();
        $this->artisan('hrms:cash-advance-checks')->assertSuccessful();
        $this->assertSame(1, (int) $this->claim($id)->escalation_level);
        $this->assertSame(1, $this->sentTo($user->email, 'Warning 1'));

        foreach ([2, 3] as $level) {
            DB::table('claims')->where('id', $id)->update(['last_escalation_date' => now()->subDays(7)->toDateString()]);
            $this->artisan('hrms:cash-advance-checks');
            $this->assertSame($level, (int) $this->claim($id)->escalation_level);
        }

        DB::table('claims')->where('id', $id)->update(['last_escalation_date' => now()->subDays(7)->toDateString()]);
        $this->artisan('hrms:cash-advance-checks');
        $claim = $this->claim($id);
        $this->assertSame(['INCOMPLETE', 1], [$claim->status, (int) $claim->performance_penalty]);
        $this->assertSame(1, DB::table('audit_logs')->where('entity_type', 'CLAIM')->where('entity_id', $id)
            ->where('action', 'CASH_ADV_PERMANENT_INCOMPLETE')->count());
        $this->assertSame(4, DB::table('notifications')->where('user_id', $user->id)->where('type', 'like', 'CASH_ADV%')->count());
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
        $id = $this->advance($user->id, ['proposed_date' => now()->addDays(2)->toDateString()]);

        $this->artisan('hrms:cash-advance-checks');
        $this->artisan('hrms:cash-advance-checks');

        $this->assertSame(1, (int) $this->claim($id)->transfer_notified);
        $this->assertCount(1, Mail::sent(HtmlNotification::class,
            fn ($mail) => str_starts_with($mail->subject, 'Action Required: Cash Advance for Advance Person')));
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
