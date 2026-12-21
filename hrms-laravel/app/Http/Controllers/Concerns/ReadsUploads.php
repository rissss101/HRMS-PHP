<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/** request.getPart() with the limits of the Java @MultipartConfig: 10 MB per file. */
trait ReadsUploads
{
    /** The first of these fields that holds a non-empty file. */
    protected function upload(Request $request, string ...$names): ?UploadedFile
    {
        foreach ($names as $name) {
            $file = $request->file($name);

            if (! $file instanceof UploadedFile || $file->getError() === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            abort_if(in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true), 413);

            if ($file->isValid() && $file->getSize() > 0) {
                abort_if($file->getSize() > 10 * 1024 * 1024, 413);

                return $file;
            }
        }

        return null;
    }

    /** The type test of the Java servlets. */
    protected function isImageOrPdf(UploadedFile $file): bool
    {
        $type = (string) $file->getClientMimeType();

        return str_contains($type, 'image/') || str_contains($type, 'pdf');
    }
}
