<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ApproverRules;
use Illuminate\Support\Facades\DB;
use Tests\LocalDatabaseTestCase;

/**
 * 22 December 2026, on the stakeholders' request: staff with no supervisor are decided by the CEO (the CEO's own applications
 * stay with HR Admin), and the Superadmin can change supervisors and roles on User Management → Reporting Structure.
 */
class ReportingStructureTest extends LocalDatabaseTestCase
{
    private function leave(int $userId): int
    {
        return DB::table('leave_requests')->insertGetId([
            'user_id' => $userId, 'leave_type' => 'UL', 'start_date' => '2030-03-04', 'end_date' => '2030-03-05',
            'total_days' => 2, 'status' => 'PENDING', 'remarks' => 'x',
        ]);
    }

    private function ceo(): User
    {
        $id = app(ApproverRules::class)->ceoUserId();
        $this->assertNotNull($id, 'the local database needs an active CEO');

        return User::findOrFail($id);
    }

    private function change(array $form)
    {
        return $this->post(route('admin.users.structure.update'), array_map(fn ($v) => (string) $v, $form));
    }

    // ── who decides ────────────────────────────────────────────────────────────

    public function test_staff_with_no_supervisor_are_decided_by_the_ceo(): void
    {
        $ceo = $this->ceo();
        $loner = $this->staff(['full_name' => 'No Supervisor Person', 'manager_id' => null]);
        $id = $this->leave($loner->id);

        // the CEO's queue lists it, the HR Admin queue does not
        $this->actingAs($ceo, 'web')->get('/approvals')->assertOk()->assertSee('No Supervisor Person');
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin('HR Admin'), 'admin')->get('/admin/approvals')->assertOk()->assertDontSee('No Supervisor Person');

