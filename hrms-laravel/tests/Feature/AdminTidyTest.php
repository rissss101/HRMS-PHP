<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\LocalDatabaseTestCase;

/** The admin portal tidy-up of 22 December 2026: clean addresses, one staff table, its own Activations page. */
class AdminTidyTest extends LocalDatabaseTestCase
{
    public function test_old_jsp_addresses_forward_to_the_clean_ones(): void
    {
        $this->get('/admin/user-management.jsp')->assertRedirect('/admin/users');
        $this->get('/user-management.jsp')->assertRedirect('/admin/users');
        $this->assertSame(url('/admin/users'), route('admin.users.index'));
        $this->assertSame(url('/admin/activations'), route('admin.activations'));
    }

    public function test_each_menu_item_lights_up_on_its_own_page(): void
    {
        $this->actingAs($this->admin('Superadmin'), 'admin');
        foreach (['admin.dashboard' => 'nav-dashboard', 'admin.users.index' => 'nav-user-management', 'admin.activations' => 'nav-activations'] as $route => $id) {
            $html = $this->get(route($route))->assertOk()->getContent();
            $this->assertSame(1, preg_match_all('/aria-current="page"\s+class/', $html), $route.' should highlight exactly one menu item');
            $this->assertMatchesRegularExpression('/id="'.$id.'"\s+aria-current="page"/', $html, $route);
        }
        // The User Management menu item now opens the Users page, not the dashboard.
        $this->assertMatchesRegularExpression('#href="'.preg_quote(route('admin.users.index'), '#').'" id="nav-user-management"#', $html);
    }

    public function test_hr_admin_directory_is_the_users_page_with_payslip_upload(): void
    {
        $this->actingAs($this->admin('HR Admin'), 'admin');
        $html = $this->get(route('admin.users.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="nav-employees"\s+aria-current="page"/', $html);
        $this->assertStringContainsString('id="uploadPayslipModal"', $html);
        $this->assertStringContainsString('name="redirect" value="users"', $html);
        $this->assertStringNotContainsString('id="nav-activations"', $html); // Superadmin only
    }

    public function test_single_payslip_upload_returns_to_the_users_page_with_its_message(): void
    {
        Storage::fake('uploads');
        $staff = $this->staff();
        $this->actingAs($this->admin('HR Admin'), 'admin')->post('/UploadPayslips', [
            'redirect' => 'users', 'targetUserId' => (string) $staff->id, 'document_type' => 'PAYSLIP', 'period_month' => 'March', 'period_year' => '2092',
            'payslipFile' => UploadedFile::fake()->createWithContent('p.pdf', '%PDF-1.4 x'),
        ])->assertRedirectContains('/admin/users?success=');
    }

    public function test_dashboard_shows_the_result_of_a_dashboard_upload(): void
    {
        // B102: Java sent ?adminSuccess= / ?adminError= to a dashboard that read ?success= / ?error=, so the message was lost.
        $this->actingAs($this->admin('HR Admin'), 'admin')
            ->get(route('admin.dashboard', ['adminSuccess' => 'Uploaded for employee X.']))->assertOk()->assertSee('Uploaded for employee X.');
    }

    public function test_activations_page_without_registrations_says_so(): void
    {
        $this->actingAs($this->admin('Superadmin'), 'admin');
        $html = $this->get(route('admin.activations'))->assertOk()->getContent();
        $this->assertStringContainsString('Waiting for your approval', $html);
        $this->assertStringContainsString('Approved, not activated yet', $html);
    }

    public function test_admin_pages_show_the_glosev_logo_like_the_staff_side(): void
    {
        foreach (['Superadmin', 'HR Admin'] as $role) {
            $this->app['auth']->forgetGuards();
            $html = $this->actingAs($this->admin($role), 'admin')->get(route('admin.dashboard'))->assertOk()->getContent();
            $this->assertStringContainsString('id="adminBrandLogo"', $html);
            $this->assertStringContainsString('src="'.asset('assets/img/Glosev-logo.png').'"', $html);
            $this->assertStringContainsString('alt="Glosev HRMS Logo"', $html);
        }
    }

    public function test_performance_summary_has_a_bar_chart_under_the_line_chart(): void
    {
        $this->actingAs($this->admin('Superadmin'), 'admin');
        $html = $this->get('/admin/performance')->assertOk()->getContent();
        $line = strpos($html, 'id="performanceChart"');
        $bar = strpos($html, 'id="performanceBarChart"');
        $this->assertNotFalse($line);
        $this->assertNotFalse($bar);
        $this->assertGreaterThan($line, $bar, 'the bar chart sits below the line chart');
        // drawn from the same selected staff as the line chart: one bar per person, the server's period total, highest first
        $this->assertStringContainsString('renderBarChart(d.labels, selectedDatasets, d.categoryLabel, d.unit, d.periodLabel);', $html);
        $this->assertStringContainsString('total: ds.total,', $html);
        $this->assertStringContainsString("text: 'Employees'", $html);
        $this->assertStringContainsString('id="barChartTop"', $html);
    }

    public function test_each_persons_period_total_is_the_sum_of_their_line_points(): void
    {
        // The bar chart shows dataset "total"; it must be the whole period, i.e. the line chart's points added up.
        $svc = app(\App\Services\PerformanceService::class);
        $person = $this->staff(['full_name' => 'Bar Chart Person']);
        foreach (['2026-10-05' => '40.00', '2026-11-12' => '25.50', '2026-12-20' => '10.25'] as $day => $amount) {
            \Illuminate\Support\Facades\DB::table('claims')->insert(['user_id' => $person->id, 'claim_type' => 'MEAL', 'amount' => $amount,
                'remarks' => 'x', 'status' => 'APPROVED', 'purchase_date' => $day]);
        }
        $data = $svc->aggregate($svc->period('QUARTERLY', '2026-Q4', \Carbon\CarbonImmutable::parse('2026-12-22'), null), 'CLAIMS', [$person->id]);
        $this->assertCount(1, $data['datasets']);
        $this->assertEquals(75.75, $data['datasets'][0]['total']);
        $this->assertEqualsWithDelta(array_sum($data['datasets'][0]['data']), $data['datasets'][0]['total'], 0.001);
    }
}
