<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsParameters;
use App\Models\SuperAdmin;
use App\Models\User;
use App\Services\AdminContext;
use App\Services\PdfExport;
use App\Services\PerformanceService;
use App\Services\TeamRankingService;
use App\Services\TeamService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;
use InvalidArgumentException;

// Replaces: hrms-java/HRMS/src/java/com/glosev/hrs/controller/TeamController.java and the page part of web/team.jsp
class TeamController extends Controller
{
    use ReadsParameters;

    private const DENIED = 'Access denied. Supervisor or Management role required.';

    public function __construct(private TeamService $team) {}

    public function index(Request $request, AdminContext $admins): View|RedirectResponse
    {
        /** @var User|null $staff */
        $staff = auth('web')->user();
        $admin = $admins->current();

        $userId = (int) ($staff?->id ?? 0);
        $all = $this->seesEveryone($staff, $admin);
        if ($all === null) {
            return redirect()->route('dashboard', ['error' => self::DENIED]);
        }

        $tab = $request->query('tab');
        $tab = is_string($tab) && trim($tab) !== '' ? $tab : 'members';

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
            'rankingTypes' => TeamRankingService::TYPES,
            'rankingLeaveTypes' => TeamRankingService::LEAVE_TYPES,
            'rankingDepartments' => $all ? collect($members)->pluck('department_name')->filter(fn ($d) => trim((string) $d) !== '')->unique()->sort()->values()->all() : [],
            // Attendance correction buttons: a real Superadmin only, never an HR Admin login (2026-12-16).
            'isSuperAdmin' => ($admin instanceof SuperAdmin && $admin->isSuperadmin()) || ($staff?->isSuperadmin() ?? false),
            'todayFormatted' => Carbon::today()->format('l, j F Y'),
            'logo' => PdfExport::logoBase64(),
        ]);
    }

    /** New on request (2026-12-28), no Java original: the data of the Team Ranking chart, for the same people as the page. */
    public function ranking(Request $request, AdminContext $admins, TeamRankingService $ranking, PerformanceService $performance): JsonResponse
    {
        $staff = auth('web')->user();
        $all = $this->seesEveryone($staff, $admins->current());
        if ($all === null) {
            return response()->json(['error' => self::DENIED], 403);
        }

        $type = (string) $this->param($request, 'type');
        try {
            if (! isset(TeamRankingService::TYPES[$type])) {
                throw new InvalidArgumentException('Unknown type.');
            }
            $period = $performance->period($this->param($request, 'filterType'), $this->param($request, 'dateTarget'), CarbonImmutable::today(), null);
        } catch (InvalidArgumentException) {
            return response()->json(['error' => 'Invalid type or period selected.'], 400);
        }

        $members = $all ? $this->team->membersForCeo() : $this->team->membersForHod((int) $staff->id);
        // New on request (2026-12-29): those who see everyone can narrow the chart to one department.
        $department = trim((string) $this->param($request, 'department'));
        if ($all && $department !== '') {
            $members = array_values(array_filter($members, fn ($m) => (string) $m->department_name === $department));
        }

        return response()->json($ranking->build($members, $type, $this->param($request, 'rankBy') === 'DAYS', $period))
            ->header('Cache-Control', 'no-store');
    }

    /**
     * Who may open Team, and whose data they see: true = all staff (CEO, Superadmin), false = direct reports (HOD), null = no access.
     * An admin without a staff login acts as user 0 with the role "Super Admin" (Java synthesises that user).
     */
    private function seesEveryone(?User $staff, ?SuperAdmin $admin): ?bool
    {
        $role = strtolower($staff !== null ? (string) $staff->roleName() : 'Super Admin');

        if ($admin !== null || in_array($role, ['ceo', 'boss', 'ceo/boss', 'boss/supervisor', 'super admin', 'superadmin', 'app admin'], true)) {
            return true;
        }

        return in_array($role, ['hod', 'supervisor'], true) || (int) $staff->role_id === 2 ? false : null;
    }
}
