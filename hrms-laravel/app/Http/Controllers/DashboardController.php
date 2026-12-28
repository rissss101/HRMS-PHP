<?php

namespace App\Http\Controllers;

use App\Models\AttendanceLog;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\DashboardService;
use App\Services\NotificationService;
use App\Services\ReminderService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

// Replaces: hrms-java/HRMS/web/dashboard.jsp (scriptlet part; the page has no servlet)
class DashboardController extends Controller
{
    public function index(
        Request $request, DashboardService $dash, AttendanceService $attendance, NotificationService $notifications, ReminderService $reminders,
    ): View {
        /** @var User $user */
        $user = $request->user();

        $role = $user->roleName() ?? 'Staff';
        $dept = $user->sessionDepartment() ?? '—';
        $isSupervisor = strcasecmp($role, 'Supervisor') === 0;

        $name = (string) $user->full_name;
        $first = preg_match('/\s/', $name) ? preg_split('/\s+/', $name)[0] : $name;

        $hour = (int) now()->format('G');
        $pending = $isSupervisor ? $dash->pendingCounts() : ['leaves' => 0, 'claims' => 0, 'activity' => 0];
        $late = $attendance->lateThisYear($user->id);

        $unread = collect();
        try {
            $reminders->checkLater($user->id);
            $unread = $notifications->unread($user->id);
        } catch (Throwable) {
        }

        $q = fn (string $k) => is_string($request->query($k)) ? $request->query($k) : null;
        // Java passed messages in the address; a flashed message (e.g. after onboarding) is shown too (B95).
        $err = $q('error') ?? (is_string(session('error')) ? session('error') : null);
        $msg = $q('message') ?? (is_string(session('message')) ? session('message') : null);

        return view('dashboard.index', [
            'pageTitle' => 'Dashboard',
            'user' => $user,
            'userDept' => $dept,
            'firstName' => $first,
            'greeting' => $hour < 12 ? 'Morning' : ($hour < 17 ? 'Afternoon' : 'Evening'),
            'todayStr' => now()->format('l, j F Y'),
            'currentYear' => (int) now()->format('Y'),
            'currentMonth' => now()->format('F'),
            'balances' => $dash->leaveBalances($user->id),
            'lateDays' => $late['days'],
            'lateTime' => AttendanceLog::durationText($late['minutes']),
            'isSupervisor' => $isSupervisor,
            'pending' => $pending,
            'totalPending' => array_sum($pending),
            'unreadNotifs' => $unread,
            'activities' => $dash->activityList(),
            'toast' => $err ?? $msg,
            'toastIsError' => $err !== null,
        ]);
    }
}
