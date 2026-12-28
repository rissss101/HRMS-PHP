<?php

namespace Tests\Feature;

use App\Models\SuperAdmin;
use App\Services\AttendanceService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\LocalDatabaseTestCase;

class AdminApprovalsTest extends LocalDatabaseTestCase
{
    private function as(SuperAdmin $admin, string $action, array $data = [])
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($admin, 'admin')->post(route('admin.approvals.legacy'), ['action' => $action] + array_map(fn ($v) => (string) $v, $data)); // form fields are text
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

    public function test_page_needs_an_admin_login_and_a_known_admin_role(): void
    {
        $this->get('/admin/approvals')->assertRedirect(route('admin.login'));

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin('HR Admin'), 'admin')->get('/admin/approvals')->assertOk()->assertSee('Executive Approvals');
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin('Superadmin'), 'admin')->get('/admin/approvals')->assertRedirect('/admin/audit-amendments');
        $this->get('/admin/audit-amendments')->assertOk()->assertSee('Audit &amp; Amendments', false);
    }

    public function test_hr_admin_sees_ceo_applications_and_can_approve_one(): void
    {
        $ceo = $this->staff(['full_name' => 'Ceo Person', 'role_id' => 4]); // CEO tier: HR Admin decides
        $leaveId = $this->leave($ceo->id);
        $hr = $this->admin('HR Admin');

        $this->app['auth']->forgetGuards();
        $this->actingAs($hr, 'admin')->followingRedirects()->get('/admin/approvals?category=leaves&status=PENDING')
            ->assertOk()->assertSee('Ceo Person')->assertSee('Approve CEO leave request #'.$leaveId, false);

        $this->as($hr, 'approveCeoRequest', ['type' => 'leave', 'requestId' => $leaveId, 'currentCategory' => 'leaves'])
            ->assertLanding(['category' => 'leaves', 'status' => 'PENDING',
                'success' => "CEO leave request #$leaveId successfully approved."]);
        $this->assertSame('APPROVED', DB::table('leave_requests')->where('id', $leaveId)->value('status'));
    }

    public function test_ceo_decisions_need_an_hr_admin_and_an_unexpired_request(): void
    {
        $ceo = $this->staff(['role_id' => 4]); // CEO tier: HR Admin decides
        $leaveId = $this->leave($ceo->id);

        $this->as($this->admin('Superadmin'), 'approveCeoRequest', ['type' => 'leave', 'requestId' => $leaveId])->assertForbidden();
        $this->assertSame('PENDING', DB::table('leave_requests')->where('id', $leaveId)->value('status'));

        $hr = $this->admin('HR Admin');
        $past = $this->leave($ceo->id, ['start_date' => today()->subDays(3)->format('Y-m-d'), 'end_date' => today()->subDay()->format('Y-m-d')]);
        $this->as($hr, 'rejectCeoRequest', ['type' => 'leave', 'requestId' => $past, 'currentCategory' => 'leaves'])
            ->assertLanding(['category' => 'leaves', 'status' => 'EXPIRED',
                'error' => 'This application has expired and can no longer be approved or rejected.']);

        $this->as($hr, 'approveCeoRequest', ['type' => 'leave', 'requestId' => 'abc'])
            ->assertLanding(['error' => 'Invalid request ID format.']);
        $this->as($hr, 'approveCeoRequest', ['type' => 'leave'])
            ->assertLanding(['error' => 'Missing required request parameters.']);
        $this->as($hr, 'unknownAction')
            ->assertLanding(['error' => 'Invalid approval action specified.']);
    }

    public function test_statutory_approval_copies_the_encrypted_numbers_and_tells_the_employee(): void
    {
        $employee = $this->staff(['kwsp_number' => '111']);
        $requestId = DB::table('statutory_change_requests')->insertGetId([
            'user_id' => $employee->id, 'kwsp_number' => Crypt::encryptString('999888'), 'socso_number' => null,
            'tax_number' => null, 'justification' => 'Corrected', 'status' => 'PENDING',
        ]);

        $this->as($this->admin('HR Admin'), 'approveStatutory', ['requestId' => $requestId])
            ->assertLanding(['category' => 'statutory', 'status' => 'ALL',
                'success' => "Statutory change request #$requestId approved and employee records updated."]);

        $this->assertSame('999888', Crypt::decryptString(DB::table('users')->where('id', $employee->id)->value('kwsp_number')));
        $this->assertSame('APPROVED', DB::table('statutory_change_requests')->where('id', $requestId)->value('status'));
        $this->assertSame('Approved by Administrator', DB::table('statutory_change_requests')->where('id', $requestId)->value('admin_remarks'));
        $this->assertTrue(DB::table('notifications')->where('user_id', $employee->id)->where('type', 'STATUTORY_APPROVED')->exists());

        // A processed request cannot be decided again.
        $this->as($this->admin('HR Admin'), 'rejectStatutory', ['requestId' => $requestId])
            ->assertLanding(['category' => 'statutory',
                'error' => "Failed to process statutory change request #$requestId."]);
    }

    public function test_bank_decisions_are_for_the_superadmin_only(): void
    {
        $employee = $this->staff();
        $requestId = DB::table('bank_change_requests')->insertGetId([
            'user_id' => $employee->id, 'bank_name' => 'Maybank', 'account_number' => Crypt::encryptString('1234567890'),
            'bank_account_holder_name' => 'Php Unit', 'status' => 'PENDING',
        ]);

        $this->as($this->admin('HR Admin'), 'approveBank', ['requestId' => $requestId])->assertForbidden();

        $this->as($this->admin('Superadmin'), 'approveBank', ['requestId' => $requestId])
            ->assertLanding(['category' => 'bank', 'status' => 'ALL',
                'success' => "Bank amendment request #$requestId approved and employee active profile updated."]);
        $row = DB::table('users')->where('id', $employee->id)->first();
        $this->assertSame('Maybank', $row->bank_name);
        $this->assertSame('1234567890', Crypt::decryptString($row->account_number));
        $this->assertTrue(DB::table('notifications')->where('user_id', $employee->id)->where('type', 'BANK_DETAILS_APPROVED')->exists());
    }

    public function test_bank_rejection_message_uses_the_remarks(): void
    {
        $employee = $this->staff();
        $requestId = DB::table('bank_change_requests')->insertGetId([
            'user_id' => $employee->id, 'bank_name' => 'CIMB', 'account_number' => Crypt::encryptString('5555555555'),
            'bank_account_holder_name' => 'Php Unit', 'status' => 'PENDING',
        ]);

        $this->as($this->admin('Superadmin'), 'rejectBank', ['requestId' => $requestId, 'remarks' => ' Wrong holder '])->assertRedirect();
        $this->assertSame('Wrong holder', DB::table('bank_change_requests')->where('id', $requestId)->value('admin_remarks'));
        $this->assertSame('Your bank details amendment request was declined by the Super Admin: Wrong holder',
            DB::table('notifications')->where('user_id', $employee->id)->where('type', 'BANK_DETAILS_REJECTED')->value('message'));
    }

    public function test_amending_an_approved_leave_reconciles_the_balance(): void
    {
        $employee = $this->staff();
        $year = (int) today()->addDay()->format('Y');
        $leaveId = $this->leave($employee->id, ['status' => 'APPROVED', 'total_days' => 2.0]);
        DB::table('leave_balances')->insert(['user_id' => $employee->id, 'leave_type' => 'AL', 'total_allocated' => 14.0, 'total_used' => 2.0, 'year' => $year]);

        $start = today()->addDay()->format('Y-m-d');
        $end = today()->addDays(4)->format('Y-m-d');
        $this->as($this->admin('HR Admin'), 'amendLeave', ['leaveId' => $leaveId, 'leaveType' => 'AL', 'startDate' => $start, 'endDate' => $end,
            'totalDays' => '4', 'remarks' => 'Longer', 'amendmentReason' => 'Boss asked'])
            ->assertLanding(['category' => 'leaves', 'status' => 'APPROVED',
                'success' => "Approved Leave #$leaveId successfully amended and balance reconciled."]);

        $this->assertEquals(4.0, DB::table('leave_balances')->where('user_id', $employee->id)->where('leave_type', 'AL')->where('year', $year)->value('total_used'));
        $row = DB::table('leave_requests')->where('id', $leaveId)->first();
        $this->assertSame('Boss asked', $row->amendment_reason);
        $this->assertEquals(4, (int) $row->total_days);

        // The reason is mandatory, and only approved leave can be amended.
        $this->as($this->admin('HR Admin'), 'amendLeave', ['leaveId' => $leaveId, 'amendmentReason' => ' '])
            ->assertLanding(['category' => 'leaves', 'status' => 'APPROVED', 'error' => 'Reason for Amendment is mandatory.']);
        $pending = $this->leave($employee->id);
        $this->as($this->admin('HR Admin'), 'amendLeave', ['leaveId' => $pending, 'leaveType' => 'AL', 'startDate' => $start, 'endDate' => $end,
            'totalDays' => '2', 'amendmentReason' => 'x'])
            ->assertLanding(['category' => 'leaves',
                'error' => "Failed to amend leave #$pending. Record must be in APPROVED status."]);
    }

    /** B89 */
    public function test_an_amendment_over_the_balance_needs_the_override_and_is_recorded(): void
    {
        $employee = $this->staff();
        $year = (int) today()->addDay()->format('Y');
        $leaveId = $this->leave($employee->id, ['status' => 'APPROVED']);
        DB::table('leave_balances')->insert(['user_id' => $employee->id, 'leave_type' => 'AL', 'total_allocated' => 3, 'total_used' => 2, 'year' => $year]);
        $form = ['leaveId' => $leaveId, 'leaveType' => 'AL', 'startDate' => today()->addDay()->format('Y-m-d'), 'endDate' => today()->addDays(5)->format('Y-m-d'),
            'totalDays' => '5', 'remarks' => 'Longer', 'amendmentReason' => 'Boss asked'];
        $audit = fn () => DB::table('audit_logs')->where('entity_type', 'LEAVE')->where('entity_id', $leaveId)->where('action', 'AMEND_OVER_BALANCE')->count();

        $this->as($this->admin('HR Admin'), 'amendLeave', $form)->assertLanding(['category' => 'leaves', 'status' => 'APPROVED',
            'error' => "Leave not amended: it would be 2 day(s) over the Annual Leave balance for $year (3 allocated, 5 used with this change). Tick \"Allow over balance\" in the amendment form to save it anyway."]);
        $this->assertEquals(2, DB::table('leave_requests')->where('id', $leaveId)->value('total_days'));
        $this->assertSame(0, $audit());

        $this->as($this->admin('HR Admin'), 'amendLeave', $form + ['allowOverBalance' => '1'])->assertLandingContains('success=');
        $this->assertEquals(5, DB::table('leave_requests')->where('id', $leaveId)->value('total_days'));
        $this->assertSame(1, $audit());

        // Making it shorter needs no override, even while it is still over the balance
        $this->as($this->admin('HR Admin'), 'amendLeave', ['endDate' => today()->addDays(4)->format('Y-m-d'), 'totalDays' => '4'] + $form)->assertLandingContains('success=');
        $this->assertSame(1, $audit());
    }

    public function test_amending_an_approved_claim_keeps_an_audit_trail_and_refuses_unknown_types(): void
    {
        $employee = $this->staff();
        $claimId = $this->claim($employee->id, ['status' => 'APPROVED']);
        $hr = $this->admin('HR Admin');

        $this->as($hr, 'amendClaim', ['claimId' => $claimId, 'claimType' => 'MEAL', 'amount' => '30.00', 'purchaseDate' => today()->format('Y-m-d'),
            'remarks' => 'Fixed', 'amendmentReason' => 'Receipt shows 30'])
            ->assertLanding(['category' => 'claims', 'status' => 'APPROVED',
                'success' => "Approved Claim #$claimId successfully amended with audit trail recorded."]);
        $row = DB::table('claims')->where('id', $claimId)->first();
        $this->assertSame('30.00', $row->amount);
        $this->assertSame('Receipt shows 30', $row->amendment_reason);

        // B47: the dropdown offers DENTAL, which the claim_type column does not accept, so Java reports a failure.
        $this->as($hr, 'amendClaim', ['claimId' => $claimId, 'claimType' => 'DENTAL', 'amount' => '30.00', 'purchaseDate' => today()->format('Y-m-d'),
            'amendmentReason' => 'x'])
            ->assertLanding(['category' => 'claims',
                'error' => "Failed to amend claim #$claimId. Record must be in APPROVED/COMPLETED status."]);
        $this->assertSame('MEAL', DB::table('claims')->where('id', $claimId)->value('claim_type'));
    }

    public function test_attendance_amendment_can_be_approved_and_rejected(): void
    {
        // B14 fixed: the status column has no APPROVED / REJECTED value, so decisions are stored as closed requests.
        $employee = $this->staff();
        $make = fn (int $daysAgo) => DB::table('attendance_logs')->insertGetId([
            'user_id' => $employee->id, 'attendance_date' => today()->subDays($daysAgo)->format('Y-m-d'), 'clock_in_time' => today()->subDays($daysAgo)->setTime(9, 0)->format('Y-m-d H:i:s'),
            'status' => 'MISSED_PUNCH', 'work_mode' => 'OFFICE', 'correction_requested' => 1,
        ]);
        $admin = $this->admin('Superadmin');

        $logId = $make(1);
        $this->as($admin, 'approveAttendance', ['attendance_log_id' => $logId, 'requestedClockIn' => '09:00', 'requestedClockOut' => '18:00'])
            ->assertLanding(['category' => 'attendance', 'status' => 'ALL',
                'success' => "Attendance amendment request #$logId approved and timeline updated."]);
        $row = DB::table('attendance_logs')->where('id', $logId)->first();
        $this->assertSame('PRESENT', $row->status);
        $this->assertSame(0, (int) $row->correction_requested);
        $this->assertEquals(9.0, (float) $row->total_hours);
        $this->assertSame('Approved attendance amendment', $row->amendment_reason);
        $this->assertNotNull($row->last_amended_at);
        $this->assertNull($row->last_amended_by); // a portal admin has no users row

        $rejectId = $make(2);
        $this->as($admin, 'rejectAttendance', ['logId' => $rejectId, 'remarks' => 'No proof'])
            ->assertLanding(['category' => 'attendance', 'status' => 'ALL',
                'success' => "Attendance amendment request #$rejectId rejected."]);
        $row = DB::table('attendance_logs')->where('id', $rejectId)->first();
        $this->assertSame('ABSENT', $row->status);
        $this->assertSame('Rejected: No proof', $row->amendment_reason);

        $this->app['auth']->forgetGuards();
        $approved = $this->actingAs($admin, 'admin')->followingRedirects()->get('/admin/approvals?category=attendance&status=APPROVED')->assertOk()->getContent();
        $this->assertStringContainsString('Approved', $approved);
        $this->assertStringNotContainsString('approveAttendance', $approved); // decided rows show "Processed", no buttons
        $rejected = $this->actingAs($admin, 'admin')->followingRedirects()->get('/admin/approvals?category=attendance&status=REJECTED')->assertOk()->getContent();
        $this->assertStringContainsString('Rejected', $rejected);
        $this->assertSame(1, DB::table('attendance_logs')->where('id', $rejectId)->whereRaw("amendment_reason LIKE 'Rejected%'")->count());
    }

    public function test_approving_a_forgotten_clock_out_keeps_a_late_day_late(): void
    {
        $employee = $this->staff();
        $admin = $this->admin('Superadmin');
        $year = today()->year;
        $expected = ['10:05:11' => 'LATE', '09:15:30' => 'LATE', '09:15:00' => 'PRESENT', '08:50:00' => 'PRESENT'];
        $ids = [];
        foreach (array_keys($expected) as $i => $time) {
            $day = "$year-01-0".($i + 1);
            $ids[$time] = DB::table('attendance_logs')->insertGetId(['user_id' => $employee->id, 'attendance_date' => $day,
                'clock_in_time' => "$day $time", 'status' => 'MISSED_PUNCH', 'work_mode' => 'OFFICE', 'correction_requested' => 1,
                'proposed_clock_out' => "$day 18:00:00", 'correction_reason' => 'Forgot']);
        }
        $late = fn () => app(AttendanceService::class)->lateThisYear($employee->id);
        $this->assertSame(['days' => 2, 'minutes' => 80], $late());

        // What the Approve buttons on the page send: the clock-in without its seconds.
        $this->app['auth']->forgetGuards();
        $page = $this->actingAs($admin, 'admin')->followingRedirects()->get('/admin/approvals?category=attendance&status=PENDING')->assertOk()->getContent();
        foreach ($expected as $time => $status) {
            $id = $ids[$time];
            $this->assertSame(1, preg_match('~name="action" value="approveAttendance" />\s*(<input type="hidden" name="attendance_log_id" value="'.$id.'" />.*?)</form>~s', $page, $form));
            preg_match_all('~name="(\w+)" value="([^"]*)"~', $form[1], $fields);
            $this->as($admin, 'approveAttendance', array_combine($fields[1], $fields[2]))->assertLandingContains("request #$id approved");

            $row = DB::table('attendance_logs')->find($id);
            $this->assertSame([$status, $time, '18:00:00', 0],
                [$row->status, substr($row->clock_in_time, 11), substr($row->clock_out_time, 11), (int) $row->correction_requested], "clock-in $time");
        }
        $this->assertSame(['days' => 2, 'minutes' => 80], $late()); // the dashboard total does not change

        // A clock-in changed by the approval decides for itself.
        DB::table('attendance_logs')->where('id', $ids['10:05:11'])->update(['status' => 'MISSED_PUNCH']);
        $this->as($admin, 'approveAttendance', ['attendance_log_id' => $ids['10:05:11'], 'requestedClockIn' => '08:55', 'requestedClockOut' => '18:00']);
        $row = DB::table('attendance_logs')->find($ids['10:05:11']);
        $this->assertSame(['PRESENT', '08:55:00'], [$row->status, substr($row->clock_in_time, 11)]);
    }

    public function test_activity_amendment_updates_the_record(): void
    {
        $employee = $this->staff();
        $activityId = DB::table('activity_reports')->insertGetId([
            'user_id' => $employee->id, 'category' => 'MEETING', 'activity_name' => 'Old', 'activity_date' => today()->format('Y-m-d'), 'status' => 'APPROVED',
        ]);

        $this->as($this->admin('Superadmin'), 'amendActivity', ['activityId' => $activityId, 'activityName' => 'New title',
            'activityDate' => today()->format('Y-m-d'), 'startTime' => '09:30', 'endTime' => '11:00', 'location' => 'KL',
            'clientName' => 'ACME', 'activityDetails' => 'Notes'])
            ->assertLanding(['category' => 'activities', 'status' => 'ALL',
                'success' => "Activity record #$activityId successfully amended."]);
        $row = DB::table('activity_reports')->where('id', $activityId)->first();
        $this->assertSame('New title', $row->activity_name);
        $this->assertSame('09:30:00', $row->start_time);
    }

    public function test_page_escapes_typed_text_and_toast(): void
    {
        $ceo = $this->staff(['full_name' => '<script>alert(1)</script>']);
        $this->claim($ceo->id);

        $this->app['auth']->forgetGuards();
        // A message typed into the address is never shown (the clean-address change): only the page's own actions flash one.
        $html = $this->actingAs($this->admin('HR Admin'), 'admin')
            ->followingRedirects()->get('/admin/approvals?category=claims&status=ALL&error='.urlencode('<b>bad</b>'))->assertOk()->getContent();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('bad</b>', $html);
        $this->assertStringNotContainsString('&lt;b&gt;bad', $html);

        // A flashed message is shown escaped.
        $html = $this->withSession(['adminError' => '<b>bad</b>'])->get('/admin/approvals')->assertOk()->getContent();
        $this->assertStringNotContainsString('<b>bad</b>', $html);
        $this->assertStringContainsString('&lt;b&gt;bad&lt;/b&gt;', $html);
    }

    public function test_claim_list_keeps_route_remarks_and_receipt_in_the_details_window(): void
    {
        $ceo = $this->staff(['role_id' => 6, 'full_name' => 'Chief Test']);
        $facts = ['claim_type' => 'MILEAGE', 'origin' => 'Origin Town', 'destination' => 'Far Town', 'total_distance' => 251.23,
            'remarks' => 'Remark of the trip', 'receipt_url' => 'Claim/slip.pdf', 'amount' => 1163.31, 'purchase_date' => '2026-12-22'];
        $pending = $this->claim($ceo->id, ['status' => 'PENDING'] + $facts);
        $approved = $this->claim($ceo->id, ['status' => 'APPROVED'] + $facts);

        $this->app['auth']->forgetGuards();
        $html = $this->actingAs($this->admin('HR Admin'), 'admin')->followingRedirects()
            ->get('/admin/approvals?category=claims&status=ALL')->assertOk()->getContent();
        $this->assertSame(1, preg_match('~id="section-claims".*?</table>~s', $html, $section));
        $this->assertStringNotContainsString('Route / Details', $section[0]);

        foreach ([$pending, $approved] as $id) {
            $this->assertSame(1, preg_match('~<tr(?:(?!<tr).)*openModal\(\''.$id.'\'\).*?</tr>~s', $section[0], $row));
            foreach (['Chief Test', 'Mileage Claim', '#'.$id, '2026-12-22', '1163.31'] as $text) {
                $this->assertStringContainsString($text, $row[0]);
            }
            $visible = strip_tags($row[0]); // the Amend button carries the remarks for its form
            foreach (['Origin Town', 'Far Town', '251.23', 'Remark of the trip', 'View Receipt'] as $text) {
                $this->assertStringNotContainsString($text, $visible);
            }
            $this->assertSame($id === $pending, str_contains($row[0], 'value="approveCeoRequest"') && str_contains($row[0], 'value="rejectCeoRequest"'));
            $this->assertSame($id === $approved, str_contains($row[0], 'openAmendClaimModal('));

            $this->assertSame(1, preg_match('~id="claim-body-'.$id.'".*?View Document~s', $html, $details));
            foreach (['Origin Town', 'Far Town', '251.23', 'Remark of the trip', 'Claim/slip.pdf'] as $text) {
                $this->assertStringContainsString($text, $details[0]);
            }
        }
    }

    /** The visible text of one table row, and the whole row with its attributes. */
    private function listRow(string $html, string $section, int $id): array
    {
        $this->assertSame(1, preg_match('~id="section-'.$section.'".*?</table>~s', $html, $table), "$section has no table");
        $this->assertSame(1, preg_match('~<tr class(?:(?!<tr ).)*?>#'.$id.'</p>.*?</tr>~s', $table[0], $row), "$section #$id");

        return [preg_replace('/\s+/', ' ', strip_tags($row[0])), $row[0]];
    }

    public function test_leave_and_trip_lists_keep_remarks_and_client_in_the_details_window(): void
    {
        $ceo = $this->staff(['role_id' => 6, 'full_name' => 'Chief Test']);
        $leave = $this->leave($ceo->id, ['remarks' => 'Private reason', 'mc_slip_url' => 'Leave/slip.pdf']);
        $trip = DB::table('activity_reports')->insertGetId(['user_id' => $ceo->id, 'category' => 'OUTSTATION', 'activity_name' => 'Site audit',
            'activity_date' => today()->addDay()->format('Y-m-d'), 'location' => 'Johor Bahru', 'client_name' => 'ACME Client', 'activity_details' => 'Audit notes', 'status' => 'PENDING']);
        $this->app['auth']->forgetGuards();
        $html = $this->actingAs($this->admin('HR Admin'), 'admin')->followingRedirects()
            ->get('/admin/approvals?category=leaves&status=PENDING')->assertOk()->getContent();

        [$text, $row] = $this->listRow($html, 'leaves', $leave);
        foreach (['Chief Test', 'Chief Executive Officer', 'Annual Leave (AL)', today()->addDay()->format('Y-m-d'), 'Pending', 'Approve', 'Reject'] as $shown) {
            $this->assertStringContainsString($shown, $text);
        }
        $this->assertStringNotContainsString('Private reason', $text);
        $this->assertStringContainsString('data-remarks="Private reason"', $row);
        $this->assertStringContainsString('data-file="Leave/slip.pdf"', $row);

        [$text, $row] = $this->listRow($html, 'outstation', $trip);
        foreach (['Chief Test', 'Outstation', 'Johor Bahru', 'Pending', 'Approve', 'Reject'] as $shown) {
            $this->assertStringContainsString($shown, $text);
        }
        foreach (['ACME Client', 'Audit notes', 'Site audit'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $text);
            $this->assertStringContainsString($hidden, $row);
        }
    }

    public function test_superadmin_sees_the_department_and_not_the_ceo_title(): void
    {
        $user = $this->staff(['full_name' => 'Plain Staff', 'department_id' => 4]);
        $department = DB::table('departments')->where('id', 4)->value('name');
        $ids = ['claims' => $this->claim($user->id), 'leaves' => $this->leave($user->id),
            'outstation' => DB::table('activity_reports')->insertGetId(['user_id' => $user->id, 'category' => 'MEETING', 'activity_name' => 'Talk',
                'activity_date' => today()->addDay()->format('Y-m-d'), 'status' => 'PENDING'])];
        $this->app['auth']->forgetGuards();
        $html = $this->actingAs($this->admin('Superadmin'), 'admin')->followingRedirects()
            ->get('/admin/audit-amendments?category=claims&status=ALL')->assertOk()->getContent();

        foreach ($ids as $section => $id) {
            $this->assertStringContainsString("Plain Staff $department", $this->listRow($html, $section, $id)[0]);
        }
        $this->assertStringNotContainsString('Chief Executive Officer', $html);
        $this->assertDoesNotMatchRegularExpression('~CEO (Expense|Leave|Outstation|Activity)~', $html);
    }

    public function test_an_advance_with_an_overdue_receipt_shows_incomplete(): void
    {
        $ceo = $this->staff(['role_id' => 6]);
        $id = $this->claim($ceo->id, ['claim_type' => 'ADVANCE', 'status' => 'INCOMPLETE']);
        $this->app['auth']->forgetGuards();
        $html = $this->actingAs($this->admin('HR Admin'), 'admin')->followingRedirects()
            ->get('/admin/approvals?category=claims&status=PENDING')->assertOk()->getContent(); // still listed under Pending

        [$text] = $this->listRow($html, 'claims', $id);
        $this->assertStringContainsString('Incomplete', $text);
        $this->assertStringNotContainsString('Pending', $text);
        $this->assertStringNotContainsString('Approve', $text);
    }

    public function test_only_a_rejected_request_shows_rejected(): void
    {
        $user = $this->staff();
        $expected = [
            'leaves' => ['PENDING' => 'Pending', 'PENDING_VERIFICATION' => 'Pending', 'APPROVED' => 'Approved', 'REJECTED' => 'Rejected', 'EXPIRED' => 'Expired',
                'COMPLETED' => 'Completed', 'INCOMPLETE' => 'Incomplete', 'PENDING_CANCELLATION' => 'Cancellation Requested', 'AUTO_CONVERTED' => 'Auto Converted'],
            'claims' => ['PENDING_SV' => 'Pending', 'APPROVED' => 'Approved', 'AWAITING_PAYOUT' => 'Approved', 'COMPLETED' => 'Approved', 'REJECTED' => 'Rejected',
                'INCOMPLETE' => 'Incomplete', 'BLOCKED' => 'Payment Blocked', 'EXPIRED' => 'Expired', 'PENDING_CANCELLATION' => 'Cancellation Requested', 'DRAFT' => 'Draft'],
        ];
        $ids = [];
        foreach ($expected as $section => $statuses) {
            foreach (array_keys($statuses) as $status) {
                $ids[$section][$status] = $section === 'leaves' ? $this->leave($user->id, ['status' => $status]) : $this->claim($user->id, ['status' => $status]);
            }
        }
        $this->app['auth']->forgetGuards();
        $html = $this->actingAs($this->admin('Superadmin'), 'admin')->followingRedirects()
            ->get('/admin/audit-amendments?category=leaves&status=ALL')->assertOk()->getContent();

        foreach ($expected as $section => $statuses) {
            foreach ($statuses as $status => $label) {
                $row = $this->listRow($html, $section, $ids[$section][$status])[1];
                $this->assertSame(1, preg_match('~rounded-full text-xs font-bold [^>]*>\s*<span[^>]*>[^<]*</span>\s*([^<]+?)\s*</span>~', $row, $badge));
                $this->assertSame($label, $badge[1], "$section $status");
            }
        }
    }

    public function test_the_address_shows_only_the_page_name(): void
    {
        $this->app['auth']->forgetGuards();
        $super = $this->admin('Superadmin');
        // the filter from an old link is kept, the address is cleaned
        $this->actingAs($super, 'admin')->get('/admin/approvals?category=claims&status=APPROVED')->assertRedirect('/admin/audit-amendments');
        $this->assertSame(['category' => 'claims', 'status' => 'APPROVED'], session('admin_approvals_view.super'));
        $html = $this->get('/admin/audit-amendments')->assertOk()->getContent();
        $this->assertStringContainsString("switchCategory('claims')", $html);
        // every other address of the page lands on the same clean one
        foreach (['/admin/audit', '/admin/ceo-approvals', '/admin/approvals'] as $old) {
            $this->get($old)->assertRedirect('/admin/audit-amendments');
        }
        // the menu links straight to it
        $this->assertStringContainsString('href="'.url('/admin/audit-amendments').'"', $html);

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin('HR Admin'), 'admin')->get('/admin/audit-amendments')->assertRedirect('/admin/approvals');
        $this->get('/admin/approvals')->assertOk()->assertSee('Executive Approvals');
    }
}
