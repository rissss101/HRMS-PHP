<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsParameters;
use App\Services\HrDirectoryService;
use App\Services\PdfExport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Throwable;

// Replaces: hrms-java/.../controller/HrDirectoryController.java
class HrDirectoryController extends Controller
{
    use ReadsParameters;

    public function __construct(private HrDirectoryService $directory) {}

    /** The table of employees. The old "action" addresses are passed on to their methods. */
    public function index(Request $request)
    {
        $action = (string) $this->param($request, 'action');

        if (in_array(strtolower($action), ['getprofilejson', 'getemployeedetails'], true)) {
            return $this->profile($request);
        }

        if ($action === 'exportPdf') {
            return $this->exportPdf($request);
        }

        if ($refused = $this->refuse()) {
            return $refused;
        }

        return view('hr.directory', [
            'pageTitle' => 'HR Directory',
            'employees' => $this->directory->employees(),
            'logo' => PdfExport::logoBase64(),
            'error' => $this->param($request, 'error'),
            'message' => $this->param($request, 'message'),
        ]);
    }

    /** JSON for the profile popup; keys as in Java (camelCase), so the page script is unchanged. */
    public function profile(Request $request)
    {
        $user = Auth::guard('web')->user();

        if (! $user) {
            return $this->json(['success' => false, 'error' => 'Session expired. Please log in.'], 401);
        }

        if (! $this->directory->canView($user)) {
            return $this->json(['success' => false, 'error' => 'Access denied. HR or SUPERADMIN role required.'], 403);
        }

        $id = trim((string) $this->param($request, 'userId'));

        if ($id === '') {
            return $this->json(['success' => false, 'error' => 'Missing employee ID.'], 400);
        }

        try {
            $employee = preg_match('/^\d{1,9}$/', $id) ? $this->directory->employee((int) $id) : null;

            if (! $employee) {
                return $this->json(['success' => false, 'error' => 'Employee not found.'], 404);
            }

            $date = fn ($value) => $value ? date('d M Y', strtotime((string) $value)) : '—';

            return $this->json([
                'success' => true,
                'employee' => [
                    'id' => (int) $employee->id,
                    'fullName' => $employee->full_name,
                    'email' => $employee->email,
                    'phoneNumber' => $employee->phone_number,
                    'address' => $employee->address,
                    'departmentName' => $employee->department?->name,
                    'roleName' => $employee->role?->name,
                    'employmentType' => $employee->employment_type,
                    'internDuration' => (int) $employee->intern_duration,
                    'hireDate' => $date($employee->hire_date),
                    'emergencyContactName' => $employee->emergency_contact_name,
                    'emergencyContactPhone' => $employee->emergency_contact_phone,
                    'emergencyContactRelation' => $employee->emergency_contact_relation,
                    'bankName' => $employee->bank_name,
                    'accountNumber' => $employee->account_number,
                    'bankAccountHolderName' => $employee->bank_account_holder_name,
                    'kwspNumber' => $employee->kwsp_number,
                    'socsoNumber' => $employee->socso_number,
                    'taxNumber' => $employee->tax_number,
                ],
                'assets' => $this->directory->assets((int) $id)->map(fn ($asset) => [
                    'id' => 0, // Java never read the asset id
                    'modelName' => $asset->model_name,
                    'serialNumber' => $asset->serial_number,
                    'remark' => $asset->remark,
                    'dateIssued' => $date($asset->created_at),
                ])->all(),
            ]);
        } catch (Throwable $e) {
            report($e);

            return $this->json(['success' => false, 'error' => 'Failed to load employee details.'], 500);
        }
    }

    /** Server-side PDF of one employee record (the page itself builds its PDF in the browser). */
    public function exportPdf(Request $request)
    {
        if ($refused = $this->refuse()) {
            return $refused;
        }

        $id = (string) $this->param($request, 'userId');
        $back = fn (string $error) => redirect()->route('hr.directory', ['error' => $error]);

        if ($id === '') {
            return $back('Missing employee ID.');
        }

        if (! preg_match('/^[+-]?\d{1,9}$/', $id)) {
            return $back('Invalid employee ID.');
        }

        $employee = $this->directory->employee((int) $id);

        if (! $employee) {
            return $back('Employee not found.');
        }

        try {
            return Pdf::loadView('hr.profile-pdf', ['employee' => $employee, 'assets' => $this->directory->assets($employee->id)])
                ->setPaper('a4')
                ->download('Glosev_Profile_'.preg_replace('/[^a-zA-Z0-9]/', '_', (string) $employee->full_name).'.pdf');
        } catch (Throwable $e) {
            report($e);

            return $back('Failed to generate PDF.');
        }
    }

    private function refuse()
    {
        $user = Auth::guard('web')->user();

        if (! $user) {
            return redirect()->route('login', ['error' => 'Unauthorized. Please log in.']);
        }

        return $this->directory->canView($user)
            ? null
            : redirect()->route('dashboard', ['error' => 'Access denied. HR role required.']);
    }

    private function json(array $data, int $status = 200)
    {
        return response()->json($data, $status, ['Cache-Control' => 'no-cache, no-store, must-revalidate']);
    }
}
