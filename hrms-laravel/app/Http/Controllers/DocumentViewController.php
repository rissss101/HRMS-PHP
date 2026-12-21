<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsParameters;
use App\Services\FileVault;
use App\Services\HrDirectoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

// Replaces: hrms-java/.../controller/DocumentViewController.java
class DocumentViewController extends Controller
{
    use ReadsParameters;

    /** Shown in the browser; any other type is downloaded so it can never run as a page. */
    private const INLINE_TYPES = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg'];

    public function __construct(private HrDirectoryService $directory, private FileVault $vault) {}

    /** An employee's IC or CV, for HR. */
    public function show(Request $request)
    {
        $user = Auth::guard('web')->user();
        abort_unless($user !== null, 401, 'Unauthorized. Please log in.');
        abort_unless($this->directory->canView($user), 403, 'Access denied. HR or SUPERADMIN role required.');

        $type = trim((string) $this->param($request, 'type'));
        $id = trim((string) $this->param($request, 'userId'));
        abort_if($type === '' || $id === '', 400, 'Missing required parameters: type and userId.');
        abort_unless(preg_match('/^\d{1,9}$/', $id) === 1, 400, 'Invalid userId format.');

        $type = strtoupper($type);
        $file = preg_match('/^[A-Z0-9_]{1,50}$/', $type) ? $this->directory->documentFile((int) $id, $type) : null;

        if ($file === null) {
            return response()->view('hr.document-missing', ['type' => $type, 'userId' => (int) $id], 404);
        }

        try {
            $contents = $this->vault->read($file);
        } catch (RuntimeException $e) {
            abort(500, 'The file could not be opened.');
        }

        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $mime = self::INLINE_TYPES[$extension] ?? null;

        return response($contents, 200, [
            'Content-Type' => $mime ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => ($mime ? 'inline' : 'attachment').'; filename="'.preg_replace('/[^A-Za-z0-9._-]/', '_', basename($file)).'"',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
