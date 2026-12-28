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
        if (! $this->mayView()) {
            return Auth::guard('web')->check()
                ? redirect()->route('dashboard', ['error' => 'Access denied. HR Admin or Superadmin required.'])
                : redirect()->route('admin.login', ['error' => 'Session required. Please log in as HR Admin.']);
        }

        return view('admin.performance', [
            'pageTitle' => 'Summary',
            'activePage' => 'performance',
            // A Superadmin with a staff login gets the staff menu, not the admin one.
            'staffShell' => $this->admins->current() === null,
            'period' => $this->performance->period('QUARTERLY', null, CarbonImmutable::today(), null),
        ]);
    }

    public function data(Request $request)
    {
        if (! $this->mayView()) {
            return response()->json(['error' => 'HR Admin or Superadmin required.'], 403);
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

    private function mayView(): bool
    {
        return $this->performance->mayView($this->admins->current(), Auth::guard('web')->user());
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
