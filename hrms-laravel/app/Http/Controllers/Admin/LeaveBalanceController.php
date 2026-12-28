<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ReadsParameters;
use App\Http\Controllers\Controller;
use App\Services\AdminActionNotifier;
use App\Services\AdminContext;
use App\Services\LeaveBalanceService;
use Illuminate\Http\Request;
use Throwable;

// Replaces: hrms-java/.../controller/admin/LeaveBalanceAdminController.java (Superadmin or HR Admin).
class LeaveBalanceController extends Controller
{
    use ReadsParameters;

    public function __construct(private LeaveBalanceService $balances, private AdminContext $admins, private AdminActionNotifier $log) {}

    public function index()
    {
        return $this->guard() ?? $this->page(null);
    }

    public function run(Request $request)
    {
        if ($refusal = $this->guard()) {
            return $refusal;
        }
        $text = trim((string) $this->param($request, 'year'));
        if (! preg_match('/^-?\d{1,9}$/D', $text)) {
            return $this->page('Enter a valid year.');
        }
        $year = (int) $text;
        if ($year < 2000 || $year > 2100) {
            return $this->page('Year out of range.');
        }

        try {
            $action = $this->param($request, 'action');
            if ($action === 'carryForward') {
                $r = $this->balances->carryForward($year);
                $message = implode("\n", ["Carry-forward $year: {$r['created']} created, {$r['updated']} updated, {$r['unchanged']} unchanged", ...$r['lines']]);
                $this->log->done('Annual Leave Carried Forward', (string) $year, 'The annual leave carry-forward was run for all staff.',
                    ['Year' => (string) $year, 'Result' => "{$r['created']} created, {$r['updated']} updated, {$r['unchanged']} unchanged"], 'leave');
            } elseif ($action === 'reconcile') {
                $changed = $this->balances->reconcileYear($year);
                $message = "Reconciled $year: total_used corrected on $changed row(s).";
                $this->log->done('Leave Balances Reconciled', (string) $year, 'The used leave days of all staff were recalculated from the leave records.',
                    ['Year' => (string) $year, 'Balances Corrected' => (string) $changed], 'leave');
            } else {
                $message = 'Unknown action.';
            }
        } catch (Throwable $e) {
            report($e);
            $message = 'Failed: something went wrong and nothing was changed. See the server log.';
        }

        return $this->page($message);
    }

    private function guard()
    {
        $admin = $this->admins->current();
        if ($admin === null) {
            return redirect()->route('admin.login');
        }
        abort_unless($admin->isSuperadmin() || $admin->isHrAdmin(), 403, 'Admin access required.');

        return null;
    }

    private function page(?string $message)
    {
        return view('admin.leave-balance', ['message' => $message, 'year' => (int) today()->year]);
    }
}
