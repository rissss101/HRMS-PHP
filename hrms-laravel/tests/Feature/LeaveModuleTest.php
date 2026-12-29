<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\LeaveSweepService;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\LocalDatabaseTestCase;

class LeaveModuleTest extends LocalDatabaseTestCase
{
    /** A Monday in March of next year, clear of other holidays; its Wednesday is a test holiday. */
    private CarbonImmutable $monday;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');
        $this->monday = CarbonImmutable::create(today()->year + 1, 3, 1)->next(CarbonImmutable::MONDAY);
        Http::fake(['www.googleapis.com/*' => Http::response(['items' => [
            ['summary' => 'Test Holiday', 'start' => ['date' => $this->day(2)]],
        ]])]);
    }

    private function day(int $offset): string
    {
        return $this->monday->addDays($offset)->format('Y-m-d');
    }

    private function apply(User $user, string $type, ?string $start = null, ?string $end = null, array $extra = [])
    {
        return $this->actingAs($user)->post('/leave', $extra + [
            'leaveType' => $type, 'startDate' => $start ?? $this->day(0), 'endDate' => $end ?? $this->day(4),
            'remarks' => 'Family matters',
        ]);
    }

    private function leave(User $user): ?object
    {
        return DB::table('leave_requests')->where('user_id', $user->id)->orderByDesc('id')->first();
    }

    private function row(User $user, array $values): int
    {
        return DB::table('leave_requests')->insertGetId($values + [
            'user_id' => $user->id, 'leave_type' => 'AL', 'start_date' => $this->day(0), 'end_date' => $this->day(1),
            'total_days' => 2, 'status' => 'PENDING', 'remarks' => 'x',
        ]);
    }

    private function used(User $user, string $type): float
    {
        return (float) DB::table('leave_balances')->where('user_id', $user->id)->where('leave_type', $type)
            ->where('year', $this->monday->year)->value('total_used');
    }

    public function test_page_requires_login_and_onboarding_and_seeds_balances(): void
    {
        $expired = route('login', ['error' => 'Session expired. Please log in.']);
        $this->get('/leave')->assertRedirect($expired);
        $this->get('/leave/working-days?startDate=2026-01-01&endDate=2026-01-02')->assertRedirect($expired);

        $this->actingAs($this->staff(['is_onboarded' => 0]))->get('/leave')->assertRedirect(route('onboarding.show'));

        $user = $this->staff();
        $this->actingAs($user)->get('/Leave')->assertOk()
            ->assertSee('Leave Management')->assertSee('No leave history found.')->assertSee('/ 18 days')
            ->assertSee(route('documents.upload'))->assertSee('id="leaveMain"', false);
        $this->assertSame(
            ['AL', 'EL', 'HL', 'MC', 'UL'],
            DB::table('leave_balances')->where('user_id', $user->id)->pluck('leave_type')->sort()->values()->all()
        );
    }

    public function test_history_is_paged_and_escaped(): void
    {
        $user = $this->staff();
        foreach (range(1, 6) as $i) {
            $this->row($user, ['remarks' => '<script>alert('.$i.')</script>', 'start_date' => $this->day($i), 'end_date' => $this->day($i)]);
        }

        $this->actingAs($user)->get('/leave')->assertSee('Showing page 1 of 2')
            ->assertDontSee('<script>alert(6)', false)->assertSee('&lt;script&gt;alert(6)', false)
            ->assertDontSee('alert(1)');
        $this->actingAs($user)->get('/leave?page=2')->assertSee('alert(1)')->assertSee('Showing page 2 of 2');
    }

    public function test_working_days_skip_weekends_and_holidays(): void
    {
        $this->actingAs($this->staff())->getJson('/leave/working-days?startDate='.$this->day(0).'&endDate='.$this->day(6))
            ->assertExactJson([
                'success' => true, 'workingDays' => 4, 'calendarDays' => 7, 'weekendsCount' => 2, 'holidaysCount' => 1,
                'holidays' => [['date' => $this->day(2), 'name' => 'Test Holiday']],
                'displayRemark' => 'Total leave days deducted: 4 day(s)',
            ]);
        $this->actingAs($this->staff())->getJson('/leave/working-days?startDate=&endDate=')
            ->assertExactJson(['success' => false, 'error' => 'Start and end dates are required.']);
    }

    public function test_submission_rules(): void
    {
        $user = $this->staff();
        $this->apply($user, '')->assertSessionHas('error', 'All fields are required. Please fill in the complete form.');
        $this->apply($user, 'XX')->assertSessionHas('error', 'Invalid leave type selected.');
        $this->apply($user, 'AL', '2026-02-30')->assertSessionHas('error', 'Invalid date format. Please use the date picker.');
        $this->apply($user, 'AL', $this->day(4), $this->day(0))->assertSessionHas('error', 'Start date cannot be after end date.');
        $this->apply($user, 'AL', today()->addDay()->format('Y-m-d'), $this->day(0));
        $this->assertStringStartsWith('Leave requests must be submitted at least 3 day(s) in advance.', session('error'));
        $this->apply($user, 'AL', $this->day(2), $this->day(2))
            ->assertSessionHas('error', 'Selected dates fall entirely on non-working days / public holidays.');
        $this->apply($user, 'HL');
        $this->assertSame('Hajj Leave must be between 30 and 45 calendar days. You requested 5 days.', session('error'));
        $this->apply($user, 'HL', $this->day(0), $this->day(34))
            ->assertSessionHas('error', 'Your hire date is not recorded. Please contact HR.');
        $recent = $this->staff(['hire_date' => today()->subMonthsNoOverflow(10)->format('Y-m-d')]);
        $this->apply($recent, 'HL', $this->day(0), $this->day(34));
        $this->assertStringContainsString('Your tenure is 10 month(s). You will be eligible in approximately 26 more', session('error'));

        $this->row($user, ['leave_type' => 'UL', 'status' => 'APPROVED', 'start_date' => today()->startOfYear()->format('Y-m-d'),
            'end_date' => today()->startOfYear()->addDays(87)->format('Y-m-d')]);
        $this->apply($user, 'UL', today()->addDays(5)->format('Y-m-d'), today()->addDays(16)->format('Y-m-d'));
        $this->assertStringContainsString('You have used 88 days this year. Maximum is 90 days. Remaining allowance: 2 day(s).', session('error'));
        $this->assertSame(1, DB::table('leave_requests')->where('user_id', $user->id)->count());
    }

    public function test_submitted_statuses_and_emergency_deduction(): void
    {
        $user = $this->staff();
        $this->actingAs($user)->get('/leave');

        $this->apply($user, 'AL')->assertSessionHas('message',
            'Leave request submitted successfully and is pending approval. Working days charged: 4.');
        $this->assertSame(['PENDING', 4.0], [$this->leave($user)->status, (float) $this->leave($user)->total_days]);
        $this->assertSame(0.0, $this->used($user, 'AL'));

        $this->apply($user, 'EL', $this->day(14), $this->day(16))->assertSessionHas('message',
            'Emergency Leave submitted and automatically approved. Wishing you well.');
        $this->assertSame('APPROVED', $this->leave($user)->status);
        $this->assertSame(3.0, $this->used($user, 'EL')); // B27: the year the leave falls in

        $this->apply($user, 'MC', $this->day(21), $this->day(22));
        $this->assertSame('INCOMPLETE', $this->leave($user)->status);

        $this->apply($user, 'MC', $this->day(28), $this->day(29), ['mcSlipFile' => UploadedFile::fake()->create('slip.pdf', 10, 'application/pdf')]);
        $leave = $this->leave($user);
        $this->assertSame('PENDING', $leave->status);
        Storage::disk('uploads')->assertExists($leave->mc_slip_url);
        $this->assertSame(4, DB::table('notifications')->where('user_id', $user->id)->where('type', 'LEAVE_SUBMITTED')->count());
    }

    public function test_al_and_mc_over_the_balance_are_refused(): void
    {
        $user = $this->staff();
        foreach (['AL', 'MC'] as $type) {
            DB::table('leave_balances')->insert([
                'user_id' => $user->id, 'leave_type' => $type, 'year' => $this->monday->year, 'total_allocated' => 3, 'total_used' => 0,
            ]);
        }

        $this->apply($user, 'AL')->assertSessionHas('error',
            'Insufficient Annual Leave balance for '.$this->monday->year.': this request needs 4 day(s) but only 3 day(s) remain (3 allocated, 0 used).');
        $this->apply($user, 'MC');
        $this->assertStringContainsString('Insufficient Medical Leave balance', session('error'));
        $this->assertNull($this->leave($user));

        // an edit is held to it too
        $id = (string) $this->row($user, ['leave_type' => 'UL']);
        $this->actingAs($user)->post('/leave/update', ['leaveId' => $id, 'leaveType' => 'AL', 'startDate' => $this->day(0), 'endDate' => $this->day(4), 'remarks' => 'x']);
        $this->assertStringContainsString('Insufficient Annual Leave balance', session('error'));

        $this->apply($user, 'AL', $this->day(7), $this->day(8))->assertSessionHas('message');
    }

    /** B88: days that still await approval are taken off the balance too. */
    public function test_pending_requests_reserve_their_days(): void
    {
        $user = $this->staff();
        $year = $this->monday->year;
        DB::table('leave_balances')->insert(['user_id' => $user->id, 'leave_type' => 'AL', 'year' => $year, 'total_allocated' => 5, 'total_used' => 0]);

        $this->apply($user, 'AL')->assertSessionHas('message'); // 4 days
        $this->apply($user, 'AL', $this->day(7), $this->day(8))->assertSessionHas('error',
            "Insufficient Annual Leave balance for $year: this request needs 2 day(s) but only 1 day(s) remain (5 allocated, 0 used, 4 awaiting approval).");

        // The request being edited does not count against itself; a rejected one holds nothing
        $id = (string) $this->leave($user)->id;
        $this->actingAs($user)->post('/leave/update', ['leaveId' => $id, 'leaveType' => 'AL', 'startDate' => $this->day(0), 'endDate' => $this->day(7), 'remarks' => 'x'])
            ->assertSessionHas('message');
        DB::table('leave_requests')->where('id', $id)->update(['status' => 'REJECTED']);
        $this->apply($user, 'AL', $this->day(7), $this->day(8))->assertSessionHas('message');
    }

    public function test_the_approver_email_follows_who_decides(): void
    {
        // Changed 22 Dec 2026 (stakeholders): no supervisor -> the CEO; CEO tier -> the HR Admins; otherwise the supervisor.
        $this->withoutSavedAdminEmails();
        $resolver = app(\App\Services\RecipientResolver::class);
        $admins = DB::table('super_admins')->where('admin_role', 'HR Admin')->orderBy('id')->pluck('email')->all();
        $ceoId = app(\App\Services\ApproverRules::class)->ceoUserId();
        $this->assertNotEmpty($admins);
        $this->assertNotNull($ceoId);

        $unassigned = $this->staff(['department_id' => null, 'manager_id' => null]);
        $this->assertSame(DB::table('users')->where('id', $ceoId)->value('email'), $resolver->approverEmail((int) $unassigned->id, null));

        $ceoTier = $this->staff(['role_id' => 4, 'manager_id' => null]);
        $this->assertSame(implode(', ', $admins), $resolver->approverEmail((int) $ceoTier->id, null));

        $manager = $this->staff();
        $this->assertSame($manager->email, $resolver->approverEmail((int) $unassigned->id, (int) $manager->id));
    }

    public function test_unpaid_limit_counts_finished_and_old_style_unpaid_leave(): void
    {
        $user = $this->staff();
        $year = CarbonImmutable::today()->startOfYear();
        $this->row($user, ['leave_type' => 'UL', 'status' => 'COMPLETED', 'start_date' => $year->format('Y-m-d'), 'end_date' => $year->addDays(49)->format('Y-m-d')]);
        $this->row($user, ['leave_type' => 'UNPAID_LEAVE', 'status' => 'APPROVED', 'start_date' => $year->addDays(60)->format('Y-m-d'), 'end_date' => $year->addDays(99)->format('Y-m-d')]);

        $this->apply($user, 'UL', $this->day(0), $this->day(1));
        $this->assertStringContainsString('You have used 90 days this year', session('error'));
    }

    public function test_edit_follows_the_same_rules_as_a_new_application(): void
    {
        $user = $this->staff();
        $id = (string) $this->row($user, []);
        $data = ['leaveId' => $id, 'leaveType' => 'AL', 'startDate' => $this->day(0), 'endDate' => $this->day(1), 'remarks' => 'x'];

        $this->actingAs($user)->post('/leave/update', ['startDate' => today()->format('Y-m-d'), 'endDate' => today()->addDays(10)->format('Y-m-d')] + $data);
        $this->assertStringStartsWith('Leave requests must be submitted at least 3 day(s) in advance.', session('error'));
        $this->actingAs($user)->post('/leave/update', ['leaveType' => 'HL'] + $data);
        $this->assertStringStartsWith('Hajj Leave must be between 30 and 45', session('error'));
        $this->actingAs($user)->post('/leave/update', ['leaveType' => 'XX'] + $data)->assertSessionHas('error', 'Invalid leave type selected.');
        // the request being edited does not count against its own unpaid allowance
        $this->actingAs($user)->post('/leave/update', ['leaveType' => 'UL'] + $data)->assertSessionHas('message');
        $this->actingAs($user)->post('/leave/update', ['leaveType' => 'UL', 'endDate' => $this->day(4)] + $data)->assertSessionHas('message');
        // medical leave keeps its exemption
        $this->actingAs($user)->post('/leave/update', ['leaveType' => 'MC', 'startDate' => today()->format('Y-m-d'), 'endDate' => today()->addDays(7)->format('Y-m-d')] + $data);
        $this->assertSame('MC', $this->leave($user)->leave_type);
    }

    public function test_mc_slip_upload(): void
    {
        $user = $this->staff();
        $id = (string) $this->row($user, ['leave_type' => 'MC', 'status' => 'INCOMPLETE']);
        $pdf = fn () => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf');
        $send = fn (User $by, array $data) => $this->actingAs($by)->post('/documents/upload', $data + ['id' => $id, 'type' => 'MC']);

        $send($user, [])->assertSessionHas('error', 'Please select a valid document file to upload.');
        $send($user, ['documentFile' => UploadedFile::fake()->create('a.html', 1, 'text/html')])
            ->assertSessionHas('error', 'Invalid file type. Please upload a PDF, PNG, or JPG file.');
        $send($this->staff(), ['documentFile' => $pdf()])->assertSessionHas('error');
        $this->assertSame('INCOMPLETE', $this->leave($user)->status);

        $send($user, ['documentFile' => $pdf(), 'type' => 'MEDICAL'])
            ->assertSessionHas('message', 'MC slip uploaded successfully. Your request has been routed for manager verification.');
        $leave = $this->leave($user);
        $this->assertSame('PENDING_VERIFICATION', $leave->status);
        $this->assertStringStartsWith("Leave/mc_{$user->id}_{$id}_", $leave->mc_slip_url);
        Storage::disk('uploads')->assertExists($leave->mc_slip_url);
    }

    public function test_cancel_and_request_cancellation(): void
    {
        $user = $this->staff();
        $this->actingAs($user)->get('/leave');
        // days go back to the year the leave starts in
        DB::table('leave_balances')->insert([
            'user_id' => $user->id, 'leave_type' => 'AL', 'year' => $this->monday->year, 'total_allocated' => 18, 'total_used' => 2,
        ]);
        $used = fn () => (float) DB::table('leave_balances')->where('user_id', $user->id)->where('leave_type', 'AL')
            ->where('year', $this->monday->year)->value('total_used');
        $pending = (string) $this->row($user, []);
        $approved = (string) $this->row($user, ['status' => 'APPROVED']);

        $this->actingAs($this->staff())->post('/leave/cancel', ['leaveId' => $pending])->assertSessionHas('error');
        $this->actingAs($user)->post('/leave/cancel', ['leaveId' => $pending])
            ->assertSessionHas('message', 'Leave request cancelled. Your leave balance has been updated.');
        $this->actingAs($user)->post('/leave/request-cancellation', ['leaveId' => $approved])->assertSessionHas('message');
        $this->assertSame('PENDING_CANCELLATION', DB::table('leave_requests')->find($approved)->status);
        $this->assertSame(2.0, $used());

        DB::table('leave_requests')->where('id', $approved)->update(['status' => 'APPROVED']);
        $this->actingAs($user)->post('/leave/cancel', ['leaveId' => $approved]);
        $this->assertSame('REJECTED', DB::table('leave_requests')->find($approved)->status);
        $this->assertSame(0.0, $used());
    }

    public function test_only_the_owner_edits_a_pending_request(): void
    {
        $user = $this->staff();
        $id = (string) $this->row($user, []);
        $data = ['leaveId' => $id, 'leaveType' => 'AL', 'startDate' => $this->day(0), 'endDate' => $this->day(1), 'remarks' => 'x'];

        $this->actingAs($this->staff())->post('/leave/update', $data)->assertForbidden();
        // saving without changes is still a success
        foreach ([1, 2] as $ignored) {
            $this->actingAs($user)->post('/leave/update', $data)
                ->assertSessionHas('message', "Leave application #$id successfully updated.");
        }
        $this->actingAs($user)->post('/leave/update', ['endDate' => $this->day(4), 'remarks' => 'longer'] + $data);
        $this->assertSame([4.0, 'longer'], [(float) $this->leave($user)->total_days, $this->leave($user)->remarks]);

        DB::table('leave_requests')->where('id', $id)->update(['status' => 'APPROVED']);
        $this->actingAs($user)->post('/leave/update', $data)
            ->assertSessionHas('error', 'Editing is only permitted for requests in PENDING status.');
    }

    public function test_overdue_medical_leave_is_converted_once(): void
    {
        $covered = $this->staff();
        $short = $this->staff();
        $old = ['leave_type' => 'MC', 'status' => 'INCOMPLETE', 'created_at' => DB::raw('NOW() - INTERVAL 49 HOUR')];
        $this->row($covered, $old);
        $this->row($short, $old);
        $this->row($short, ['status' => 'APPROVED', 'total_days' => 17]);

        app(LeaveSweepService::class)->run();
        app(LeaveSweepService::class)->run();

        $balance = fn (User $user, string $type) => (float) DB::table('leave_balances')->where('user_id', $user->id)
            ->where('leave_type', $type)->where('year', $this->monday->year)->value('total_used');
        $this->assertSame(['AL', 'COMPLETED', 1], [
            $this->leave($covered)->leave_type, $this->leave($covered)->status, (int) $this->leave($covered)->is_converted_to_al,
        ]);
        $converted = DB::table('leave_requests')->where('user_id', $short->id)->where('leave_type', 'UL')->first();
        $this->assertSame('COMPLETED', $converted->status);
        $this->assertSame(2.0, $balance($covered, 'AL'));
        $this->assertSame(2.0, $balance($short, 'UL'));
        $this->assertSame(17.0, $balance($short, 'AL'));
        $this->assertSame(1, DB::table('notifications')->where('user_id', $covered->id)->where('type', 'MC_AUTO_CONVERTED')->count());
        $this->assertSame(1, DB::table('audit_logs')->where('entity_id', $converted->id)->where('action', 'AUTO_CONVERT_MC_TO_UL')->count());
    }

    public function test_sweep_reminds_and_expires(): void
    {
        $user = $this->staff();
        $remind = $this->row($user, ['leave_type' => 'MC', 'status' => 'INCOMPLETE', 'created_at' => DB::raw('NOW() - INTERVAL 25 HOUR')]);
        $past = ['start_date' => today()->subDays(5)->format('Y-m-d'), 'end_date' => today()->subDays(4)->format('Y-m-d')];
        $pending = $this->row($user, $past);
        $approved = $this->row($user, $past + ['status' => 'APPROVED']);

        app(LeaveSweepService::class)->run();
        app(LeaveSweepService::class)->run();

        $this->assertSame('EXPIRED', DB::table('leave_requests')->find($pending)->status);
        $this->assertSame('COMPLETED', DB::table('leave_requests')->find($approved)->status);
        $this->assertSame(1, (int) DB::table('leave_requests')->find($remind)->mc_reminder_sent);
        $this->assertSame(1, DB::table('notifications')->where('user_id', $user->id)->where('type', 'MC_24H_REMINDER')->count());
    }
}
