<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\LocalDatabaseTestCase;

class AdminConsoleTest extends LocalDatabaseTestCase
{
    private function as($user, string $guard)
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user, $guard);
    }

    public function test_guest_is_sent_to_the_admin_login(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
    }

    public function test_hr_admin_sees_the_ceo_queue_and_superadmin_sees_governance(): void
    {
        $ceo = $this->staff(['role_id' => 4, 'manager_id' => null]);
        $day = today()->addDays(2)->format('Y-m-d');
        DB::table('leave_requests')->insert(['user_id' => $ceo->id, 'leave_type' => 'AL', 'start_date' => $day, 'end_date' => $day, 'status' => 'PENDING', 'total_days' => 1]);

        $hr = $this->as($this->admin('HR Admin'), 'admin')->get(route('admin.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('Executive Approvals', $hr);
        $this->assertStringContainsString('Upload Payslip', $hr);

        $super = $this->as($this->admin('Superadmin'), 'admin')->get(route('admin.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('System Governance', $super);
        $this->assertStringNotContainsString('Upload Payslip', $super);
        // Tidied 2026-12-22: the staff table and its buttons moved to the Users page; the dashboard links there.
        $this->assertStringContainsString(route('admin.users.index'), $super);
        $this->assertStringNotContainsString(route('admin.users.status'), $super);
    }

    public function test_status_change_is_superadmin_only_and_uses_the_java_messages(): void
    {
        $target = $this->staff(['account_status' => 'ENABLED']);

        $this->as($this->admin('HR Admin'), 'admin')->post(route('admin.dashboard.legacy'), ['action' => 'setEmployeeStatus', 'userId' => (string) $target->id, 'status' => 'DISABLED'])
            ->assertForbidden();

        $super = $this->admin('Superadmin');
        $this->as($super, 'admin')->post(route('admin.dashboard.legacy'), ['action' => 'setEmployeeStatus', 'userId' => (string) $target->id, 'status' => 'DISABLED'])
            ->assertRedirect(route('admin.dashboard', ['success' => 'Employee status updated to DISABLED.']));
        $this->assertSame('DISABLED', DB::table('users')->where('id', $target->id)->value('account_status'));

        // B64: the button values are stored as the column's two values; repeating one still succeeds
        foreach (['ACTIVE' => 'ENABLED', 'INACTIVE' => 'DISABLED', 'SUSPENDED' => 'DISABLED'] as $sent => $stored) {
            $this->as($super, 'admin')->post(route('admin.users.status'), ['userId' => (string) $target->id, 'status' => $sent])
                ->assertRedirect(route('admin.dashboard', ['success' => 'Employee status updated to '.$stored.'.']));
            $this->assertSame($stored, DB::table('users')->where('id', $target->id)->value('account_status'));
        }
        $this->as($super, 'admin')->post(route('admin.users.status'), ['userId' => (string) $target->id, 'status' => 'NONSENSE'])
            ->assertRedirect(route('admin.dashboard', ['error' => 'Failed to update employee status.']));

        $this->as($super, 'admin')->post(route('admin.users.status'), ['userId' => 'abc', 'status' => 'ENABLED'])
            ->assertRedirect(route('admin.dashboard', ['error' => 'Invalid employee ID.']));
        $this->as($super, 'admin')->post(route('admin.users.status'), ['userId' => '1'])
            ->assertRedirect(route('admin.dashboard', ['error' => 'Missing parameters.']));
        $this->as($super, 'admin')->post(route('admin.dashboard.legacy'), ['action' => 'nope'])
            ->assertRedirect(route('admin.dashboard', ['error' => 'Unknown admin action.']));
    }

    public function test_enabling_a_hod_assigns_the_department_staff_to_them(): void
    {
        $dept = (int) DB::table('departments')->value('id');
        $hod = $this->staff(['role_id' => 2, 'department_id' => $dept, 'account_status' => 'DISABLED', 'manager_id' => null]);
        $staff = $this->staff(['role_id' => 1, 'department_id' => $dept, 'account_status' => 'ENABLED', 'manager_id' => null]);

        $this->as($this->admin('Superadmin'), 'admin')->post(route('admin.users.status'), ['userId' => (string) $hod->id, 'status' => 'ENABLED'])
            ->assertRedirect(route('admin.dashboard', ['success' => 'Employee status updated to ENABLED.']));

        $this->assertSame($hod->id, (int) DB::table('users')->where('id', $staff->id)->value('manager_id'));
    }

    public function test_promoting_to_hod_changes_role_and_assigns_staff(): void
    {
        $dept = (int) DB::table('departments')->value('id');
        $person = $this->staff(['role_id' => 1, 'department_id' => $dept, 'account_status' => 'ENABLED']);
        $colleague = $this->staff(['role_id' => 1, 'department_id' => $dept, 'account_status' => 'ENABLED']);

        $this->as($this->admin('HR Admin'), 'admin')->post(route('admin.users.role'), ['userId' => (string) $person->id, 'roleId' => '2'])->assertForbidden();

        $this->as($this->admin('Superadmin'), 'admin')->post(route('admin.users.role'), ['userId' => (string) $person->id, 'roleId' => '2'])
            ->assertRedirect(route('admin.dashboard', ['success' => 'Employee role updated successfully.']));

        $this->assertSame(2, (int) DB::table('users')->where('id', $person->id)->value('role_id'));
        $this->assertSame($person->id, (int) DB::table('users')->where('id', $colleague->id)->value('manager_id'));
    }

    public function test_toggle_is_superadmin_only_and_only_returns_to_this_site(): void
    {
        $target = $this->staff(['account_status' => 'ENABLED']);
        $super = $this->admin('Superadmin');

        $this->as($this->admin('HR Admin'), 'admin')->post(route('admin.users.toggle'), ['userId' => (string) $target->id, 'status' => 'ACTIVE'])->assertForbidden();
        $this->as($this->staff(), 'web')->post(route('admin.users.toggle'), ['userId' => (string) $target->id, 'status' => 'ACTIVE'])->assertForbidden();

        $response = $this->as($super, 'admin')->post(route('admin.users.toggle'), [
            'userId' => (string) $target->id, 'status' => 'SUSPENDED', 'returnUrl' => 'https://evil.example/x',
        ]);
        $response->assertRedirect(route('admin.dashboard', ['success' => 'User #'.$target->id.' account status updated to DISABLED.']));
        $this->assertSame('DISABLED', DB::table('users')->where('id', $target->id)->value('account_status'));

        $this->as($super, 'admin')->post(route('admin.users.toggle'), [
            'userId' => (string) $target->id, 'status' => 'DISABLED', 'returnUrl' => route('admin.users.index'),
        ])->assertRedirectContains('/admin/users?success=');

        $this->as($super, 'admin')->post(route('admin.users.toggle'), ['status' => 'X'])
            ->assertRedirect(route('admin.dashboard', ['error' => 'Missing userId or status parameter.']));
    }

    /** P5: staff are refused, whatever their role or department; HR Admin reads, Superadmin changes. */
    public function test_user_management_page_is_for_admins_only(): void
    {
        foreach ([1, 2, 3, 4, 6] as $role) {
            $this->as($this->staff(['full_name' => "Quote O'Test", 'role_id' => $role]), 'web')->get(route('admin.users.index'))
                ->assertRedirect(route('dashboard', ['error' => 'Access denied. This page is for administrators only.']));
        }

        $html = $this->as($this->admin('HR Admin'), 'admin')->get(route('admin.users.index'))->assertOk()->getContent();
        $this->assertStringContainsString('Every staff account, read-only.', $html);
        $this->assertStringNotContainsString(route('admin.users.toggle'), $html);
        $this->assertStringContainsString('Quote O&#039;Test', $html);

        $super = $this->as($this->admin('Superadmin'), 'admin')->get(route('admin.users.index'))->assertOk()->getContent();
        $this->assertStringContainsString('Enable or disable access here', $super);
        $this->assertStringContainsString(route('admin.users.toggle'), $super);
        $this->assertStringContainsString('Disable', $super);
    }

    public function test_staff_by_department_needs_a_login_and_keeps_the_java_json_keys(): void
    {
        $this->getJson(route('api.staffByDept'))->assertUnauthorized();

        $dept = (int) DB::table('departments')->value('id');
        $u = $this->staff(['department_id' => $dept, 'account_status' => 'ENABLED', 'full_name' => 'Zed Dept Person']);

        // P10: the same people as the performance page
        $this->as($u, 'web')->getJson(route('api.staffByDept', ['departmentId' => (string) $dept]))->assertForbidden();

        $hr = $this->admin('HR Admin');
        $json = $this->as($hr, 'admin')->getJson(route('api.staffByDept', ['departmentId' => (string) $dept]))->assertOk();
        $row = collect($json->json())->firstWhere('id', $u->id);
        $this->assertSame(['id', 'name', 'departmentId', 'department'], array_keys($row));
        $this->assertSame($dept, $row['departmentId']);

        $this->as($hr, 'admin')->getJson(route('api.staffByDept', ['action' => 'departments']))->assertOk()->assertJsonStructure([['id', 'name']]);
        $this->as($hr, 'admin')->getJson(route('api.staffByDept', ['departmentId' => 'ALL']))->assertOk();
    }
}
