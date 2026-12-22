<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\LocalDatabaseTestCase;

/**
 * Bugs found in the browser run of 21 December 2026 (B93 to B97, docs/OPEN_BUGS_AND_FIX_PLAN.md).
 * B96 and B97 are in claim.js; they were checked in Chrome.
 */
class BrowserRunFixesTest extends LocalDatabaseTestCase
{
    public function test_b93_bulk_payslip_tick_boxes_send_a_list_and_every_employee_is_saved(): void
    {
        Storage::fake('uploads');
        $this->actingAs($this->admin(), 'admin');
        $this->get('/UploadPayslips')->assertOk()->assertSee('name="selectedEmployees[]"', false);
        $this->assertStringContainsString('input[name="selectedEmployees[]"]:checked', file_get_contents(public_path('assets/js/payroll.js')));

        $a = $this->staff();
        $b = $this->staff();
        $c = $this->staff();
        $data = ['document_type' => 'payslip', 'period_month' => 'May', 'period_year' => '2091',
            'selectedEmployees' => [(string) $a->id, (string) $b->id, (string) $c->id]];
        foreach ([$a, $b, $c] as $u) {
            $data['file_'.$u->id] = UploadedFile::fake()->createWithContent('p.pdf', '%PDF-1.4 x');
        }
        $this->post('/UploadPayslips', $data)->assertRedirectContains('distributed%203');
        $this->assertSame(3, DB::table('payroll_documents')->whereIn('user_id', [$a->id, $b->id, $c->id])->where('period_year', 2091)->count());
    }

    public function test_b94_attendance_page_loads_the_pdf_library(): void
    {
        $this->actingAs($this->staff(), 'web')->get('/attendance')->assertOk()
            ->assertSee('jspdf.umd.min.js', false)->assertSee('jspdf.plugin.autotable.min.js', false)
            ->assertSee("exportPersonalPdf('Attendance')", false);
    }

    public function test_b95_flashed_message_is_shown_on_the_dashboard(): void
    {
        $this->actingAs($this->staff(), 'web')
            ->withSession(['message' => 'Welcome to Glosev HRMS! Your profile setup is complete.'])
            ->get('/dashboard')->assertOk()
            ->assertSee('Welcome to Glosev HRMS! Your profile setup is complete.')
            ->assertSee('id="dashToast"', false);
    }

    public function test_b95_address_message_still_wins_over_a_flashed_one(): void
    {
        $html = $this->actingAs($this->staff(), 'web')->withSession(['message' => 'Flashed'])
            ->get('/dashboard?error=From+address')->getContent();

        $this->assertStringContainsString('From address', $html);
        $this->assertStringNotContainsString('Flashed', $html);
    }
}
