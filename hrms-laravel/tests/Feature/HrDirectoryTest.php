<?php

namespace Tests\Feature;

use App\Services\FileVault;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\LocalDatabaseTestCase;

class HrDirectoryTest extends LocalDatabaseTestCase
{
    private function hr(): \App\Models\User
    {
        return $this->staff(['role_id' => 3, 'department_id' => 1]);
    }

    public function test_only_hr_and_superadmin_may_read_other_staff(): void
    {
        $target = $this->staff();
        $urls = ['/HrDirectory', "/HrDirectory/pdf?userId={$target->id}"];

        foreach ([['role_id' => 1], ['role_id' => 2], ['role_id' => 4], ['role_id' => 6, 'department_id' => 6]] as $refused) {
            $this->app['auth']->forgetGuards();
            $this->actingAs($this->staff($refused), 'web');

            foreach ($urls as $url) {
                $this->get($url)->assertRedirect(route('dashboard', ['error' => 'Access denied. HR role required.']));
            }
            $this->getJson("/HrDirectory?action=getProfileJson&userId={$target->id}")->assertForbidden();
            $this->get("/hr/documents/view?type=ic&userId={$target->id}")->assertForbidden();
        }

        foreach ([['role_id' => 3], ['department_id' => 1], ['role_id' => 5]] as $allowed) {
            $this->app['auth']->forgetGuards();
            $this->actingAs($this->staff($allowed), 'web')->get('/HrDirectory')->assertOk()->assertSee('HR Employee Directory');
        }
    }

    public function test_guests_get_the_java_answers(): void
    {
        $this->get('/HrDirectory')->assertRedirect(route('login', ['error' => 'Unauthorized. Please log in.']));
        $this->get('/HrDirectory/profile?userId=1')->assertUnauthorized()
            ->assertJson(['success' => false, 'error' => 'Session expired. Please log in.']);
        $this->get('/hr/documents/view?type=ic&userId=1')->assertUnauthorized();
    }

    public function test_the_profile_json_has_decrypted_numbers_and_assets(): void
    {
        $target = $this->staff(['account_number' => '1234567890', 'tax_number' => 'SG123', 'hire_date' => '2020-03-05',
            'full_name' => 'Zed <b>Target</b>']);
        DB::table('assets_handover')->insert(['user_id' => $target->id, 'model_name' => 'Laptop', 'serial_number' => 'S1', 'remark' => 'ok']);
        $this->actingAs($this->hr(), 'web');

        $this->get("/HrDirectory?action=getProfileJson&userId={$target->id}")->assertOk()
            ->assertJsonPath('employee.accountNumber', '1234567890')
            ->assertJsonPath('employee.taxNumber', 'SG123')
            ->assertJsonPath('employee.hireDate', '05 Mar 2020')
            ->assertJsonPath('employee.kwspNumber', null)
            ->assertJsonPath('assets.0.modelName', 'Laptop');

        $this->get('/HrDirectory/profile')->assertStatus(400);
        $this->get('/HrDirectory/profile?userId=999999999')->assertNotFound();
        $this->get('/HrDirectory')->assertOk()->assertDontSee('<b>Target</b>', false);
    }

    public function test_the_pdf_export(): void
    {
        $target = $this->staff(['full_name' => 'Pdf Person', 'account_number' => '1234567890']);
        $this->actingAs($this->hr(), 'web');

        $response = $this->get("/HrDirectory?action=exportPdf&userId={$target->id}")->assertOk()
            ->assertDownload('Glosev_Profile_Pdf_Person.pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());

        $this->get('/HrDirectory/pdf?userId=abc')->assertRedirect(route('hr.directory', ['error' => 'Invalid employee ID.']));
        $this->get('/HrDirectory/pdf?userId=999999999')->assertRedirect(route('hr.directory', ['error' => 'Employee not found.']));
    }

    public function test_hr_can_view_an_encrypted_document_and_paths_stay_inside_uploads(): void
    {
        Storage::fake('uploads');
        $target = $this->staff();
        Storage::disk('uploads')->put("Employees/{$target->id}/IC_document.pdf", app(FileVault::class)->encrypt('%PDF-1.4 ic'));
        DB::table('user_documents')->insert(['user_id' => $target->id, 'document_type' => 'IC',
            'file_path' => "/Upload/Employees/{$target->id}/IC_document.pdf"]);
        DB::table('user_documents')->insert(['user_id' => $target->id, 'document_type' => 'CV', 'file_path' => '../../../../.env']);
        $this->actingAs($this->hr(), 'web');

        $response = $this->get("/hr/documents/view?type=ic&userId={$target->id}")->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame('%PDF-1.4 ic', $response->getContent());

        $this->get("/hr/documents/view?type=cv&userId={$target->id}")->assertNotFound()->assertSee('CV FILE UNAVAILABLE');
        $this->get("/hr/documents/view?type=<script>&userId={$target->id}")->assertNotFound()->assertDontSee('<SCRIPT>', false);
        $this->get('/hr/documents/view?type=ic')->assertStatus(400);
    }
}
