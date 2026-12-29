<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ReminderService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\LocalDatabaseTestCase;

class ProfileModuleTest extends LocalDatabaseTestCase
{
    private function row(string $table, User $user): ?object
    {
        return DB::table($table)->where('user_id', $user->id)->orderByDesc('id')->first();
    }

    private function onboardingForm(array $overrides = []): array
    {
        return $overrides + [
            'action' => 'complete', 'bankName' => 'OTHER', 'customBankName' => ' My Bank ',
            'accountNumber' => '1234567890', 'bankAccountHolderName' => 'Php Unit',
            'emergencyContactName' => 'Kin', 'emergencyContactPhone' => '012-3456789',
            'emergencyContactRelation' => 'Parent', 'kwspNumber' => '', 'socsoNumber' => ' 123456789012 ', 'taxNumber' => '',
            'ic_file' => UploadedFile::fake()->create('My IC.PDF', 20),
            'cv_file' => UploadedFile::fake()->create('cv.html', 20),
            'model_name' => ['Laptop', '  '], 'serial_number' => ['SN1', 'SN2'], 'remark' => ['', 'x'],
        ];
    }

    public function test_guests_are_sent_to_login_with_the_java_message(): void
    {
        $this->get('/profile')->assertRedirect(route('login', ['error' => 'Session expired. Please log in.']));
    }

    public function test_profile_and_onboarding_redirect_by_onboarding_state(): void
    {
        $new = $this->staff(['is_onboarded' => 0, 'full_name' => 'Aina Binti Test']);
        $this->actingAs($new)->get('/Profile')->assertRedirect(route('onboarding.show'));
        $this->actingAs($new)->get('/onboarding/onboarding.jsp?error=MissingCustomBank')->assertOk()
            ->assertSee('Welcome, Aina!')->assertSee('Please specify your custom bank name.')->assertSee('onboardingLogout');

        $this->actingAs($this->staff())->get('/onboarding')->assertRedirect(route('dashboard'));
    }

    /** New on request (2026-12-29): the user manual on My Profile. */
    public function test_profile_links_the_user_manual_when_it_is_on_the_server(): void
    {
        Storage::fake('uploads');
        $user = $this->staff();

        $this->actingAs($user)->get('/profile')->assertOk()->assertDontSee('userManualCard');

        Storage::disk('uploads')->put('Media/Glosev HRMS User Manual.pdf', '%PDF-1.7 '.str_repeat('x', 2 * 1048576));
        $url = '/Upload/Media/Glosev%20HRMS%20User%20Manual.pdf';
        $this->actingAs($user)->get('/profile')->assertOk()
            ->assertSee('userManualCard')->assertSee('User Manual')->assertSee('PDF, 2.0 MB.')
            ->assertSee(url($url), false)->assertSee('download="Glosev HRMS User Manual.pdf"', false);

        $file = $this->actingAs($user)->get($url)->assertOk();
        $this->assertSame('application/pdf', $file->headers->get('Content-Type'));
        $this->assertStringStartsWith('inline', (string) $file->headers->get('Content-Disposition'));

        auth('web')->logout();
        $this->get($url)->assertRedirect(); // signed-out visitors go to the login page
    }

    public function test_onboarding_saves_details_files_documents_and_assets(): void
    {
        Storage::fake('uploads');
        $user = $this->staff(['is_onboarded' => 0]);

        $this->actingAs($user)->post('/onboarding', $this->onboardingForm())
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('message', 'Welcome to Glosev HRMS! Your profile setup is complete.');

        $saved = User::find($user->id);
        $this->assertSame(['My Bank', '1234567890', null, '123456789012', 1], [
            $saved->bank_name, $saved->account_number, $saved->kwsp_number, $saved->socso_number, (int) $saved->is_onboarded,
        ]);
        Storage::disk('uploads')->assertExists("Employees/{$user->id}/IC_document.pdf");
        Storage::disk('uploads')->assertExists("Employees/{$user->id}/CV_document.html");
        $this->assertSame(
            ["/Upload/Employees/{$user->id}/IC_document.pdf", "/Upload/Employees/{$user->id}/CV_document.html"],
            DB::table('user_documents')->where('user_id', $user->id)->orderBy('id')->pluck('file_path')->all(),
        );
        $this->assertSame(['Laptop'], DB::table('assets_handover')->where('user_id', $user->id)->pluck('model_name')->all());
    }

