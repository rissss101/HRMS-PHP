<?php

namespace App\Services;

use App\Models\PayrollDocument;
use App\Models\SuperAdmin;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

// Replaces: hrms-java/.../dao/PayrollDAO.java, dao/PayslipDAO.java and the file handling of
// controller/admin/UploadPayslipController.java
class PayrollService
{
    public function __construct(private FileVault $vault) {}

    /** Changed on request (2026-12-21, P9): only an HR Admin of the admin portal uploads or replaces payroll documents. */
    public function canUpload(?SuperAdmin $admin): bool
    {
        return (bool) $admin?->isHrAdmin();
    }

    /** The distribution page itself: HR Admin, and Superadmin read-only. */
    public function canOpenPage(?SuperAdmin $admin): bool
    {
        return $this->canUpload($admin) || (bool) $admin?->isSuperadmin();
    }

    public function employeeExists(int $userId): bool
    {
        return DB::table('users')->where('id', $userId)->exists();
    }

    private function isEaForm(string $type): bool
    {
        return in_array(strtoupper($type), ['EAFORM', 'EA_FORM'], true);
    }

    /** The EA form already stored for the year, whatever month it was saved under; the "Annual" one first. */
    private function existingEaForm(int $userId, int $year): ?int
    {
        return PayrollDocument::where('user_id', $userId)->where('period_year', $year)
            ->whereRaw("UPPER(document_type) IN ('EAFORM', 'EA_FORM')")
            ->orderByRaw("period_month = 'Annual' DESC")->orderByDesc('uploaded_at')->orderByDesc('id')->value('id');
    }

    /** Stores the file as Payroll/empId_TYPE_Month_Year.ext and upserts its row. */
    public function save(UploadedFile $file, int $userId, string $type, ?string $month, int $year): bool
    {
        // B72: no file is kept for somebody who does not exist.
        if (! $this->employeeExists($userId)) {
            return false;
        }
        // B68: an EA form covers a whole year, so a month sent with it is ignored.
        if ($this->isEaForm($type)) {
            $month = null;
        }

        $original = (string) $file->getClientOriginalName();
        $dot = strrpos($original, '.');
        $extension = $dot === false ? '.pdf' : '.'.preg_replace('/[^a-zA-Z0-9]/', '', substr($original, $dot + 1));

        $hasMonth = $month !== null && trim($month) !== '';
        $name = $userId.'_'.preg_replace('/[^a-zA-Z0-9]/', '', $type)
            .'_'.($hasMonth ? preg_replace('/[^a-zA-Z0-9]/', '', $month) : 'Annual')
            .'_'.$year.$extension;

        if (! $this->vault->store($file, 'Payroll', $name)) {
            return false;
        }

        try {
            if ($this->isEaForm($type) && ($existing = $this->existingEaForm($userId, $year)) !== null) {
                return PayrollDocument::whereKey($existing)->update(['document_type' => $type, 'period_month' => 'Annual',
                    'file_path' => 'Payroll/'.$name, 'uploaded_at' => DB::raw('CURRENT_TIMESTAMP')]) >= 0;
            }

            return DB::affectingStatement(
                'INSERT INTO payroll_documents (user_id, document_type, period_month, period_year, file_path, uploaded_at) '
                .'VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP) '
                .'ON DUPLICATE KEY UPDATE file_path = VALUES(file_path), uploaded_at = CURRENT_TIMESTAMP',
                [$userId, $type, $hasMonth ? trim($month) : 'Annual', $year, 'Payroll/'.$name]
            ) >= 0;
        } catch (QueryException $e) {
            report($e);

            return false;
        }
    }

    /** At most 12 payslips of one year, newest first. */
    public function payslips(int $userId, int $year): Collection
    {
        try {
            $rows = DB::select(
                'SELECT * FROM payslips WHERE user_id = ? AND YEAR(payslip_date) = ? ORDER BY payslip_date DESC LIMIT 12',
                [$userId, $year]
            );
        } catch (QueryException $e) {
            // Java's fallback when the view cannot be read.
            $rows = DB::select(
                "SELECT id, user_id, document_type, period_month, period_year, file_path, uploaded_at FROM payroll_documents "
                ."WHERE user_id = ? AND UPPER(document_type) = 'PAYSLIP' AND period_year = ? "
                ."ORDER BY STR_TO_DATE(CONCAT('01-', period_month, '-', period_year), '%d-%M-%Y') DESC, uploaded_at DESC LIMIT 12",
                [$userId, $year]
            );
        }

        return PayrollDocument::hydrate($rows);
    }

    /** All EA forms of the user, whatever the year. */
    public function eaForms(int $userId): Collection
    {
        return PayrollDocument::where('user_id', $userId)
            ->whereRaw("UPPER(document_type) IN ('EAFORM', 'EA_FORM')")
            ->orderByDesc('period_year')->orderByDesc('uploaded_at')->get();
    }

    /**
     * The last four years, every year since hiring and every year with a document, newest first.
     *
     * @return list<int>
     */
    public function availableYears(int $userId): array
    {
        $current = now()->year;
        $years = range($current, $current - 3);

        $hired = (int) DB::scalar('SELECT YEAR(hire_date) FROM users WHERE id = ?', [$userId]);

        if ($hired > 1990 && $hired <= $current) {
            $years = array_merge($years, range($hired, $current));
        }

        foreach (PayrollDocument::where('user_id', $userId)->distinct()->pluck('period_year') as $year) {
            if ($year > 1990) {
                $years[] = (int) $year;
            }
        }

        $years = array_values(array_unique($years));
        rsort($years);

        return $years;
    }

    /** Enabled employees with their department. */
    public function roster(): array
    {
        return DB::select(
            'SELECT u.id, u.full_name, u.email, u.phone_number, d.name AS department_name FROM users u '
            ."LEFT JOIN departments d ON u.department_id = d.id WHERE u.account_status = 'ENABLED' ORDER BY u.full_name ASC"
        );
    }
}
