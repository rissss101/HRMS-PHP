<?php

namespace App\Services;

use App\Models\ActivityReport;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use RuntimeException;

/*
 * Replaces: hrms-java/.../dao/ApprovalDAO.java (insertActivity, getActivityHistory)
 * and the attachment saving of controller/activity/ActivityController.java.
 */
class ActivityService
{
    /** Newest first. Overdue pending reports are expired by the caller first, as Java does. */
    public function history(int $userId): Collection
    {
        return ActivityReport::where('user_id', $userId)
            ->orderByDesc('activity_date')
            ->orderByDesc('id')
            ->get();
    }

    /** @param array<string, mixed> $data columns of activity_reports; returns the new id or null */
    public function insert(array $data): ?int
    {
        try {
            return (int) ActivityReport::create($data + ['status' => 'PENDING'])->id;
        } catch (QueryException $e) {
            report($e);

            return null;
        }
    }

    /**
     * Saves an attachment as activities/<userId>/<uuid><ext> in the private uploads folder (encrypted)
     * and returns the value for document_url, in the same form Java stored: uploads/activities/<userId>/<name>.
     * Any file type is accepted, as in Java (S4); only a plain extension is taken from the browser's name.
     */
    public function storeAttachment(UploadedFile $file, int $userId): string
    {
        $original = (string) $file->getClientOriginalName();
        $extension = preg_match('/\.[A-Za-z0-9]{1,10}$/D', $original, $match) ? strtolower($match[0]) : '';
        $name = (string) \Illuminate\Support\Str::uuid().$extension;

        if (! app(FileVault::class)->store($file, 'activities/'.$userId, $name)) {
            throw new RuntimeException('The attachment could not be saved.');
        }

        return 'uploads/activities/'.$userId.'/'.$name;
    }
}