        // HR Admin is refused, another supervisor is refused, the CEO decides
        $this->as($this->admin('HR Admin'), $id)->assertLandingContains('error=Only%20the%20CEO%20can%20approve');
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->staff(['role_id' => 2]), 'web')->post(route('approvals.approve'), ['type' => 'leave', 'requestId' => (string) $id])
            ->assertRedirectContains('error=Only%20the%20CEO');
        $this->assertSame('PENDING', DB::table('leave_requests')->where('id', $id)->value('status'));
        $this->app['auth']->forgetGuards();
        $this->actingAs($ceo, 'web')->post(route('approvals.approve'), ['type' => 'leave', 'requestId' => (string) $id])
            ->assertRedirectContains('success=true');
        $this->assertSame('APPROVED', DB::table('leave_requests')->where('id', $id)->value('status'));
    }

    public function test_the_ceos_own_applications_stay_with_hr_admin(): void
    {
        $ceoTier = $this->staff(['full_name' => 'Ceo Tier Person', 'role_id' => 4, 'manager_id' => null]);
        $id = $this->leave($ceoTier->id);

        $this->actingAs($this->admin('HR Admin'), 'admin')->get('/admin/approvals')->assertOk()->assertSee('Ceo Tier Person');
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->ceo(), 'web')->get('/approvals')->assertOk()->assertDontSee('Ceo Tier Person');
        $this->as($this->admin('HR Admin'), $id)->assertLandingContains('success=');
        $this->assertSame('APPROVED', DB::table('leave_requests')->where('id', $id)->value('status'));
    }

    private function as($hr, int $leaveId)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($hr, 'admin')->post(route('admin.approvals.legacy'),
            ['action' => 'approveCeoRequest', 'type' => 'leave', 'requestId' => (string) $leaveId]);
    }

    // ── the Reporting Structure tab ────────────────────────────────────────────

    public function test_the_tab_shows_who_reports_to_whom_and_who_decides(): void
    {
        $boss = $this->staff(['full_name' => 'Tab Boss', 'role_id' => 2]);
        $this->staff(['full_name' => 'Tab Member', 'manager_id' => $boss->id]);
        $this->staff(['full_name' => 'Tab Loner', 'manager_id' => null]);

        $this->actingAs($this->admin('Superadmin'), 'admin');
        $html = $this->get('/admin/users/structure')->assertOk()->getContent();
        $this->assertStringContainsString('id="userViewSwitch"', $html);
        $this->assertMatchesRegularExpression('/id="view-structure"[^>]*aria-current="page"/', $html);
        $this->assertMatchesRegularExpression('/id="nav-user-management"\s+aria-current="page"/', $html); // the menu item stays lit
        $this->assertStringContainsString('Tab Member', $html);
        $this->assertStringContainsString('id="reportingDialog"', $html);
        $this->assertStringContainsString('onclick="openReportingDialog(', $html);
        $this->assertMatchesRegularExpression('/data-kind="unassigned"[^>]*data-search="tab loner/', $html); // Tab Loner's requests go to the CEO
        $this->assertStringContainsString('id="structTable"', $html); // one table for every department, so the columns line up

        // the Accounts tab links to it
        $this->assertStringContainsString('href="'.route('admin.users.structure').'"', $this->get('/admin/users')->getContent());
    }

    public function test_hr_admin_sees_it_read_only_and_cannot_change_it(): void
    {
        $this->actingAs($this->admin('HR Admin'), 'admin');
        $html = $this->get('/admin/users/structure')->assertOk()->getContent();
        $this->assertStringNotContainsString('id="reportingDialog"', $html);
        $this->assertStringNotContainsString('openReportingDialog(', $html);
        $this->assertStringContainsString('Read-only', $html);

        $person = $this->staff();
        $this->change(['userId' => $person->id, 'roleId' => 1, 'managerId' => ''])->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->staff(), 'web')->get('/admin/users/structure')->assertRedirect();
    }

    public function test_superadmin_changes_a_supervisor(): void
    {
        $old = $this->staff(['full_name' => 'Old Boss', 'role_id' => 2]);
        $new = $this->staff(['full_name' => 'New Boss', 'role_id' => 2]);
        $person = $this->staff(['full_name' => 'Moving Person', 'manager_id' => $old->id]);
        $pending = $this->leave($person->id);

        $this->actingAs($this->admin('Superadmin'), 'admin');
        $this->change(['userId' => $person->id, 'roleId' => 1, 'managerId' => $new->id, 'shownManagerId' => $old->id])
            ->assertRedirect('/admin/users/structure')
            ->assertSessionHas('adminSuccess', 'Moving Person: they report to New Boss. Their requests are now decided by New Boss.');
        $this->assertSame($new->id, (int) DB::table('users')->where('id', $person->id)->value('manager_id'));

        // the waiting request moved with them
        $this->app['auth']->forgetGuards();
        $this->actingAs($new, 'web')->post(route('approvals.approve'), ['type' => 'leave', 'requestId' => (string) $pending])
            ->assertRedirectContains('success=true');

        // no supervisor: the CEO decides
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->admin('Superadmin'), 'admin');
        $this->change(['userId' => $person->id, 'roleId' => 1, 'managerId' => '', 'shownManagerId' => $new->id])
            ->assertSessionHas('adminSuccess', 'Moving Person: they have no supervisor. Their requests are now decided by '.$this->ceo()->full_name.'.');
        $this->assertNull(DB::table('users')->where('id', $person->id)->value('manager_id'));
    }

    public function test_changes_that_would_break_the_tree_are_refused(): void
    {
        $top = $this->staff(['role_id' => 2]);
        $middle = $this->staff(['manager_id' => $top->id]);
        $bottom = $this->staff(['manager_id' => $middle->id]);
        $gone = $this->staff(['account_status' => 'DISABLED']);
        $this->actingAs($this->admin('Superadmin'), 'admin');

        $refused = fn (array $form, string $message) => $this->change($form + ['roleId' => 2, 'shownManagerId' => ''])
            ->assertRedirect('/admin/users/structure')->assertSessionHas('adminError', $message);

        $refused(['userId' => $top->id, 'managerId' => $top->id], 'A person cannot be their own supervisor.');
        $refused(['userId' => $top->id, 'managerId' => $bottom->id], 'That would make a loop: the chosen supervisor already reports to this person.');
        $refused(['userId' => $top->id, 'managerId' => $gone->id], 'The supervisor must be an active staff account.');
        $refused(['userId' => $top->id, 'managerId' => 'abc'], 'Missing or invalid details. Please try again.');
        $this->assertNull(DB::table('users')->where('id', $top->id)->value('manager_id'));
    }

    public function test_promoting_to_head_of_department_keeps_the_java_side_effects(): void
    {
        $dept = (int) DB::table('departments')->where('name', 'Sales')->value('id');
        $person = $this->staff(['role_id' => 1, 'department_id' => $dept, 'manager_id' => null]);
        $colleague = $this->staff(['role_id' => 1, 'department_id' => $dept]);
        $ceo = $this->ceo();

        $this->actingAs($this->admin('Superadmin'), 'admin');
        // the supervisor field is left as shown (none), so the promotion's "CEO as supervisor" is kept
        $this->change(['userId' => $person->id, 'roleId' => 2, 'managerId' => '', 'shownManagerId' => ''])
            ->assertSessionHas('adminSuccess');
        $this->assertSame(2, (int) DB::table('users')->where('id', $person->id)->value('role_id'));
        $this->assertSame($ceo->id, (int) DB::table('users')->where('id', $person->id)->value('manager_id'));
        $this->assertSame($person->id, (int) DB::table('users')->where('id', $colleague->id)->value('manager_id'));
    }
}
