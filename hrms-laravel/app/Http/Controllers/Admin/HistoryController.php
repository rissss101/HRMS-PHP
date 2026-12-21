<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ReadsParameters;
use App\Http\Controllers\Controller;
use App\Services\AdminContext;
use App\Services\AdminService;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

// Replaces: hrms-java/.../controller/admin/SuperadminHistoryController.java
class HistoryController extends Controller
{
    use ReadsParameters;

    public function __construct(private ReportService $reports, private AdminService $admin, private AdminContext $admins) {}

    /** Company-wide history, Superadmin only. Filtering itself happens in the page's script. */
    public function index(Request $request)
    {
        $admin = $this->admins->current();
        $user = Auth::guard('web')->user();

        if (! $admin && ! $user) {
            return redirect()->route('admin.login', ['error' => 'Session expired. Please log in as Superadmin.']);
        }

        abort_unless($admin?->isSuperadmin() || $user?->isSuperadmin(), 403,
            'Access denied. Strict SUPERADMIN privileges required to access Company-Wide Global History.');

        return view('admin.history', [
            'pageTitle' => 'Global History & Master Reports',
            'activePage' => 'history',
            'globalLeaves' => $this->reports->leaves(),
            'globalClaims' => $this->reports->claims(),
            'globalActivities' => $this->reports->activities(),
            'globalAttendance' => $this->reports->attendance(),
            'allEmployees' => $this->admin->employees(),
            'activeCategory' => $this->category($this->param($request, 'category')),
            'activeDateFilter' => strtoupper(trim((string) $this->param($request, 'dateFilter'))) ?: 'ALL',
            'specificDate' => trim((string) $this->param($request, 'specificDate')),
            'startDate' => trim((string) $this->param($request, 'startDate')),
            'endDate' => trim((string) $this->param($request, 'endDate')),
            'staffFilter' => trim((string) $this->param($request, 'staffFilter')),
        ]);
    }

    private function category(?string $category): string
    {
        $category = strtolower(trim((string) $category));

        return match ($category) {
            '' => 'leave',
            'leaves' => 'leave',
            'claims' => 'claim',
            'activities' => 'activity',
            default => $category,
        };
    }
}
