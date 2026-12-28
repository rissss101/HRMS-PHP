<?php

namespace Tests\Feature;

use App\Services\AiInsightService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\LocalDatabaseTestCase;

class PerformanceAndAiTest extends LocalDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array', 'services.gemini.key' => 'test-key']);
        Http::preventStrayRequests();
    }

    /** Admins only since 2026-12-28 (P10 had let the CEO and HODs in): neither the link, nor the page, nor its data. */
    public function test_the_summary_page_and_data_are_for_admins_only(): void
    {
        $this->get('/admin/performance')->assertRedirect(route('admin.login', ['error' => 'Session required. Please log in as HR Admin.']));
        $this->getJson('/api/admin/performance')->assertForbidden();
        foreach ([1, 2, 3, 4, 6] as $role) {
            $this->actingAs($this->staff(['role_id' => $role, 'department_id' => 4]), 'web')->get('/admin/performance')
                ->assertRedirect(route('dashboard', ['error' => 'Access denied. HR Admin or Superadmin required.']));
            $this->getJson('/api/admin/performance')->assertForbidden();
            $this->getJson('/api/staffByDept?departmentId=ALL')->assertForbidden();
        }
        foreach ([2, 6] as $manager) {
            $this->actingAs($this->staff(['role_id' => $manager]), 'web')->get('/team')->assertOk()
                ->assertSee('id="nav-team"', false)->assertDontSee('nav-performance');
        }
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin('HR Admin'), 'admin')->get('/admin/performance')->assertOk()->assertSee('Generate Graph')->assertSee('nav-performance');
    }

    /** B86: the id of an admin login is never taken for a staff id. */
    public function test_an_admin_without_a_staff_account_must_choose_an_employee(): void
    {
        Http::fake();
        foreach (['', '?mode=self'] as $query) {
            $this->actingAs($this->admin('Superadmin'), 'admin')->getJson('/api/ai-analytics'.$query)->assertStatus(400)
                ->assertJsonPath('error', 'Self-analysis needs a staff account. Please select an employee instead.');
        }
        Http::assertNothingSent();
    }

    public function test_figures_are_totalled_per_period(): void
    {
        $staff = $this->staff(['account_status' => 'ENABLED']);
        DB::table('claims')->insert([
            ['user_id' => $staff->id, 'claim_type' => 'MEAL', 'amount' => 120.5, 'status' => 'APPROVED', 'purchase_date' => '2030-02-10'],
            ['user_id' => $staff->id, 'claim_type' => 'MEAL', 'amount' => 99, 'status' => 'PENDING', 'purchase_date' => '2030-02-11'],
        ]);
        DB::table('attendance_logs')->insert(['user_id' => $staff->id, 'attendance_date' => '2030-03-04', 'clock_in_time' => '2030-03-04 08:00:00',
            'clock_out_time' => '2030-03-04 19:30:00', 'status' => 'LATE', 'work_mode' => 'OFFICE']);
        $this->actingAs($this->admin('HR Admin'), 'admin');

        $data = $this->getJson("/api/admin/performance?dateTarget=2030-Q1&employeeIds={$staff->id}")->assertOk()->json();
        $this->assertSame(['Jan', 'Feb', 'Mar'], $data['labels']);
        $this->assertEquals([0, 120.5, 0], $data['datasets'][0]['data']);
        $this->assertEquals(120.5, $data['totals']['claimAmount']);
        $this->assertSame(1, $data['totals']['lates']);
        $this->assertEquals(2.0, $data['totals']['ot']);

        foreach (['ATTENDANCE_OT', 'ATTENDANCE_LATES', 'LEAVES', 'ACTIVITIES', 'CASH_ADVANCES', 'INCOMPLETE_ADVANCES',
            'MEDICAL_CLAIMS', 'ACCOMMODATION_MILEAGE', 'UNPLANNED_LEAVES'] as $category) {
            $this->getJson("/api/admin/performance?filterType=MONTHLY&dateTarget=2030-03&category=$category")->assertOk()->assertJsonPath('category', $category);
        }
        $this->getJson('/api/admin/performance?dateTarget=2030')->assertStatus(400)->assertJsonPath('error', 'Quarter must be formatted as YYYY-Qn.');
    }

    public function test_staff_only_ever_get_their_own_review(): void
    {
        $this->getJson('/api/ai-analytics')->assertStatus(401);

        $me = $this->staff(['role_id' => 1, 'account_status' => 'ENABLED', 'full_name' => 'Zebedee Quill']);
        $other = $this->staff(['role_id' => 1, 'account_status' => 'ENABLED']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [
            ['text' => json_encode(['summary' => 'EMP_TARGET summary', 'actions' => ['Do one thing by 1 May']])],
        ]]]]])]);

        $this->actingAs($me, 'web')->getJson("/api/ai-analytics?target_user_id={$other->id}")->assertOk()
            ->assertJsonPath('targetUserId', $me->id)->assertJsonPath('persona', 'Self-Analysis')
            ->assertJsonPath('source', 'GEMINI')->assertJsonPath('summary', 'Zebedee Quill summary')->assertJsonPath('fromCache', false);
        $this->getJson('/api/ai-analytics?mode=self')->assertOk()->assertJsonPath('fromCache', true);
        Http::assertSentCount(1);

        // Within a minute a refresh is not sent again
        $this->postJson('/api/ai-analytics?mode=self')->assertOk();
        Http::assertSentCount(1);

        // The key travels in a header, never in the address; no real name leaves the server
        Http::assertSent(fn ($request) => ! str_contains($request->url(), 'key=') && $request->hasHeader('x-goog-api-key', 'test-key')
            && ! str_contains($request->body(), 'Zebedee'));
    }

    public function test_gemini_failure_falls_back_and_other_failures_report_an_error(): void
    {
        $me = $this->staff(['role_id' => 2, 'account_status' => 'ENABLED']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response('busy', 429)]);

        $this->actingAs($me, 'web')->getJson('/api/ai-analytics?mode=self')->assertOk()
            ->assertJsonPath('source', 'LOCAL_FALLBACK')->assertJsonPath('statusMessage', 'Gemini quota reached — showing local analysis. Try refreshing later.');
        $this->getJson('/api/ai-analytics?target_user_id=abc')->assertStatus(400);
        $this->getJson('/api/ai-analytics?target_user_id=99999999')->assertStatus(400)->assertJsonPath('error', 'Target employee not found or inactive.');

    }

    public function test_supervisors_are_limited_to_their_direct_reports(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response('busy', 429)]);
        $supervisor = $this->staff(['role_id' => 2, 'account_status' => 'ENABLED']);
        $report = $this->staff(['role_id' => 1, 'account_status' => 'ENABLED', 'manager_id' => $supervisor->id]);
        $other = $this->staff(['role_id' => 1, 'account_status' => 'ENABLED']);

        $this->actingAs($supervisor, 'web')->getJson("/api/ai-analytics?target_user_id={$report->id}")->assertOk()->assertJsonPath('targetUserId', $report->id);
        $this->getJson("/api/ai-analytics?target_user_id={$other->id}")->assertForbidden()
            ->assertJsonPath('error', 'Unauthorized: Target employee is not in your direct reporting line.');

        // A cached review made by someone else is not handed out either
        $boss = $this->staff(['role_id' => 4, 'account_status' => 'ENABLED']);
        $this->actingAs($boss, 'web')->getJson("/api/ai-analytics?target_user_id={$other->id}")->assertOk();
        $this->actingAs($supervisor, 'web')->getJson("/api/ai-analytics?target_user_id={$other->id}")->assertForbidden();
    }

    /** B13: no invented scores when something unexpected breaks. */
    public function test_an_unexpected_failure_is_reported_as_one(): void
    {
        $me = $this->staff(['role_id' => 2, 'account_status' => 'ENABLED']);
        $this->mock(AiInsightService::class, function ($mock) {
            $mock->shouldReceive('cachedToday')->andReturn(null);
            $mock->shouldReceive('insight')->andThrow(new \LogicException('boom'));
        });
        $this->actingAs($me, 'web')->getJson('/api/ai-analytics?mode=self')->assertStatus(503)->assertJsonMissingPath('compliance_score');
    }
}
