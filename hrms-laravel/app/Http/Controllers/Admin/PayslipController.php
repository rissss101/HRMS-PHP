<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ReadsParameters;
use App\Http\Controllers\Controller;
use App\Services\AdminActionNotifier;
use App\Services\AdminContext;
use App\Services\PayrollService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

// Replaces: hrms-java/.../controller/admin/UploadPayslipController.java
class PayslipController extends Controller
{
    use ReadsParameters;

    /** @MultipartConfig maxFileSize */
    private const MAX_BYTES = 25 * 1024 * 1024;

    public function __construct(private PayrollService $payroll, private AdminContext $admins, private AdminActionNotifier $log) {}

    /** The distribution page. A superadmin gets it read-only. */
    public function index(Request $request)
    {
        $admin = $this->admins->current();
        $user = Auth::guard('web')->user();

        if (! $this->payroll->canOpenPage($admin)) {
            return $user
                ? redirect()->route('dashboard', ['error' => 'Forbidden: HR Admin privileges required to access payslip uploads.'])
                : redirect()->route('admin.login', ['error' => 'Session required. Please log in as Admin.']);
        }

        return view('admin.upload-payslips', [
            'pageTitle' => 'Upload Payslips & EA Forms',
            'activePage' => 'upload_payslips',
            'isSuperAdmin' => ! $this->payroll->canUpload($admin),
            'employees' => $this->payroll->roster(),
            'error' => $this->param($request, 'error'),
            'message' => $this->param($request, 'message'),
        ]);
    }

    /** One employee (the two modals) or the ticked rows of the roster. */
    public function store(Request $request)
    {
        $admin = $this->admins->current();
        $user = Auth::guard('web')->user();

        abort_if($admin?->isSuperadmin() || $user?->isSuperadmin(), 403,
            'Forbidden: Uploading payslips is exclusively assigned to HR Admin.');
        abort_unless($this->payroll->canUpload($admin), 403,
            'Forbidden: Only HR Admin is authorized to upload payslips or EA forms.');

        $type = strtoupper(trim($this->first($request, 'document_type', 'documentType') ?? 'PAYSLIP'));
        $month = $this->first($request, 'period_month', 'periodMonth');
        $yearText = trim((string) $this->first($request, 'period_year', 'periodYear'));

        if ($yearText !== '' && ! preg_match('/^[+-]?\d{1,9}$/', $yearText)) {
            return $this->back($request, false, 'Invalid period year provided.');
        }

        $year = $yearText === '' ? now()->year : (int) $yearText;

        $target = $this->first($request, 'targetUserId', 'userId');

        if ($target !== null) {
            $id = $this->employeeId($target);

            if ($id === null || ! $this->payroll->employeeExists($id)) { // B72
                return $this->back($request, false, 'Invalid recipient employee selected.');
            }

            $file = $this->file($request, 'payslipFile', 'file', 'file_'.$id);

            if ($file === null) {
                return $this->back($request, false, 'Please select a valid document file to upload.');
            }

            if ($this->tooLarge($file)) {
                return $this->back($request, false, 'Failed to process upload: the file is too large.');
            }

            $saved = $this->payroll->save($file, $id, $type, $month, $year);
            $this->logUpload($saved ? [$id] : [], $type, $month, $year);

            return $saved
                ? $this->back($request, true, "Successfully uploaded {$type} for employee ID #{$id}.")
                : $this->back($request, false, 'Failed to save payroll record to database.');
        }

        $selected = array_filter((array) $request->input('selectedEmployees', []), 'is_string');

        if ($selected === []) {
            return $this->back($request, false, 'Please select at least one employee.');
        }

        // Java reads the whole request first, so one oversized file stops the batch before anything is saved.
        $files = [];

        foreach ($selected as $value) {
            $id = $this->employeeId($value);
            $file = $id === null ? null : $this->file($request, 'file_'.$id);

            if ($file !== null) {
                if ($this->tooLarge($file)) {
                    return $this->back($request, false, 'Failed to process upload: a file is too large.');
                }

                $files[] = [$id, $file];
            }
        }

        $saved = [];

        foreach ($files as [$id, $file]) {
            if ($this->payroll->save($file, $id, $type, $month, $year)) {
                $saved[] = $id;
            }
        }
        $count = count($saved);
        $this->logUpload($saved, $type, $month, $year);

        return $count > 0
            ? $this->back($request, true, "Successfully uploaded and distributed {$count} payroll document(s).")
            : $this->back($request, false, 'No files were uploaded. Please attach valid files for selected employees.');
    }

    /** New on request (28 Dec 2026): one e-mail to the admins per upload, with the names but never the files. */
    private function logUpload(array $userIds, string $type, ?string $month, int $year): void
    {
        if ($userIds === []) {
            return;
        }
        $kind = in_array($type, ['EAFORM', 'EA_FORM'], true) ? 'EA Form' : 'Payslip';
        $names = DB::table('users')->whereIn('id', $userIds)->orderBy('full_name')->get(['full_name', 'email'])
            ->map(fn ($u) => AdminActionNotifier::name($u))->implode("\n");

        $this->log->done($kind.(count($userIds) === 1 ? '' : 's').' Uploaded', count($userIds).' staff', 'Payroll documents were uploaded in the admin portal. The files are not attached.', [
            'Document' => $kind, 'Period' => trim(($kind === 'Payslip' ? $month.' ' : '').$year), 'Number of Staff' => (string) count($userIds), 'Staff' => $names,
        ], 'payslips');
    }

    /** The first of these parameters that is not blank. */
    private function first(Request $request, string ...$names): ?string
    {
        foreach ($names as $name) {
            $value = $this->param($request, $name);

            if ($value !== null && trim($value) !== '') {
                return $value;
            }
        }

        return null;
    }

    private function employeeId(string $value): ?int
    {
        $value = trim($value);

        return preg_match('/^[+-]?\d{1,9}$/', $value) ? (int) $value : null;
    }

    private function file(Request $request, string ...$names): ?UploadedFile
    {
        foreach ($names as $name) {
            $file = $request->file($name);

            if (! $file instanceof UploadedFile || $file->getError() === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            if ($this->tooLarge($file) || ($file->isValid() && $file->getSize() > 0)) {
                return $file;
            }
        }

        return null;
    }

    private function tooLarge(UploadedFile $file): bool
    {
        return in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            || ($file->isValid() && $file->getSize() > self::MAX_BYTES);
    }

    private function back(Request $request, bool $ok, string $text)
    {
        if (strcasecmp((string) $this->param($request, 'redirect'), 'dashboard') === 0) {
            return redirect()->route('admin.dashboard', [$ok ? 'adminSuccess' : 'adminError' => $text]);
        }
        // The single-upload window moved to the Users page (2026-12-22); the result shows there.
        if (strcasecmp((string) $this->param($request, 'redirect'), 'users') === 0) {
            return redirect()->route('admin.users.index', [$ok ? 'success' : 'error' => $text]);
        }

        return redirect()->route('admin.payslips.index', [$ok ? 'message' : 'error' => $text]);
    }
}
