<?php

namespace App\Http\Controllers;

use App\Models\SuperAdmin;
use App\Models\User;
use App\Services\AdminContext;
use App\Services\PdfExport;
use App\Services\TeamService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

// Replaces: hrms-java/HRMS/src/java/com/glosev/hrs/controller/TeamController.java and the page part of web/team.jsp
class TeamController extends Controller
{
    public function __construct(private TeamService $team) {}

    public function index(Request $request, AdminContext $admins): View|RedirectResponse
    {
        /** @var User|null $staff */
        $staff = auth('web')->user();
        $admin = $admins->current();

        // An admin without a staff login acts as user 0 with the role "Super Admin" (Java synthesises that user).
        $role = $staff !== null ? (string) $staff->roleName() : 'Super Admin';
        $roleId = $staff !== null ? (int) $staff->role_id : 0;
        $userId = (int) ($staff?->id ?? 0);

        $isCeo = in_array(strtolower($role), ['ceo', 'boss', 'ceo/boss', 'boss/supervisor'], true);
        $isHod = in_array(strtolower($role), ['hod', 'supervisor'], true) || $roleId === 2;
        $isSuperAdmin = $admin instanceof SuperAdmin
            || in_array(strtolower($role), ['super admin', 'superadmin', 'app admin'], true);

        if (! ($isCeo || $isHod || $isSuperAdmin)) {
            return redirect()->route('dashboard', ['error' => 'Access denied. Supervisor or Management role required.']);
        }

        $tab = $request->query('tab');
        $tab = is_string($tab) && trim($tab) !== '' ? $tab : 'members';

        $all = $isCeo || $isSuperAdmin;
        $members = $all ? $this->team->membersForCeo() : $this->team->membersForHod($userId);
        $counts = $this->team->counts($all, $userId);
        $ids = array_map(fn ($m) => (int) $m->id, $members);
        $attendance = $this->team->attendance($ids);

        return view('team.index', [
            'pageTitle' => 'Team Overview',
            'activeTab' => $tab,
            'teamMembers' => $members,
            'teamLeaves' => $this->team->leaves($all, $userId),
            'teamClaims' => $this->team->claims($all, $userId),
            'teamActivities' => $this->team->activities($all, $userId),
            'teamTodayStatus' => $this->team->todayStatus($ids, Carbon::today()),
            'teamAttendance' => $attendance,
            'pendingAttendanceCorrections' => $attendance->filter(fn ($a) => (bool) $a->correction_requested)->count(),
            'memberCount' => $counts['members'],
            'pendingLeaves' => $counts['leaves'],
            'pendingClaims' => $counts['claims'],
            'pendingActivities' => $counts['activities'],
            'showAiPanel' => true,
            // Attendance correction buttons: a real Superadmin only, never an HR Admin login (2026-12-16).
            'isSuperAdmin' => ($admin instanceof SuperAdmin && $admin->isSuperadmin()) || ($staff?->isSuperadmin() ?? false),
            'todayFormatted' => Carbon::today()->format('l, j F Y'),
            'logo' => PdfExport::logoBase64(),
        ]);
    }
}
