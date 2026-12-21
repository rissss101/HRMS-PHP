<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ReadsParameters;
use App\Http\Controllers\Controller;
use App\Services\AdminContext;
use App\Services\PerformanceService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

// Replaces: hrms-java/.../controller/admin/AdminPerformanceController.java
class PerformanceController extends Controller
{
    use ReadsParameters;

    public function __construct(private PerformanceService $performance, private AdminContext $admins) {}

    public function index()
    {
        if (! $this->isAuthorized()) {
            return redirect()->route('admin.login', ['error' => 'Session required. Please log in as HR Admin.']);
        }

        return view('admin.performance', [
            'pageTitle' => 'Summary',
            'activePage' => 'performance',
            'period' => $this->performance->period('QUARTERLY', null, CarbonImmutable::today(), null),
        ]);
    }

    public function data(Request $request)
    {
        if (! $this->isAuthorized()) {
            return response()->json(['error' => 'HR Admin or Superadmin privileges required.'], 403);
        }

        try {
            $period = $this->performance->period($this->param($request, 'filterType'), $this->param($request, 'dateTarget'),
                CarbonImmutable::today(), $this->param($request, 'subdivision'));
        } catch (InvalidArgumentException $e) {
            // Our own messages are plain; a date library error is not shown.
            return response()->json(['error' => $e instanceof \Carbon\Exceptions\Exception ? 'Invalid period selected.' : $e->getMessage()], 400);
        }

        try {
            $data = $this->performance->aggregate($period, $this->performance->category($this->param($request, 'category')), $this->employeeIds($request));
        } catch (QueryException $e) {
            report($e);

            return response()->json(['error' => 'Failed to aggregate performance data.'], 500);
        }

        return response()->json($data)->header('Cache-Control', 'no-store');
    }

    /** Any admin portal login; staff only if superadmin, role 3 or 4, or HR / CEO by role or department name. */
    private function isAuthorized(): bool
    {
        if ($this->admins->current()) {
            return true;
        }
        $user = Auth::guard('web')->user();
        if (! $user) {
            return false;
        }
        if ($user->isSuperadmin() || in_array((int) $user->role_id, [3, 4], true)) {
            return true;
        }
        $allowed = ['hr', 'hr admin', 'ceo', 'super admin', 'superadmin'];

        return in_array(strtolower(trim((string) $user->roleName())), $allowed, true)
            || in_array(strtolower(trim((string) $user->sessionDepartment())), $allowed, true);
    }

    /** employeeIds as a comma-separated list, or employeeIds[] / employeeId. @return list<int> */
    private function employeeIds(Request $request): array
    {
        $ids = fn (array $values) => array_values(array_map('intval', array_filter(
            array_map(fn ($v) => is_string($v) ? trim($v) : '', $values),
            fn ($v) => preg_match('/^[+-]?\d{1,18}$/', $v) === 1
        )));

        $csv = $this->param($request, 'employeeIds');
        if ($csv !== null && ($list = $ids(explode(',', $csv))) !== []) {
            return $list;
        }

        return $ids((array) ($request->input('employeeIds') ?? $request->input('employeeId') ?? []));
    }
}
