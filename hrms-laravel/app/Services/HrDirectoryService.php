<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\User;
use App\Models\UserDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

// Replaces: hrms-java/.../dao/HrDirectoryDAO.java, the access check of HrDirectoryController and
// DocumentViewController, and the file lookup of DocumentViewController.
class HrDirectoryService
{
    /**
     * Who may read other staff's records: the HR role, anyone in the HR department, and Superadmin.
     * Changed on request (2026-12-16): Java also let every user with the Staff role in.
     */
    public function canView(User $user): bool
    {
        return $user->isHrAdmin()
            || $user->isSuperadmin()
            || (int) $user->department_id === 1
            || strcasecmp((string) $user->sessionDepartment(), 'HR') === 0;
    }

    /** Onboarded, enabled employees for the table. */
    public function employees(): array
    {
        return DB::select(
            'SELECT u.id, u.full_name, u.email, u.phone_number, u.employment_type, u.intern_duration, u.hire_date, '
            .'r.name AS role_name, d.name AS department_name FROM users u '
            .'LEFT JOIN roles r ON u.role_id = r.id LEFT JOIN departments d ON u.department_id = d.id '
            ."WHERE u.is_onboarded = 1 AND u.account_status = 'ENABLED' ORDER BY u.full_name ASC"
        );
    }

    /** Full record of one enabled employee. Financial numbers are decrypted by the model (B24). */
    public function employee(int $id): ?User
    {
        return User::with(['role', 'department'])->where('account_status', 'ENABLED')->find($id);
    }

    public function assets(int $userId): \Illuminate\Database\Eloquent\Collection
    {
        return Asset::where('user_id', $userId)->orderBy('id')->get();
    }

    /** The stored IC or CV of an employee, as a path inside the uploads folder. */
    public function documentFile(int $userId, string $type): ?string
    {
        $candidates = [];

        $path = (string) UserDocument::where('user_id', $userId)
            ->whereRaw('UPPER(document_type) = UPPER(?)', [$type])
            ->orderByDesc('id')->value('file_path');

        if (trim($path) !== '') {
            $candidates[] = preg_replace('#^upload/#i', '', ltrim(str_replace('\\', '/', trim($path)), '/'));
        }

        foreach (['pdf', 'PDF', 'png', 'PNG', 'jpg', 'JPG', 'jpeg', 'JPEG'] as $extension) {
            $candidates[] = "Employees/{$userId}/{$type}_document.{$extension}";
        }

        $root = realpath(Storage::disk('uploads')->path(''));

        foreach ($root === false ? [] : $candidates as $candidate) {
            $file = str_contains($candidate, "\0") ? false : realpath($root.'/'.$candidate);

            // Never outside the uploads folder, whatever the request or the database says.
            if ($file !== false && str_starts_with($file, $root.DIRECTORY_SEPARATOR) && is_file($file) && filesize($file) > 0) {
                return $file;
            }
        }

        return null;
    }
}
