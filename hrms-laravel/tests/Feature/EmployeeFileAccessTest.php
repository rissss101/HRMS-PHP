<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Tests\LocalDatabaseTestCase;

class EmployeeFileAccessTest extends LocalDatabaseTestCase
{
    public function test_employee_documents_open_only_for_hr_superadmin_and_the_employee(): void
    {
        Storage::fake('uploads');
        $owner = $this->staff();
        Storage::disk('uploads')->put("Employees/{$owner->id}/IC_document.pdf", 'ic');
        Storage::disk('uploads')->put('Claim/receipt.pdf', 'receipt');

        $urls = ["/uploads/Employees/{$owner->id}/IC_document.pdf", "/Upload/Employees/{$owner->id}/IC_document.pdf",
            "/Employees/{$owner->id}/IC_document.pdf", "/uploads/{$owner->id}/IC_document.pdf",
            "/uploads/Claim/../Employees/{$owner->id}/IC_document.pdf"];

        $other = $this->staff();
        $this->actingAs($other, 'web');

        foreach ($urls as $url) {
            $this->assertContains($this->get($url)->getStatusCode(), [403, 404], $url);
        }
        $this->get($urls[0])->assertForbidden();
        $this->get('/uploads/Claim/receipt.pdf')->assertOk();

        foreach ([[$owner, 'web'], [$this->staff(['role_id' => 3]), 'web'], [$this->staff(['role_id' => 5]), 'web'],
            [$this->admin(), 'admin'], [$this->admin('Superadmin'), 'admin']] as [$who, $guard]) {
            $this->app['auth']->forgetGuards();
            $this->actingAs($who, $guard)->get($urls[0])->assertOk();
        }
    }
}
