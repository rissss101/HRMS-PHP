<?php

namespace Tests\Feature;

use App\Mail\HtmlNotification;
use App\Models\User;
use App\Services\RecipientResolver;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\LocalDatabaseTestCase;

// New (23 Dec 2026): Finance is e-mailed when a claim is approved for payout, the staff member when it is paid.
class ClaimEmailsTest extends LocalDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');
    }

    private function claim(int $userId, array $values = []): int
    {
        return DB::table('claims')->insertGetId($values + [
            'user_id' => $userId, 'claim_type' => 'MILEAGE', 'amount' => '42.50', 'remarks' => 'Site visit',
            'status' => 'PENDING', 'purchase_date' => today()->format('Y-m-d'),
        ]);
    }

    private function decide(User $approver, int $claimId, bool $approve = true)
    {
        $this->app['auth']->forgetGuards();

        return $this->sendOnce($this->actingAs($approver, 'web')
            ->post(route($approve ? 'approvals.approve' : 'approvals.reject'), ['type' => 'claim', 'requestId' => (string) $claimId]));
    }

    private function pay(User $by, int $staffId, array $claimIds, string $total)
    {
        $this->app['auth']->forgetGuards();

        return $this->sendOnce($this->actingAs($by, 'web')->post(route('payouts.process'), [
            'staffId' => (string) $staffId, 'claimIds' => implode(',', $claimIds), 'shownTotal' => $total,
            'receipt' => UploadedFile::fake()->createWithContent('slip.pdf', 'BANK-SLIP'),
        ], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']));
    }

    /**
     * E-mails go out after the response (EmailService::sendLater). In a test one application handles every request and
     * keeps those callbacks, so the next request would send them again; on a server each request is a new process.
     */
    private function sendOnce($response)
    {
        (fn () => $this->terminatingCallbacks = [])->call($this->app);

        return $response;
    }

    /** E-mails to $email whose subject starts with $subject. */
    private function mailsTo(string $email, string $subject)
    {
        return Mail::sent(HtmlNotification::class, fn ($m) => $m->hasTo($email) && str_starts_with($m->subject, $subject));
    }

    /** @return array{User, User} the approver and their team member */
    private function team(string $name = 'Aina Rahman'): array
    {
        $boss = $this->staff(['role_id' => 2, 'full_name' => 'Boss Person']);

        return [$boss, $this->staff(['manager_id' => $boss->id, 'full_name' => $name])];
    }

    public function test_approval_tells_the_staff_member_and_asks_finance_to_pay(): void
    {
        [$boss, $member] = $this->team();
        $finance = $this->staff(['department_id' => 2, 'full_name' => 'Finance Person']);
        $retired = $this->staff(['department_id' => 2, 'account_status' => 'DISABLED']);
        $id = $this->claim($member->id);

        $this->decide($boss, $id);
        $this->assertSame('AWAITING_PAYOUT', DB::table('claims')->where('id', $id)->value('status'));

        $staffMail = $this->mailsTo($member->email, "Claim #$id Approved: Awaiting Payment")->sole();
        $this->assertStringContainsString('Dear <strong>Aina Rahman</strong>', $staffMail->htmlBody);
        $this->assertStringContainsString('forwarded to the Finance Department for payment', $staffMail->htmlBody);
        $this->assertStringContainsString('<strong>Claim Type:</strong> Mileage Claim', $staffMail->htmlBody);
        $this->assertStringContainsString('<strong>Amount:</strong> RM 42.50', $staffMail->htmlBody);
        $this->assertStringContainsString('/claims"', $staffMail->htmlBody);

        $financeMail = $this->mailsTo($finance->email, "Payout Required: Claim #$id for Aina Rahman")->sole();
        $this->assertFalse($financeMail->hasTo($retired->email));
        $this->assertStringContainsString('Dear <strong>Finance Team</strong>', $financeMail->htmlBody);
        $this->assertStringContainsString('<strong>Employee:</strong> Aina Rahman', $financeMail->htmlBody);
        $this->assertStringContainsString('<strong>Department:</strong> Technical', $financeMail->htmlBody);
        $this->assertStringContainsString('<strong>Amount:</strong> RM 42.50', $financeMail->htmlBody);
        $this->assertStringContainsString('/finance/payouts"', $financeMail->htmlBody);
    }

    /** Changed on request (28 Dec 2026): Finance transfers an approved advance before it is used, so it hears of it at once. */
    public function test_an_approved_advance_goes_to_finance_and_a_rejection_does_not(): void
    {
        [$boss, $member] = $this->team();
        $finance = $this->staff(['department_id' => 2]);
        $advance = $this->claim($member->id, ['claim_type' => 'ADVANCE', 'amount' => '300.00', 'status' => 'PENDING_SV', 'proposed_date' => today()->addDays(4)->format('Y-m-d')]);
        DB::table('cash_advance_settlements')->insert(['claim_id' => $advance, 'purpose' => 'OUTSTATION']);
        $rejected = $this->claim($member->id);

        $this->decide($boss, $advance);
        $this->decide($boss, $rejected, false);

        $this->assertSame('APPROVED', DB::table('claims')->where('id', $advance)->value('status'));
        $body = $this->mailsTo($member->email, "Cash Advance #$advance Approved: Receipts Required")->sole()->htmlBody;
        $this->assertStringContainsString('Within 2 weeks after the date of use, please upload your receipts', $body);
        $this->assertStringContainsString('<strong>Purpose:</strong> Outstation', $body);
        $this->assertStringContainsString('<strong>Receipts Due By:</strong> '.today()->addDays(18)->format('d M Y'), $body);
        $this->assertStringContainsString('has been rejected by your approver',
            $this->mailsTo($member->email, "Claim #$rejected Rejected")->sole()->htmlBody);
        $this->assertCount(0, $this->mailsTo($finance->email, 'Payout Required'));
        $transfer = $this->mailsTo($finance->email, "Transfer Required: Cash Advance #$advance for Aina Rahman")->sole()->htmlBody;
        $this->assertStringContainsString('<strong>Date of Use:</strong> '.today()->addDays(4)->format('d M Y'), $transfer);
        $this->assertStringContainsString('<strong>Amount:</strong> RM 300.00', $transfer);

        // An advance whose receipt came in before the actual amount was asked for is paid in full, as before.
        DB::table('claims')->where('id', $advance)->update(['status' => 'PENDING_VERIFICATION']);
        $this->decide($boss, $advance);
        $this->assertCount(1, $this->mailsTo($finance->email, "Payout Required: Claim #$advance"));
    }

    public function test_without_finance_staff_the_request_goes_to_hr(): void
    {
        DB::table('users')->where('department_id', 2)->update(['account_status' => 'DISABLED']);
        [$boss, $member] = $this->team();
        $id = $this->claim($member->id);

        $this->decide($boss, $id);

        $this->assertCount(1, $this->mailsTo(app(RecipientResolver::class)->hrEmail(), "Payout Required: Claim #$id"));
    }

    public function test_names_are_escaped(): void
    {
        [$boss, $member] = $this->team('<b>Bold</b> Name');
        $finance = $this->staff(['department_id' => 2]);
        $id = $this->claim($member->id);

        $this->decide($boss, $id);

        $body = $this->mailsTo($finance->email, 'Payout Required')->sole()->htmlBody;
        $this->assertStringContainsString('&lt;b&gt;Bold&lt;/b&gt; Name', $body);
        $this->assertStringNotContainsString('<b>Bold</b>', $body);
    }

    public function test_the_payout_tells_the_staff_member_the_claims_are_complete(): void
    {
        $member = $this->staff(['full_name' => 'Aina Rahman']);
        $finance = $this->staff(['department_id' => 2]);
        $one = $this->claim($member->id, ['status' => 'AWAITING_PAYOUT', 'amount' => '10.00']);
        $two = $this->claim($member->id, ['status' => 'AWAITING_PAYOUT', 'amount' => '5.25', 'claim_type' => 'MEAL']);
        $three = $this->claim($member->id, ['status' => 'AWAITING_PAYOUT', 'amount' => '7.00']);

        $this->pay($finance, $member->id, [$one, $two], '15.25')->assertOk();
        $ref = (int) DB::table('payout_transactions')->where('staff_id', $member->id)->value('id');

        $body = $this->mailsTo($member->email, 'Payment Released: 2 Claims Completed')->sole()->htmlBody;
        $this->assertStringContainsString('has released the payment for your approved expense claims', $body);
        $this->assertStringContainsString("<strong>Payout Reference:</strong> #$ref", $body);
        $this->assertStringContainsString("#$one - Mileage Claim: RM 10.00", $body);
        $this->assertStringContainsString("#$two - Meal Claim: RM 5.25", $body);
        $this->assertStringContainsString('<strong>Total Paid:</strong> RM 15.25', $body);
        $this->assertStringContainsString('now marked as Completed', $body);

        $this->pay($finance, $member->id, [$three], '7.00')->assertOk();
        $this->assertCount(1, $this->mailsTo($member->email, "Payment Released: Claim #$three Completed"));
    }

    public function test_a_failed_payout_sends_no_payment_e_mail(): void
    {
        $member = $this->staff();
        $finance = $this->staff(['department_id' => 2]);
        $id = $this->claim($member->id, ['status' => 'AWAITING_PAYOUT', 'amount' => '10.00']);

        $this->pay($finance, $member->id, [$id], '9.99')->assertStatus(409);

        $this->assertCount(0, $this->mailsTo($member->email, 'Payment Released'));
    }
}
