<?php

namespace Tests\Feature;

use App\Mail\HtmlNotification;
use App\Models\Claim;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\LocalDatabaseTestCase;

// New (28 Dec 2026): Finance transfers an approved advance first; after its receipt only the difference is settled.
class CashAdvanceFlowTest extends LocalDatabaseTestCase
{
    private User $boss;

    private User $member;

    private User $finance;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');
        $this->boss = $this->staff(['role_id' => 2, 'full_name' => 'Boss Person']);
        $this->member = $this->staff(['manager_id' => $this->boss->id, 'full_name' => 'Aina Rahman']);
        $this->finance = $this->staff(['department_id' => 2, 'full_name' => 'Finance Person']);
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();
        (fn () => $this->terminatingCallbacks = [])->call($this->app); // see ClaimEmailsTest::sendOnce

        return $this->actingAs($user, 'web');
    }

    private function claim(array $values = [], ?array $settlement = null): int
    {
        $id = DB::table('claims')->insertGetId($values + [
            'user_id' => $this->member->id, 'claim_type' => $settlement === null ? 'MEAL' : 'ADVANCE', 'amount' => '50.00', 'remarks' => 'Test',
            'status' => 'AWAITING_PAYOUT', 'purchase_date' => today()->format('Y-m-d'), 'proposed_date' => $settlement === null ? null : today()->format('Y-m-d'),
        ]);
        if ($settlement !== null) {
            DB::table('cash_advance_settlements')->insert($settlement + ['claim_id' => $id, 'purpose' => 'PURCHASE']);
        }

        return $id;
    }

    /** An advance whose approved evidence shows $used of $given. */
    private function settled(string $given, string $used): int
    {
        return $this->claim(['amount' => $given, 'receipt_url' => 'Claim/r.pdf'], ['paid_at' => now()->subDays(3), 'actual_amount' => $used]);
    }

    private function row(int $id): Claim
    {
        return Claim::with('advance')->findOrFail($id);
    }

    private function decide(int $id, bool $approve = true): void
    {
        $this->as($this->boss)->post(route($approve ? 'approvals.approve' : 'approvals.reject'), ['type' => 'claim', 'requestId' => (string) $id])
            ->assertRedirectContains('success=true');
    }

    private function pay(array $ids, string $total, array $extra = [])
    {
        return $this->as($this->finance)->post(route('payouts.process'), $extra + [
            'staffId' => (string) $this->member->id, 'claimIds' => implode(',', $ids), 'shownTotal' => $total,
            'receipt' => UploadedFile::fake()->createWithContent('slip.pdf', 'BANK-SLIP'),
        ], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']);
    }

    private function repay(array $ids, string $total, array $extra = [])
    {
        return $this->pay($ids, $total, $extra + ['action' => 'recordRepayment']);
    }

    private function upload(int $id, string $used)
    {
        return $this->as($this->member)->post('/documents/upload', ['id' => (string) $id, 'type' => 'CASH_ADV', 'actualAmount' => $used,
            'documentFile' => UploadedFile::fake()->createWithContent('r.pdf', 'RECEIPT')->mimeType('application/pdf')]);
    }

    private function listed(): array
    {
        return $this->as($this->finance)->getJson(route('payouts.staffClaims', ['userId' => $this->member->id]))->assertOk()->json('claims');
    }

    private function mails(User $to, string $subject): int
    {
        return Mail::sent(HtmlNotification::class, fn ($m) => $m->hasTo($to->email) && str_starts_with($m->subject, $subject))->count();
    }

    private function lastNotice(): object
    {
        return DB::table('notifications')->where('user_id', $this->member->id)->orderByDesc('id')->first();
    }

    // ── the whole way ────────────────────────────────────────────────────────

    public function test_an_advance_is_transferred_first_and_only_the_difference_is_paid_afterwards(): void
    {
        $useDate = today()->addDays(3);
        $this->as($this->member)->post('/claims', ['claimType' => 'CASH_ADV', 'amount' => '500', 'remarks' => 'Ipoh visit',
            'advancePurpose' => 'OUTSTATION', 'proposedDate' => $useDate->format('Y-m-d')])->assertSessionHas('message');
        $id = (int) DB::table('claims')->where('user_id', $this->member->id)->value('id');
        $this->assertSame([], $this->listed(), 'not before the approval');

        $this->decide($id);
        $this->assertSame('APPROVED', $this->row($id)->status);
        [$line] = $this->listed();
        $this->assertSame(['TRANSFER', 'Outstation', 500, null], [$line['kind'], $line['purpose'], $line['payAmount'], $line['actualAmount']]);
        $this->assertSame(1, $this->mails($this->finance, "Transfer Required: Cash Advance #$id"));
        $this->as($this->member)->get('/claims')->assertSee('Waiting for Finance to transfer');

        // Finance transfers it: it is not complete, and it leaves the list
        $this->pay([$id], '500.00')->assertOk()->assertJson(['message' => 'Payout of RM 500.00 successfully processed.']);
        $claim = $this->row($id);
        $this->assertSame('APPROVED', $claim->status);
        $this->assertNull($claim->payout_transaction_id);
        $this->assertNotNull($claim->advance->paid_at);
        $this->assertSame([], $this->listed());
        $this->assertSame(1, $this->mails($this->member, "Payment Released: Cash Advance #$id"));
        $this->pay([$id], '500.00')->assertStatus(500); // never twice
        $slip = DB::table('payout_transactions')->where('id', $claim->advance->paid_transaction_id)->value('receipt_url');
        $this->as($this->member)->get('/claims')->assertSee('data-advance-receipt="'.$slip.'"', false)->assertSee('Receipt due by '.$useDate->copy()->addDays(14)->format('Y-m-d'));

        // Three days later the staff member hands in the receipt, the approver accepts it and Finance pays the rest
        $this->travelTo($useDate->copy()->setTime(9, 0));
        $this->upload($id, '620.50')->assertSessionHas('message');
        $this->assertSame('PENDING_VERIFICATION', $this->row($id)->status);
        $this->as($this->boss)->get('/approvals')->assertSee('used RM 620.50 of RM 500.00', false)->assertSee('RM 120.50');
        $this->decide($id);
        $this->assertSame('AWAITING_PAYOUT', $this->row($id)->status);
        [$line] = $this->listed();
        $this->assertSame(['DIFFERENCE', 120.5, 500, 620.5], [$line['kind'], $line['payAmount'], $line['amount'], $line['actualAmount']]);
        $this->assertStringContainsString('Finance will pay you the difference of RM 120.50', $this->lastNotice()->message);

        $this->pay([$id], '500.00')->assertStatus(409); // the full amount is never paid a second time
        $this->pay([$id], '120.50')->assertOk();
        $this->assertSame('COMPLETED', $this->row($id)->status);
        $this->assertSame(['120.50', '500.00'], DB::table('payout_transactions')->where('staff_id', $this->member->id)->orderByDesc('id')->pluck('total_amount')->all());
        $parts = fn (int $t) => $this->as($this->finance)->getJson(route('payouts.transactionClaims', ['transactionId' => $t]))->json('claims.0');
        $this->assertSame(['TRANSFER', 500], [$parts($claim->advance->paid_transaction_id)['kind'], $parts($claim->advance->paid_transaction_id)['amount']]);
        $this->assertSame(['DIFFERENCE', 120.5], [$parts($this->row($id)->payout_transaction_id)['kind'], $parts($this->row($id)->payout_transaction_id)['amount']]);
    }

    public function test_using_exactly_the_advance_closes_it_without_finance(): void
    {
        $id = $this->claim(['status' => 'PENDING_VERIFICATION', 'amount' => '300.00', 'receipt_url' => 'Claim/r.pdf'], ['paid_at' => now(), 'actual_amount' => '300.00']);
        $this->decide($id);

        $this->assertSame('COMPLETED', $this->row($id)->status);
        $this->assertSame([], $this->listed());
        $this->assertSame(1, $this->mails($this->member, "Cash Advance Settled: #$id"));
        $this->assertSame(0, $this->mails($this->finance, 'Payout Required'));
        $this->assertSame(0, $this->mails($this->finance, 'Balance to Recover'));
    }

    public function test_the_bulk_approval_settles_evidence_the_same_way(): void
    {
        $id = $this->claim(['status' => 'PENDING_VERIFICATION', 'amount' => '300.00', 'receipt_url' => 'Claim/r.pdf'], ['paid_at' => now(), 'actual_amount' => '250.00']);
        $this->as($this->boss)->post(route('approvals.bulk'), ['action' => 'bulkApprove', 'type' => 'claim', 'selectedIds' => [(string) $id]])->assertRedirect();

        $this->assertTrue($this->row($id)->isBalanceOwed());
    }

    // ── a balance the staff member owes ──────────────────────────────────────

    public function test_a_balance_stays_in_the_list_and_is_deducted_from_the_next_claims(): void
    {
        $id = $this->claim(['status' => 'PENDING_VERIFICATION', 'amount' => '500.00', 'receipt_url' => 'Claim/r.pdf'], ['paid_at' => now(), 'actual_amount' => '420.00']);
        $this->decide($id);
        $this->assertSame(1, $this->mails($this->finance, "Balance to Recover: Cash Advance #$id"));
        $this->assertStringContainsString('The balance of RM 80.00 will be deducted from your next approved claims', $this->lastNotice()->message);
        $this->as($this->member)->get('/claims')->assertSee('Balance to Return')->assertSee('You return RM 80.00');
        $this->as($this->finance)->get('/finance/payouts')->assertSee('−RM 80.00')->assertSee('owes the company');

        // alone it cannot be "paid"
        $this->pay([$id], '-80.00')->assertStatus(400);
        $this->assertSame('AWAITING_PAYOUT', $this->row($id)->status);

        // smaller claims wait: the total is still below zero
        $small = $this->claim(['amount' => '30.00']);
        $this->pay([$small, $id], '-50.00')->assertStatus(400);
        // leaving the balance out is refused, whatever the page sends
        $this->pay([$small], '30.00')->assertStatus(409)->assertJsonPath('error', fn ($e) => str_contains($e, "Cash Advance #$id has a balance of RM 80.00 to return"));
        $this->assertSame('AWAITING_PAYOUT', $this->row($small)->status);

        $next = $this->claim(['amount' => '200.00']);
        $this->pay([$small, $next, $id], '150.00')->assertOk();
        foreach ([$small, $next, $id] as $claim) {
            $this->assertSame('COMPLETED', $this->row($claim)->status);
        }
        $this->assertSame('150.00', DB::table('payout_transactions')->where('staff_id', $this->member->id)->sole()->total_amount);
        $this->assertStringContainsString('payout of RM 150.00 for 3 claim(s), after deducting your cash advance balance of RM 80.00', $this->lastNotice()->message);
    }

    public function test_finance_records_a_repayment_with_proof(): void
    {
        $id = $this->settled('500.00', '420.00');

        $this->repay([$id], '-80.00', ['receipt' => null])->assertStatus(400)->assertJson(['error' => 'Proof of the repayment is mandatory.']);
        $this->repay([$id], '80.00')->assertStatus(400);
        $this->repay([$id], '-70.00')->assertStatus(409);
        $this->assertSame([], Storage::disk('uploads')->allFiles(), 'no proof is kept of a refused repayment');

        $this->repay([$id], '-80.00')->assertOk()->assertJson(['message' => 'Repayment of RM 80.00 successfully recorded.']);
        $this->assertSame('COMPLETED', $this->row($id)->status);
        $payment = DB::table('payout_transactions')->where('staff_id', $this->member->id)->sole();
        $this->assertSame('-80.00', $payment->total_amount);
        Storage::disk('uploads')->assertExists($payment->receipt_url);
        $this->assertSame(['Repayment Recorded', "Finance has recorded your repayment of RM 80.00 for 1 claim(s). Ref #{$payment->id}."], [$this->lastNotice()->title, $this->lastNotice()->message]);
        $this->assertSame(1, $this->mails($this->member, "Repayment Recorded: Cash Advance #$id"));
        $this->as($this->finance)->get('/finance/payouts')->assertSee('repayment received');

        // an ordinary claim is never recorded as a repayment
        $this->repay([$this->claim()], '50.00')->assertStatus(400);
    }

    public function test_claims_that_cover_the_balance_exactly_are_settled_without_a_slip(): void
    {
        $debt = $this->settled('500.00', '420.00');
        $claim = $this->claim(['amount' => '80.00']);

        $this->pay([$claim, $debt], '0.00', ['receipt' => null])->assertOk()->assertJson(['message' => 'Claims successfully settled. No payment was needed.']);
        $this->assertSame(['COMPLETED', 'COMPLETED'], [$this->row($claim)->status, $this->row($debt)->status]);
        $this->assertSame(['0.00', ''], array_values((array) DB::table('payout_transactions')->where('staff_id', $this->member->id)->select('total_amount', 'receipt_url')->first()));
        $this->assertSame(1, $this->mails($this->member, 'Claims Settled: 2 Claims Completed'));

        // a real payment still needs its slip
        $this->pay([$this->claim()], '50.00', ['receipt' => null])->assertStatus(400)->assertJson(['error' => 'Proof of payment receipt file is mandatory.']);
    }

    public function test_a_balance_cannot_be_blocked_but_an_advance_that_was_not_transferred_can(): void
    {
        $block = fn (array $ids) => $this->as($this->finance)->post(route('payouts.block'),
            ['staffId' => (string) $this->member->id, 'claimIds' => implode(',', $ids), 'reason' => 'Not allowed'], ['Accept' => 'application/json']);
        $debt = $this->settled('500.00', '420.00');
        $block([$debt])->assertStatus(409)->assertJsonPath('error', fn ($e) => str_contains($e, 'cannot be blocked'));

        $advance = $this->claim(['status' => 'APPROVED', 'amount' => '90.00'], []);
        $extra = $this->settled('100.00', '110.00');
        $block([$advance, $extra])->assertOk()->assertJson(['totalAmount' => 100.0]);
        $this->assertSame(['BLOCKED', 'BLOCKED', 'AWAITING_PAYOUT'], [$this->row($advance)->status, $this->row($extra)->status, $this->row($debt)->status]);

        $paid = $this->claim(['status' => 'APPROVED'], ['paid_at' => now()]);
        $block([$paid])->assertStatus(409);
    }

    // ── evidence ─────────────────────────────────────────────────────────────

    public function test_evidence_that_is_not_accepted_goes_back_and_the_deadline_starts_again(): void
    {
        $id = $this->claim(['status' => 'PENDING_VERIFICATION', 'amount' => '500.00', 'receipt_url' => 'Claim/wrong.pdf', 'proposed_date' => today()->subDays(30)->format('Y-m-d')],
            ['paid_at' => now()->subDays(33), 'actual_amount' => '10.00', 'purpose' => 'OUTSTATION']);
        $this->decide($id, false);

        $claim = $this->row($id);
        $this->assertSame(['APPROVED', null, null], [$claim->status, $claim->receipt_url, $claim->advance->actual_amount]);
        $this->assertTrue($claim->evidenceDueDate()->isSameDay(today()->addDays(14)));
        $this->assertStringContainsString('Claim/wrong.pdf', DB::table('audit_logs')->where('entity_id', $id)->where('action', 'CASH_ADV_EVIDENCE_RETURNED')->value('details'));
        $this->assertSame(1, $this->mails($this->member, "Cash Advance Receipt Not Accepted: #$id"));
        $this->assertSame([], $this->listed(), 'the money was transferred already');

        $this->upload($id, '500')->assertSessionHas('message');
        $this->decide($id);
        $this->assertSame('COMPLETED', $this->row($id)->status);
    }

    public function test_the_receipt_waits_for_the_transfer_and_a_flagged_advance_can_still_be_settled(): void
    {
        $unpaid = $this->claim(['status' => 'APPROVED'], []);
        $this->upload($unpaid, '50')->assertSessionHas('error');
        $this->assertNull($this->row($unpaid)->receipt_url);

        $late = $this->claim(['status' => 'APPROVED', 'proposed_date' => today()->subDays(3)->format('Y-m-d')], ['paid_at' => now()->subDays(5)]);
        $this->artisan('hrms:cash-advance-checks')->assertSuccessful();
        $this->assertSame('INCOMPLETE', $this->row($late)->status);
        $this->upload($late, '0')->assertSessionHas('message'); // nothing was spent: everything goes back
        $this->decide($late);
        $this->assertSame('-50.00', $this->row($late)->payoutAmount());
    }

    public function test_an_admin_cannot_change_what_was_already_transferred(): void
    {
        $id = $this->claim(['status' => 'APPROVED', 'amount' => '500.00'], ['paid_at' => now()]);
        $amend = function (array $values) use ($id) {
            $this->app['auth']->forgetGuards();

            return $this->actingAs($this->admin(), 'admin')->post(route('admin.approvals.legacy'), $values + ['action' => 'amendClaim', 'claimId' => (string) $id,
                'claimType' => 'ADVANCE', 'amount' => '500.00', 'purchaseDate' => today()->format('Y-m-d'), 'remarks' => 'Fixed', 'reason' => 'Typo', 'amendmentReason' => 'Typo']);
        };

        $amend(['amount' => '400.00'])->assertSessionHas('adminError', 'The amount of a cash advance cannot be amended after Finance has transferred it.');
        $amend(['claimType' => 'MEAL'])->assertSessionHas('adminError', 'A cash advance cannot be changed into another type of claim.');
        $this->assertSame(['500.00', 'Test'], [$this->row($id)->amount, $this->row($id)->remarks]);
        $amend([])->assertSessionHas('adminSuccess');
        $this->assertSame('Fixed', $this->row($id)->remarks);
    }

    public function test_editing_a_pending_advance_changes_its_purpose_and_another_type_drops_it(): void
    {
        $id = $this->claim(['status' => 'PENDING_SV', 'proposed_date' => today()->addDays(5)->format('Y-m-d')], []);
        $edit = fn (array $values) => $this->as($this->member)->post('/claims/update', $values + ['claimId' => (string) $id, 'claimType' => 'CASH_ADV', 'amount' => '50',
            'remarks' => 'Edited', 'purchaseDate' => today()->addDays(5)->format('Y-m-d'), 'location' => ''])->assertSessionHas('message');

        $edit(['advancePurpose' => 'OUTSTATION']);
        $this->assertSame('OUTSTATION', $this->row($id)->advance->purpose);
        $edit(['claimType' => 'MEAL', 'purchaseDate' => today()->format('Y-m-d'), 'receipt' => UploadedFile::fake()->createWithContent('r.pdf', 'R')->mimeType('application/pdf')]);
        $this->assertNull($this->row($id)->advance);
    }

    public function test_only_the_owner_and_finance_open_the_transfer_slip(): void
    {
        $id = $this->claim(['status' => 'APPROVED'], []);
        $this->pay([$id], '50.00')->assertOk();
        $slip = '/Upload/'.DB::table('payout_transactions')->where('staff_id', $this->member->id)->value('receipt_url');

        $this->as($this->member)->get($slip)->assertOk();
        $this->as($this->finance)->get($slip)->assertOk();
        $this->assertNotSame(200, $this->as($this->staff())->get($slip)->status());
    }
}
