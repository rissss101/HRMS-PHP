<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\LocalDatabaseTestCase;

class CalendarModuleTest extends LocalDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['*' => Http::response([], 500)]); // holidays come from the built-in list
    }

    private function leave(int $userId, string $start, string $end, string $type, string $status, string $remarks = 'x'): void
    {
        DB::table('leave_requests')->insert(['user_id' => $userId, 'leave_type' => $type, 'start_date' => $start,
            'end_date' => $end, 'total_days' => 1, 'status' => $status, 'remarks' => $remarks]);
    }

    public function test_the_page_is_public_and_the_welcome_page_leads_to_it(): void
    {
        $user = $this->staff(['full_name' => 'Today Person']);
        $today = now()->format('Y-m-d');
        $this->leave($user->id, $today, $today, 'MC', 'APPROVED', '</script><script>alert(1)</script>');

        $this->get('/')->assertRedirect(route('calendar.index'));
        $this->get('/calendar')->assertOk()->assertSee('Staff Availability Schedule')->assertSee('Today Person')->assertSee('rawEvents = [{"id":', false)
            ->assertDontSee('</script><script>alert(1)', false)->assertDontSee('@verbatim', false)->assertDontSee('${item', false);
        $this->get('/tv')->assertOk();
    }

    public function test_the_day_list_has_approved_leave_activities_and_outstation(): void
    {
        $user = $this->staff(['full_name' => 'Cal Person']);
        $this->leave($user->id, '2090-03-01', '2090-03-03', 'AL', 'APPROVED', "line1\nline2");
        $this->leave($user->id, '2090-03-02', '2090-03-02', 'EL', 'PENDING');
        DB::table('activity_reports')->insert(['user_id' => $user->id, 'category' => 'MEETING', 'activity_name' => 'Kickoff',
            'activity_date' => '2090-03-02', 'start_time' => '09:00:00', 'end_time' => '10:30:00', 'status' => 'APPROVED']);

        $list = $this->getJson('/calendar?action=absences&date=2090-03-02')->assertOk()->json();

        $this->assertCount(2, $list);
        $this->assertSame(['Cal Person (AL)', '2090-03-01', '2090-03-04', 'line1 line2'],
            [$list[0]['title'], $list[0]['start'], $list[0]['end'], $list[0]['details']]);
        $this->assertSame(['[Meeting] Cal Person - Kickoff', '2090-03-02T09:00:00', '2090-03-02T10:30:00', '09:00 AM - 10:30 AM', false],
            [$list[1]['title'], $list[1]['start'], $list[1]['end'], $list[1]['formattedTime'], $list[1]['allDay']]);

        $this->assertSame([], $this->getJson('/api/calendar/absences?date=nonsense')->json());
        $this->assertSame([], $this->getJson('/api/calendar/absences')->json());
    }
}
