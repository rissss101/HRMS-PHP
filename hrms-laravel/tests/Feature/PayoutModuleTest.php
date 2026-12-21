<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\LocalDatabaseTestCase;

class PayoutModuleTest extends LocalDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');
    }

    private function claim(int $userId, array $values = []): int
    {
        return DB::table('claims')->insertGetId($values + [
            'user_id' => $userId, 'claim_type' => 'MEAL', 'amount' => '25.50', 'remarks' => 'Lunch',
            'status' => 'AWAITING_PAYOUT', 'purchase_date' => today()->format('Y-m-d'),
        ]);
    }

    private function pay(User $by, array $data, array $headers = ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'])
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($by, 'web')->post(route('payouts.process'), $data, $headers);
    }

    private function slip(string $name = 'slip.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, 'BANK-SLIP');
    }

    public function test_only_finance_department_staff_may_open_payouts(): void
    {
        $this->get('/finance/payouts')->assertRedirect(route('login'));
        $denied = 'Access denied. Finance Payouts is only available to the Finance department.';

        // 2026-12-16: Finance department only (P1). Other staff, whatever their role, are refused.
        foreach ([[1, 4], [2, 4], [3, 1], [6, 6]] as [$role, $department]) {
            $this->app['auth']->forgetGuards();
            $this->actingAs($this->staff(['role_id' => $role, 'department_id' => $department]), 'web')
                ->get('/finance/payouts')->assertRedirect(route('dashboard', ['error' => $denied]));
        }
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->staff(['department_id' => 2]), 'web')->get('/finance/payouts')->assertOk()->assertSee('Finance Payout Module');

        // Admin logins never: not the page, the lists or the payout itself.
        foreach (['HR Admin', 'Superadmin'] as $role) {
            $this->app['auth']->forgetGuards();
            $admin = $this->admin($role);
            $this->actingAs($admin, 'admin')->get('/finance/payouts')->assertRedirect(route('admin.dashboard', ['error' => $denied]));
            $this->actingAs($admin, 'admin')->getJson(route('payouts.staffList'))->assertForbidden();
            $this->actingAs($admin, 'admin')->postJson(route('payouts.process'), ['staffId' => '1'])->assertForbidden();
        }
    }

    public function test_the_sidebar_shows_finance_payouts_to_finance_only(): void
    {
        $this->actingAs($this->staff(['department_id' => 2]), 'web')->get(route('dashboard'))->assertSee('id="nav-finance-payouts"', false);
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->staff(['role_id' => 2]), 'web')->get(route('dashboard'))->assertDontSee('id="nav-finance-payouts"', false);
    }

    public function test_staff_list_and_claims_json_use_the_java_keys(): void
    {
        $employee = $this->staff(['full_name' => 'Pay Me']);
        $a = $this->claim($employee->id, ['amount' => '10.00']);
        $b = $this->claim($employee->id, ['amount' => '5.25', 'claim_type' => 'MILEAGE', 'origin' => 'A', 'destination' => 'B', 'total_distance' => '10.0']);
        $this->claim($employee->id, ['status' => 'APPROVED']); // not awaiting payout

        $viewer = $this->staff(['department_id' => 2]);
        $this->app['auth']->forgetGuards();
        $list = $this->actingAs($viewer, 'web')->getJson(route('payouts.staffList'))->assertOk()->json();
        $row = collect($list)->firstWhere('userId', $employee->id);
        $this->assertSame(2, $row['claimCount']);
        $this->assertEquals(15.25, $row['totalAmount']);
        $this->assertSame('Pay Me', $row['fullName']);

        $claims = $this->getJson(route('payouts.staffClaims', ['userId' => $employee->id]))->assertOk()->json();
        $this->assertTrue($claims['success']);
        $this->assertSame([$a, $b], array_column($claims['claims'], 'id'));
        $mileage = $claims['claims'][1];
        $this->assertSame('MILEAGE', $mileage['claimType']);
        $this->assertSame('Mileage Claim', $mileage['claimTypeLabel']);
        $this->assertSame('0.65', $mileage['mileageRate']);
        $this->assertArrayHasKey('receiptUrl', $mileage);
        $this->assertArrayHasKey('tolls', $mileage);

        $this->getJson(route('payouts.staffClaims'))->assertStatus(400)->assertJson(['success' => false, 'error' => 'Missing required parameter: userId']);
        $this->getJson(route('payouts.staffClaims', ['userId' => 'x']))->assertStatus(400)->assertJson(['error' => 'Invalid userId format: x']);
        $this->getJson('/finance/payouts?action=staffList')->assertOk(); // the old address still works
    }

    public function test_payout_settles_claims_stores_the_slip_and_notifies(): void
    {
        $employee = $this->staff();
        $a = $this->claim($employee->id, ['amount' => '10.00']);
        $b = $this->claim($employee->id, ['amount' => '5.25']);
        $finance = $this->staff(['department_id' => 2]);

        // B51: nothing is paid when the page showed another total, or none
        $form = ['staffId' => (string) $employee->id, 'claimIds' => "$a,$b,$a"];
        $this->pay($finance, $form + ['receipt' => $this->slip()])->assertStatus(400)
            ->assertJson(['error' => 'The payout total is missing. Please reload the page and try again.']);
        $this->pay($finance, $form + ['shownTotal' => '15.24', 'receipt' => $this->slip()])->assertStatus(409)
            ->assertJson(['error' => 'Payout was not processed. The total has changed from RM 15.24 to RM 15.25 since this page was opened. Please reload the page and check the claims again.']);
        $this->assertSame('AWAITING_PAYOUT', DB::table('claims')->where('id', $a)->value('status'));
        $this->assertSame([], Storage::disk('uploads')->files('Payout'));

        $response = $this->pay($finance, $form + ['shownTotal' => '15.25', 'receipt' => $this->slip('Slip.PDF')])->assertOk();
        $response->assertJson(['success' => true, 'message' => 'Payout of RM 15.25 successfully processed.', 'claimCount' => 2, 'totalAmount' => 15.25]);

        $tx = DB::table('payout_transactions')->where('staff_id', $employee->id)->first();
        $this->assertSame('15.25', $tx->total_amount);
        $this->assertSame($finance->id, (int) $tx->processed_by);
        $this->assertMatchesRegularExpression('#^Payout/payout_'.$employee->id.'_\d+_[0-9a-f]{8}\.pdf$#', $tx->receipt_url);
        $this->assertTrue(Storage::disk('uploads')->exists($tx->receipt_url));
        $this->assertNotSame('BANK-SLIP', Storage::disk('uploads')->get($tx->receipt_url)); // encrypted at rest

        foreach ([$a, $b] as $id) {
            $claim = DB::table('claims')->where('id', $id)->first();
            $this->assertSame('COMPLETED', $claim->status);
            $this->assertSame((int) $tx->id, (int) $claim->payout_transaction_id);
        }
        $this->assertSame(
            'Finance has processed a payout of RM 15.25 for 2 claim(s). Ref #'.$tx->id.'.',
            DB::table('notifications')->where('user_id', $employee->id)->where('type', 'PAYOUT_PROCESSED')->value('message')
        );

        $this->getJson(route('payouts.transactionClaims', ['transactionId' => $tx->id]))->assertOk()->assertJsonCount(2, 'claims');
        $this->getJson(route('payouts.recentTransactions'))->assertOk()->assertJsonPath('0.id', $tx->id)->assertJsonPath('0.claimCount', 2);
    }

    public function test_payout_rejects_bad_input_with_the_java_messages(): void
    {
        $employee = $this->staff();
        $claimId = $this->claim($employee->id);
        $by = $this->staff(['department_id' => 2]);

        $this->pay($by, ['claimIds' => (string) $claimId, 'receipt' => $this->slip()])->assertStatus(400)->assertJson(['error' => 'Staff ID is required.']);
        $this->pay($by, ['staffId' => 'x', 'claimIds' => (string) $claimId, 'receipt' => $this->slip()])->assertStatus(400)->assertJson(['error' => 'Invalid staff ID.']);
        $this->pay($by, ['staffId' => (string) $employee->id, 'claimIds' => 'a,b', 'receipt' => $this->slip()])->assertStatus(400)
            ->assertJson(['error' => 'At least one claim must be selected for payout.']);
        $this->pay($by, ['staffId' => (string) $employee->id, 'claimIds' => (string) $claimId])->assertStatus(400)
            ->assertJson(['error' => 'Proof of payment receipt file is mandatory.']);
        $this->pay($by, ['staffId' => (string) $employee->id, 'claimIds' => (string) $claimId, 'receipt' => $this->slip('slip.exe')])->assertStatus(400)
            ->assertJson(['error' => 'Only PDF, PNG, JPG, or WEBP receipts are permitted.']);
        $this->pay($by, ['action' => 'other', 'staffId' => (string) $employee->id])->assertStatus(400)->assertJson(['error' => 'Unknown action: other']);

        // A form post without the AJAX headers goes back to the page with the message.
        $this->pay($by, ['claimIds' => (string) $claimId], [])
            ->assertRedirect(route('payouts.index', ['error' => 'Staff ID is required.']));
        $this->assertSame('AWAITING_PAYOUT', DB::table('claims')->where('id', $claimId)->value('status'));
    }

    public function test_a_failed_payout_changes_nothing_and_removes_the_slip(): void
    {
        $employee = $this->staff();
        $other = $this->staff();
        $mine = $this->claim($employee->id);
        $theirs = $this->claim($other->id);
        $done = $this->claim($employee->id, ['status' => 'COMPLETED']);
        $by = $this->staff(['department_id' => 2]);

        $this->pay($by, ['shownTotal' => '1', 'staffId' => (string) $employee->id, 'claimIds' => "$mine,$theirs", 'receipt' => $this->slip()])->assertStatus(500)
            ->assertJson(['error' => 'Payout was not processed. One or more selected claims are no longer awaiting payout. Please reload the page and try again.']);
        $this->pay($by, ['shownTotal' => '1', 'staffId' => (string) $employee->id, 'claimIds' => "$mine,$done", 'receipt' => $this->slip()])->assertStatus(500)
            ->assertJson(['error' => 'Payout was not processed. One or more selected claims are no longer awaiting payout. Please reload the page and try again.']);
        $this->pay($by, ['shownTotal' => '1', 'staffId' => (string) $employee->id, 'claimIds' => "$mine,99999999", 'receipt' => $this->slip()])->assertStatus(500)
            ->assertJson(['error' => 'Payout was not processed. One or more selected claims are no longer awaiting payout. Please reload the page and try again.']);

        $this->assertSame('AWAITING_PAYOUT', DB::table('claims')->where('id', $mine)->value('status'));
        $this->assertSame(0, DB::table('payout_transactions')->where('staff_id', $employee->id)->count());
        $this->assertSame([], Storage::disk('uploads')->files('Payout'));
    }

    public function test_page_escapes_names(): void
    {
        $employee = $this->staff(['full_name' => '<img src=x onerror=alert(1)>']);
        $this->claim($employee->id);

        $this->app['auth']->forgetGuards();
        $html = $this->actingAs($this->staff(['department_id' => 2]), 'web')->get('/finance/payouts')->assertOk()->getContent();
        $this->assertStringNotContainsString('<img src=x onerror=alert(1)>', $html);
    }
}