    public function test_onboarding_validation_and_replay(): void
    {
        Storage::fake('uploads');
        $user = $this->staff(['is_onboarded' => 0]);

        $this->actingAs($user)->post('/onboarding', $this->onboardingForm(['customBankName' => ' ']))
            ->assertSessionHas('error', 'MissingCustomBank');
        $this->actingAs($user)->post('/onboarding', $this->onboardingForm(['emergencyContactName' => '']))
            ->assertSessionHas('error', 'All required fields must be filled in.');
        $this->actingAs($user)->post('/onboarding', array_diff_key($this->onboardingForm(), ['cv_file' => 1]))
            ->assertSessionHas('error', 'Both IC / Passport and CV documents are mandatory.');
        $this->actingAs($user)->post('/onboarding', $this->onboardingForm(['cv_file' => UploadedFile::fake()->create('cv.pdf', 10241)]))
            ->assertSessionHas('error', 'Failed to save onboarding data. Please try again.');

        // S8: an onboarded user cannot run it again
        $done = $this->staff(['bank_name' => 'Kept Bank']);
        $this->actingAs($done)->post('/onboarding', $this->onboardingForm())->assertRedirect(route('dashboard'));
        $this->assertSame('Kept Bank', DB::table('users')->find($done->id)->bank_name);
        $this->assertNull($this->row('user_documents', $done));
    }

    public function test_profile_page_shows_data_escaped_and_masked(): void
    {
        $user = $this->staff([
            'full_name' => '<b>Evil</b>', 'bank_name' => 'CIMB Bank', 'account_number' => '7012345678',
            'bank_account_holder_name' => "O'Neil",
        ]);
        DB::table('assets_handover')->insert(['user_id' => $user->id, 'model_name' => 'Monitor<x>', 'serial_number' => '']);
        DB::table('notifications')->insert(['user_id' => $user->id, 'type' => 'GENERAL', 'title' => 'Hi <i>', 'message' => 'm']);

        $this->actingAs($user)->get('/profile?error=InvalidBankAccountFormat')->assertOk()
            ->assertSee('Invalid format: Account number must contain only numbers (10-16 digits).')
            ->assertDontSee('<b>Evil</b>', false)->assertDontSee('Monitor<x>', false)->assertDontSee('Hi <i>', false)
            ->assertSee('••••5678')
            ->assertSee('<option value="CIMB Bank" selected>', false)
            ->assertSee(route('profile.contact.update'), false);
    }

    public function test_add_asset(): void
    {
        $user = $this->staff();

        $this->actingAs($user)->post('/profile/assets', ['model_name' => ' '])
            ->assertSessionHas('error', 'Asset Model Name / Type is required.');
        $this->actingAs($user)->post('/profile/assets', ['model_name' => ' Mouse '])
            ->assertSessionHas('message', 'Company asset registered successfully.');
        $this->assertSame('Mouse', $this->row('assets_handover', $user)->model_name);
        // B21: the popup form posts to the same action as the inline form
        $this->actingAs($user)->get('/profile')->assertSee('action="'.route('profile.assets.store').'" method="POST" id="addAssetForm"', false);
    }

    public function test_statutory_entry_locks_and_changes_become_requests(): void
    {
        $user = $this->staff();

        $this->actingAs($user)->post('/profile/statutory', ['kwspNumber' => ' 123456789 '])
            ->assertSessionHas('message', 'Statutory information saved and locked successfully.');
        $this->assertSame('123456789', User::find($user->id)->kwsp_number);

        $this->actingAs($user->fresh())->post('/profile/statutory', ['kwspNumber' => '999999999'])->assertSessionHas('error');
        $this->assertSame('123456789', User::find($user->id)->kwsp_number);

        $this->actingAs($user)->post('/profile/statutory/request', ['justification' => ' '])
            ->assertSessionHas('error', 'A justification is required for statutory change requests.');
        $this->actingAs($user)->post('/profile/statutory/request', ['kwspNumber' => '999999999', 'justification' => 'typo'])
            ->assertSessionHas('message');
        $this->assertSame('PENDING', $this->row('statutory_change_requests', $user)->status);
        $this->actingAs($user->fresh())->get('/profile')->assertSee('typo');
    }

