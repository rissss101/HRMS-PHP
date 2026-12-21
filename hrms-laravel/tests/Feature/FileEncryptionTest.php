<?php

namespace Tests\Feature;

use App\Services\FileVault;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\LocalDatabaseTestCase;

class FileEncryptionTest extends LocalDatabaseTestCase
{
    public function test_protected_uploads_are_encrypted_on_disk_and_open_for_logged_in_users(): void
    {
        Storage::fake('uploads');
        $vault = app(FileVault::class);

        $this->assertTrue($vault->store(UploadedFile::fake()->createWithContent('ic.txt', 'SECRET-IC-CONTENT'), 'Employees/7', 'IC_document.txt'));
        $this->assertTrue($vault->store(UploadedFile::fake()->createWithContent('logo.txt', 'PUBLIC-LOGO'), 'Media', 'logo.txt'));

        $stored = Storage::disk('uploads')->get('Employees/7/IC_document.txt');
        $this->assertStringStartsWith(FileVault::MAGIC, $stored);
        $this->assertStringNotContainsString('SECRET-IC-CONTENT', $stored);
        $this->assertSame('PUBLIC-LOGO', Storage::disk('uploads')->get('Media/logo.txt'));

        $this->get('/Upload/Employees/7/IC_document.txt')->assertRedirect();

        $response = $this->actingAs($this->staff(['role_id' => 3]))->get('/Upload/Employees/7/IC_document.txt');
        $response->assertOk();
        $this->assertSame('SECRET-IC-CONTENT', $response->getContent());
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_old_plain_files_still_open_and_the_command_encrypts_them_once(): void
    {
        Storage::fake('uploads');
        Storage::disk('uploads')->put('Leave/old_slip.txt', 'OLD-PLAIN-SLIP');

        $owner = $this->staff();
        \Illuminate\Support\Facades\DB::table('leave_requests')->insert(['user_id' => $owner->id, 'leave_type' => 'MC', 'start_date' => '2090-01-03',
            'end_date' => '2090-01-03', 'total_days' => 1, 'status' => 'PENDING', 'mc_slip_url' => 'Leave/old_slip.txt']);

        $this->actingAs($owner)->get('/Upload/Leave/old_slip.txt')->assertOk();

        $this->artisan('hrms:encrypt-files', ['--no-backup' => true])->assertSuccessful();
        $this->assertStringStartsWith(FileVault::MAGIC, Storage::disk('uploads')->get('Leave/old_slip.txt'));

        $this->artisan('hrms:encrypt-files', ['--no-backup' => true])->expectsOutputToContain('0 file(s) to encrypt, 1 already')->assertSuccessful();
        $this->actingAs($owner)->get('/Upload/Leave/old_slip.txt')->assertOk();
    }
}
