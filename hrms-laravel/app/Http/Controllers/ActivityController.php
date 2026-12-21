<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsParameters;
use App\Http\Controllers\Concerns\ReadsUploads;
use App\Models\User;
use App\Services\ActivityNotifier;
use App\Services\ActivityService;
use App\Services\AdminContext;
use App\Services\LeaveSweepService;
use App\Services\PdfExport;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

// Replaces: hrms-java/.../controller/activity/ActivityController.java
class ActivityController extends Controller
{
    use ReadsParameters, ReadsUploads;

    private const CATEGORIES = ['MEETING', 'TRAINING', 'OUTSTATION', 'SUPPORT'];

    public function __construct(private ActivityService $activities) {}

    public function index(LeaveSweepService $sweep, AdminContext $admins): View
    {
        $sweep->run(); // Java: getActivityHistory() runs expireOverduePendingRequests(), which does all of the sweep

        $user = $this->staff();
        // S6: an admin without a staff login has no activity of their own; 0 matches no rows.
        $userId = (int) ($user?->id ?? 0);
        $admin = $user ? null : $admins->current();

        return view('activity.index', [
            'pageTitle' => 'Activity Reporting',
            'history' => $this->activities->history($userId),
            'errorMsg' => session('error'),
            'successMsg' => session('message'),
            'pdfUser' => [
                'moduleName' => 'Activity',
                'userName' => $user?->full_name ?? $admin?->username ?? 'Super Admin',
                'staffId' => 'EMP-'.($user?->id ?? $admin?->id),
                'department' => $user ? ((string) $user->sessionDepartment() ?: '—') : 'Management',
                'logoBase64' => PdfExport::logoBase64(),
            ],
        ]);
    }

    public function store(Request $request, ActivityNotifier $notifier): RedirectResponse
    {
        $user = $this->staff();

        $category = (string) $this->param($request, 'category');
        $name = (string) $this->param($request, 'activityName');
        $dateText = (string) $this->param($request, 'activityDate');

        if (trim($category) === '' || trim($name) === '' || trim($dateText) === '') {
            return $this->error('Missing required fields.');
        }

        try {
            $date = $this->date($dateText);
            if ($date === null) {
                return $this->error('Invalid date format. Please use the date picker.');
            }

            $start = $this->time($this->param($request, 'startTime'));
            $end = $this->time($this->param($request, 'endTime'));
            if ($start === false || $end === false) {
                return $this->error('Invalid time format. Please use the time picker.');
            }

            $text = fn (string $field) => ($value = $this->param($request, $field)) !== null ? trim((string) $value) : null;

            $data = [
                'user_id' => (int) ($user?->id ?? 0),
                'category' => strtoupper($category),
                'activity_name' => trim($name),
                'activity_date' => $date->format('Y-m-d'),
                'start_time' => $start,
                'end_time' => $end,
                'location' => $text('location'),
                'client_name' => $text('clientName'),
                'activity_details' => $text('activityDetails'),
            ];

            $file = $this->upload($request, 'attachment');
            if ($file !== null && $user !== null) {
                $data['document_url'] = $this->activities->storeAttachment($file, (int) $user->id);
            }

            // Only staff can submit; an unknown category is refused by the database, as in Java.
            $id = $user !== null && in_array($data['category'], self::CATEGORIES, true)
                ? $this->activities->insert($data)
                : null;

            if ($id === null) {
                return $this->error('Activity report was not submitted. Please check the details and try again.');
            }

            $notifier->submitted($user, $category, trim($name), $dateText);

            return redirect()->route('activity.index')->with('message', 'Activity report submitted successfully.');
        } catch (Throwable $e) {
            if (method_exists($e, 'getStatusCode')) {
                throw $e; // e.g. the 10 MB upload limit
            }
            report($e);

            return $this->error('Activity report was not submitted. Please try again.');
        }
    }

    private function date(string $value): ?CarbonImmutable
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', trim($value), $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return CarbonImmutable::parse(trim($value))->startOfDay();
    }

    /** null = not given; false = not a valid time; else HH:MM:SS (Java adds ":00" to a 5-character value). */
    private function time(mixed $value): string|false|null
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        $text = (string) $value;
        $text = strlen($text) === 5 ? $text.':00' : $text;

        if (! preg_match('/^(\d{1,2}):(\d{2}):(\d{2})$/D', $text, $m) || (int) $m[1] > 23 || (int) $m[2] > 59 || (int) $m[3] > 59) {
            return false;
        }

        return sprintf('%02d:%s:%s', (int) $m[1], $m[2], $m[3]);
    }

    private function staff(): ?User
    {
        return auth('web')->user();
    }

    private function error(string $message): RedirectResponse
    {
        return redirect()->route('activity.index')->with('error', $message);
    }
}
