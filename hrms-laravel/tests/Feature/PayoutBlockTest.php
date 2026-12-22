<?php

namespace Tests\Feature;

use App\Mail\HtmlNotification;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\LocalDatabaseTestCase;

/**
 * New requirement (stakeholders, 22 Dec 2026): Finance may block the payment of an approved claim. The claim becomes
 * BLOCKED (final), the remark is required, and the staff member is told why (in-app notice, e-mail, claims page).
 */
class PayoutBlockTest extends LocalDatabaseTestCase
{
    private const AJAX = ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');
    }

    private function claim(int $userId, array $values = []): int
    {
        return DB::table('claims')->insertGetId($values + [
            'user_id' => $userId, 'claim_type' => 'MEAL', 'amount' => '40.00', 'remarks' => 'Client lunch',
            'status' => 'AWAITING_PAYOUT', 'purchase_date' => today()->format('Y-m-d'),
        ]);
    }

    private function finance(): User
    {
        return $this->staff(['department_id' => 2, 'full_name' => 'Fin Officer']);
    }

    private function block(User $by, array $data)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($by, 'web')->post(route('payouts.block'), $data, self::AJAX);
    }

    public function test_finance_blocks_a_payment_with_a_remark_and_the_staff_member_is_told_why(): void
    {
        $employee = $this->staff(['full_name' => 'Claim Owner']);
        $first = $this->claim($employee->id);
        $second = $this->claim($employee->id, ['amount' => '12.50', 'claim_type' => 'OTHERS']);
        $untouched = $this->claim($employee->id, ['amount' => '7.00']);
        $finance = $this->finance();
        $reason = "Receipt does not match the amount.\nPlease contact Finance.";

        $this->block($finance, ['staffId' => (string) $employee->id, 'claimIds' => "$first,$second", 'reason' => "  $reason  "])
            ->assertOk()
            ->assertJson(['success' => true, 'message' => 'Payment blocked for 2 claims (RM 52.50). The staff member has been notified.']);

        foreach ([$first, $second] as $id) {
            $row = DB::table('claims')->where('id', $id)->first();
            $this->assertSame('BLOCKED', $row->status);
            $this->assertSame($reason, $row->block_reason);
            $this->assertSame($finance->id, (int) $row->blocked_by);
            $this->assertNotNull($row->blocked_at);
            $this->assertNull($row->payout_transaction_id);
        }
        $this->assertSame('AWAITING_PAYOUT', DB::table('claims')->where('id', $untouched)->value('status'));

        $notice = DB::table('notifications')->where('user_id', $employee->id)->where('type', 'PAYOUT_BLOCKED')->first();
        $this->assertNotNull($notice);
        $this->assertSame('Claim Payment Blocked', $notice->title);
        $this->assertStringContainsString("#$first, #$second", $notice->message);
        $this->assertStringContainsString('RM 52.50', $notice->message);
        $this->assertStringContainsString('Reason: '.$reason, $notice->message);

        Mail::assertSent(HtmlNotification::class, fn (HtmlNotification $m) => $m->hasTo($employee->email)
            && str_contains($m->subject, 'Payment Blocked')
            && str_contains($m->htmlBody, 'Receipt does not match the amount.<br />')
            && str_contains($m->htmlBody, 'will not be paid'));
    }

    public function test_the_remark_is_required(): void
    {
        $employee = $this->staff();
        $id = $this->claim($employee->id);
        $finance = $this->finance();

        foreach ([null, '', "   \n  "] as $reason) {
            $data = ['staffId' => (string) $employee->id, 'claimIds' => (string) $id] + ($reason === null ? [] : ['reason' => $reason]);
            $this->block($finance, $data)->assertStatus(422)->assertJson([
                'success' => false, 'error' => 'A remark is required to block a payment, so the staff member knows why it was not released.',
            ]);
        }
        $this->block($finance, ['staffId' => (string) $employee->id, 'claimIds' => (string) $id, 'reason' => str_repeat('x', 1001)])
            ->assertStatus(422)->assertJson(['error' => 'The remark is too long (at most 1000 characters).']);

        $this->assertSame('AWAITING_PAYOUT', DB::table('claims')->where('id', $id)->value('status'));
        $this->assertSame(0, DB::table('notifications')->where('user_id', $employee->id)->where('type', 'PAYOUT_BLOCKED')->count());
        Mail::assertNothingSent();
    }

    public function test_only_claims_awaiting_payout_of_that_staff_member_can_be_blocked(): void
    {
        $employee = $this->staff();
        $other = $this->staff();
        $finance = $this->finance();
        $mine = $this->claim($employee->id);
        $refused = 'Payment was not blocked. One or more selected claims are no longer awaiting payout. Please reload the page and try again.';

        foreach ([
            $this->claim($other->id),                              // someone else's claim
            $this->claim($employee->id, ['status' => 'COMPLETED']), // already paid
            $this->claim($employee->id, ['status' => 'APPROVED']),  // not yet awaiting payout
            $this->claim($employee->id, ['status' => 'BLOCKED', 'block_reason' => 'Earlier']), // already blocked
            999999999,                                              // not found
        ] as $bad) {
            // All or nothing: the good claim in the same request is not blocked either.
            $this->block($finance, ['staffId' => (string) $employee->id, 'claimIds' => "$mine,$bad", 'reason' => 'Check'])
                ->assertStatus(409)->assertJson(['success' => false, 'error' => $refused]);
            $this->assertSame('AWAITING_PAYOUT', DB::table('claims')->where('id', $mine)->value('status'));
        }

        $this->block($finance, ['staffId' => (string) $employee->id, 'claimIds' => '', 'reason' => 'Check'])
            ->assertStatus(400)->assertJson(['error' => 'At least one claim must be selected to block.']);
        $this->block($finance, ['staffId' => '', 'claimIds' => (string) $mine, 'reason' => 'Check'])
            ->assertStatus(400)->assertJson(['error' => 'Staff ID is required.']);
    }

    public function test_a_blocked_claim_is_final_and_is_never_paid(): void
    {
        $employee = $this->staff();
        $finance = $this->finance();
        $id = $this->claim($employee->id);
        $this->block($finance, ['staffId' => (string) $employee->id, 'claimIds' => (string) $id, 'reason' => 'Duplicate claim'])->assertOk();

        $staffList = $this->getJson(route('payouts.staffList'))->assertOk()->json();
        $this->assertNull(collect($staffList)->firstWhere('userId', $employee->id));
        $this->assertSame([], $this->getJson(route('payouts.staffClaims', ['userId' => $employee->id]))->json('claims'));

        $this->app['auth']->forgetGuards();
        $this->actingAs($finance, 'web')->post(route('payouts.process'), [
            'staffId' => (string) $employee->id, 'claimIds' => (string) $id, 'shownTotal' => '40.00',
            'receipt' => UploadedFile::fake()->createWithContent('slip.pdf', 'BANK-SLIP'),
        ], self::AJAX)->assertStatus(500)->assertJson(['success' => false]);

        $this->assertSame('BLOCKED', DB::table('claims')->where('id', $id)->value('status'));
        $this->assertSame(0, DB::table('payout_transactions')->where('staff_id', $employee->id)->count());
    }

    public function test_only_finance_may_block(): void
    {
        $employee = $this->staff();
        $id = $this->claim($employee->id);
        $data = ['staffId' => (string) $employee->id, 'claimIds' => (string) $id, 'reason' => 'No'];

        $this->post(route('payouts.block'), $data, self::AJAX)->assertUnauthorized();
        $this->block($this->staff(['role_id' => 2, 'department_id' => 4]), $data)->assertForbidden();
        $this->block($employee, $data)->assertForbidden();
        foreach (['HR Admin', 'Superadmin'] as $role) {
            $this->app['auth']->forgetGuards();
            $this->actingAs($this->admin($role), 'admin')->post(route('payouts.block'), $data, self::AJAX)->assertForbidden();
        }
        $this->assertSame('AWAITING_PAYOUT', DB::table('claims')->where('id', $id)->value('status'));
    }

    public function test_the_pages_show_the_block_and_its_remark(): void
    {
        $employee = $this->staff(['full_name' => 'Owner <b>X</b>']);
        $finance = $this->finance();
        $id = $this->claim($employee->id);
        $this->block($finance, ['staffId' => (string) $employee->id, 'claimIds' => (string) $id, 'reason' => 'Wrong <script>alert(1)</script> receipt'])->assertOk();

        // Finance: the Blocked Payments tab lists it, with the remark and who blocked it.
        $this->app['auth']->forgetGuards();
        $this->actingAs($finance, 'web')->get(route('payouts.index'))->assertOk()
            ->assertSee('id="btnOpenBlockModal"', false)
            ->assertSee('id="blockReason"', false)
            ->assertSee('Blocked Payments')
            ->assertSee('Wrong &lt;script&gt;alert(1)&lt;/script&gt; receipt', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('Fin Officer');

        // The staff member: the status and the remark on their claims page.
        $this->app['auth']->forgetGuards();
        $this->actingAs($employee, 'web')->get(route('claim.index'))->assertOk()
            ->assertSee('Payment Blocked')
            ->assertSee('data-status="blocked"', false)
            ->assertSee('data-blocked-reason="Wrong &lt;script&gt;alert(1)&lt;/script&gt; receipt"', false)
            ->assertSee('<option value="blocked">Payment Blocked</option>', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }
}