    public function test_account_numbers_must_be_10_to_16_digits_everywhere(): void
    {
        $user = $this->staff(['bank_name' => 'CIMB Bank', 'account_number' => '7012345678', 'bank_account_holder_name' => 'Me']);
        $bank = fn (string $number) => ['bankName' => 'RHB Bank', 'bankAccountNumber' => $number, 'bankAccountHolderName' => 'Me'];

        foreach (['123456789', '12345678901234567', '1234 5678 9012'] as $bad) {
            $this->actingAs($user)->post('/profile/bank', $bank($bad))->assertSessionHas('error', 'InvalidBankAccountFormat');
        }
        $this->actingAs($user)->post('/profile/bank', $bank('1234567890'))->assertSessionHas('message');
        $this->actingAs($user)->post('/profile/bank/cancel');
        $this->actingAs($user)->post('/profile/bank', $bank('1234567890123456'))->assertSessionHas('message');

        $new = $this->staff(['is_onboarded' => 0]);
        foreach (['123456789', '12345678901234567'] as $bad) {
            $this->actingAs($new)->post('/onboarding', $this->onboardingForm(['accountNumber' => $bad]))
                ->assertSessionHas('error', 'InvalidBankAccountFormat');
        }
        $this->assertSame(0, (int) DB::table('users')->find($new->id)->is_onboarded);
        $this->actingAs($new)->get('/onboarding?error=InvalidBankAccountFormat')->assertSee('(10-16 digits)');
        $this->assertStringContainsString('{10,16}', file_get_contents(public_path('assets/js/onboarding.js')));
    }

    public function test_financial_numbers_are_stored_encrypted(): void
    {
        $user = $this->staff(['is_onboarded' => 0]);
        $this->actingAs($user)->post('/onboarding', $this->onboardingForm(['accountNumber' => '1234567890', 'kwspNumber' => '123456789', 'taxNumber' => 'SG123456789']));
        $row = DB::table('users')->find($user->id);

        foreach (['account_number' => '1234567890', 'kwsp_number' => '123456789', 'tax_number' => 'SG123456789'] as $column => $plain) {
            $this->assertStringNotContainsString($plain, (string) $row->$column);
            $this->assertSame($plain, \Illuminate\Support\Facades\Crypt::decryptString($row->$column));
            $this->assertSame($plain, User::find($user->id)->$column);
        }

        $this->actingAs($user)->post('/profile/statutory/request', ['socsoNumber' => '123456789012', 'justification' => 'x']);
        $this->actingAs($user)->post('/profile/bank', ['bankName' => 'RHB Bank', 'bankAccountNumber' => '9876543210', 'bankAccountHolderName' => 'Me']);
        $this->assertNotSame('123456789012', DB::table('statutory_change_requests')->where('user_id', $user->id)->value('socso_number'));
        $this->assertNotSame('9876543210', DB::table('bank_change_requests')->where('user_id', $user->id)->value('account_number'));
        $this->actingAs(User::find($user->id))->get('/profile')->assertOk()->assertSee('data-raw="1234567890"', false);
    }

    public function test_pending_requests_block_a_new_one_until_cancelled(): void
    {
        $user = $this->staff(['kwsp_number' => '111', 'bank_name' => 'CIMB Bank', 'account_number' => '7012345678', 'bank_account_holder_name' => 'Me']);
        $other = $this->staff();
        $statutory = ['kwspNumber' => '222', 'justification' => 'typo'];
        $bank = ['bankName' => 'RHB Bank', 'bankAccountNumber' => '1234567890123', 'bankAccountHolderName' => 'Me'];

        $this->actingAs($user)->post('/profile/statutory/request', $statutory)->assertSessionHas('message');
        $this->actingAs($user)->post('/profile/statutory/request', $statutory)->assertSessionHas('error',
            'A statutory update request is already pending Admin review. Cancel it first if you want to submit a new one.');
        $this->assertSame(1, DB::table('statutory_change_requests')->where('user_id', $user->id)->count());
        $this->actingAs($user)->get('/profile')->assertSee(route('profile.statutory.cancel'))->assertSee('title="A statutory update request is already pending', false);

        // another user cannot cancel it
        $this->actingAs($other)->post('/profile/statutory/cancel')->assertSessionHas('error', 'There is no pending statutory update request to cancel.');
        $this->actingAs($user)->post('/profile/statutory/cancel')->assertSessionHas('message');
        $this->actingAs($user)->post('/profile/statutory/request', $statutory)->assertSessionHas('message');

        $this->actingAs($user)->post('/profile/bank', $bank)->assertSessionHas('message');
        $this->actingAs($user)->post('/profile/bank/cancel')->assertSessionHas('message');
        $this->assertSame(0, DB::table('bank_change_requests')->where('user_id', $user->id)->count());
        $this->actingAs($user)->post('/profile/bank', $bank)->assertSessionHas('message');
    }

