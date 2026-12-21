<?php

namespace Tests\Feature;

use App\Services\FileVault;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\LocalDatabaseTestCase;

class PayrollModuleTest extends LocalDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');
    }

    private function pdf(string $name = 'slip.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, '%PDF-1.4 payslip');
    }

    private function rows(int $userId): array
    {
        return DB::table('payroll_documents')->where('user_id', $userId)->orderBy('id')->get()->all();
    }

    public function test_hr_admin_uploads_one_document_and_a_second_upload_replaces_it(): void
    {
        $employee = $this->staff();
        $this->actingAs($this->admin(), 'admin');
        $data = ['targetUserId' => (string) $employee->id, 'document_type' => 'payslip',
            'period_month' => 'March', 'period_year' => '2090'];

        foreach ([1, 2] as $_) {
            $this->post('/UploadPayslips', $data + ['payslipFile' => $this->pdf()])
                ->assertRedirect(route('admin.payslips.index', ['message' => "Successfully uploaded PAYSLIP for employee ID #{$employee->id}."]));
        }

        $rows = $this->rows($employee->id);
        $this->assertCount(1, $rows);
        $this->assertSame("Payroll/{$employee->id}_PAYSLIP_March_2090.pdf", $rows[0]->file_path);
        $this->assertTrue(app(FileVault::class)->isEncrypted(Storage::disk('uploads')->get($rows[0]->file_path)));
    }

    public function test_bulk_upload_saves_the_ticked_rows_that_have_a_file(): void
    {
        [$a, $b] = [$this->staff(), $this->staff()];
        $this->actingAs($this->admin(), 'admin');

        $this->post('/UploadPayslips', [
            'document_type' => 'EAFORM', 'period_year' => '2090',
            'selectedEmployees' => [(string) $a->id, (string) $b->id],
            "file_{$a->id}" => $this->pdf(),
        ])->assertRedirect(route('admin.payslips.index', ['message' => 'Successfully uploaded and distributed 1 payroll document(s).']));

        $this->assertSame('Annual', $this->rows($a->id)[0]->period_month);
        $this->assertSame([], $this->rows($b->id));
    }

    public function test_messages_for_missing_input_and_the_dashboard_return(): void
    {
        $employee = $this->staff();
        $this->actingAs($this->admin(), 'admin');

        $this->post('/UploadPayslips', [])
            ->assertRedirect(route('admin.payslips.index', ['error' => 'Please select at least one employee.']));
        $this->post('/UploadPayslips', ['targetUserId' => 'x'])
            ->assertRedirect(route('admin.payslips.index', ['error' => 'Invalid recipient employee selected.']));
        $this->post('/UploadPayslips', ['targetUserId' => (string) $employee->id, 'redirect' => 'dashboard'])
            ->assertRedirect(route('admin.dashboard', ['adminError' => 'Please select a valid document file to upload.']));
        $this->post('/UploadPayslips', ['period_year' => 'abc'])
            ->assertRedirect(route('admin.payslips.index', ['error' => 'Invalid period year provided.']));
        $this->post('/UploadPayslips', ['targetUserId' => '999999999', 'payslipFile' => $this->pdf()])
            ->assertRedirect(route('admin.payslips.index', ['error' => 'Invalid recipient employee selected.']));
        $this->assertSame([], Storage::disk('uploads')->files('Payroll')); // B72: nothing is stored for nobody
    }

    /** B68: an EA form is for the year, whatever month the form sends; the next upload replaces it. */
    public function test_an_ea_form_belongs_to_the_year_not_to_a_month(): void
    {
        $employee = $this->staff();
        $this->actingAs($this->admin(), 'admin');

        foreach (['March', 'April', 'Annual'] as $month) {
            $this->post('/UploadPayslips', ['targetUserId' => (string) $employee->id, 'document_type' => 'EAFORM',
                'period_month' => $month, 'period_year' => '2090', 'payslipFile' => $this->pdf()]);
        }

        $this->assertSame(['Annual'], array_column($this->rows($employee->id), 'period_month'));
    }

    /** P9: only the admin portal's HR Admin uploads. */
    public function test_only_an_hr_admin_may_upload(): void
    {
        $this->get('/UploadPayslips')
            ->assertRedirect(route('admin.login', ['error' => 'Session required. Please log in as Admin.']));
        $this->post('/UploadPayslips', [])->assertForbidden();

        $this->actingAs($this->staff(), 'web')->get('/UploadPayslips')
            ->assertRedirect(route('dashboard', ['error' => 'Forbidden: HR Admin privileges required to access payslip uploads.']));
        $this->post('/UploadPayslips', [])->assertForbidden();

        $hrDepartment = DB::table('departments')->where('name', 'HR')->value('id');
        $this->assertNotNull($hrDepartment);

        foreach ([['department_id' => $hrDepartment], ['role_id' => 3], ['role_id' => 4], ['role_id' => 6]] as $refused) {
            $this->app['auth']->forgetGuards();
            $this->actingAs($this->staff($refused), 'web')->get('/UploadPayslips')->assertRedirectContains('/dashboard?error=');
            $this->post('/UploadPayslips', [])->assertForbidden();
        }
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin('HR Admin'), 'admin')->get('/UploadPayslips')->assertOk()->assertSee('Upload All Selected');
    }

    public function test_a_superadmin_sees_the_page_read_only_and_cannot_upload(): void
    {
        $this->actingAs($this->admin('Superadmin'), 'admin');

        $this->get('/UploadPayslips')->assertOk()
            ->assertSee('Upload disabled for Superadmin (Read-Only)')
            ->assertDontSee('id="singleUploadModal"', false);
        $this->post('/UploadPayslips', [])->assertForbidden();
    }

    public function test_staff_see_only_their_own_documents_for_the_year(): void
    {
        [$me, $other] = [$this->staff(), $this->staff()];

        foreach ([[$me, 'PAYSLIP', 'March', 2090], [$me, 'PAYSLIP', 'April', 2089], [$me, 'EAFORM', 'Annual', 2088],
            [$other, 'PAYSLIP', 'May', 2090]] as [$user, $type, $month, $year]) {
            DB::table('payroll_documents')->insert(['user_id' => $user->id, 'document_type' => $type, 'period_month' => $month,
                'period_year' => $year, 'file_path' => "Payroll/{$user->id}_{$type}_{$month}_{$year}.pdf"]);
        }

        $this->actingAs($me, 'web')->get('/Payroll?year=2090')->assertOk()
            ->assertSee('March 2090')->assertDontSee('April 2089')->assertDontSee('May 2090')
            ->assertSee('EA Form 2088')
            ->assertSee("uploads/Payroll/{$me->id}_PAYSLIP_March_2090.pdf")
            ->assertSee('<option value="2089"', false);

        $this->get('/my-payroll?year=2087')->assertOk()->assertSee('No payslips available yet.');
        $this->post('/Payroll')->assertRedirect(route('payroll.index'));
    }

    public function test_the_payroll_page_needs_a_staff_login(): void
    {
        $this->get('/Payroll')->assertRedirect(route('login', ['error' => 'Session expired. Please log in.']));
    }

    public function test_the_employee_can_download_an_uploaded_payslip(): void
    {
        $employee = $this->staff();
        $this->actingAs($this->admin(), 'admin')->post('/UploadPayslips', ['targetUserId' => (string) $employee->id,
            'period_month' => 'June', 'period_year' => '2090', 'payslipFile' => $this->pdf()]);

        $this->app['auth']->forgetGuards();
        $response = $this->actingAs($employee, 'web')->get("/uploads/Payroll/{$employee->id}_PAYSLIP_June_2090.pdf");

        $response->assertOk();
        $this->assertSame('%PDF-1.4 payslip', $response->getContent());
    }
}
