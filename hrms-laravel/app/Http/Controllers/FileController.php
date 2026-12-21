<?php

namespace App\Http\Controllers;

use App\Services\AdminContext;
use App\Services\FileVault;
use App\Services\HrDirectoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

// Replaces: hrms-java/.../controller/FileServlet.java
class FileController extends Controller
{
    /** Types shown in the browser; everything else is downloaded so it can never run as a page. */
    private const INLINE_TYPES = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
    ];

    private const SUB_FOLDERS = ['Claim', 'Leave', 'Employees', 'Media', 'Payroll', 'Payout'];

    public function show(Request $request): Response
    {
        // Login is the only check (P6 in the plan), except for employee documents: see mayOpen().
        $path = ltrim(trim(rawurldecode($request->path())), '/');
        $path = preg_replace('#^claims?/#i', '', $path);
        $path = preg_replace('#^uploads?/#i', '', $path);

        $file = $this->locate(ltrim($path, '/'));
        abort_if($file === null, 404);
        abort_unless($this->mayOpen($file), 403, 'Access denied.');

        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $type = self::INLINE_TYPES[$extension] ?? null;

        $headers = [
            'Content-Type' => $type ?? 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ];

        // B24: personal documents are stored encrypted; decrypt for the logged-in user.
        $vault = app(FileVault::class);
        $stored = file_get_contents($file);

        if ($stored !== false && $vault->isEncrypted($stored)) {
            try {
                $response = response($vault->read($file), 200, $headers);
            } catch (RuntimeException $e) {
                abort(500, 'The file could not be opened.');
            }

            $response->headers->set('Content-Disposition', $response->headers->makeDisposition(
                $type ? 'inline' : 'attachment', basename($file), 'file.'.$extension));
        } else {
            $response = response()->file($file, $headers);
            $response->setContentDisposition($type ? 'inline' : 'attachment', basename($file), 'file.'.$extension);
        }

        $response->setPrivate();
        $response->setMaxAge(86400);

        return $response;
    }

    /**
     * Changed on request (2026-12-16): files under Employees/<id>/ (IC, CV) are only for HR,
     * Superadmin and that employee. Judged on the resolved file, so no spelling of the address skips it.
     */
    private function mayOpen(string $file): bool
    {
        $root = realpath(Storage::disk('uploads')->path(''));
        $segments = explode('/', str_replace('\\', '/', substr($file, strlen($root) + 1)));

        if (strcasecmp($segments[0], 'Employees') !== 0) {
            return true;
        }

        $admin = app(AdminContext::class)->current();

        if ($admin && ($admin->isSuperadmin() || $admin->isHrAdmin())) {
            return true;
        }

        $user = Auth::guard('web')->user();

        return $user !== null
            && ((string) $user->id === ($segments[1] ?? '') || app(HrDirectoryService::class)->canView($user));
    }

    /** The file inside the uploads folder, also trying each known sub-folder. */
    private function locate(string $path): ?string
    {
        if ($path === '' || str_contains($path, "\0")) {
            return null;
        }

        $root = realpath(Storage::disk('uploads')->path(''));

        if ($root === false) {
            return null;
        }

        foreach (['', ...array_map(fn ($folder) => $folder.'/', self::SUB_FOLDERS)] as $folder) {
            $file = realpath($root.'/'.$folder.$path);

            if ($file !== false && is_file($file) && str_starts_with($file, $root.DIRECTORY_SEPARATOR)
                && ! str_starts_with(basename($file), '.')) {
                return $file;
            }
        }

        return null;
    }
}
