<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\LocalDatabaseTestCase;

/** P6: who may open an uploaded file. */
class FileOwnershipTest extends LocalDatabaseTestCase
{
    private User $boss;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');
        $ceo = $this->staff(['role_id' => 6]);
        $this->boss = $this->staff(['role_id' => 2, 'manager_id' => $ceo->id]);
        $this->owner = $this->staff(['manager_id' => $this->boss->id]);
    }

    private function open(Authenticatable $who, string $path): int
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($who, $who instanceof User ? 'web' : 'admin')->get('/Upload/'.$path)->getStatusCode();
    }

    private function file(string $path): string
    {
        Storage::disk('uploads')->put($path, 'x');

        return $path;
    }

    public function test_a_payslip_opens_for_its_employee_and_the_hr_admin_only(): void
    {
        $path = $this->file("Payroll/{$this->owner->id}_PAYSLIP_March_2090.pdf");
        DB::table('payroll_documents')->insert(['user_id' => $this->owner->id, 'document_type' => 'PAYSLIP', 'period_month' => 'March', 'period_year' => 2090, 'file_path' => $path]);

        foreach ([$this->owner, $this->admin('HR Admin')] as $who) {
            $this->assertSame(200, $this->open($who, $path));
        }
        foreach ([$this->staff(), $this->boss, $this->staff(['role_id' => 6]), $this->staff(['role_id' => 3, 'department_id' => 1]),
            $this->staff(['department_id' => 2]), $this->admin('Superadmin')] as $who) {
            $this->assertSame(403, $this->open($who, $path));
        }
    }

    public function test_a_receipt_opens_for_the_claimant_the_approver_and_finance_once_approved(): void
    {
        $path = $this->file('Claim/r_1.pdf');
        $claim = DB::table('claims')->insertGetId(['user_id' => $this->owner->id, 'claim_type' => 'MEAL', 'amount' => 5, 'remarks' => 'x',
            'status' => 'PENDING_SV', 'purchase_date' => today()->format('Y-m-d'), 'receipt_url' => $path]);
        $finance = $this->staff(['department_id' => 2]);

        foreach ([$this->owner, $this->boss, $this->admin('Superadmin')] as $who) {
            $this->assertSame(200, $this->open($who, $path));
        }
        foreach ([$this->staff(), $this->staff(['role_id' => 2]), $finance, $this->admin('HR Admin')] as $who) {
            $this->assertSame(403, $this->open($who, $path));
        }

        DB::table('claims')->where('id', $claim)->update(['status' => 'AWAITING_PAYOUT']);
        $this->assertSame(200, $this->open($finance, $path));
        // "_" in a name is a plain character, and a file no claim points to opens for nobody
        $this->assertSame(403, $this->open($this->owner, $this->file('Claim/rX1.pdf')));
    }

    public function test_an_mc_slip_opens_for_the_applicant_and_whoever_decides_it(): void
    {
        $top = $this->staff(['role_id' => 6]);
        foreach ([[$this->owner, 'Leave/mc_a.pdf'], [$top, 'Leave/mc_b.pdf']] as [$who, $path]) {
            DB::table('leave_requests')->insert(['user_id' => $who->id, 'leave_type' => 'MC', 'start_date' => '2090-01-03', 'end_date' => '2090-01-03',
                'total_days' => 1, 'status' => 'PENDING', 'mc_slip_url' => $this->file($path)]);
        }

        $this->assertSame([200, 200, 403, 403], [$this->open($this->owner, 'Leave/mc_a.pdf'), $this->open($this->boss, 'Leave/mc_a.pdf'),
            $this->open($this->staff(), 'Leave/mc_a.pdf'), $this->open($this->admin('HR Admin'), 'Leave/mc_a.pdf')]);
        // HR decides for the CEO
        $this->assertSame([200, 403], [$this->open($this->admin('HR Admin'), 'Leave/mc_b.pdf'), $this->open($this->boss, 'Leave/mc_b.pdf')]);
    }

    public function test_a_payout_slip_opens_for_finance_and_the_employee_who_was_paid(): void
    {
        $finance = $this->staff(['department_id' => 2]);
        $path = $this->file('Payout/p.pdf');
        DB::table('payout_transactions')->insert(['staff_id' => $this->owner->id, 'total_amount' => 5, 'receipt_url' => $path, 'processed_by' => $finance->id]);

        $this->assertSame([200, 200, 403, 403], [$this->open($this->owner, $path), $this->open($finance, $path), $this->open($this->staff(), $path), $this->open($this->boss, $path)]);
    }

    public function test_the_team_page_links_only_documents_the_viewer_may_open(): void
    {
        DB::table('claims')->insert(['user_id' => $this->owner->id, 'claim_type' => 'MEAL', 'amount' => 5, 'remarks' => 'x', 'status' => 'PENDING_SV',
            'purchase_date' => today()->format('Y-m-d'), 'receipt_url' => 'Claim/team_link.pdf']);

        foreach ([[$this->boss, true], [$this->staff(['role_id' => 6]), false], [$this->admin('HR Admin'), false], [$this->admin('Superadmin'), true]] as [$who, $linked]) {
            $this->app['auth']->forgetGuards();
            $html = $this->actingAs($who, $who instanceof User ? 'web' : 'admin')->get('/team')->assertOk()->getContent();
            $this->assertSame($linked, str_contains($html, 'Claim/team_link.pdf'));
        }
    }
}
