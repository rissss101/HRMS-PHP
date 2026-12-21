<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserDocument;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/*
 * Replaces: hrms-java/.../controller/onboarding/OnboardingController.java (file storage)
 * and UserDAO.completeOnboarding / insertUserDocument.
 */
class OnboardingService
{
    /**
     * Saves a document as Employees/<id>/<name>.<ext> and returns the path stored in the database.
     * Any file type is accepted, as in Java; it is kept outside public/ and can never run.
     */
    public function storeDocument(int $userId, UploadedFile $file, string $name): string
    {
        $original = $file->getClientOriginalName();
        $extension = str_contains($original, '.') ? strtolower(substr($original, strrpos($original, '.') + 1)) : '';
        $extension = substr(preg_replace('/[^a-z0-9]/', '', $extension), 0, 10);
        $fileName = $name.'.'.($extension !== '' ? $extension : 'pdf');

        if (! app(FileVault::class)->store($file, 'Employees/'.$userId, $fileName)) {
            throw new RuntimeException('Could not save '.$fileName.' for user '.$userId);
        }

        return '/Upload/Employees/'.$userId.'/'.$fileName;
    }

    /** @param array<string, ?string> $details column => value for the users row */
    public function complete(int $userId, array $details, string $icPath, string $cvPath): bool
    {
        try {
            User::findOrFail($userId)->forceFill($details + ['is_onboarded' => 1])->save();
        } catch (QueryException $e) {
            report($e);

            return false;
        }

        // A failed document row does not undo the onboarding, as in Java.
        foreach (['IC' => $icPath, 'CV' => $cvPath] as $type => $path) {
            try {
                UserDocument::create(['user_id' => $userId, 'document_type' => $type, 'file_path' => $path]);
            } catch (QueryException $e) {
                report($e);
            }
        }

        return true;
    }
}
