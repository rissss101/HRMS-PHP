<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ReadsParameters;
use App\Http\Controllers\Controller;
use App\Services\AdminContext;
use App\Services\LeaveBalanceService;
use Illuminate\Http\Request;
use Throwable;

// Replaces: hrms-java/.../controller/admin/LeaveBalanceAdminController.java (Superadmin or HR Admin).
class LeaveBalanceController extends Controller
{
    use ReadsParameters;

    public function __construct(private LeaveBalanceService $balances, private AdminContext $admins) {}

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
            } elseif ($action === 'reconcile') {
                $message = "Reconciled $year: total_used corrected on ".$this->balances->reconcileYear($year).' row(s).';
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
