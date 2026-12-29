<?php

namespace Tests\Feature;

use App\Mail\HtmlNotification;
use App\Models\SuperAdmin;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\LocalDatabaseTestCase;
use Throwable;

/**
 * Runs docs/BROWSER_TEST_CHECKLIST.md over HTTP with the checklist accounts of hrms_db_laravel.
 * Every test is rolled back. Rows that need a real browser are recorded as BROWSER.
 * Results: one JSON line per row in the file named by CHECKLIST_OUT (if set).
 */
class ChecklistRunTest extends LocalDatabaseTestCase
{
    private array $failed = [];

    private User $st;      // Staff 10004

    private User $sv;      // Supervisor 10001, manager of ST

    private User $fn;      // Finance 10011

    private User $hr;      // HR 10035

    private User $ceo;     // the one active CEO

    private SuperAdmin $ah; // HR Admin

    private SuperAdmin $sa; // Superadmin

    private CarbonImmutable $mon;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');
        Http::fake(['*' => Http::response(['items' => []])]);
        $this->st = User::findOrFail(10004);
        $this->sv = User::findOrFail(10001);
        $this->fn = User::findOrFail(10011);
        $this->hr = User::where('email', 'test.hr@glosev.com')->firstOrFail();
        $this->ceo = User::where('role_id', 6)->where('account_status', 'ENABLED')->firstOrFail();
        $this->ah = SuperAdmin::where('username', 'test_hradmin')->firstOrFail();
        $this->sa = SuperAdmin::where('username', 'superadmin')->firstOrFail();
        $this->mon = CarbonImmutable::create(2030, 3, 4); // a Monday
    }

    protected function tearDown(): void
    {
        $failed = $this->failed;
        parent::tearDown();
        $this->assertSame([], $failed, 'Checklist rows failed: '.implode(', ', $failed));
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    private function row(string $id, callable $check, string $kind = 'HTTP'): void
    {
        try {
            $note = $check();
            $result = 'PASS';
        } catch (Throwable $e) {
            $result = 'FAIL';
            $note = substr(preg_replace('/\s+/', ' ', strip_tags(explode('<!DOCTYPE', $e->getMessage())[0])), 0, 200)
                .(session('error') ? ' | session error: '.session('error') : '').' | at line '.($e->getTrace()[0]['line'] ?? '?').' '.$e->getLine();
            $this->failed[] = $id;
        }
        $this->record($id, $result, $kind, is_string($note) ? $note : '');
        $this->app['auth']->forgetGuards();
    }

    private function browser(string $id, string $why): void
    {
        $this->record($id, 'BROWSER', 'browser only', $why);
    }

    private function record(string $id, string $result, string $kind, string $note): void
    {
        if ($out = getenv('CHECKLIST_OUT')) {
            file_put_contents($out, json_encode(compact('id', 'result', 'kind', 'note'))."\n", FILE_APPEND);
        }
    }

    private function as(User $user)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, 'web');
    }

    private function asAdmin(SuperAdmin $admin)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($admin, 'admin');
    }

    private function day(int $offset): string
    {
        return $this->mon->addDays($offset)->format('Y-m-d');
    }

    private function pdf(string $name = 'file.pdf', int $kb = 20): UploadedFile
    {
        return UploadedFile::fake()->create($name, $kb, 'application/pdf');
    }

    private function leave(User $user, array $values = []): int
    {
        return DB::table('leave_requests')->insertGetId($values + [
            'user_id' => $user->id, 'leave_type' => 'AL', 'start_date' => $this->day(0), 'end_date' => $this->day(1),
            'total_days' => 2, 'status' => 'PENDING', 'remarks' => 'checklist',
        ]);
    }

    private function claim(User $user, array $values = []): int
    {
        return DB::table('claims')->insertGetId($values + [
            'user_id' => $user->id, 'claim_type' => 'MEAL', 'amount' => '25.00', 'remarks' => 'checklist',
            'status' => 'PENDING_SV', 'purchase_date' => today()->format('Y-m-d'),
        ]);
    }

    private function last(string $table, User $user): ?object
    {
        return DB::table($table)->where('user_id', $user->id)->orderByDesc('id')->first();
    }

    // ── Module 2 ─────────────────────────────────────────────────────────────

    public function test_module_02_notifications(): void
    {
        $this->row('2.1', function () {
            $this->as($this->st)->post('/activity', ['category' => 'MEETING', 'activityName' => 'Checklist meeting', 'activityDate' => $this->day(0)]);
            $list = $this->as($this->st)->getJson('/api/notifications')->assertOk()->json();
            $this->assertStringContainsString('Checklist meeting', json_encode($list['notifications']));
            $boss = $this->as($this->sv)->getJson('/api/notifications')->assertOk()->json();
            // As in Java, the supervisor is told by e-mail only; the bell notice is for the applicant.
            $this->assertStringNotContainsString('Checklist meeting', json_encode($boss['notifications']));
            Mail::assertSent(HtmlNotification::class, fn ($m) => $m->hasTo($this->sv->email));

            return "bell lists it; unread {$list['unreadCount']}";
        });
        $this->row('2.2', function () {
            $id = DB::table('notifications')->where('user_id', $this->st->id)->where('is_read', 0)->value('id');
            $this->as($this->st)->post('/api/notifications/mark-read', ['id' => (string) $id])->assertJson(['success' => true]);
            $this->as($this->st)->post('/api/notifications/mark-read')->assertJson(['success' => true, 'unreadCount' => 0]);
            $this->assertSame(0, $this->as($this->st)->getJson('/api/notifications')->json('unreadCount'));
        });
        $this->row('2.3', function () {
            Mail::assertSent(HtmlNotification::class);
            foreach ([$this->st, $this->sv] as $to) {
                Mail::assertSent(HtmlNotification::class, fn ($m) => $m->hasTo($to->email));
            }
            foreach (Mail::sent(HtmlNotification::class) as $m) {
                $this->assertStringContainsString(rtrim(config('app.url'), '/'), $m->render());
            }

            return Mail::sent(HtmlNotification::class)->count().' e-mail(s) to applicant and approver, links use APP_URL';
        });
        $this->row('2.4', function () {
            $id = DB::table('notifications')->insertGetId(['user_id' => $this->st->id, 'type' => 'BANK_DETAILS_APPROVED',
                'title' => 'Checklist banner', 'message' => 'Banner text', 'is_read' => 0]);
            $this->as($this->st)->get('/dashboard')->assertSee('id="notif-'.$id.'"', false);
            $this->as($this->st)->post('/api/notifications/acknowledge', ['id' => (string) $id])->assertOk();
            $this->as($this->st)->get('/dashboard')->assertDontSee('id="notif-'.$id.'"', false);

            return 'banner gone; the bell list still shows it as read (as in Java)';
        });
    }

    // ── Module 3 ─────────────────────────────────────────────────────────────

    public function test_module_03_profile_and_onboarding(): void
    {
        $email = 'checklist.'.uniqid().'@glosev.com';
        $form = fn (string $account, array $extra = []) => $extra + [
            'action' => 'complete', 'bankName' => 'Maybank', 'accountNumber' => $account, 'bankAccountHolderName' => 'Check List',
            'emergencyContactName' => 'Kin', 'emergencyContactPhone' => '0123456789', 'emergencyContactRelation' => 'Parent',
            'kwspNumber' => '', 'socsoNumber' => '', 'taxNumber' => '',
            'ic_file' => $this->pdf('ic.pdf', 3000), 'cv_file' => $this->pdf('cv.pdf', 3000),
        ];
        $this->row('3.1', function () use ($email) {
            $this->post('/auth/register', ['email' => $email, 'password' => self::PASSWORD, 'confirmPassword' => self::PASSWORD,
                'fullName' => 'Check List', 'roleId' => '1', 'departmentId' => '4', 'employmentType' => 'Permanent',
                'phone' => '0100000000', 'address' => 'x'])->assertSessionHas('message');
            $user = User::where('email', $email)->firstOrFail();
            $this->assertSame('DISABLED', $user->account_status);
            $this->asAdmin($this->sa)->post(route('admin.users.approve'), ['userId' => (string) $user->id])->assertRedirectContains('success=');
            $this->app['auth']->forgetGuards();
            $link = $this->activationLink($user);
            $key = $this->scan($this->get($link));
            $this->post($link, ['code' => $this->appCode($key)])->assertSessionHas('message');
            $this->post('/auth/login', ['email' => $email, 'password' => self::PASSWORD])->assertRedirect(route('auth.authenticator'));
            $this->post('/auth/authenticator', ['code' => $this->appCode($key, 1)])->assertRedirect(route('onboarding.show'));
        });
        $this->row('3.2', function () use ($email, $form) {
            $user = User::where('email', $email)->firstOrFail();
            foreach (['123456789', '12345678901234567'] as $bad) {
                $this->as($user)->post('/onboarding', $form($bad));
                $this->assertSame(0, (int) User::find($user->id)->is_onboarded, "$bad was accepted");
            }
        });
        $this->row('3.3', function () use ($email, $form) {
            $user = User::where('email', $email)->firstOrFail();
            $this->as($user)->post('/onboarding', $form('1234567890'))->assertRedirect(route('dashboard'))
                ->assertSessionHas('message', 'Welcome to Glosev HRMS! Your profile setup is complete.');
        });
        $this->row('3.4', function () {
            $this->as($this->st)->post('/profile/contact', ['phoneNumber' => '0191112222', 'address' => 'New address',
                'bankName' => $this->st->bank_name, 'bankAccountNumber' => $this->st->account_number, 'bankAccountHolderName' => $this->st->bank_account_holder_name])
                ->assertSessionHas('message', 'Profile contact details updated successfully.');
            $this->as(User::find($this->st->id))->get('/profile')->assertSee('0191112222');
        });
        $this->row('3.5', function () {
            $this->as($this->st)->post('/profile/assets', ['model_name' => 'Checklist Laptop', 'serial_number' => 'CL-1'])->assertSessionHas('message');
            $this->as($this->st)->get('/profile')->assertSee('Checklist Laptop');
        });
        $this->row('3.6', function () {
            DB::table('bank_change_requests')->where('user_id', $this->st->id)->where('status', 'PENDING')->delete();
            $bank = ['bankName' => 'RHB Bank', 'bankAccountNumber' => '9876543210', 'bankAccountHolderName' => 'Me'];
            $this->as($this->st)->post('/profile/bank', $bank)->assertSessionHas('message');
            $this->as($this->st)->post('/profile/bank', $bank)->assertSessionHas('error');
            $this->as($this->st)->post('/profile/bank/cancel');
            $this->as($this->st)->post('/profile/bank', $bank)->assertSessionHas('message');
        });
        $this->row('3.7', function () {
            DB::table('statutory_change_requests')->where('user_id', $this->st->id)->where('status', 'PENDING')->delete();
            $req = ['kwspNumber' => '12345678', 'justification' => 'Checklist'];
            $this->st->forceFill(['kwsp_number' => '11112222'])->save(); // the button shows once details are locked
            $this->as($this->st)->post('/profile/statutory/request', $req)->assertSessionHas('message');
            $this->as($this->st)->post('/profile/statutory/request', $req)->assertSessionHas('error');
            $this->assertMatchesRegularExpression('/<button type="button" disabled(?:(?!<\/button>).)*Update Statutory Details/s', $this->as($this->st)->get('/profile')->getContent());
            $this->as($this->st)->post('/profile/statutory/cancel');
            $this->as($this->st)->post('/profile/statutory/request', $req)->assertSessionHas('message');
        });
    }

    // ── Module 4 ─────────────────────────────────────────────────────────────

    public function test_module_04_attendance(): void
    {
        DB::table('attendance_logs')->where('user_id', $this->st->id)->where('attendance_date', today()->toDateString())->delete();
        $this->row('4.1', function () {
            $this->as($this->st)->post('/attendance/clock-in', ['workMode' => 'WFH'])
                ->assertSessionHas('error', 'Location not detected: allow location access and try again to clock in.');
        });
        $this->row('4.2', function () {
            $this->as($this->st)->post('/attendance/clock-in', ['workMode' => 'OFFICE', 'lat' => '3.2000', 'lng' => '101.7000']);
            $this->assertStringStartsWith('Out of Office Range: You are ', session('error'));
        });
        $this->row('4.3', function () {
            $this->as($this->st)->post('/attendance/clock-in', ['workMode' => 'OFFICE', 'lat' => '3.1106256', 'lng' => '101.6656965', 'locationName' => 'Office'])
                ->assertSessionHas('success', 'Successfully clocked in for today.');
            $status = DB::table('attendance_logs')->where('user_id', $this->st->id)->where('attendance_date', today()->toDateString())->value('status');
            $this->assertSame(now()->format('H:i') > '09:15' ? 'LATE' : 'PRESENT', $status);

            return "status $status";
        });
        $this->row('4.4', function () {
            $this->as($this->st)->post('/attendance/clock-out', ['lat' => '3.1106256', 'lng' => '101.6656965'])->assertSessionHas('success', 'Successfully clocked out. Total hours recorded.');
        });
        $past = today()->subDays(3)->toDateString();
        $log = DB::table('attendance_logs')->insertGetId(['user_id' => $this->st->id, 'attendance_date' => '2029-12-03',
            'clock_in_time' => '2029-12-03 09:00:00', 'status' => 'MISSED_PUNCH', 'work_mode' => 'OFFICE']);
        $this->row('4.5', function () use ($log) {
            $this->as($this->st)->post('/attendance/correction', ['logId' => (string) $log, 'logDate' => '2029-12-03',
                'proposedClockOut' => '18:00', 'correctionReason' => 'Forgot'])
                ->assertSessionHas('success', 'Time correction request submitted for Superadmin review.');
            $this->assertSame(1, (int) DB::table('attendance_logs')->where('id', $log)->value('correction_requested'));
            $this->as($this->st)->get('/attendance')->assertSee('Correction Pending');
        });
        $this->row('4.6', function () use ($log) {
            $this->as($this->sv)->get('/team?tab=attendance')->assertSee('Awaiting Superadmin');
            $this->asAdmin($this->ah)->get(route('admin.approvals.index'))->assertSee('Superadmin only');
            $this->as($this->sv)->post('/attendance/correction/approve', ['logId' => (string) $log])->assertRedirectContains('error=Only%20Superadmin');
            $this->asAdmin($this->sa)->post('/attendance/correction/approve', ['logId' => (string) $log])->assertRedirectContains('success=');
            $this->assertSame(0, (int) DB::table('attendance_logs')->where('id', $log)->value('correction_requested'));

            return 'checklist row updated: supervisor refused, Superadmin approves';
        });
        $this->row('4.7', function () {
            $this->as($this->st)->get('/attendance')->assertOk()->assertSee('Export to PDF')->assertSee('maps.googleapis.com', false);

            return 'button and map script present; the PDF and map need a browser';
        }, 'HTTP + browser');
    }

    // ── Module 5 ─────────────────────────────────────────────────────────────

    public function test_module_05_leave(): void
    {
        $this->row('5.1', function () {
            $this->as($this->st)->getJson('/leave/working-days?startDate='.$this->day(4).'&endDate='.$this->day(7))
                ->assertJson(['success' => true, 'workingDays' => 2, 'weekendsCount' => 2]);
        });
        $this->row('5.2', function () {
            $tomorrow = today()->addDay()->format('Y-m-d');
            $this->as($this->st)->post('/leave', ['leaveType' => 'AL', 'startDate' => $tomorrow, 'endDate' => $tomorrow, 'remarks' => 'x']);
            $this->assertStringStartsWith('Leave requests must be submitted at least 3 day(s) in advance.', session('error'));
        });
        $this->row('5.3', function () {
            $this->as($this->st)->post('/leave', ['leaveType' => 'AL', 'startDate' => $this->day(0), 'endDate' => $this->day(1), 'remarks' => 'Trip'])
                ->assertSessionHas('message', 'Leave request submitted successfully and is pending approval. Working days charged: 2.');
        });
        $this->row('5.4', function () {
            $this->as($this->st)->post('/leave', ['leaveType' => 'MC', 'startDate' => $this->day(7), 'endDate' => $this->day(7), 'remarks' => 'Sick']);
            $this->assertSame('INCOMPLETE', $this->last('leave_requests', $this->st)->status);
            $this->assertStringContainsString('48 hours', (string) session('message'));
        });
        $this->row('5.5', function () {
            $id = $this->last('leave_requests', $this->st)->id;
            $this->as($this->st)->post('/leave/mc-slip', ['leaveId' => (string) $id, 'mcSlipFile' => $this->pdf('slip.pdf')]);
            $row = DB::table('leave_requests')->find($id);
            $this->assertSame('PENDING_VERIFICATION', $row->status);
            $this->as($this->st)->get('/Upload/'.$row->mc_slip_url)->assertOk();
        });
        $this->row('5.6', function () {
            $id = $this->leave($this->st, ['start_date' => $this->day(14), 'end_date' => $this->day(14), 'total_days' => 1]);
            $this->as($this->st)->post('/leave/update', ['leaveId' => (string) $id, 'leaveType' => 'AL', 'startDate' => $this->day(14), 'endDate' => $this->day(16), 'remarks' => 'longer'])
                ->assertSessionHas('message');
            $this->assertSame(3.0, (float) DB::table('leave_requests')->where('id', $id)->value('total_days'));
        });
        $this->row('5.7', function () {
            $id = $this->leave($this->st, ['start_date' => $this->day(21), 'end_date' => $this->day(21), 'total_days' => 1]);
            $this->as($this->st)->post('/leave/cancel', ['leaveId' => (string) $id])
                ->assertSessionHas('message', 'Leave request cancelled. Your leave balance has been updated.');
        });
        $this->row('5.8', function () {
            $id = $this->leave($this->st, ['start_date' => $this->day(28), 'end_date' => $this->day(28), 'total_days' => 1, 'status' => 'APPROVED']);
            $this->as($this->st)->post('/leave/request-cancellation', ['leaveId' => (string) $id])->assertSessionHas('message');
            $this->assertSame('PENDING_CANCELLATION', DB::table('leave_requests')->where('id', $id)->value('status'));

            return 'nothing processes it afterwards (known B6)';
        });
    }

    // ── Module 6 ─────────────────────────────────────────────────────────────

    public function test_module_06_activity(): void
    {
        $this->row('6.1', function () {
            $this->as($this->st)->post('/activity', ['category' => 'MEETING', 'activityName' => '', 'activityDate' => $this->day(0)])
                ->assertSessionHas('error', 'Missing required fields.');
        });
        $this->row('6.2', function () {
            $this->as($this->st)->post('/activity', ['category' => 'MEETING', 'activityName' => 'With file', 'activityDate' => $this->day(0),
                'attachment' => $this->pdf('agenda.pdf')])->assertSessionHas('message', 'Activity report submitted successfully.');
            $this->assertSame('PENDING', $this->last('activity_reports', $this->st)->status);
        });
        $this->row('6.3', function () {
            $url = $this->last('activity_reports', $this->st)->document_url;
            $this->as($this->sv)->get('/approvals?type=activity')->assertOk()->assertSee('With file');
            $this->as($this->sv)->get('/'.$url)->assertOk();
        });
        $this->row('6.4', function () {
            $this->as($this->st)->get('/activity')->assertSee('Export to PDF');

            return 'button present; the PDF is built in the browser';
        }, 'HTTP + browser');
    }

    // ── Module 7 ─────────────────────────────────────────────────────────────

    public function test_module_07_claims(): void
    {
        $today = today()->format('Y-m-d');
        $this->row('7.1', function () use ($today) {
            $legs = json_encode(['tripType' => 'ROUND_TRIP', 'leg1' => ['distanceKm' => 10], 'leg2' => ['distanceKm' => 10]]);
            $this->as($this->st)->post('/claims', ['claimType' => 'MILEAGE', 'amount' => '1', 'remarks' => 'Visit', 'origin' => 'A', 'destination' => 'B',
                'tripDate' => $today, 'totalDistance' => '20', 'tripType' => 'ROUND_TRIP', 'tripBreakdown' => $legs,
                'tollName' => ['Toll'], 'tollAmount' => ['2.00']])->assertSessionHas('message');
            $claim = $this->last('claims', $this->st);
            $this->assertSame(['15.00', 'PENDING_SV'], [$claim->amount, $claim->status]);
        });
        $this->row('7.2', function () use ($today) {
            $this->as($this->st)->post('/claims', ['claimType' => 'PURCHASE', 'amount' => '14.50', 'title' => 'Supplies', 'remarks' => '', 'purchaseDate' => $today,
                'receipt' => $this->pdf('r.pdf'),
                'itemCategory' => ['Others', 'Others'], 'itemDescription' => ['Pens', 'Paper'], 'itemAmount' => ['4.50', '10']])->assertSessionHas('message');
            $this->assertSame('14.50', $this->last('claims', $this->st)->amount);
        });
        $this->row('7.3', function () use ($today) {
            $this->as($this->st)->post('/claims', ['claimType' => 'MEAL', 'amount' => '12.50', 'remarks' => 'Lunch', 'mealDate' => $today, 'receipt' => $this->pdf('r.pdf')])->assertSessionHas('message');
            $this->as($this->st)->post('/claims', ['claimType' => 'ACCOMMODATION', 'amount' => '100', 'remarks' => 'Hotel', 'purchaseDate' => $today, 'location' => ''])
                ->assertSessionHas('error', 'Location is required for Accommodation claims.');
            $this->as($this->st)->post('/claims', ['claimType' => 'ACCOMMODATION', 'amount' => '100', 'remarks' => 'Hotel', 'purchaseDate' => $today, 'location' => 'Ipoh'])->assertSessionHas('message');
            $this->as($this->st)->post('/claims', ['claimType' => 'MEDICAL', 'amount' => '5', 'remarks' => 'Clinic', 'purchaseDate' => $today, 'receipt' => $this->pdf('r.pdf')])->assertSessionHas('message');
        });
        $this->row('7.4', function () {
            $this->as($this->st)->post('/claims', ['claimType' => 'MEAL', 'amount' => '5', 'remarks' => 'Old', 'mealDate' => today()->subMonths(4)->format('Y-m-d')])
                ->assertSessionHas('error', 'Claims cannot be made for expenses older than 3 months.');
        });
        $this->row('7.5', function () use ($today) {
            $this->as($this->st)->post('/claims', ['claimType' => 'MEDICAL', 'amount' => '400', 'remarks' => 'Big', 'purchaseDate' => $today]);
            $this->assertStringStartsWith('Annual medical claim limit of RM300 exceeded.', (string) session('error'));
        });
        $this->row('7.6', function () {
            $this->as($this->st)->post('/claims', ['claimType' => 'CASH_ADV', 'amount' => '300', 'remarks' => 'Trip', 'advancePurpose' => 'PURCHASE', 'proposedDate' => today()->addDays(5)->format('Y-m-d')])
                ->assertSessionHas('message');
        });
        $this->row('7.7', function () {
            $id = $this->last('claims', $this->st)->id;
            $this->as($this->sv)->post(route('approvals.approve'), ['type' => 'claim', 'requestId' => (string) $id])->assertRedirectContains('success=true');
            $this->assertSame('APPROVED', DB::table('claims')->where('id', $id)->value('status'));
            DB::table('claims')->where('id', $id)->update(['proposed_date' => today()->format('Y-m-d')]);
            $send = ['id' => (string) $id, 'type' => 'CASH_ADV', 'documentFile' => $this->pdf('receipt.pdf'), 'actualAmount' => '300'];
            $this->as($this->st)->post('/documents/upload', $send)->assertSessionHas('error'); // Finance transfers it first
            DB::table('cash_advance_settlements')->where('claim_id', $id)->update(['paid_at' => now()]);
            $this->as($this->st)->post('/documents/upload', $send);
            $this->assertSame('PENDING_VERIFICATION', DB::table('claims')->where('id', $id)->value('status'));
        });
        $this->row('7.8', function () use ($today) {
            $id = $this->claim($this->st);
            $this->as($this->st)->post('/claims/update', ['claimId' => (string) $id, 'claimType' => 'MEAL', 'amount' => '30', 'remarks' => 'Edited',
                'purchaseDate' => $today, 'location' => '', 'receipt' => $this->pdf('r.pdf')])->assertSessionHas('message', "Claim #$id successfully updated.");
            $this->as($this->st)->get('/claims')->assertSee('Export to PDF');

            return 'edit saved; the PDF export needs a browser';
        }, 'HTTP + browser');
    }

    // ── Module 8 ─────────────────────────────────────────────────────────────

    public function test_module_08_approvals(): void
    {
        $mine = $this->leave($this->st, ['remarks' => 'Mine for SV']);
        $stranger = $this->leave($this->hr, ['remarks' => 'Not SV team']);
        $this->row('8.1', function () {
            $this->claim($this->st, ['remarks' => 'SV team claim']);
            $this->claim($this->hr, ['remarks' => 'Other team claim']);
            foreach ([[$this->st, 'SV team activity'], [$this->hr, 'Other team activity']] as [$who, $name]) {
                DB::table('activity_reports')->insert(['user_id' => $who->id, 'category' => 'MEETING', 'activity_name' => $name, 'activity_date' => $this->day(0), 'status' => 'PENDING']);
            }
            $this->as($this->sv)->get('/approvals')->assertSee('SV team claim')->assertSee('SV team activity')->assertDontSee('Other team claim')->assertDontSee('Other team activity');
            $this->as($this->sv)->get('/approvals')->assertOk()->assertSee('Mine for SV')->assertDontSee('Not SV team');
        });
        $this->row('8.2', function () use ($mine) {
            $this->as($this->sv)->post(route('approvals.approve'), ['type' => 'leave', 'requestId' => (string) $mine])->assertRedirectContains('success=true');
            $other = $this->leave($this->st, ['start_date' => $this->day(7), 'end_date' => $this->day(7), 'total_days' => 1]);
            $this->as($this->sv)->post(route('approvals.reject'), ['type' => 'leave', 'requestId' => (string) $other, 'action' => 'Reject'])->assertRedirectContains('success=true');
            $this->assertSame(['APPROVED', 'REJECTED'], [DB::table('leave_requests')->where('id', $mine)->value('status'), DB::table('leave_requests')->where('id', $other)->value('status')]);
            $this->assertTrue(DB::table('notifications')->where('user_id', $this->st->id)->where('type', 'LEAVE_APPROVED')->exists());
            $this->assertTrue(DB::table('notifications')->where('user_id', $this->st->id)->where('type', 'LEAVE_REJECTED')->exists());

            $this->as($this->sv)->get(route('approvals.index', ['success' => 'true', 'type' => 'leave', 'action' => 'Reject']))->assertSee('Leave request rejected successfully.'); // B41, fixed 29 Dec 2026
        });
        $this->row('8.3', function () {
            $a = $this->leave($this->st, ['start_date' => $this->day(14), 'end_date' => $this->day(14), 'total_days' => 1]);
            $b = $this->leave($this->st, ['start_date' => $this->day(15), 'end_date' => $this->day(15), 'total_days' => 1]);
            $this->as($this->sv)->post(route('approvals.bulk'), ['type' => 'leave', 'action' => 'bulkApprove', 'selectedIds' => [(string) $a, (string) $b]]);
            $this->assertSame(2, DB::table('leave_requests')->whereIn('id', [$a, $b])->where('status', 'APPROVED')->count());
        });
        $this->row('8.4', function () {
            $this->as($this->st)->get('/approvals')->assertRedirect(route('dashboard', ['error' => 'Access denied. Supervisor or Management role required.']));
        });
        $this->row('8.5', function () {
            $id = $this->leave($this->ceo, ['leave_type' => 'UL']);
            $this->asAdmin($this->ah)->post(route('admin.approvals.legacy'), ['action' => 'approveCeoRequest', 'type' => 'leave', 'requestId' => (string) $id])
                ->assertLandingContains('success=');
            $this->assertSame('APPROVED', DB::table('leave_requests')->where('id', $id)->value('status'));
            $this->asAdmin($this->ah)->post(route('admin.approvals.legacy'), ['action' => 'approveCeoRequest', 'type' => 'leave', 'requestId' => (string) $this->leave($this->st)])
                ->assertLandingContains('not%20a%20CEO');
            // Finance has no HOD, so its staff report to the CEO.
            $id = $this->leave($this->fn, ['leave_type' => 'UL']);
            $this->as($this->ceo)->post(route('approvals.approve'), ['type' => 'leave', 'requestId' => (string) $id])->assertRedirectContains('success=true');
            $this->assertSame('APPROVED', DB::table('leave_requests')->where('id', $id)->value('status'));
        });
        $this->row('8.6', function () {
            $id = $this->leave($this->st, ['status' => 'APPROVED', 'start_date' => $this->day(21), 'end_date' => $this->day(21), 'total_days' => 1]);
            $form = ['action' => 'amendLeave', 'leaveId' => (string) $id, 'leaveType' => 'AL', 'startDate' => $this->day(21), 'endDate' => $this->day(22),
                'totalDays' => '2', 'remarks' => 'Longer'];
            $this->asAdmin($this->sa)->post(route('admin.approvals.legacy'), $form + ['amendmentReason' => ' '])->assertLandingContains('Reason%20for%20Amendment%20is%20mandatory');
            $this->asAdmin($this->sa)->post(route('admin.approvals.legacy'), $form + ['amendmentReason' => 'Asked'])->assertLandingContains('success=');
            $this->assertSame(2.0, (float) DB::table('leave_requests')->where('id', $id)->value('total_days'));
            $this->asAdmin($this->sa)->getJson('/leave/working-days?startDate='.$this->day(4).'&endDate='.$this->day(7))->assertJson(['workingDays' => 2]);

            return 'the amend dialog day count comes from the server (weekends and holidays excluded)';
        });
        $this->row('8.7', function () {
            $claim = $this->claim($this->st, ['status' => 'APPROVED']);
            $this->asAdmin($this->ah)->post(route('admin.approvals.legacy'), ['action' => 'amendClaim', 'claimId' => (string) $claim, 'claimType' => 'MEAL',
                'amount' => '30.00', 'purchaseDate' => today()->format('Y-m-d'), 'remarks' => 'Fixed', 'amendmentReason' => 'Receipt'])->assertLandingContains('success=');
            $this->assertSame('30.00', DB::table('claims')->where('id', $claim)->value('amount'));
            $act = DB::table('activity_reports')->insertGetId(['user_id' => $this->st->id, 'category' => 'MEETING', 'activity_name' => 'Old name',
                'activity_date' => $this->day(0), 'status' => 'APPROVED']);
            $this->asAdmin($this->sa)->post(route('admin.approvals.legacy'), ['action' => 'amendActivity', 'activityId' => (string) $act, 'category' => 'MEETING',
                'activityName' => 'New name', 'activityDate' => $this->day(0), 'amendmentReason' => 'Typo'])->assertLandingContains('success=');
            $this->assertSame('New name', DB::table('activity_reports')->where('id', $act)->value('activity_name'));
            $button = 'onclick="openAmendActivityModal(';
            $this->assertStringContainsString($button, $this->asAdmin($this->sa)->followingRedirects()->get(route('admin.approvals.index', ['category' => 'activities']))->getContent());
            $this->assertStringNotContainsString($button, $this->asAdmin($this->ah)->followingRedirects()->get(route('admin.approvals.index', ['category' => 'activities']))->getContent());
        });
        $this->row('8.8', function () {
            DB::table('statutory_change_requests')->where('user_id', $this->st->id)->where('status', 'PENDING')->delete();
            DB::table('bank_change_requests')->where('user_id', $this->st->id)->where('status', 'PENDING')->delete();
            $this->as($this->st)->post('/profile/statutory/request', ['taxNumber' => 'SG123', 'justification' => 'x']);
            $this->as($this->st)->post('/profile/bank', ['bankName' => 'RHB Bank', 'bankAccountNumber' => '1112223334', 'bankAccountHolderName' => 'Me']);
            $stat = DB::table('statutory_change_requests')->where('user_id', $this->st->id)->where('status', 'PENDING')->value('id');
            $bank = DB::table('bank_change_requests')->where('user_id', $this->st->id)->where('status', 'PENDING')->value('id');
            $this->asAdmin($this->ah)->post(route('admin.approvals.legacy'), ['action' => 'approveStatutory', 'requestId' => (string) $stat])->assertLandingContains('success=');
            $this->asAdmin($this->ah)->post(route('admin.approvals.legacy'), ['action' => 'approveBank', 'requestId' => (string) $bank])->assertForbidden();
            $this->asAdmin($this->sa)->post(route('admin.approvals.legacy'), ['action' => 'approveBank', 'requestId' => (string) $bank])->assertLandingContains('success=');
            $user = User::find($this->st->id);
            $this->assertSame(['SG123', '1112223334'], [$user->tax_number, $user->account_number]);

            return 'HR Admin still sees the bank buttons and gets a 403 page (known B48)';
        });
        $this->row('8.9', function () {
            $logs = [];
            foreach (['2029-12-04', '2029-12-05'] as $d) {
                $logs[] = DB::table('attendance_logs')->insertGetId(['user_id' => $this->st->id, 'attendance_date' => $d, 'clock_in_time' => "$d 09:00:00",
                    'status' => 'MISSED_PUNCH', 'work_mode' => 'OFFICE', 'correction_requested' => 1, 'proposed_clock_out' => "$d 18:00:00", 'correction_reason' => 'x']);
            }
            $this->asAdmin($this->sa)->post(route('admin.approvals.legacy'), ['action' => 'approveAttendance', 'attendance_log_id' => (string) $logs[0],
                'requestedClockIn' => '09:00', 'requestedClockOut' => '18:00'])->assertLandingContains('success=');
            $this->asAdmin($this->sa)->post(route('admin.approvals.legacy'), ['action' => 'rejectAttendance', 'logId' => (string) $logs[1], 'remarks' => 'No proof'])
                ->assertLandingContains('success=');
            $this->assertSame(['PRESENT', 'ABSENT'], DB::table('attendance_logs')->whereIn('id', $logs)->orderBy('id')->pluck('status')->all());
            $this->assertStringStartsWith('Rejected', (string) DB::table('attendance_logs')->where('id', $logs[1])->value('amendment_reason'));
        });
        $this->row('8.10 (new)', function () {
            $own = $this->leave($this->sv);
            $this->as($this->sv)->post(route('approvals.approve'), ['type' => 'leave', 'requestId' => (string) $own])
                ->assertRedirectContains('error=You%20cannot%20approve%20or%20reject%20your%20own%20application');
            $this->as($this->staff(['role_id' => 2]))->post(route('approvals.approve'), ['type' => 'leave', 'requestId' => (string) $own])->assertRedirectContains('error=You%20can%20only');
            $this->as($this->ceo)->post(route('approvals.approve'), ['type' => 'leave', 'requestId' => (string) $own])->assertRedirectContains('success=true');

            return 'self-approval refused; another manager refused; the CEO, manager of SV, approves';
        });
    }

    public function test_row_8_11_ceo_queue(): void
    {
        $this->row('8.11 (new)', function () {
            $report = $this->staff(['manager_id' => $this->ceo->id, 'full_name' => 'Ceo Direct Report']);
            $id = $this->leave($report, ['remarks' => 'For the CEO']);
            $this->as($this->ceo)->get('/approvals')->assertOk()->assertSee('Ceo Direct Report');
            $this->as($this->ceo)->post(route('approvals.approve'), ['type' => 'leave', 'requestId' => (string) $id])->assertRedirectContains('success=true');
        });
    }

    // ── Module 9 ─────────────────────────────────────────────────────────────

    public function test_module_09_payouts(): void
    {
        $a = $this->claim($this->st, ['status' => 'AWAITING_PAYOUT', 'amount' => '10.00']);
        $b = $this->claim($this->st, ['status' => 'AWAITING_PAYOUT', 'amount' => '5.50']);
        $json = ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];
        $this->row('9.1', function () use ($a, $b) {
            $this->as($this->fn)->get('/finance/payouts')->assertOk()->assertSee('Finance Payout Module');
            $claims = $this->as($this->fn)->getJson(route('payouts.staffClaims', ['userId' => $this->st->id]))->assertOk()->json('claims');
            $this->assertEqualsCanonicalizing([$a, $b], array_intersect([$a, $b], array_column($claims, 'id')));
        });
        $this->row('9.2', function () use ($a, $json) {
            $this->as($this->fn)->post(route('payouts.process'), ['staffId' => (string) $this->st->id, 'claimIds' => (string) $a], $json)
                ->assertStatus(400)->assertJson(['error' => 'Proof of payment receipt file is mandatory.']);
        });
        $this->row('9.3', function () use ($a, $b, $json) {
            $this->as($this->fn)->post(route('payouts.process'), ['staffId' => (string) $this->st->id, 'claimIds' => "$a,$b", 'shownTotal' => '15.50', 'receipt' => $this->pdf('slip.pdf')], $json)
                ->assertOk()->assertJson(['success' => true, 'claimCount' => 2]);
            $this->assertSame(2, DB::table('claims')->whereIn('id', [$a, $b])->where('status', 'COMPLETED')->count());
            $this->assertTrue(DB::table('notifications')->where('user_id', $this->st->id)->where('type', 'PAYOUT_PROCESSED')->exists());
        });
        $this->row('9.4', function () {
            $tx = DB::table('payout_transactions')->where('staff_id', $this->st->id)->orderByDesc('id')->first();
            $this->as($this->fn)->getJson(route('payouts.transactionClaims', ['transactionId' => $tx->id]))->assertOk()->assertJsonCount(2, 'claims');
            $this->as($this->fn)->get('/Upload/'.$tx->receipt_url)->assertOk();
            $this->assertSame((int) $this->fn->id, (int) $tx->processed_by);
        });
        $this->row('9.5 (new)', function () {
            foreach ([$this->st, $this->sv, $this->hr, $this->ceo] as $user) {
                $this->as($user)->get('/finance/payouts')->assertRedirectContains('/dashboard?error=Access%20denied');
                $this->as($user)->get('/dashboard')->assertDontSee('id="nav-finance-payouts"', false);
            }
            $this->as($this->fn)->get('/dashboard')->assertSee('id="nav-finance-payouts"', false);

            return 'Staff, Supervisor, HR and CEO refused, no sidebar link; Finance has the link';
        });
        $this->row('9.6 (new)', function () use ($json) {
            foreach ([$this->ah, $this->sa] as $admin) {
                $this->asAdmin($admin)->get('/finance/payouts')->assertRedirectContains('/admin/dashboard?error=Access%20denied');
                $this->asAdmin($admin)->post(route('payouts.process'), ['staffId' => '1'], $json)->assertForbidden();
                $this->asAdmin($admin)->get(route('admin.dashboard'))->assertOk()->assertDontSee('id="nav-finance-payouts"', false);
            }
        });
    }

    // ── Modules 10, 11 ───────────────────────────────────────────────────────

    public function test_module_10_and_11_dashboard_and_team(): void
    {
        $this->row('10.1', function () {
            $html = $this->as($this->st)->get('/dashboard')->assertOk()->assertSee('Staff ID: '.$this->st->id)->getContent();
            $this->assertMatchesRegularExpression('/Good (Morning|Afternoon|Evening), /', $html);
            $this->assertMatchesRegularExpression('/18 \+ [0-9.]+ carried/', $html);
            $this->assertStringContainsString('Medical', $html);
            $this->assertStringContainsString('Emergency', $html);
        });
        $this->row('10.2', function () {
            $this->as($this->sv)->get('/dashboard')->assertSee('Supervisor Overview');
        });
        $this->row('10.3', function () {
            $this->as($this->st)->getJson('/api/ai-analytics?mode=self')->assertOk();

            return 'local analysis (Gemini faked); the panel itself needs a browser';
        }, 'HTTP + browser');
        $this->row('11.1', function () {
            $html = $this->as($this->sv)->get('/team?tab=members')->assertOk()->getContent();
            $this->assertStringContainsString($this->st->full_name, $html);
            $this->assertStringNotContainsString($this->fn->full_name, $html);
        });
        $this->row('11.2', function () {
            $html = $this->as($this->ceo)->get('/team?tab=members')->assertOk()->getContent();
            $this->assertStringContainsString($this->fn->full_name, $html);
            $this->assertStringContainsString($this->st->full_name, $html);
        });
        $this->row('11.3', function () {
            $this->as($this->sv)->get('/team')->assertSee('Export PDF Report')->assertSee('View Details');
            $this->as($this->sv)->getJson('/api/ai-analytics?target_user_id='.$this->st->id)->assertOk();

            return 'analysis works; dialogs and PDF need a browser';
        }, 'HTTP + browser');
        $this->row('11.4', function () {
            $this->as($this->st)->get('/team')->assertRedirect(route('dashboard', ['error' => 'Access denied. Supervisor or Management role required.']));
        });
    }

    // ── Modules 12, 13, 14 ───────────────────────────────────────────────────

    public function test_module_12_to_14_admin_payroll_directory(): void
    {
        $target = $this->staff(['full_name' => 'Checklist Target']);
        $this->row('12.1', function () {
            $this->asAdmin($this->sa)->get(route('admin.users.index'))->assertOk()->assertSee('Superadmin Console')->assertSee($this->st->full_name);
        });
        $this->row('12.2', function () use ($target) {
            $this->asAdmin($this->sa)->post(route('admin.users.status'), ['userId' => (string) $target->id, 'status' => 'DISABLED']);
            $this->assertSame('DISABLED', DB::table('users')->where('id', $target->id)->value('account_status'));
            $this->app['auth']->forgetGuards();
            $this->post('/auth/login', ['email' => $target->email, 'password' => self::PASSWORD])->assertSessionHas('error');
            $this->asAdmin($this->sa)->post(route('admin.users.status'), ['userId' => (string) $target->id, 'status' => 'ENABLED']);
            $this->app['auth']->forgetGuards();
            $this->post('/auth/login', ['email' => $target->email, 'password' => self::PASSWORD])->assertRedirect(route('dashboard'));
        });
        $this->row('12.3', function () use ($target) {
            $this->asAdmin($this->sa)->post(route('admin.users.role'), ['userId' => (string) $target->id, 'roleId' => '2']);
            $this->assertSame(2, (int) DB::table('users')->where('id', $target->id)->value('role_id'));
        });
        $this->row('12.4', function () use ($target) {
            $this->asAdmin($this->ah)->post(route('admin.users.status'), ['userId' => (string) $target->id, 'status' => 'DISABLED'])->assertForbidden();
        });
        $this->row('13.1', function () {
            $this->asAdmin($this->ah)->post('/UploadPayslips', ['targetUserId' => (string) $this->st->id, 'document_type' => 'payslip',
                'period_month' => 'March', 'period_year' => '2030', 'payslipFile' => $this->pdf()])->assertRedirectContains('message=');
        });
        $this->row('13.2', function () use ($target) {
            $bulk = fn () => ['document_type' => 'payslip', 'period_month' => 'April', 'period_year' => '2030',
                'selectedEmployees' => [(string) $this->st->id, (string) $target->id, (string) $this->sv->id],
                "file_{$this->st->id}" => $this->pdf(), "file_{$target->id}" => $this->pdf(), "file_{$this->sv->id}" => $this->pdf()];
            $this->asAdmin($this->ah)->post('/UploadPayslips', $bulk())->assertRedirectContains('message=');
            $this->asAdmin($this->ah)->post('/UploadPayslips', $bulk())->assertRedirectContains('message=');
            $this->assertSame(3, DB::table('payroll_documents')->where('period_month', 'April')->where('period_year', 2030)->count());
        });
        $this->row('13.3', function () {
            $this->asAdmin($this->sa)->get('/UploadPayslips')->assertOk();
            $this->asAdmin($this->sa)->post('/UploadPayslips', [])->assertForbidden();
        });
        $this->row('13.4', function () {
            $this->as($this->st)->get('/Payroll?year=2030')->assertOk()->assertSee('March');
            $path = DB::table('payroll_documents')->where('user_id', $this->st->id)->where('period_month', 'March')->where('period_year', 2030)->value('file_path');
            $this->as($this->st)->get('/uploads/'.$path)->assertOk();
        });
        $this->row('14.1', function () {
            $this->as($this->hr)->get('/HrDirectory')->assertOk();
            $this->as($this->hr)->getJson('/HrDirectory/profile?userId='.$this->st->id)->assertOk()->assertJsonPath('success', true);
            $this->assertStringContainsString((string) User::find($this->st->id)->account_number, $this->as($this->hr)->get('/HrDirectory/profile?userId='.$this->st->id)->getContent());
        });
        $this->row('14.2', function () {
            Storage::disk('uploads')->put("Employees/{$this->st->id}/IC_document.pdf", '%PDF-1.4 ic');
            DB::table('user_documents')->updateOrInsert(['user_id' => $this->st->id, 'document_type' => 'IC'], ['file_path' => "/Upload/Employees/{$this->st->id}/IC_document.pdf"]);
            $this->as($this->hr)->get('/HrDirectory/pdf?userId='.$this->st->id)->assertOk();
            $this->as($this->hr)->get("/hr/documents/view?type=ic&userId={$this->st->id}")->assertOk();
            Storage::disk('uploads')->put("Employees/{$this->st->id}/CV_document.pdf", '%PDF-1.4 cv');
            DB::table('user_documents')->updateOrInsert(['user_id' => $this->st->id, 'document_type' => 'CV'], ['file_path' => "/Upload/Employees/{$this->st->id}/CV_document.pdf"]);
            $this->as($this->hr)->get("/hr/documents/view?type=cv&userId={$this->st->id}")->assertOk();
        });
        $this->row('14.3', function () {
            $this->as($this->st)->get('/HrDirectory')->assertRedirect(route('dashboard', ['error' => 'Access denied. HR role required.']));
        });
        $this->row('14.4', function () {
            Storage::disk('uploads')->put("Employees/{$this->sv->id}/IC_document.pdf", '%PDF-1.4 ic');
            DB::table('user_documents')->updateOrInsert(['user_id' => $this->sv->id, 'document_type' => 'IC'], ['file_path' => "/Upload/Employees/{$this->sv->id}/IC_document.pdf"]);
            $this->as($this->st)->get("/hr/documents/view?type=ic&userId={$this->sv->id}")->assertForbidden();
            $this->as($this->st)->get("/Upload/Employees/{$this->sv->id}/IC_document.pdf")->assertForbidden();
        });
    }

    // ── Modules 15–18 ────────────────────────────────────────────────────────

    public function test_module_15_to_18_calendar_jobs_reports_performance(): void
    {
        $this->row('15.1', function () {
            $this->get('/calendar')->assertOk()->assertSee('Staff Availability Schedule');
        });
        $this->row('15.2', function () {
            $this->leave($this->st, ['status' => 'APPROVED']);
            $list = $this->getJson('/api/calendar/absences?date='.$this->day(0))->assertOk()->json();
            $this->assertStringContainsString($this->st->full_name, json_encode($list));
        });
        $this->row('16.1', function () {
            \Illuminate\Support\Facades\Artisan::call('schedule:list');
            $out = \Illuminate\Support\Facades\Artisan::output();
            foreach (['hrms:medical-leave-checks', 'hrms:leave-reminders', 'hrms:leave-balance-maintenance', 'hrms:cash-advance-checks'] as $job) {
                $this->assertStringContainsString($job, $out);
            }
        });
        $this->row('16.2', function () {
            $id = DB::table('leave_requests')->insertGetId(['user_id' => $this->st->id, 'leave_type' => 'MC', 'start_date' => today()->format('Y-m-d'),
                'end_date' => today()->format('Y-m-d'), 'total_days' => 1, 'status' => 'INCOMPLETE', 'remarks' => 'x', 'created_at' => now()->subHours(49)]);
            $this->artisan('hrms:medical-leave-checks')->assertSuccessful();
            $row = DB::table('leave_requests')->find($id);
            $this->assertSame('COMPLETED', $row->status);
            $this->artisan('hrms:medical-leave-checks')->assertSuccessful();
            $this->assertSame(1, DB::table('audit_logs')->where('entity_id', $id)->where('action', 'like', 'AUTO_CONVERT_MC_TO_%')->count());

            return "converted to {$row->leave_type}; 16.3 (runs once) checked too";
        });
        $this->row('16.4', function () {
            $this->artisan('hrms:leave-reminders')->assertSuccessful();
            $this->artisan('hrms:cash-advance-checks')->assertSuccessful();
        });
        $this->row('17.1', function () {
            $this->asAdmin($this->sa)->get('/superadmin/history?category=leaves&dateFilter=THIS_YEAR')->assertOk();
            foreach (['claims', 'activities', 'attendance'] as $tab) {
                $this->asAdmin($this->sa)->get('/superadmin/history?category='.$tab)->assertOk();
            }
        });
        $this->browser('17.2', 'the PDF is built in the browser (jsPDF)');
        $this->row('17.3', function () {
            $this->asAdmin($this->ah)->get('/superadmin/history')->assertForbidden();
        });
        $this->row('18.1', function () {
            $this->asAdmin($this->sa)->get('/admin/performance')->assertOk();
            $this->asAdmin($this->sa)->getJson('/api/admin/performance?filterType=YEARLY&dateTarget=2026&category=LEAVES')->assertOk();
            foreach (['CLAIMS', 'ATTENDANCE_OT', 'ATTENDANCE_LATES', 'ACTIVITIES'] as $category) {
                $this->asAdmin($this->sa)->getJson('/api/admin/performance?filterType=YEARLY&dateTarget=2026&category='.$category)->assertOk();
            }
        });
        $this->browser('18.2', 'the PDF is built in the browser');
        $this->row('18.3', function () {
            $this->as($this->sv)->getJson('/api/ai-analytics?target_user_id='.$this->st->id)->assertOk();
            $this->as($this->sv)->getJson('/api/ai-analytics?target_user_id='.$this->fn->id)->assertForbidden();
            $this->as($this->sv)->getJson('/api/ai-analytics?refresh=true&target_user_id='.$this->st->id)->assertOk();
            $again = $this->as($this->sv)->getJson('/api/ai-analytics?refresh=true&target_user_id='.$this->st->id)->assertOk()->getContent();
            $this->assertStringContainsString('Refresh throttled', $again);

            return 'direct report allowed, others refused (Gemini faked)';
        });
        $this->browser('18.4', 'needs a real Gemini call with the real key, which tests never make');
    }

    // ── Module 19 ────────────────────────────────────────────────────────────

    public function test_module_19_manage_leave(): void
    {
        $el = fn (int $to, array $extra = []) => $this->as($this->st)->post('/leave', $extra + ['leaveType' => 'EL', 'startDate' => $this->day(0), 'endDate' => $this->day($to), 'remarks' => 'Urgent']);
        $this->row('19.1', function () use ($el) {
            $this->assertFalse($this->as($this->st)->getJson('/leave/el-preview?startDate='.$this->day(0).'&endDate='.$this->day(1))->json('confirm'));
            $el(1)->assertSessionHas('message');
            $this->assertSame(['EL', 'APPROVED'], [$this->last('leave_requests', $this->st)->leave_type, $this->last('leave_requests', $this->st)->status]);
        });
        $this->row('19.2', function () use ($el) {
            $preview = $this->as($this->st)->getJson('/leave/el-preview?startDate='.$this->day(7).'&endDate='.$this->day(10))->json();
            $this->assertTrue($preview['confirm']);
            $before = DB::table('leave_requests')->where('user_id', $this->st->id)->count();
            $this->as($this->st)->post('/leave', ['leaveType' => 'EL', 'startDate' => $this->day(7), 'endDate' => $this->day(10), 'remarks' => 'x']);
            $this->assertSame($before, DB::table('leave_requests')->where('user_id', $this->st->id)->count());

            return 'server refuses an unconfirmed split; the popup itself needs a browser';
        }, 'HTTP + browser');
        $this->row('19.3', function () {
            $token = $this->as($this->st)->getJson('/leave/el-preview?startDate='.$this->day(7).'&endDate='.$this->day(10))->json('token');
            $this->as($this->st)->post('/leave', ['leaveType' => 'EL', 'startDate' => $this->day(7), 'endDate' => $this->day(10), 'remarks' => 'x', 'confirmedUlDays' => (string) $token])
                ->assertSessionHas('message');
            $types = DB::table('leave_requests')->where('user_id', $this->st->id)->where('start_date', '>=', $this->day(7))->pluck('status', 'leave_type')->all();
            $this->assertSame(['EL' => 'APPROVED', 'UL' => 'PENDING'], array_intersect_key($types, ['EL' => 1, 'UL' => 1]));
        });
        $this->row('19.4', function () {
            $token = $this->as($this->st)->getJson('/leave/el-preview?startDate='.$this->day(14).'&endDate='.$this->day(14))->json('token');
            $this->as($this->st)->post('/leave', ['leaveType' => 'EL', 'startDate' => $this->day(14), 'endDate' => $this->day(14), 'remarks' => 'x', 'confirmedUlDays' => (string) $token]);
            $this->assertSame('UL', $this->last('leave_requests', $this->st)->leave_type);
        });
        $this->row('19.5', function () {
            $this->as($this->st)->post('/leave', ['leaveType' => 'AL', 'startDate' => $this->day(21), 'endDate' => $this->day(21 + 27), 'remarks' => 'Long']);
            $this->assertStringStartsWith('Insufficient Annual Leave balance for 2030', (string) session('error'));
        });
        $approved = $this->leave($this->st, ['status' => 'APPROVED', 'start_date' => $this->day(56), 'end_date' => $this->day(57), 'total_days' => 2]);
        $post = fn (array $data) => $this->asAdmin($this->sa)->post(route('admin.leave.manage.update'), $data + ['year' => '2030']);
        $this->row('19.6', function () use ($post, $approved) {
            $post(['action' => 'add', 'date' => $this->day(56), 'name' => 'Checklist Holiday', 'note' => '']);
            $this->asAdmin($this->sa)->get(route('admin.leave.manage', ['year' => 2030, 'review' => $this->day(56)]))->assertOk()
                ->assertSee('Checklist Holiday')->assertSee('name="newDays_'.$approved.'" value="1"', false);
        });
        $this->row('19.7', function () use ($post, $approved) {
            $post(['action' => 'recalculate', 'leaveId' => [(string) $approved], 'newDays_'.$approved => '1']);
            $this->assertSame(1.0, (float) DB::table('leave_requests')->where('id', $approved)->value('total_days'));
        });
        $this->row('19.8', function () use ($post) {
            $id = DB::table('public_holidays')->where('holiday_date', $this->day(56))->value('id');
            $post(['action' => 'edit', 'id' => (string) $id, 'date' => $this->day(56), 'name' => 'Renamed', 'note' => '']);
            $this->assertSame('Renamed', DB::table('public_holidays')->where('id', $id)->value('description'));
            $post(['action' => 'delete', 'id' => (string) $id, 'confirm' => 'yes']);
            $this->assertNull(DB::table('public_holidays')->where('id', $id)->where('is_excluded', 0)->first());

            return 'edit and delete work; remove/restore of a Google holiday is in LeaveBalanceTest (no Google here)';
        });
        $this->row('19.9', function () use ($post) {
            $old = app(\App\Services\LeaveBalanceService::class)->get($this->st->id, 'MC', 2030)->allocated;
            $post(['tab' => 'quota', 'action' => 'adjust', 'userId' => (string) $this->st->id, 'leaveType' => 'MC', 'adjustment' => 'ADD',
                'days' => '2', 'reason' => 'Checklist', 'expectedOld' => (string) $old]);
            $this->assertSame($old + 2, app(\App\Services\LeaveBalanceService::class)->get($this->st->id, 'MC', 2030)->allocated);
            foreach ([['DEDUCT', '1', $old + 1], ['CORRECT', '20', 20]] as [$how, $days, $want]) {
                $now = app(\App\Services\LeaveBalanceService::class)->get($this->st->id, 'MC', 2030)->allocated;
                $post(['tab' => 'quota', 'action' => 'adjust', 'userId' => (string) $this->st->id, 'leaveType' => 'MC', 'adjustment' => $how, 'days' => $days, 'reason' => 'Checklist', 'expectedOld' => (string) $now]);
                $this->assertEquals($want, app(\App\Services\LeaveBalanceService::class)->get($this->st->id, 'MC', 2030)->allocated);
            }
            $this->asAdmin($this->sa)->get(route('admin.leave.manage', ['tab' => 'quota', 'year' => 2030, 'history' => $this->st->id]))->assertSee('Checklist');
        });
        $this->row('19.10', function () use ($post) {
            $b = app(\App\Services\LeaveBalanceService::class)->get($this->st->id, 'EL', 2030);
            $post(['tab' => 'quota', 'action' => 'adjust', 'userId' => (string) $this->st->id, 'leaveType' => 'EL', 'adjustment' => 'CORRECT',
                'days' => '1', 'reason' => 'Checklist', 'expectedOld' => (string) $b->allocated]);
            $this->assertStringContainsString('cannot be set below', (string) session('manageLeave.error'));
        });
        $this->row('19.11', function () {
            $this->asAdmin($this->ah)->get(route('admin.leave.manage'))->assertForbidden();
        });
        $this->row('19.12', function () {
            $this->asAdmin($this->ah)->get(route('admin.leave.balance'))->assertOk();
        });
    }
}
