<?php

namespace Tests\Feature;

use App\Models\AttendanceLog;
use App\Models\User;
use App\Services\AttendanceService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\LocalDatabaseTestCase;

class AttendanceModuleTest extends LocalDatabaseTestCase
{
    private const OFFICE = ['lat' => '3.1106256', 'lng' => '101.6656965'];

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['www.googleapis.com/*' => Http::response(['items' => [
            ['summary' => 'Test Holiday', 'start' => ['date' => today()->toDateString()]],
        ]])]);
    }

    private function log(User $user): ?object
    {
        return DB::table('attendance_logs')->where('user_id', $user->id)->orderByDesc('attendance_date')->first();
    }

    private function pastLog(User $user, array $values = []): int
    {
        $day = today()->subDays(3)->toDateString();

        return DB::table('attendance_logs')->insertGetId($values + [
            'user_id' => $user->id, 'attendance_date' => $day, 'clock_in_time' => $day.' 09:30:00',
            'work_mode' => 'OFFICE', 'status' => 'PRESENT', 'location_name' => 'My Apartment Tower',
        ]);
    }

    public function test_guests_go_to_login(): void
    {
        $this->get('/attendance')->assertRedirect(route('login', ['error' => 'Session expired. Please log in.']));
    }

    public function test_office_clock_in_is_geofenced(): void
    {
        $user = $this->staff();

        $this->actingAs($user)->post('/attendance/clock-in', ['workMode' => 'OFFICE'])
            ->assertSessionHas('error', 'Out of Office Range: GPS coordinates are required for Work from Office punch-in.');
        $this->actingAs($user)->post('/attendance/clock-in', ['workMode' => 'OFFICE', 'lat' => '3.2', 'lng' => '101.7'])
            ->assertSessionHas('error');
        // S20: a blank mode is stored as OFFICE, so it cannot skip the check
        $this->actingAs($user)->post('/attendance/clock-in', ['workMode' => '', 'lat' => '3.2', 'lng' => '101.7'])
            ->assertSessionHas('error');
        $this->assertNull($this->log($user));

        $this->actingAs($user)->post('/attendance/clock-in',
            self::OFFICE + ['workMode' => 'OFFICE', 'locationName' => 'Some Apartment', 'remarks' => 'traffic'])
            ->assertSessionHas('success', 'Successfully clocked in for today.');
        $row = $this->log($user);
        $this->assertSame(['OFFICE', 'Office', 'traffic'], [$row->work_mode, $row->location_name, $row->remarks]);
    }

    public function test_office_radius_is_150_metres_around_the_office(): void
    {
        $user = $this->staff();
        $north = fn (string $lat) => $this->actingAs($user)->post('/attendance/clock-in',
            ['workMode' => 'OFFICE', 'lat' => $lat, 'lng' => '101.66569647961381']);

        $north('3.1120195')->assertSessionHas('error',
            'Out of Office Range: You are 155.0m away from HQ Office (allowed radius: 150.0m).');
        $this->assertNull($this->log($user));
        $north('3.1119296')->assertSessionHas('success'); // 145 m
    }

    /** Points due north of the centre, just inside and just outside the radius (1 degree of latitude = 111,195 m). */
    public function test_office_clock_in_is_accepted_in_any_of_the_three_areas(): void
    {
        foreach ([['HQ', 'HQ Office', 3.1106256053309664, '101.66569647961381', 150], ['PDN', 'PDN', 3.173301594976001, '101.70638065263081', 150],
            ['Polisas', 'Polisas', 3.862073, '103.316798', 500]] as [$office, $name, $lat, $lng, $radius]) {
            $user = $this->staff();
            $at = fn (int $metres) => $this->actingAs($user)->post('/attendance/clock-in',
                ['workMode' => 'OFFICE', 'office' => $office, 'shiftStart' => '08:00', 'lat' => (string) ($lat + $metres / 111195), 'lng' => $lng]);

            $at($radius + 5)->assertSessionHas('error',
                'Out of Office Range: You are '.($radius + 5).".0m away from $name (allowed radius: $radius.0m).");
            $this->assertNull($this->log($user), $name);
            $at($radius - 5)->assertSessionHas('success');
            $this->assertNotNull($this->log($user), $name);
        }
    }

    public function test_office_clock_out_needs_an_office_area(): void
    {
        $user = $this->staff();
        $out = fn (array $data) => $this->actingAs($user)->post('/attendance/clock-out', $data);
        $this->actingAs($user)->post('/attendance/clock-in', self::OFFICE + ['workMode' => 'OFFICE'])->assertSessionHas('success');

        $out(['remarks' => 'clinic'])->assertSessionHas('error', 'Location not detected: allow location access and try again to clock out.');
        $out(['lat' => 'abc', 'lng' => '101.6656965'])->assertSessionHas('error', 'Location not detected: allow location access and try again to clock out.');
        $out(['lat' => '1e999', 'lng' => '1e999'])->assertSessionHas('error');
        $out(['lat' => '3.1120195', 'lng' => '101.66569647961381', 'remarks' => 'clinic'])->assertSessionHas('error',
            'Out of Office Range: You are 155.0m away from HQ Office (allowed radius: 150.0m).');
        $this->assertNull($this->log($user)->clock_out_time);
        $this->actingAs($user)->get('/attendance')->assertOk()->assertSee('value="clinic"', false) // the typed reason is kept
            ->assertSee('id="clockOutLat"', false)->assertSee('you can only clock out at an office location');

        // Any area will do, not only the one of the clock-in.
        $out(['lat' => '3.173301594976001', 'lng' => '101.70638065263081'])->assertSessionHas('success', 'Successfully clocked out. Total hours recorded.');
        $this->assertNotNull($this->log($user)->clock_out_time);
    }

    public function test_wfh_and_outstation_clock_out_anywhere(): void
    {
        foreach (['WFH', 'OUTSTATION'] as $mode) {
            $user = $this->staff();
            $this->actingAs($user)->post('/attendance/clock-in', ['workMode' => $mode, 'lat' => '5.4', 'lng' => '100.3'])->assertSessionHas('success');
            $this->actingAs($user)->get('/attendance')->assertOk()->assertDontSee('id="clockOutLat"', false);
            $this->actingAs($user)->post('/attendance/clock-out')->assertSessionHas('success');
        }
    }

    public function test_no_clock_in_without_a_location(): void
    {
        $user = $this->staff();

        foreach (['WFH', 'OUTSTATION'] as $mode) {
            $this->actingAs($user)->post('/attendance/clock-in', ['workMode' => $mode, 'lat' => '', 'lng' => ''])
                ->assertSessionHas('error', 'Location not detected: allow location access and try again to clock in.');
        }
        $this->assertNull($this->log($user));

        // the page must not supply coordinates of its own
        $this->actingAs($user)->get('/attendance')->assertDontSee('3.1106899')->assertDontSee('101.6657716');
    }

    public function test_clock_in_again_then_clock_out(): void
    {
        $user = $this->staff();

        $this->actingAs($user)->post('/attendance/clock-out')
            ->assertSessionHas('error', 'Failed to clock out. Ensure you have clocked in first.');
        $this->actingAs($user)->post('/attendance/clock-in', self::OFFICE + ['workMode' => 'WFH', 'locationName' => 'GPS 1,2', 'remarks' => ''])
            ->assertSessionHas('success');
        $first = $this->log($user);
        $this->actingAs($user)->post('/attendance/clock-in', ['workMode' => 'OUTSTATION', 'locationName' => 'Client', 'lat' => '2.5', 'lng' => '102.5'])
            ->assertSessionHas('success');
        $this->assertSame([$first->clock_in_time, 'OUTSTATION'], [$this->log($user)->clock_in_time, $this->log($user)->work_mode]);
        $this->assertSame('Location Logged', $first->location_name);

        $this->actingAs($user)->post('/attendance/clock-out', ['remarks' => 'early'])
            ->assertSessionHas('success', 'Successfully clocked out. Total hours recorded.');
        $this->actingAs($user)->post('/attendance/clock-out', ['remarks' => 'again'])->assertSessionHas('success');
        $this->assertStringContainsString('early | Out: again', $this->log($user)->remarks);

        $this->actingAs($user)->get('/attendance')->assertOk()
            ->assertSee("Today's Shift is Completed!", false)->assertSee('Test Holiday');
    }

    public function test_page_flags_missed_punches_and_shows_history_escaped(): void
    {
        $user = $this->staff(['full_name' => "O'Brien </script>"]);
        $id = $this->pastLog($user, ['remarks' => '<img src=x>']);

        $this->actingAs($user)->get('/attendance?success=<b>hi</b>')->assertOk()
            ->assertSee('MISSED PUNCH')->assertSee('Request Correction')->assertSee('Office')
            ->assertDontSee('My Apartment Tower')->assertDontSee('<img src=x>', false)
            ->assertDontSee('<b>hi</b>', false)->assertDontSee("O'Brien </script>", false)
            ->assertSee('<main class="p-3 sm:p-6 max-w-7xl mx-auto space-y-4 sm:space-y-6">', false)
            ->assertSee(route('attendance.requestCorrection'), false)->assertSee(route('attendance.clockIn'), false);
        $this->assertSame('MISSED_PUNCH', DB::table('attendance_logs')->find($id)->status);
    }

    public function test_correction_request_and_approval(): void
    {
        $user = $this->staff();
        $id = $this->pastLog($user);
        $day = today()->subDays(3)->toDateString();
        $form = ['logId' => (string) $id, 'logDate' => $day, 'proposedClockOut' => '18:00', 'correctionReason' => 'forgot'];

        $this->actingAs($user)->post('/attendance/correction', ['correctionReason' => ''] + $form)
            ->assertSessionHas('error', 'Proposed clock-out time and reason are required.');
        $this->actingAs($user)->post('/attendance/correction', ['proposedClockOut' => 'later'] + $form)
            ->assertSessionHas('error', 'Invalid proposed clock out time format.');
        $this->actingAs($this->staff())->post('/attendance/correction', $form)
            ->assertSessionHas('error', 'Failed to submit time correction request.');
        $this->actingAs($user)->post('/attendance/correction', $form)
            ->assertSessionHas('success', 'Time correction request submitted for Superadmin review.');

        // 2026-12-16: only a Superadmin approves; staff, supervisors and HR Admin are refused
        $this->actingAs($this->staff(['role_id' => 2]))->post('/attendance/correction/approve', ['logId' => (string) $id])
            ->assertRedirect(url('/team?tab=attendance&error=Only%20Superadmin%20can%20approve%20attendance%20corrections.'));
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin('HR Admin'), 'admin')->post('/attendance/correction/approve', ['logId' => (string) $id])
            ->assertRedirectContains('error=Only%20Superadmin');
        $this->assertSame(1, (int) DB::table('attendance_logs')->where('id', $id)->value('correction_requested'));

        // S13: an outside return address is ignored
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin('Superadmin'), 'admin')->post('/attendance/correction/approve', ['logId' => (string) $id, 'redirectUrl' => 'https://evil.example/x'])
            ->assertRedirect(url('/team?tab=attendance&success=Attendance%20time%20correction%20approved.'));
        $row = DB::table('attendance_logs')->find($id);
        $this->assertSame(['LATE', '8.50', $day.' 18:00:00', 0], [$row->status, $row->total_hours, $row->clock_out_time, (int) $row->correction_requested]);
    }

    public function test_only_a_superadmin_can_amend(): void
    {
        $user = $this->staff();
        $id = $this->pastLog($user);
        $day = today()->subDays(3)->toDateString();
        $form = ['logId' => (string) $id, 'clockInTime' => $day.'T08:00', 'clockOutTime' => $day.'T19:30',
            'status' => 'PRESENT', 'workMode' => 'WFH', 'amendmentReason' => 'fixed'];

        $this->actingAs($user)->post('/attendance/amend', $form)->assertForbidden();
        $hr = $this->admin('HR Admin');
        $this->app['auth']->guard('web')->logout();
        $this->actingAs($hr, 'admin')->get('/attendance')->assertOk();
        $this->actingAs($hr, 'admin')->post('/attendance/amend', $form)->assertForbidden();

        $this->actingAs($this->admin('Superadmin'), 'admin')->post('/attendance/amend', $form)->assertRedirect();
        $row = DB::table('attendance_logs')->find($id);
        $this->assertSame(['11.50', 'WFH', null, 'fixed'], [$row->total_hours, $row->work_mode, $row->last_amended_by, $row->amendment_reason]);
        $this->assertSame('Superadmin', AttendanceLog::find($id)->amendedByName());
        $this->assertSame('2 hrs', AttendanceLog::find($id)->overtimeText());
    }

    public function test_admin_portal_never_acts_as_a_staff_member(): void
    {
        $this->actingAs($this->admin(), 'admin')->post('/attendance/clock-in', self::OFFICE + ['workMode' => 'WFH'])
            ->assertSessionHas('error', 'Failed to clock in. Please try again.');
    }

    /* New requirement (29 Dec 2026): each office has its own hours, PDN two shifts chosen by the staff member. */

    private const PDN = ['lat' => '3.1733016', 'lng' => '101.7063807'];

    public function test_lateness_follows_the_shift_of_the_office(): void
    {
        $service = app(AttendanceService::class);
        foreach ([[null, '09:15'], ['HQ 09:00', '09:15'], ['PDN 08:00', '08:15'], ['PDN 11:00', '11:15'], ['Polisas 08:00', '08:15']] as [$shift, $limit]) {
            $at = Carbon::parse('2031-03-03 '.$limit.':00');
            $this->assertSame(['PRESENT', 'LATE'], [$service->statusFor($at, $shift), $service->statusFor($at->copy()->addSecond(), $shift)], (string) $shift);
        }
    }

    public function test_clock_in_stores_the_chosen_shift_and_judges_by_it(): void
    {
        $this->travelTo(today()->setTime(8, 20));

        foreach ([['HQ', null, self::OFFICE, 'HQ 09:00', 'PRESENT'], ['PDN', '08:00', self::PDN, 'PDN 08:00', 'LATE'],
            ['PDN', '11:00', self::PDN, 'PDN 11:00', 'PRESENT'], ['Polisas', '11:00', ['lat' => '3.862073', 'lng' => '103.316798'], 'Polisas 08:00', 'LATE']] as [$office, $start, $at, $stored, $status]) {
            $user = $this->staff();
            $this->actingAs($user)->post('/attendance/clock-in', $at + ['workMode' => 'OFFICE', 'office' => $office, 'shiftStart' => $start])
                ->assertSessionHas('success');
            $this->assertSame([$stored, $status], [$this->log($user)->office_shift, $this->log($user)->status], $stored);
        }

        // WFH and Outstation stay at 09:00 whatever the form carries.
        $user = $this->staff();
        $this->actingAs($user)->post('/attendance/clock-in', self::PDN + ['workMode' => 'WFH', 'office' => 'PDN', 'shiftStart' => '08:00'])->assertSessionHas('success');
        $this->assertSame([null, 'PRESENT'], [$this->log($user)->office_shift, $this->log($user)->status]);
    }

    public function test_the_office_and_shift_are_checked_and_cannot_be_changed_later(): void
    {
        $user = $this->staff();
        $in = fn (array $data) => $this->actingAs($user)->post('/attendance/clock-in', $data + ['workMode' => 'OFFICE']);
        $choose = 'Choose your office, and your shift at PDN, before clocking in.';

        $in(self::PDN + ['office' => 'PDN'])->assertSessionHas('error', $choose);
        $in(self::PDN + ['office' => 'PDN', 'shiftStart' => '10:00'])->assertSessionHas('error', $choose);
        $in(self::PDN + ['office' => 'Elsewhere'])->assertSessionHas('error', $choose);
        // The phone has to be at the chosen office: PDN's position does not do for HQ, nor HQ's for PDN.
        $in(self::PDN + ['office' => 'HQ'])->assertSessionHas('error');
        $this->assertStringContainsString('away from HQ Office', session('error'));
        $in(self::OFFICE + ['office' => 'PDN', 'shiftStart' => '11:00'])->assertSessionHas('error');
        $this->assertStringContainsString('away from PDN', session('error'));
        $this->assertNull($this->log($user));
        $this->assertSame('PDN', session()->getOldInput('office')); // the choice stays on the page

        $in(self::PDN + ['office' => 'PDN', 'shiftStart' => '08:00'])->assertSessionHas('success');
        $in(self::PDN + ['office' => 'PDN', 'shiftStart' => '11:00'])->assertSessionHas('success');
        $this->assertSame('PDN 08:00', $this->log($user)->office_shift);
    }

    public function test_late_minutes_and_corrections_follow_the_shift(): void
    {
        $user = $this->staff();
        $row = fn (int $daysAgo, string $time, ?string $shift, string $status = 'LATE') => $this->pastLog($user, [
            'attendance_date' => today()->startOfYear()->addDays($daysAgo)->toDateString(), 'office_shift' => $shift, 'status' => $status,
            'clock_in_time' => today()->startOfYear()->addDays($daysAgo)->toDateString().' '.$time,
        ]);
        $early = $row(1, '08:30:00', 'PDN 08:00');   // 30 minutes late
        $evening = $row(2, '11:05:00', 'PDN 11:00'); // within the grace time
        $row(3, '09:20:00', null);                   // 20 minutes late
        $row(4, '08:40:00', 'HQ 09:00');             // early

        $this->assertSame(['days' => 2, 'minutes' => 50], app(AttendanceService::class)->lateThisYear($user->id));

        // An approved correction judges the clock-in by that day's shift.
        DB::table('attendance_logs')->whereIn('id', [$early, $evening])->update(['status' => 'MISSED_PUNCH', 'proposed_clock_out' => today()->startOfYear()->addDays(1)->toDateString().' 17:00:00']);
        app(AttendanceService::class)->approveCorrection($early);
        app(AttendanceService::class)->approveCorrection($evening);
        $this->assertSame(['LATE', 'PRESENT'], [DB::table('attendance_logs')->find($early)->status, DB::table('attendance_logs')->find($evening)->status]);
    }

    public function test_the_page_offers_the_offices_and_shows_the_shift(): void
    {
        $user = $this->staff();
        $this->actingAs($user)->get('/attendance')->assertOk()
            ->assertSee('id="officeSelect"', false)->assertSee('HQ Office')->assertSee('8am – 5pm')->assertSee('11am – 8pm');

        $this->travelTo(today()->setTime(12, 0));
        $this->pastLog($user, ['attendance_date' => today()->toDateString(), 'clock_in_time' => today()->toDateString().' 11:00:00', 'office_shift' => 'PDN 11:00']);
        $this->actingAs($user)->get('/attendance')->assertOk()
            ->assertSee('(Shift: 11:00 AM – 08:00 PM)')->assertSee('Early Departure Reason (Before 08:00 PM)')->assertSee('PDN, 11am');
    }

    public function test_monthly_figures(): void
    {
        $user = $this->staff();
        $this->pastLog($user, ['status' => 'LATE', 'clock_out_time' => today()->subDays(3)->toDateString().' 20:30:00', 'total_hours' => 11]);

        $date = today()->subDays(3);
        $this->actingAs($user)->get('/attendance?year='.$date->year.'&month='.$date->month)->assertOk()
            ->assertViewHas('kpis', ['daysPresent' => 1, 'lateArrivals' => 1, 'avgHours' => '11.0', 'overtimeHours' => '1.5', 'missedPunches' => 0])
            ->assertSee('1h 30m');
    }
}
