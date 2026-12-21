<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\LocalDatabaseTestCase;

class ActivityModuleTest extends LocalDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');
    }

    private function form(array $extra = []): array
    {
        return $extra + [
            'category' => 'meeting', 'activityName' => '  Client <b>kickoff</b> ', 'activityDate' => today()->addDays(2)->format('Y-m-d'),
            'startTime' => '09:30', 'endTime' => '11:00', 'location' => ' KLCC ', 'clientName' => '', 'activityDetails' => ' Notes ',
        ];
    }

    private function row(int $userId, array $values = []): int
    {
        return DB::table('activity_reports')->insertGetId($values + [
            'user_id' => $userId, 'category' => 'TRAINING', 'activity_name' => 'Row', 'activity_date' => today()->format('Y-m-d'),
            'status' => 'PENDING',
        ]);
    }

    public function test_page_requires_login_and_lists_own_history_newest_first_escaped(): void
    {
        $this->get('/activity')->assertRedirect(route('login', ['error' => 'Session expired. Please log in.']));

        $user = $this->staff();
        $other = $this->staff();
        $old = $this->row($user->id, ['activity_name' => 'Older <script>x</script>', 'activity_date' => today()->subDays(3)->format('Y-m-d'), 'status' => 'APPROVED', 'start_time' => '09:00:00', 'end_time' => '12:00:00']);
        $new = $this->row($user->id, ['activity_name' => 'Newer', 'activity_date' => today()->addDays(1)->format('Y-m-d'), 'amended_by_admin_id' => 5]);
        $this->row($other->id, ['activity_name' => 'Someone else']);

        $page = $this->actingAs($user)->get('/activity');
        $page->assertOk()->assertSee('Activity Log')->assertSee('09:00 - 12:00')->assertSee('All Day')->assertSee('AMENDED')
            ->assertDontSee('Someone else')->assertDontSee('<script>x</script>', false)->assertSee('Older &lt;script&gt;x&lt;/script&gt;', false);
        $page->assertSeeInOrder(["#$new", "#$old"]);
    }

    public function test_page_expires_overdue_pending_reports(): void
    {
        $user = $this->staff();
        $past = $this->row($user->id, ['activity_date' => today()->subDay()->format('Y-m-d')]);
        $today = $this->row($user->id);

        $this->actingAs($user)->get('/activity')->assertOk();

        $this->assertSame('EXPIRED', DB::table('activity_reports')->where('id', $past)->value('status'));
        $this->assertSame('PENDING', DB::table('activity_reports')->where('id', $today)->value('status'));
    }

    public function test_submit_saves_a_pending_report_and_notifies(): void
    {
        $user = $this->staff();

        $this->actingAs($user)->post('/activity', $this->form())
            ->assertRedirect(route('activity.index'))->assertSessionHas('message', 'Activity report submitted successfully.');

        $row = DB::table('activity_reports')->where('user_id', $user->id)->first();
        $this->assertSame(['MEETING', 'Client <b>kickoff</b>', 'PENDING', '09:30:00', '11:00:00', 'KLCC', '', 'Notes', null],
            [$row->category, $row->activity_name, $row->status, $row->start_time, $row->end_time, $row->location, $row->client_name, $row->activity_details, $row->document_url]);

        $note = DB::table('notifications')->where('user_id', $user->id)->where('type', 'ACTIVITY_SUBMITTED')->first();
        $this->assertSame('Activity Movement Submitted', $note->title);
        $this->assertStringStartsWith("Your meeting activity 'Client <b>kickoff</b>' on ", $note->message);
    }

    public function test_required_fields_and_bad_input_are_refused(): void
    {
        $user = $this->staff();

        foreach (['category', 'activityName', 'activityDate'] as $missing) {
            $this->actingAs($user)->post('/activity', $this->form([$missing => '  ']))
                ->assertSessionHas('error', 'Missing required fields.');
        }
        $this->actingAs($user)->post('/activity', $this->form(['category' => 'party']))
            ->assertSessionHas('error', 'Activity report was not submitted. Please check the details and try again.');
        $this->actingAs($user)->post('/activity', $this->form(['activityDate' => '2026-02-30']))
            ->assertSessionHas('error', 'Invalid date format. Please use the date picker.');
        $this->actingAs($user)->post('/activity', $this->form(['startTime' => '25:00']))
            ->assertSessionHas('error', 'Invalid time format. Please use the time picker.');
        $this->actingAs($user)->post('/activity', $this->form(['activityName' => str_repeat('x', 201)]))
            ->assertSessionHas('error', 'Activity report was not submitted. Please check the details and try again.');

        $this->assertSame(0, DB::table('activity_reports')->where('user_id', $user->id)->count());
    }

    public function test_past_dates_and_missing_times_are_allowed(): void
    {
        $user = $this->staff();

        $this->actingAs($user)->post('/activity', $this->form([
            'activityDate' => today()->subDays(10)->format('Y-m-d'), 'startTime' => '', 'endTime' => '', 'category' => 'SUPPORT',
        ]))->assertSessionHas('message');

        $row = DB::table('activity_reports')->where('user_id', $user->id)->first();
        $this->assertSame(['SUPPORT', null, null], [$row->category, $row->start_time, $row->end_time]);
    }

    public function test_attachment_is_stored_encrypted_and_opens_through_the_file_route(): void
    {
        $user = $this->staff();

        $this->actingAs($user)->post('/activity', $this->form([
            'attachment' => UploadedFile::fake()->createWithContent('Minutes.PDF', 'ACTIVITY-ATTACHMENT'),
        ]))->assertSessionHas('message');

        $url = DB::table('activity_reports')->where('user_id', $user->id)->value('document_url');
        $this->assertMatchesRegularExpression('#^uploads/activities/'.$user->id.'/[0-9a-f-]{36}\.pdf$#', $url);

        $stored = Storage::disk('uploads')->get(substr($url, strlen('uploads/')));
        $this->assertStringNotContainsString('ACTIVITY-ATTACHMENT', $stored);

        $response = $this->actingAs($user)->get('/'.$url);
        $response->assertOk();
        $this->assertSame('ACTIVITY-ATTACHMENT', $response->getContent());
    }

    public function test_oversized_attachment_is_rejected(): void
    {
        $user = $this->staff();

        // A 413 is shown as an error popup on the page (no raw error page).
        $this->actingAs($user)->post('/activity', $this->form([
            'attachment' => UploadedFile::fake()->create('big.pdf', 11 * 1024),
        ]))->assertRedirectContains('error=Upload%20failed');
        $this->assertFalse(\Illuminate\Support\Facades\DB::table('activity_reports')->where('user_id', $user->id)->exists());
    }

    public function test_admin_without_a_staff_login_can_view_but_not_submit(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin, 'admin')->get('/activity')->assertOk()->assertSee('No activity reports found');
        $this->actingAs($admin, 'admin')->post('/activity', $this->form())
            ->assertSessionHas('error', 'Activity report was not submitted. Please check the details and try again.');
        $this->assertSame(0, DB::table('activity_reports')->where('user_id', 0)->count());
    }

    public function test_submission_posts_need_a_csrf_token_in_production_mode(): void
    {
        $this->post('/activity', $this->form())->assertRedirect();
        $this->assertSame(0, DB::table('activity_reports')->where('activity_name', 'Client <b>kickoff</b>')->count());
    }
}
