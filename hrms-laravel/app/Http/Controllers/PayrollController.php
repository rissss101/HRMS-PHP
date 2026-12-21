<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsParameters;
use App\Services\PayrollService;
use Illuminate\Http\Request;
use Throwable;

// Replaces: hrms-java/.../controller/PayrollController.java
class PayrollController extends Controller
{
    use ReadsParameters;

    public function __construct(private PayrollService $payroll) {}

    /** The signed-in user's own payslips and EA forms. */
    public function index(Request $request)
    {
        $userId = (int) $request->user('web')->id;

        try {
            $year = trim((string) $this->param($request, 'year'));
            $selected = preg_match('/^[+-]?\d{1,9}$/', $year) ? (int) $year : now()->year;

            $years = $this->payroll->availableYears($userId);

            if (! in_array($selected, $years, true)) {
                $years[] = $selected;
                rsort($years);
            }

            return view('payroll.index', [
                'pageTitle' => 'My Payroll',
                'payslips' => $this->payroll->payslips($userId, $selected),
                'eaForms' => $this->payroll->eaForms($userId),
                'selectedYear' => $selected,
                'availableYears' => $years,
                'error' => $this->param($request, 'error'),
                'message' => $this->param($request, 'message'),
            ]);
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('dashboard', ['error' => 'Error loading payroll documents.']);
        }
    }
}
