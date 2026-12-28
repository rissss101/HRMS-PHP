<?php

namespace Tests\Feature;

use App\Mail\HtmlNotification;
use App\Models\SuperAdmin;
use App\Models\User;
use App\Services\HolidayManagementService;
use App\Services\RecipientResolver;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\LocalDatabaseTestCase;

// New (28 Dec 2026): who is e-mailed when something is changed in the admin portal (AdminActionNotifier, AmendmentNotifier).
class AdminNotificationsTest extends LocalDatabaseTestCase
{
    private SuperAdmin $super;

    private SuperAdmin $hr;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');
        // Only the two accounts of this test have saved an address.
        $this->withoutSavedAdminEmails();
        $this->super = $this->notified('Superadmin');
        $this->hr = $this->notified('HR Admin');
    }

    /** An admin who saved an address on My Profile. */
    private function notified(string $role): SuperAdmin
    {
        $admin = $this->admin($role);
        DB::table('audit_logs')->insert(['entity_type' => 'SUPER_ADMIN', 'entity_id' => $admin->id, 'action' => RecipientResolver::ADMIN_EMAIL_SET]);

        return $admin;
    }

    private function send(SuperAdmin $admin, string $url, array $data)
    {
        $this->app['auth']->forgetGuards();
        $response = $this->actingAs($admin, 'admin')->post($url, $data);
        (fn () => $this->terminatingCallbacks = [])->call($this->app); // see ClaimEmailsTest::sendOnce

        return $response;
    }

    private function mailsTo(string $email, string $subject)
    {
        return Mail::sent(HtmlNotification::class, fn ($m) => $m->hasTo($email) && str_starts_with($m->subject, $subject));
    }

    /** Both roles got exactly one e-mail with this title; returns [Superadmin's text, HR Admin's text]. */
    private function assertAdminsTold(string $title): array
    {
        return [
            $this->mailsTo($this->super->email, "[Superadmin] $title")->sole()->htmlBody,
            $this->mailsTo($this->hr->email, "[HR Admin] $title")->sole()->htmlBody,
        ];
    }

    /** @return array{User, User} the HOD and their team member */
    private function team(): array
    {
        $hod = $this->staff(['role_id' => 2, 'full_name' => 'Hod Person']);

        return [$hod, $this->staff(['manager_id' => $hod->id, 'full_name' => 'Aina <b>Rahman</b>'])];
    }

    /** Two leave days next year, Monday and Tuesday, so weekends never matter. */
    private function monday(): \Carbon\CarbonImmutable
    {
        return \Carbon\CarbonImmutable::parse('first monday of march '.(today()->year + 1));
    }

    private function leave(int $userId, array $values = []): int
    {
        return DB::table('leave_requests')->insertGetId($values + ['user_id' => $userId, 'leave_type' => 'AL', 'start_date' => $this->monday()->format('Y-m-d'),
            'end_date' => $this->monday()->addDay()->format('Y-m-d'), 'total_days' => 2.0, 'status' => 'APPROVED', 'remarks' => 'Trip']);
    }

    private function claim(int $userId, array $values = []): int
    {
        return DB::table('claims')->insertGetId($values + ['user_id' => $userId, 'claim_type' => 'MEAL', 'amount' => '25.50', 'remarks' => 'Lunch',
            'status' => 'APPROVED', 'purchase_date' => today()->format('Y-m-d')]);
    }

    private function amendLeave(int $id, array $values = [])
    {
        return $this->send($this->hr, route('admin.approvals.leave.amend'), $values + ['leaveId' => (string) $id, 'leaveType' => 'AL', 'startDate' => $this->monday()->format('Y-m-d'),
            'endDate' => $this->monday()->format('Y-m-d'), 'totalDays' => '1', 'remarks' => 'Trip', 'amendmentReason' => 'Came back <early>']);
    }

    public function test_a_leave_amendment_tells_the_hod_the_staff_member_and_the_admins(): void
    {
        [$hod, $member] = $this->team();
        $id = $this->leave($member->id);
        [$from, $to] = [$this->monday()->format('d M Y'), $this->monday()->addDay()->format('d M Y')];

        $this->amendLeave($id)->assertSessionHas('adminSuccess');

        $mails = [
            $this->mailsTo($hod->email, "Security Log: Leave #$id of Aina <b>Rahman</b> Was Amended")->sole()->htmlBody,
            $this->mailsTo($member->email, "Your Leave #$id Has Been Amended")->sole()->htmlBody,
            ...$this->assertAdminsTold("Approved Leave Amended: Aina <b>Rahman</b> (#$id)"),
        ];
        foreach ($mails as $body) {
            $this->assertStringContainsString("<strong>End Date:</strong> $to &rarr; <strong>$from</strong>", $body);
            $this->assertStringContainsString('<strong>Days:</strong> 2 &rarr; <strong>1</strong>', $body);
            $this->assertStringContainsString("<strong>Start Date:</strong> $from<br>", $body); // unchanged: shown once
            $this->assertStringContainsString('<strong>Leave Type:</strong> Annual Leave<br>', $body);
            $this->assertStringContainsString('<strong>Reason for Amendment:</strong> Came back &lt;early&gt;', $body);
            $this->assertStringContainsString("{$this->hr->username} (HR Admin)", $body);
            $this->assertStringNotContainsString('Aina <b>', $body);
        }
        $this->assertStringContainsString('Dear <strong>Hod Person</strong>', $mails[0]);
        $this->assertStringContainsString('</strong>, a member of your team. This e-mail is for your record. You do not need to approve anything.', $mails[0]);
        $this->assertStringContainsString('/admin/audit-amendments"', $mails[2]);
        $this->assertStringContainsString('/admin/approvals"', $mails[3]);

        // Old and new values stay in the database, and the staff member has a notice in the app.
        $log = DB::table('audit_logs')->where('entity_type', 'LEAVE')->where('entity_id', $id)->where('action', 'AMEND')->sole();
        $this->assertSame("{$this->hr->username} (HR Admin)", $log->performed_by);
        $this->assertStringContainsString('total_days=2.0; remarks=Trip | new: ', $log->details);
        $this->assertStringContainsString('total_days=1.0; remarks=Trip | reason: Came back <early>', $log->details);
        $this->assertSame(1, DB::table('notifications')->where('user_id', $member->id)->where('type', 'LEAVE_AMENDED')->count());
    }

    public function test_a_claim_amendment_tells_the_hod_and_a_refused_one_nobody(): void
    {
        [$hod, $member] = $this->team();
        $id = $this->claim($member->id);
        $form = ['claimId' => (string) $id, 'claimType' => 'PURCHASE', 'amount' => '20.00', 'purchaseDate' => today()->format('Y-m-d'), 'remarks' => 'Lunch', 'amendmentReason' => 'Receipt says 20'];

        $this->send($this->super, route('admin.approvals.claim.amend'), ['amendmentReason' => ''] + $form)->assertSessionHas('adminError');
        $this->send($this->super, route('admin.approvals.claim.amend'), ['claimType' => 'DENTAL'] + $form)->assertSessionHas('adminError');
        $this->amendLeave($this->leave($member->id, ['status' => 'PENDING']))->assertSessionHas('adminError');
        Mail::assertNothingSent();
        $this->assertSame(0, DB::table('audit_logs')->where('action', 'AMEND')->where('user_id', $member->id)->count());

        $this->send($this->super, route('admin.approvals.claim.amend'), $form)->assertSessionHas('adminSuccess');
        foreach ([$this->mailsTo($hod->email, "Security Log: Claim #$id of")->sole()->htmlBody, $this->mailsTo($member->email, "Your Claim #$id Has Been Amended")->sole()->htmlBody,
            ...$this->assertAdminsTold('Approved Claim Amended')] as $body) {
            $this->assertStringContainsString('<strong>Claim Type:</strong> Meal Claim &rarr; <strong>Purchase Claim</strong>', $body);
            $this->assertStringContainsString('<strong>Amount:</strong> RM 25.50 &rarr; <strong>RM 20.00</strong>', $body);
            $this->assertStringContainsString("{$this->super->username} (Superadmin)", $body);
        }
        $this->assertStringContainsString('amount=25.50', DB::table('audit_logs')->where('entity_type', 'CLAIM')->where('entity_id', $id)->sole()->details);
    }

    /** "HOD" follows the approver rule: no supervisor means the CEO; the CEO's own records belong to HR Admin. */
    public function test_without_a_hod_the_ceo_is_told_and_for_the_ceo_the_hr_admin(): void
    {
        $ceoId = app(\App\Services\ApproverRules::class)->ceoUserId();
        $this->assertNotNull($ceoId);
        $ceoEmail = DB::table('users')->where('id', $ceoId)->value('email');
        $alone = $this->staff(['manager_id' => null]);
        $id = $this->leave($alone->id);
        $this->amendLeave($id);
        $this->mailsTo($ceoEmail, "Security Log: Leave #$id")->sole();

        $boss = $this->staff(['role_id' => 4, 'full_name' => 'Ceo Tier']);
        $id = $this->leave($boss->id);
        $this->amendLeave($id);
        $this->assertCount(0, $this->mailsTo($this->hr->email, "Security Log: Leave #$id")); // their own log below already says it
        $this->assertAdminsTold("Approved Leave Amended: Ceo Tier (#$id)");

        $this->withoutSavedAdminEmails(); // no admin saved an address
        $id = $this->leave($boss->id, ['start_date' => $this->monday()->addWeek()->format('Y-m-d'), 'end_date' => $this->monday()->addWeek()->format('Y-m-d')]);
        $this->amendLeave($id, ['startDate' => $this->monday()->addWeek()->format('Y-m-d'), 'endDate' => $this->monday()->addWeek()->format('Y-m-d')]);
        $this->mailsTo($this->hr->email, "Security Log: Leave #$id")->sole();
        $this->assertCount(0, $this->mailsTo($this->hr->email, "[HR Admin] Approved Leave Amended: Ceo Tier (#$id)"));
    }

    public function test_a_holiday_recalculation_sends_one_e_mail_per_hod(): void
    {
        [$hod, $member] = $this->team();
        $second = $this->staff(['manager_id' => $hod->id, 'full_name' => 'Second Member']);
        [$otherHod, $other] = $this->team();
        $ids = array_map(fn (User $u) => $this->leave($u->id), [$member, $second, $other]);
        $date = $this->monday()->format('Y-m-d');
        DB::table('public_holidays')->where('holiday_date', $date)->delete();

        $this->send($this->super, route('admin.leave.manage.update'), ['action' => 'add', 'date' => $date, 'name' => 'Extra Day', 'note' => ''])->assertSessionHas('manageLeave.success');
        $this->assertStringContainsString('<strong>Holiday:</strong> Extra Day', $this->assertAdminsTold('Public Holiday Added: Extra Day')[0]);
        $this->assertCount(0, $this->mailsTo($hod->email, 'Security Log'));

        $affected = array_column(app(HolidayManagementService::class)->affected([$date]), 'id');
        $this->assertSame([], array_diff($ids, $affected));
        $form = ['action' => 'recalculate', 'leaveId' => array_map(strval(...), $ids)];
        foreach ($ids as $id) {
            $form["newDays_$id"] = '1';
        }
        $this->send($this->super, route('admin.leave.manage.update'), $form)->assertSessionHas('manageLeave.success');

        $body = $this->mailsTo($hod->email, 'Security Log: Leave Days Changed by a Public Holiday Update')->sole()->htmlBody;
        $this->assertStringContainsString("(leave #{$ids[0]})", $body);
        $this->assertStringContainsString("Second Member (leave #{$ids[1]}):</strong> Annual Leave, ", $body);
        $this->assertStringContainsString('Approved: 2 day(s) &rarr; <strong>1 day(s)</strong>', $body);
        $this->assertStringNotContainsString("#{$ids[2]}", $body); // another HOD's staff
        $this->assertStringContainsString("#{$ids[2]}", $this->mailsTo($otherHod->email, 'Security Log: Leave Days')->sole()->htmlBody);
        $this->assertStringContainsString("#{$ids[2]}", $this->assertAdminsTold('Leave Days Recalculated: 3 request(s)')[1]);
    }

    public function test_account_changes_are_reported_once_and_only_when_something_changed(): void
    {
        [$hod, $member] = $this->team();
        DB::table('users')->where('id', $member->id)->update(['full_name' => 'Aina']);
        $other = $this->staff(['role_id' => 2, 'full_name' => 'Other Hod', 'department_id' => null]);

        $this->send($this->super, route('admin.users.status'), ['userId' => (string) $member->id, 'status' => 'INACTIVE']);
        $this->assertStringContainsString('<strong>Account:</strong> Enabled &rarr; <strong>Disabled</strong>', $this->assertAdminsTold('Staff Account Disabled: Aina')[0]);
        $this->send($this->super, route('admin.users.toggle'), ['userId' => (string) $member->id, 'action' => 'enable']);
        $this->assertAdminsTold('Staff Account Enabled: Aina');

        $change = ['userId' => (string) $member->id, 'roleId' => '1', 'managerId' => (string) $other->id, 'shownManagerId' => (string) $hod->id];
        $this->send($this->super, route('admin.users.structure.update'), $change)->assertSessionHas('adminSuccess');
        $this->assertStringContainsString('<strong>Supervisor:</strong> Hod Person &rarr; <strong>Other Hod</strong>', $this->assertAdminsTold('Supervisor Changed: Aina')[1]);

        $sent = Mail::sent(HtmlNotification::class)->count();
        $this->send($this->super, route('admin.users.structure.update'), ['shownManagerId' => (string) $other->id] + $change)->assertSessionHas('adminSuccess');
        $this->send($this->super, route('admin.users.role'), ['userId' => (string) $member->id, 'roleId' => '1']);
        $this->assertSame($sent, Mail::sent(HtmlNotification::class)->count());

        $this->send($this->super, route('admin.users.role'), ['userId' => (string) $member->id, 'roleId' => '3']);
        $this->assertAdminsTold('Staff Role Changed: Aina');

        $new = $this->staff(['full_name' => 'New Person', 'account_status' => 'DISABLED', 'activation_code' => \App\Models\User::AWAITING_APPROVAL]);
        $this->send($this->super, route('admin.users.approve'), ['userId' => (string) $new->id]);
        $this->assertAdminsTold('Registration Approved: New Person');

        $this->connectApp($member);
        $this->send($this->super, route('admin.users.authenticator.reset'), ['userId' => (string) $member->id]);
        $this->assertAdminsTold('Staff Authenticator Reset: Aina');
    }

    public function test_attendance_activity_and_ceo_decisions_are_reported(): void
    {
        [, $member] = $this->team();
        $day = today()->subDay()->format('Y-m-d');
        $log = DB::table('attendance_logs')->insertGetId(['user_id' => $member->id, 'attendance_date' => $day, 'clock_in_time' => "$day 09:00:00", 'status' => 'MISSED_PUNCH', 'work_mode' => 'OFFICE']);
        $this->send($this->super, route('admin.approvals.attendance.approve'), ['logId' => (string) $log, 'clockInTime' => '09:00', 'clockOutTime' => '18:00', 'remarks' => 'Forgot']);
        $body = $this->assertAdminsTold('Attendance Correction Approved')[0];
        $this->assertStringContainsString('<strong>Clock Out:</strong> none &rarr; <strong>'.today()->subDay()->format('d M Y').', 06:00 PM</strong>', $body);
        $this->assertStringContainsString('<strong>Status:</strong> Missed Punch &rarr; <strong>Present</strong>', $body);

        foreach ([route('admin.approvals.attendance.amend') => 'clockInTime', route('attendance.amend') => 'clockInTime'] as $url => $field) {
            $this->send($this->super, $url, ['logId' => (string) $log, $field => "$day 08:30", 'clockOutTime' => "$day 18:00", 'status' => 'PRESENT', 'workMode' => 'WFH', 'amendmentReason' => 'Fix']);
        }
        $this->assertCount(2, $this->mailsTo($this->hr->email, '[HR Admin] Attendance Record Amended'));

        $activity = DB::table('activity_reports')->insertGetId(['user_id' => $member->id, 'activity_name' => 'Visit', 'activity_date' => $day, 'status' => 'APPROVED', 'location' => 'Kuantan', 'activity_details' => 'x']);
        $this->send($this->super, route('admin.approvals.activity.amend'), ['activityId' => (string) $activity, 'activityName' => 'Client Visit', 'activityDate' => $day, 'location' => 'Kuantan', 'activityDetails' => 'x'])->assertSessionHas('adminSuccess');
        $this->assertStringContainsString('<strong>Activity:</strong> Visit &rarr; <strong>Client Visit</strong>', $this->assertAdminsTold('Activity Amended')[0]);

        // The CEO's requests, from the three pages that offer the decision.
        $ceo = $this->staff(['role_id' => 4, 'full_name' => 'Ceo Tier']);
        $claims = array_map(fn () => $this->claim($ceo->id, ['status' => 'PENDING']), range(1, 4));
        $this->send($this->hr, route('admin.approvals.ceo.approve'), ['type' => 'claim', 'requestId' => (string) $claims[0]]);
        $this->send($this->hr, route('admin.dashboard.ceo.reject'), ['type' => 'claim', 'requestId' => (string) $claims[1]]);
        $this->assertStringContainsString('<strong>Amount:</strong> RM 25.50', $this->mailsTo($this->super->email, '[Superadmin] CEO Claim Request Approved: Ceo Tier')->sole()->htmlBody);
        $this->assertAdminsTold('CEO Claim Request Rejected: Ceo Tier');
        $this->send($this->hr, route('approvals.reject'), ['type' => 'claim', 'requestId' => (string) $claims[2]]);
        $this->send($this->hr, route('approvals.bulk'), ['type' => 'claim', 'selectedIds' => [(string) $claims[3]]]);
        $this->assertCount(2, $this->mailsTo($this->hr->email, '[HR Admin] CEO Claim Request Rejected'));
        $this->assertCount(2, $this->mailsTo($this->hr->email, '[HR Admin] CEO Claim Request Approved'));
    }

    /** An HOD's normal approval is not an action of the admin portal. */
    public function test_a_supervisors_own_decision_is_not_reported_to_the_admins(): void
    {
        [$hod, $member] = $this->team();
        $id = $this->claim($member->id, ['status' => 'PENDING']);
        $this->actingAs($hod, 'web')->post(route('approvals.approve'), ['type' => 'claim', 'requestId' => (string) $id]);
        $this->assertNotSame('PENDING', DB::table('claims')->where('id', $id)->value('status'));
        $this->assertCount(0, $this->mailsTo($this->super->email, ''));
        $this->assertCount(0, $this->mailsTo($this->hr->email, ''));
    }

    public function test_bank_and_payslip_e_mails_hold_no_numbers_or_files(): void
    {
        [, $member] = $this->team();
        DB::table('users')->where('id', $member->id)->update(['full_name' => 'Aina']);
        $request = DB::table('bank_change_requests')->insertGetId(['user_id' => $member->id, 'bank_name' => 'Maybank', 'bank_account_holder_name' => 'Aina',
            'account_number' => \Illuminate\Support\Facades\Crypt::encryptString('998877665544'), 'status' => 'PENDING']);
        $this->send($this->super, route('admin.approvals.bank.approve'), ['requestId' => (string) $request, 'remarks' => 'Checked'])->assertSessionHas('adminSuccess');
        foreach ($this->assertAdminsTold('Bank Details Change Approved: Aina') as $body) {
            $this->assertStringNotContainsString('998877665544', $body);
            $this->assertStringContainsString('<strong>Remarks:</strong> Checked', $body);
        }

        $second = $this->staff(['full_name' => 'Badrul']);
        $file = fn () => UploadedFile::fake()->createWithContent('slip.pdf', '%PDF-1.4 test');
        $this->send($this->hr, route('admin.payslips.store'), ['document_type' => 'PAYSLIP', 'period_month' => 'March', 'period_year' => '2026',
            'selectedEmployees' => [(string) $member->id, (string) $second->id], "file_{$member->id}" => $file(), "file_{$second->id}" => $file()]);
        foreach ($this->assertAdminsTold('Payslips Uploaded: 2 staff') as $body) {
            $this->assertStringContainsString('<strong>Staff:</strong> Aina<br>', $body);
            $this->assertStringContainsString('Badrul', $body);
            $this->assertStringContainsString('<strong>Period:</strong> March 2026', $body);
        }
    }

    public function test_balance_changes_are_reported(): void
    {
        $member = $this->staff(['full_name' => 'Aina']);
        $year = today()->year + 1;
        $this->send($this->super, route('admin.leave.manage.update'), ['tab' => 'quota', 'action' => 'adjust', 'year' => (string) $year, 'userId' => (string) $member->id,
            'leaveType' => 'MC', 'adjustment' => 'ADD', 'days' => '2', 'expectedOld' => (string) \App\Services\LeaveBalanceService::ALLOCATIONS['MC'], 'reason' => 'Long service'])->assertSessionHas('manageLeave.success');
        $this->assertStringContainsString('<strong>Reason:</strong> Long service', $this->assertAdminsTold('Leave Balance Changed: Aina')[0]);
        $this->send($this->super, route('admin.leave.balance.run'), ['action' => 'reconcile', 'year' => '2001'])->assertOk();
        $this->assertAdminsTold('Leave Balances Reconciled: 2001');
    }

    /** An address nobody confirmed never receives the security log. */
    public function test_only_saved_addresses_are_used(): void
    {
        $unsaved = $this->admin('Superadmin');
        $member = $this->staff();
        $this->send($unsaved, route('admin.users.status'), ['userId' => (string) $member->id, 'status' => 'INACTIVE']);

        $this->assertCount(0, $this->mailsTo($unsaved->email, ''));
        $this->assertStringContainsString("{$unsaved->username} (Superadmin)", $this->assertAdminsTold('Staff Account Disabled')[0]);
        // The CEO's requests go to the HR Admins who saved an address, not to made-up ones.
        $this->admin('HR Admin');
        $this->assertSame($this->hr->email, app(RecipientResolver::class)->approverEmail($this->staff(['role_id' => 4])->id, null));
    }
}
