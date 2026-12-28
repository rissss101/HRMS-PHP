<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\LocalDatabaseTestCase;

class ClaimModuleTest extends LocalDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');
    }

    private function today(int $offsetDays = 0): string
    {
        return today()->addDays($offsetDays)->format('Y-m-d');
    }

    private function claim(User $user, array $values = []): int
    {
        return DB::table('claims')->insertGetId($values + [
            'user_id' => $user->id, 'claim_type' => 'MEAL', 'amount' => 10, 'remarks' => 'Lunch',
            'status' => 'PENDING_SV', 'purchase_date' => $this->today(),
        ]);
    }

    /** Sends a receipt with every claim that needs one, as the form does (B38); 'receipt' => null leaves it out. */
    private function submit(User $user, array $form)
    {
        return $this->actingAs($user)->post('/claims', array_filter($form + ['receipt' => $this->receipt()], fn ($v) => $v !== null));
    }

    private function receipt(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('r.pdf', 'RECEIPT')->mimeType('application/pdf');
    }

    private function edit(User $user, int $id, array $form)
    {
        return $this->actingAs($user)->post('/claims/update', $form + ['claimId' => (string) $id, 'remarks' => 'Edited', 'purchaseDate' => $this->today(), 'location' => '']);
    }

    private function lines(string $table, string $name, string $amount, int $id): array
    {
        return DB::table($table)->where('claim_id', $id)->orderBy('id')->get()->map(fn ($r) => [$r->$name, $r->$amount])->all();
    }

    /** B38 */
    public function test_a_claim_that_needs_a_receipt_is_not_saved_without_one(): void
    {
        $user = $this->staff();
        $message = 'A receipt is required for this type of claim. Please attach a PDF, PNG, or JPG file.';

        $this->submit($user, $this->meal(['receipt' => null]))->assertSessionHas('error', $message);
        $this->submit($user, $this->meal(['receipt' => UploadedFile::fake()->create('x.exe', 1, 'application/x-msdownload')]))->assertSessionHas('error', $message);

        $this->mock(\App\Services\FileVault::class)->shouldReceive('store')->andReturn(false);
        $this->submit($user, $this->meal())->assertSessionHas('error', 'Claim was not submitted because its receipt could not be saved. Please try again.');
        $this->assertSame(0, DB::table('claims')->where('user_id', $user->id)->count());
        $this->assertSame(0, DB::table('notifications')->where('user_id', $user->id)->count());

        $id = $this->claim($user);
        $this->edit($user, $id, ['claimType' => 'MEAL', 'amount' => '5'])->assertSessionHas('error', $message);
        $this->submit($user, ['claimType' => 'ACCOMMODATION', 'amount' => '9', 'remarks' => 'Hotel', 'purchaseDate' => $this->today(), 'location' => 'KL', 'receipt' => null])
            ->assertSessionHas('message');
    }

    /** B7: money approved but not yet paid counts against the RM 300. */
    public function test_a_medical_claim_awaiting_payout_counts_against_the_limit(): void
    {
        $user = $this->staff();
        $this->claim($user, ['claim_type' => 'MEDICAL', 'amount' => 280, 'status' => 'AWAITING_PAYOUT']);

        $this->submit($user, ['claimType' => 'MEDICAL', 'amount' => '20.01', 'remarks' => 'Clinic', 'purchaseDate' => $this->today()])
            ->assertSessionHas('error', 'Annual medical claim limit of RM300 exceeded. Remaining balance: RM20.00.');
        $this->actingAs($user)->get('/claims')->assertSee('RM 280.00');
    }

    /** B8 */
    public function test_an_advance_takes_no_receipt_before_it_is_approved(): void
    {
        $user = $this->staff();
        $id = $this->claim($user, ['claim_type' => 'ADVANCE', 'proposed_date' => $this->today(), 'purchase_date' => $this->today()]);
        $message = 'Receipt can only be uploaded after the cash advance has been approved.';

        $this->actingAs($user)->post('/documents/upload', ['id' => (string) $id, 'type' => 'CASH_ADV', 'documentFile' => $this->receipt()])->assertSessionHas('error', $message);
        $this->actingAs($user)->post('/claims/receipt', ['claimId' => (string) $id, 'receiptFile' => $this->receipt()])->assertSessionHas('error', $message);
        $this->assertSame(['PENDING_SV', null], [DB::table('claims')->where('id', $id)->value('status'), DB::table('claims')->where('id', $id)->value('receipt_url')]);
    }

    /** B37: the lines are edited with the claim and make up its amount. */
    public function test_editing_purchase_items_recalculates_the_amount(): void
    {
        $user = $this->staff();
        $id = $this->claim($user, ['claim_type' => 'PURCHASE', 'amount' => 15, 'receipt_url' => 'Claim/x.pdf']);
        DB::table('claim_items')->insert(['claim_id' => $id, 'item_category' => 'Others', 'item_description' => 'Pens', 'item_amount' => 15]);

        // An amount alone cannot part from the items
        $this->edit($user, $id, ['claimType' => 'PURCHASE', 'amount' => '999'])->assertSessionHas('message');
        $this->assertSame('15.00', DB::table('claims')->where('id', $id)->value('amount'));

        $this->edit($user, $id, ['claimType' => 'PURCHASE', 'amount' => '999', 'linesEdited' => '1', 'itemCategory' => ['Others', 'Office (Pantry)'],
            'itemDescription' => ['Pens', 'Tea'], 'itemAmount' => ['12', '4.20']])->assertSessionHas('message');
        $this->assertSame([['Pens', '12.00'], ['Tea', '4.20']], $this->lines('claim_items', 'item_description', 'item_amount', $id));
        $this->assertSame('16.20', DB::table('claims')->where('id', $id)->value('amount'));

        $this->edit($user, $id, ['claimType' => 'PURCHASE', 'amount' => '1', 'linesEdited' => '1'])->assertSessionHas('error', 'Please add at least one item to the Purchase claim.');
        $this->edit($user, $id, ['claimType' => 'MILEAGE', 'amount' => '1'])->assertSessionHasAll(['error']);

        // Another type keeps no items
        $this->edit($user, $id, ['claimType' => 'MEAL', 'amount' => '8', 'linesEdited' => '1'])->assertSessionHas('message');
        $this->assertSame([], $this->lines('claim_items', 'item_description', 'item_amount', $id));
        $this->assertSame('8.00', DB::table('claims')->where('id', $id)->value('amount'));
    }

    public function test_editing_mileage_tolls_recalculates_the_amount(): void
    {
        $user = $this->staff();
        $id = $this->claim($user, ['claim_type' => 'MILEAGE', 'amount' => 9.5, 'origin' => 'A', 'destination' => 'B', 'total_distance' => 10, 'trip_type' => 'ONE_WAY']);
        DB::table('claim_tolls')->insert(['claim_id' => $id, 'toll_name' => 'Plaza', 'amount' => 3]);

        $this->edit($user, $id, ['claimType' => 'MILEAGE', 'amount' => '500', 'linesEdited' => '1', 'tollName' => ['Plaza', 'Bridge'], 'tollAmount' => ['2.50', '1']])
            ->assertSessionHas('message');
        $this->assertSame([['Plaza', '2.50'], ['Bridge', '1.00']], $this->lines('claim_tolls', 'toll_name', 'amount', $id));
        $this->assertSame('10.00', DB::table('claims')->where('id', $id)->value('amount'));

        $this->edit($user, $id, ['claimType' => 'MILEAGE', 'amount' => '500', 'linesEdited' => '1'])->assertSessionHas('message');
        $this->assertSame('6.50', DB::table('claims')->where('id', $id)->value('amount'));
        $this->assertSame([], $this->lines('claim_tolls', 'toll_name', 'amount', $id));
    }

    public function test_editing_an_advance_moves_its_date_of_use(): void
    {
        $user = $this->staff();
        $id = $this->claim($user, ['claim_type' => 'ADVANCE', 'proposed_date' => $this->today(3), 'purchase_date' => $this->today(3)]);

        $this->edit($user, $id, ['claimType' => 'CASH_ADV', 'amount' => '50', 'purchaseDate' => $this->today()])->assertSessionHas('error', 'Proposed Date of Use must be in the future.');
        $this->edit($user, $id, ['claimType' => 'CASH_ADV', 'amount' => '50', 'purchaseDate' => $this->today(9)])->assertSessionHas('message');
        $row = DB::table('claims')->where('id', $id)->first();
        $this->assertSame(['ADVANCE', $this->today(9), $this->today(9)], [$row->claim_type, $row->purchase_date, $row->proposed_date]);

        $this->edit($user, $id, ['claimType' => 'MEAL', 'amount' => '50', 'purchaseDate' => ''])->assertSessionHas('error', 'Claim date is required.');
        $this->edit($user, $id, ['claimType' => 'MEAL', 'amount' => '50', 'receipt' => $this->receipt()])->assertSessionHas('message');
        $row = DB::table('claims')->where('id', $id)->first();
        $this->assertSame(['MEAL', $this->today(), null], [$row->claim_type, $row->purchase_date, $row->proposed_date]);
    }

    /** PHP keeps only the last of several fields with one name unless the name ends in []. */
    public function test_the_repeated_fields_of_the_form_are_sent_as_lists(): void
    {
        $script = file_get_contents(public_path('assets/js/claim.js'));
        foreach (['tollName', 'tollAmount', 'itemCategory', 'itemDescription', 'itemAmount'] as $name) {
            $this->assertStringContainsString("name=\"{$name}[]\"", $script);
            $this->assertStringNotContainsString("name=\"$name\"", $script);
        }
    }

    private function meal(array $extra = []): array
    {
        return $extra + ['claimType' => 'MEAL', 'amount' => '12.50', 'remarks' => '  Team lunch ', 'mealDate' => $this->today()];
    }

    private function last(User $user): ?object
    {
        return DB::table('claims')->where('user_id', $user->id)->orderByDesc('id')->first();
    }

    public function test_page_needs_login_and_onboarding_and_lists_own_claims_with_medical_totals(): void
    {
        $this->get('/claims')->assertRedirect(route('login', ['error' => 'Session expired. Please log in.']));
        $this->actingAs($this->staff(['is_onboarded' => 0]))->get('/claims')->assertRedirect(route('onboarding.show'));

        $user = $this->staff();
        $other = $this->staff();
        $this->claim($user, ['claim_type' => 'MEDICAL', 'amount' => 120.5, 'remarks' => 'Clinic <b>visit</b>']);
        $this->claim($user, ['claim_type' => 'MEDICAL', 'amount' => 50, 'status' => 'REJECTED']);
        $this->claim($other, ['remarks' => 'Not mine']);

        $this->actingAs($user)->get('/claims')->assertOk()
            ->assertSee('Claims Management')->assertSee('RM 120.50')->assertSee('RM 179.50')
            ->assertSee('Clinic &lt;b&gt;visit&lt;/b&gt;', false)->assertDontSee('<b>visit</b>', false)->assertDontSee('Not mine');
    }

    public function test_history_has_ten_rows_a_page_and_shows_every_status(): void
    {
        $user = $this->staff();
        foreach (['PENDING', 'PENDING_SV', 'PENDING_VERIFICATION', 'APPROVED', 'AWAITING_PAYOUT', 'COMPLETED', 'REJECTED', 'EXPIRED', 'INCOMPLETE'] as $status) {
            $this->claim($user, ['status' => $status, 'remarks' => "row $status"]);
        }
        $this->claim($user, ['remarks' => 'extra one']);
        $this->claim($user, ['remarks' => 'eleventh']);

        $page = $this->actingAs($user)->get('/claims');
        $page->assertOk()->assertSee('eleventh')->assertSee('Pending Verification')->assertSee('Awaiting Payout')
            ->assertSee('Paid / Completed')->assertSee('Rejected')->assertSee('Expired')->assertSee('Incomplete');
        $this->actingAs($user)->get('/claims?page=2')->assertSee('row PENDING')->assertDontSee('eleventh');
        $this->actingAs($user)->get('/claims?page=abc')->assertOk()->assertSee('eleventh');
    }

    public function test_advance_receipt_button_unlocks_on_the_proposed_date(): void
    {
        $user = $this->staff();
        $ready = $this->claim($user, ['claim_type' => 'ADVANCE', 'status' => 'APPROVED', 'proposed_date' => $this->today(-1), 'purchase_date' => $this->today(-1)]);
        $this->claim($user, ['claim_type' => 'ADVANCE', 'status' => 'APPROVED', 'proposed_date' => $this->today(5), 'purchase_date' => $this->today(5), 'remarks' => 'waiting']);

        $this->actingAs($user)->get('/claims')->assertOk()
            ->assertSee('data-id="'.$ready.'"', false)->assertSee('onclick="openUploadModal(this)"', false)
            ->assertSee('Upload Receipt ('.$this->today(5).')');
    }

    public function test_a_claim_is_saved_pending_with_its_receipt_and_notifies(): void
    {
        $user = $this->staff();

        $this->submit($user, $this->meal(['receipt' => UploadedFile::fake()->createWithContent('Lunch.PNG', 'RECEIPT-BYTES')]))
            ->assertRedirect(route('claim.index'))
            ->assertSessionHas('message', 'Claim submitted successfully and is awaiting supervisor approval.');

        $claim = $this->last($user);
        $this->assertSame(['MEAL', '12.50', 'Team lunch', 'PENDING_SV', 'ONE_WAY'], [$claim->claim_type, $claim->amount, $claim->remarks, $claim->status, $claim->trip_type]);
        $this->assertMatchesRegularExpression('#^Claim/receipt_'.$user->id.'_'.$claim->id.'_[0-9a-f]{8}\.PNG$#', $claim->receipt_url);
        $this->assertStringNotContainsString('RECEIPT-BYTES', Storage::disk('uploads')->get($claim->receipt_url));

        $note = DB::table('notifications')->where('user_id', $user->id)->where('type', 'CLAIM_SUBMITTED')->first();
        $this->assertSame(['Claim Application Submitted', 'Your MEAL claim of RM 12.50 has been submitted.'], [$note->title, $note->message]);
    }

    public function test_input_rules_and_messages(): void
    {
        $user = $this->staff();
        $cases = [
            [['claimType' => ''], 'Please select a claim type.'],
            [['claimType' => 'taxi'], 'Invalid claim type: taxi'],
            [['amount' => ''], 'Claim amount is required.'],
            [['amount' => 'abc'], 'Invalid amount value. Please enter a valid number.'],
            [['amount' => '0'], 'Claim amount must be greater than zero.'],
            [['amount' => '-3'], 'Claim amount must be greater than zero.'],
            [['remarks' => ' '], 'Remarks / purpose description is required.'],
            [['mealDate' => ''], 'Claim date is required.'],
            [['mealDate' => '2026-02-31'], 'Invalid claim date format.'],
            [['mealDate' => $this->today(-93)], 'Claims cannot be made for expenses older than 3 months.'],
        ];

        foreach ($cases as [$override, $message]) {
            $this->submit($user, $this->meal($override))->assertSessionHas('error', $message);
        }
        $this->assertSame(0, DB::table('claims')->where('user_id', $user->id)->count());

        // The title stands in for empty remarks; the date may be given under any of the old field names
        $this->submit($user, ['claimType' => 'meal', 'amount' => '5', 'title' => 'From title', 'claimDate' => $this->today(-80)])
            ->assertSessionHas('message');
        $this->assertSame('From title', $this->last($user)->remarks);
    }

    public function test_accommodation_needs_a_location_and_may_cost_nothing(): void
    {
        $user = $this->staff();
        $form = ['claimType' => 'ACCOMMODATION', 'amount' => '', 'remarks' => 'Hotel', 'purchaseDate' => $this->today(), 'location' => ''];

        $this->submit($user, $form)->assertSessionHas('error', 'Location is required for Accommodation claims.');
        $this->submit($user, ['amount' => '-1', 'location' => 'KL'] + $form)->assertSessionHas('error', 'Claim amount cannot be negative.');
        $this->submit($user, ['location' => ' Hilton KL '] + $form)->assertSessionHas('message');

        $claim = $this->last($user);
        $this->assertSame(['0.00', 'Hilton KL'], [$claim->amount, $claim->location]);
    }

    public function test_medical_claims_stop_at_300_a_year_and_rejected_ones_do_not_count(): void
    {
        $user = $this->staff();
        $this->claim($user, ['claim_type' => 'MEDICAL', 'amount' => 250]);
        $this->claim($user, ['claim_type' => 'MEDICAL', 'amount' => 90, 'status' => 'REJECTED']);
        $form = ['claimType' => 'MC_EXPENSE', 'remarks' => 'Clinic', 'purchaseDate' => $this->today()];

        $this->submit($user, ['amount' => '50.01'] + $form)
            ->assertSessionHas('error', 'Annual medical claim limit of RM300 exceeded. Remaining balance: RM50.00.');
        $this->submit($user, ['amount' => '50'] + $form)->assertSessionHas('message');
        $this->assertSame('MEDICAL', $this->last($user)->claim_type);
        $this->submit($user, ['amount' => '0.01'] + $form)
            ->assertSessionHas('error', 'Annual medical claim limit of RM300 exceeded. Remaining balance: RM0.00.');
    }

    public function test_cash_advance_needs_a_future_date_and_takes_no_receipt_file(): void
    {
        $user = $this->staff();
        $form = ['claimType' => 'CASH_ADV', 'amount' => '500', 'remarks' => 'Trip', 'proposedDate' => $this->today(), 'advancePurpose' => 'OUTSTATION'];

        foreach (['', 'HOLIDAY'] as $purpose) { // new (28 Dec 2026)
            $this->submit($user, ['advancePurpose' => $purpose, 'proposedDate' => $this->today(7)] + $form)->assertSessionHas('error', 'Please select what the cash advance is for: Purchase or Outstation.');
        }

        $this->submit($user, $form)->assertSessionHas('error', 'Proposed Date of Use must be in the future.');
        $this->submit($user, ['proposedDate' => ''] + $form)->assertSessionHas('error', 'Proposed Date of Use is required for Cash Advance requests.');
        $this->submit($user, ['proposedDate' => 'soon'] + $form)->assertSessionHas('error', 'Invalid Proposed Date of Use format.');

        $this->submit($user, ['proposedDate' => $this->today(7), 'receipt' => UploadedFile::fake()->create('r.pdf', 5, 'application/pdf')] + $form)
            ->assertSessionHas('message', 'Cash Advance submitted. Awaiting manager approval. After use, upload your receipt within 2 weeks.');

        $claim = $this->last($user);
        $this->assertSame(['ADVANCE', 'PENDING_SV', $this->today(7), $this->today(7), null], [
            $claim->claim_type, $claim->status, $claim->purchase_date, $claim->proposed_date, $claim->receipt_url,
        ]);
        $this->assertSame(['OUTSTATION', null], [DB::table('cash_advance_settlements')->where('claim_id', $claim->id)->value('purpose'), DB::table('cash_advance_settlements')->where('claim_id', $claim->id)->value('paid_at')]);
    }

    public function test_mileage_total_is_checked_on_the_server_and_tolls_are_saved(): void
    {
        $user = $this->staff();
        $form = [
            'claimType' => 'MILEAGE', 'remarks' => '', 'origin' => 'A', 'destination' => 'B', 'tripDate' => $this->today(),
            'totalDistance' => '10.00', 'tripType' => 'one_way',
            'tollName' => ['Highway', '', ''], 'tollAmount' => ['3.50', '0.00', '2'],
        ];

        // The honest total: 10 km x 0.65 = 6.50, tolls 3.50 + 2.00 -> 12.00
        $this->submit($user, ['amount' => '12.00'] + $form)->assertSessionHas('message');
        $claim = $this->last($user);
        $this->assertSame(['12.00', 'A -> B', 'ONE_WAY', '10.00'], [$claim->amount, $claim->remarks, $claim->trip_type, $claim->total_distance]);
        $this->assertSame([['Highway', '3.50'], ['Toll Expense', '2.00']], DB::table('claim_tolls')->where('claim_id', $claim->id)->orderBy('id')->get()->map(fn ($t) => [$t->toll_name, $t->amount])->all());

        // A browser total that is too low or too high is replaced by the real one
        $this->submit($user, ['amount' => '0.10'] + $form);
        $this->assertSame('12.00', $this->last($user)->amount);
        $this->submit($user, ['amount' => '5000'] + $form);
        $this->assertSame('12.00', $this->last($user)->amount);

        // A float rounding difference of a cent is kept as the browser sent it
        $this->submit($user, ['amount' => '12.01'] + $form);
        $this->assertSame('12.01', $this->last($user)->amount);
    }

    public function test_round_trip_totals_follow_the_leg_distances(): void
    {
        $user = $this->staff();
        $breakdown = json_encode(['tripType' => 'ROUND_TRIP', 'leg1' => ['distanceKm' => 10.15], 'leg2' => ['distanceKm' => 9.9]]);
        // legs: 10.15 x 0.65 = 6.5975 -> 6.60; 9.90 x 0.65 = 6.435 -> 6.44 (half up)  => 13.04, tolls 1.00 => 14.04
        $this->submit($user, [
            'claimType' => 'MILEAGE', 'amount' => '99', 'remarks' => 'Client visit', 'origin' => 'A', 'destination' => 'B', 'tripDate' => $this->today(),
            'totalDistance' => '20.05', 'tripType' => 'ROUND_TRIP', 'tripBreakdown' => $breakdown,
            'tollName' => ['Toll'], 'tollAmount' => ['1.00'],
        ])->assertSessionHas('message');

        $claim = $this->last($user);
        $this->assertSame(['14.04', 'ROUND_TRIP', '20.05'], [$claim->amount, $claim->trip_type, $claim->total_distance]);
        $this->assertSame($breakdown, $claim->trip_breakdown);
    }

    public function test_purchase_items_are_saved_and_the_total_is_the_sum_of_the_items(): void
    {
        $user = $this->staff();
        $form = [
            'claimType' => 'PURCHASE', 'amount' => '1000', 'remarks' => '', 'title' => 'Office supplies', 'purchaseDate' => $this->today(),
            'itemCategory' => ['Office (Pantry)', 'Others', 'Others'],
            'itemDescription' => [' Coffee ', 'Pens', 'Credit'],
            'itemAmount' => ['10.50', '4.5', '-100'],
        ];

        $this->submit($user, $form)->assertSessionHas('message');
        $claim = $this->last($user);
        $this->assertSame(['PURCHASE', '15.00', 'Office supplies'], [$claim->claim_type, $claim->amount, $claim->remarks]);
        $this->assertSame(
            [['Office (Pantry)', 'Coffee', '10.50'], ['Others', 'Pens', '4.50'], ['Others', 'Credit', '0.00']],
            DB::table('claim_items')->where('claim_id', $claim->id)->orderBy('id')->get()->map(fn ($i) => [$i->item_category, $i->item_description, $i->item_amount])->all()
        );

        // An item amount that is not a number fails the whole claim and saves nothing
        $this->submit($user, ['itemAmount' => ['10', 'x', '1']] + $form)->assertSessionHas('error', 'A database error occurred. Please try again.');
        $this->assertSame(1, DB::table('claims')->where('user_id', $user->id)->count());
        // No items, no amount
        $this->submit($user, ['itemCategory' => [], 'itemDescription' => [], 'itemAmount' => []] + $form)->assertSessionHas('error', 'Claim amount must be greater than zero.');
    }

    public function test_receipt_upload_for_an_advance_waits_for_the_proposed_date(): void
    {
        $user = $this->staff();
        $early = $this->claim($user, ['claim_type' => 'ADVANCE', 'status' => 'APPROVED', 'proposed_date' => $this->today(3), 'purchase_date' => $this->today(3)]);
        $due = $this->claim($user, ['claim_type' => 'ADVANCE', 'status' => 'INCOMPLETE', 'proposed_date' => $this->today(-1), 'purchase_date' => $this->today(-1), 'performance_penalty' => 1]);
        $pdf = fn () => UploadedFile::fake()->createWithContent('slip.pdf', 'ADV-RECEIPT')->mimeType('application/pdf');

        $this->actingAs($user)->post('/documents/upload', ['id' => (string) $early, 'type' => 'CASH_ADV', 'documentFile' => $pdf()])
            ->assertRedirect(route('claim.index'))
            ->assertSessionHas('error', 'Receipt can only be uploaded on or after the Proposed Use Date ('.$this->today(3).').');

        $this->actingAs($user)->post('/documents/upload', ['id' => (string) $due, 'type' => 'CASH_ADV', 'documentFile' => UploadedFile::fake()->create('x.exe', 1, 'application/x-msdownload')])
            ->assertSessionHas('error', 'Invalid file type. Please upload a PDF, PNG, or JPG file.');

        foreach (['' => 'Actual amount used is required.', 'abc' => 'Invalid actual amount. Please enter a valid number.', '-1' => 'Actual amount used cannot be negative.'] as $typed => $message) {
            $this->actingAs($user)->post('/documents/upload', ['id' => (string) $due, 'type' => 'CASH_ADV', 'documentFile' => $pdf(), 'actualAmount' => (string) $typed])->assertSessionHas('error', $message);
        }
        $this->actingAs($user)->post('/documents/upload', ['id' => (string) $due, 'type' => 'CASH_ADV', 'documentFile' => $pdf(), 'actualAmount' => '9.50'])
            ->assertRedirect(route('claim.index'))
            ->assertSessionHas('message', 'Receipt uploaded successfully. Your cash advance has been routed for manager verification.');

        $row = DB::table('claims')->where('id', $due)->first();
        $this->assertSame(['PENDING_VERIFICATION', 0], [$row->status, (int) $row->performance_penalty]);
        $this->assertSame('9.50', DB::table('cash_advance_settlements')->where('claim_id', $due)->value('actual_amount'));
        $this->assertMatchesRegularExpression('#^Claim/receipt_'.$user->id.'_'.$due.'_[0-9a-f]{8}\.pdf$#', $row->receipt_url);

        // Somebody else's claim, and one that is already waiting, cannot take a receipt
        $stranger = $this->staff();
        $this->actingAs($stranger)->post('/documents/upload', ['id' => (string) $early, 'type' => 'CASH_ADV', 'documentFile' => $pdf()])
            ->assertSessionHas('error');
        $this->actingAs($user)->post('/documents/upload', ['id' => (string) $due, 'type' => 'CASH_ADV', 'documentFile' => $pdf(), 'actualAmount' => '9.50'])
            ->assertSessionHas('error', 'Failed to update document. Please ensure the record is currently in INCOMPLETE or APPROVED status.');
    }

    public function test_the_claim_form_receipt_action_follows_the_same_rule(): void
    {
        $user = $this->staff();
        $due = $this->claim($user, ['claim_type' => 'ADVANCE', 'status' => 'APPROVED', 'proposed_date' => $this->today(-2), 'purchase_date' => $this->today(-2)]);

        $this->actingAs($user)->post('/claims/receipt', ['claimId' => 'x'])->assertSessionHas('error', 'Invalid claim ID format.');
        $this->actingAs($user)->post('/claims/receipt', ['claimId' => (string) $due])->assertSessionHas('error', 'Please select a receipt file to upload.');
        $this->actingAs($user)->post('/claims/receipt', ['claimId' => (string) $due, 'actualAmount' => '10', 'receiptFile' => UploadedFile::fake()->createWithContent('a.pdf', 'X')->mimeType('application/pdf')])
            ->assertSessionHas('message', 'Receipt uploaded and claim marked as Completed. Awaiting final acknowledgement.');
        $this->assertSame('PENDING_VERIFICATION', DB::table('claims')->where('id', $due)->value('status'));
    }

    public function test_editing_is_for_the_owner_while_pending(): void
    {
        $user = $this->staff();
        $id = $this->claim($user);
        $edit = ['claimId' => (string) $id, 'claimType' => 'OTHERS', 'amount' => '20', 'remarks' => ' New text ', 'purchaseDate' => '', 'location' => ''];

        $this->actingAs($this->staff())->post('/claims/update', $edit)->assertForbidden();
        $this->actingAs($user)->post('/claims/update', ['claimId' => '99999999'] + $edit)->assertSessionHas('error', 'Claim record not found.');
        $this->actingAs($user)->post('/claims/update', ['remarks' => ''] + $edit)->assertSessionHas('error', 'Please fill in all required fields to edit the claim.');
        $this->actingAs($user)->post('/claims/update', ['amount' => '0'] + $edit)->assertSessionHas('error', 'Claim amount must be greater than zero.');
        $this->actingAs($user)->post('/claims/update', ['purchaseDate' => $this->today(-100)] + $edit)
            ->assertSessionHas('error', 'Claims cannot be made for expenses older than 3 months.');

        $this->actingAs($user)->post('/claims/update', $edit + ['receipt' => UploadedFile::fake()->createWithContent('new.jpg', 'NEWRECEIPT')->mimeType('image/jpeg')])
            ->assertSessionHas('message', "Claim #$id successfully updated.");
        $row = DB::table('claims')->where('id', $id)->first();
        $this->assertSame(['OTHERS', '20.00', 'New text', $this->today(), '', 'PENDING_SV'], [$row->claim_type, $row->amount, $row->remarks, $row->purchase_date, $row->location, $row->status]);
        $this->assertMatchesRegularExpression('#^Claim/[0-9a-f-]{36}\.jpg$#', $row->receipt_url);

        // The same save again still works; a decided claim cannot be edited
        $this->actingAs($user)->post('/claims/update', $edit)->assertSessionHas('message');
        DB::table('claims')->where('id', $id)->update(['status' => 'APPROVED']);
        $this->actingAs($user)->post('/claims/update', $edit)->assertSessionHas('error', 'Editing is only permitted for claims in PENDING status.');
    }

    public function test_an_edited_medical_claim_does_not_count_against_itself(): void
    {
        $user = $this->staff();
        $id = $this->claim($user, ['claim_type' => 'MEDICAL', 'amount' => 280, 'receipt_url' => 'Claim/x.pdf']);
        $edit = ['claimId' => (string) $id, 'claimType' => 'MC_EXPENSE', 'remarks' => 'Clinic', 'location' => ''];

        $this->actingAs($user)->post('/claims/update', ['amount' => '300'] + $edit)->assertSessionHas('message');
        $this->actingAs($user)->post('/claims/update', ['amount' => '300.01'] + $edit)
            ->assertSessionHas('error', 'Annual medical claim limit of RM300 exceeded. Remaining balance: RM300.00.');
        $this->assertSame('MEDICAL', DB::table('claims')->where('id', $id)->value('claim_type'));
    }

    public function test_an_admin_can_open_the_page_but_not_submit(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin, 'admin')->get('/claims')->assertOk()->assertSee('No claims submitted yet.');
        $this->actingAs($admin, 'admin')->post('/claims', $this->meal())->assertSessionHas('error', 'A database error occurred. Please try again.');
        $this->assertSame(0, DB::table('claims')->where('user_id', 0)->count());
    }
}
