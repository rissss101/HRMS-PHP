<?php

namespace Tests\Feature;

use App\Models\AttendanceLog;
use App\Models\User;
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

    public function test_office_radius_is_50_metres_around_the_office(): void
    {
        $user = $this->staff();
        $north = fn (string $lat) => $this->actingAs($user)->post('/attendance/clock-in',
            ['workMode' => 'OFFICE', 'lat' => $lat, 'lng' => '101.66569647961381']);

        $north('3.1111202')->assertSessionHas('error',
            'Out of Office Range: You are 55.0m away from Glosev Office (allowed radius: 50.0m).');
        $this->assertNull($this->log($user));
        $north('3.1110303')->assertSessionHas('success'); // 45 m
    }

    /** Points due north of the centre, just inside and just outside the radius (1 degree of latitude = 111,195 m). */
    public function test_office_clock_in_is_accepted_in_any_of_the_three_areas(): void
    {
        foreach ([['Glosev Office', 3.1106256053309664, '101.66569647961381', 50], ['PDN', 3.173301594976001, '101.70638065263081', 50],
            ['Polisas', 3.862073, '103.316798', 500]] as [$name, $lat, $lng, $radius]) {
            $user = $this->staff();
            $at = fn (int $metres) => $this->actingAs($user)->post('/attendance/clock-in',
                ['workMode' => 'OFFICE', 'lat' => (string) ($lat + $metres / 111195), 'lng' => $lng]);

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
        $out(['lat' => '3.1111202', 'lng' => '101.66569647961381', 'remarks' => 'clinic'])->assertSessionHas('error',
            'Out of Office Range: You are 55.0m away from Glosev Office (allowed radius: 50.0m).');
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
