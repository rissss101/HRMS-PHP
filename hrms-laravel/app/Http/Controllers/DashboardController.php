<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\DashboardService;
use App\Services\NotificationService;
use App\Services\ReminderService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

// Replaces: hrms-java/HRMS/web/dashboard.jsp (scriptlet part; the page has no servlet)
class DashboardController extends Controller
{
    public function index(Request $request, DashboardService $dash, NotificationService $notifications, ReminderService $reminders): View
    {
        /** @var User $user */
        $user = $request->user();

        $role = $user->roleName() ?? 'Staff';
        $dept = $user->sessionDepartment() ?? '—';
        $isSupervisor = strcasecmp($role, 'Supervisor') === 0;

        $name = (string) $user->full_name;
        $first = preg_match('/\s/', $name) ? preg_split('/\s+/', $name)[0] : $name;

        $hour = (int) now()->format('G');
        $pending = $isSupervisor ? $dash->pendingCounts() : ['leaves' => 0, 'claims' => 0, 'activity' => 0];

        $unread = collect();
        try {
            $reminders->checkLater($user->id);
            $unread = $notifications->unread($user->id);
        } catch (Throwable) {
        }

        $q = fn (string $k) => is_string($request->query($k)) ? $request->query($k) : null;
        $err = $q('error');
        $msg = $q('message');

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