    public function test_bank_changes_only_ever_create_one_pending_request(): void
    {
        $user = $this->staff(['bank_name' => 'CIMB Bank', 'account_number' => '7012345678', 'bank_account_holder_name' => 'Me']);
        $form = ['bankName' => 'RHB Bank', 'bankAccountNumber' => '1234567890123', 'bankAccountHolderName' => 'Me'];

        $this->actingAs($user)->post('/profile/bank', ['bankName' => 'RHB Bank'])->assertSessionHas('error');
        $this->actingAs($user)->post('/profile/bank', ['bankAccountNumber' => '12-345678'] + $form)
            ->assertSessionHas('error', 'InvalidBankAccountFormat');
        $this->actingAs($user)->post('/profile/bank', $form)->assertSessionHas('message');
        $this->actingAs($user)->post('/profile/bank', $form)
            ->assertSessionHas('error', 'An amendment request is already pending Super Admin approval. Cancel it first if you want to submit a new one.');
        $this->assertSame(1, DB::table('bank_change_requests')->where('user_id', $user->id)->count());
        $this->assertSame('CIMB Bank', DB::table('users')->find($user->id)->bank_name);
        $this->actingAs($user)->get('/profile')->assertSee('Banking Details Amendment Pending');
    }

    public function test_contact_update_keeps_blank_fields_and_guards_bank_details(): void
    {
        $user = $this->staff(['bank_name' => 'CIMB Bank', 'account_number' => '7012345678', 'bank_account_holder_name' => 'Me']);
        $form = ['phoneNumber' => ' 0199999999 ', 'address' => '', 'bankName' => 'cimb bank',
            'bankAccountNumber' => '7012345678', 'bankAccountHolderName' => 'ME'];

        $this->actingAs($user)->post('/profile/contact', $form)
            ->assertSessionHas('message', 'Profile contact details updated successfully.');
        $saved = User::find($user->id);
        $this->assertSame(['0199999999', 'Test address'], [$saved->phone_number, $saved->address]);
        $this->assertNull($this->row('bank_change_requests', $user));

        $this->actingAs($user)->post('/profile/contact', ['bankName' => 'RHB Bank'] + $form)->assertSessionHas(
            'message', 'Profile contact details updated successfully. Bank amendment request submitted for Super Admin approval.');
        $this->assertSame('CIMB Bank', DB::table('users')->find($user->id)->bank_name);
    }

    public function test_reminders_follow_the_thresholds_and_cooldowns(): void
    {
        $recent = $this->staff(['hire_date' => now()->subDays(6)->toDateString()]);
        app(ReminderService::class)->run($recent->id);
        $this->assertNull($this->row('notifications', $recent));

        $old = $this->staff(['hire_date' => now()->subDays(90)->toDateString(), 'full_name' => '<u>Old</u>']);
        app(ReminderService::class)->run($old->id);
        app(ReminderService::class)->run($old->id);
        $this->assertSame(['ASSET_REMINDER', 'STATUTORY_REMINDER'],
            DB::table('notifications')->where('user_id', $old->id)->orderBy('id')->pluck('type')->all());
        Mail::assertSentCount(2);
        Mail::assertSent(\App\Mail\HtmlNotification::class, function ($mail) use ($old) {
            $html = $mail->render();

            return $mail->hasTo($old->email) && str_contains($html, '&lt;u&gt;Old&lt;/u&gt;') && ! str_contains($html, '{{');
        });

        DB::table('notifications')->where('user_id', $old->id)->update(['last_sent_at' => now()->subDays(8)]);
        app(ReminderService::class)->run($old->id);
        $this->assertSame(2, DB::table('notifications')->where('user_id', $old->id)->where('type', 'ASSET_REMINDER')->count());
        $this->assertSame(1, DB::table('notifications')->where('user_id', $old->id)->where('type', 'STATUTORY_REMINDER')->count());
    }
}
