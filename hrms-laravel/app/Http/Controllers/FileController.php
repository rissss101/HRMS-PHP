<?php

namespace App\Http\Controllers;

use App\Services\FileAccessService;
use App\Services\FileVault;
use Illuminate\Http\Request;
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
        $path = ltrim(trim(rawurldecode($request->path())), '/');
        $path = preg_replace('#^claims?/#i', '', $path);
        $path = preg_replace('#^uploads?/#i', '', $path);

        $file = $this->locate(ltrim($path, '/'));
        abort_if($file === null, 404);
        $relative = $this->relative($file);
        abort_unless(app(FileAccessService::class)->mayOpen($relative), 403, 'Access denied.'); // P6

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

        if (str_starts_with(strtolower($relative), 'media/')) {
            $response->setPrivate();
            $response->setMaxAge(86400);
        } else {
            // Not kept by the browser: the next person to sign in on the same computer must pass the check too.
            $response->headers->set('Cache-Control', 'private, no-store');
        }

        return $response;
    }

    /** The path inside the uploads folder. The check uses the resolved file, so no spelling of the address skips it. */
    private function relative(string $file): string
    {
        $root = realpath(Storage::disk('uploads')->path(''));

        return str_replace('\\', '/', substr($file, strlen($root) + 1));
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
