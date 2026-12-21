<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

// Replaces: hrms-java/.../dao/CalendarDAO.java and model/CalendarEntry.java
class CalendarService
{
    private const LEAVE_SQL = 'SELECT lr.id, u.full_name AS applicant_name, lr.start_date, '
        .'COALESCE(lr.end_date, lr.start_date) AS end_date, lr.leave_type, lr.status, lr.remarks, d.name AS department_name '
        .'FROM leave_requests lr JOIN users u ON lr.user_id = u.id LEFT JOIN departments d ON u.department_id = d.id ';

    private const ACTIVITY_SQL = 'SELECT ar.id, u.full_name AS applicant_name, ar.category, ar.activity_name, ar.activity_date, '
        .'ar.start_time, ar.end_time, ar.location, ar.client_name, ar.activity_details, d.name AS department_name '
        .'FROM activity_reports ar JOIN users u ON ar.user_id = u.id LEFT JOIN departments d ON u.department_id = d.id ';

    private const MILEAGE_SQL = "SELECT c.id, u.full_name AS applicant_name, c.purchase_date, CONCAT('Destination: ', c.destination) AS details, "
        .'d.name AS department_name FROM claims c JOIN users u ON c.user_id = u.id LEFT JOIN departments d ON u.department_id = d.id '
        ."WHERE c.claim_type = 'MILEAGE' AND c.status = 'COMPLETED' ";

    /** Type => [label, colour, border, badge classes, badge text]; anything else is shown as Annual Leave. */
    private const STYLES = [
        'MC' => ['Medical Leave', '#e11d48', '#be123c', 'bg-rose-500/20 border-rose-500/40 text-rose-300', 'MC'],
        'EL' => ['Emergency Leave', '#f59e0b', '#d97706', 'bg-amber-500/20 border-amber-500/40 text-amber-300', 'EL'],
        'UL' => ['Unpaid Leave', '#a855f7', '#9333ea', 'bg-purple-500/20 border-purple-500/40 text-purple-300', 'UL'],
        'UNPAID_LEAVE' => ['Unpaid Leave', '#a855f7', '#9333ea', 'bg-purple-500/20 border-purple-500/40 text-purple-300', 'UL'],
        'HL' => ['Hospitalization', '#6366f1', '#4f46e5', 'bg-indigo-500/20 border-indigo-500/40 text-indigo-300', 'HL'],
        'OUTSTATION' => ['Outstation', '#0284c7', '#0369a1', 'bg-sky-500/20 border-sky-500/40 text-sky-300', 'Outstation'],
        'MILEAGE' => ['Outstation', '#0284c7', '#0369a1', 'bg-sky-500/20 border-sky-500/40 text-sky-300', 'Outstation'],
        'HOLIDAY' => ['Public Holiday', '#dc2626', '#b91c1c', 'bg-red-500/20 border-red-500/40 text-red-300', 'Holiday'],
        'AL' => ['Annual Leave', '#059669', '#047857', 'bg-emerald-500/20 border-emerald-500/40 text-emerald-300', 'AL'],
    ];

    private const CATEGORIES = ['MEETING' => 'Meeting', 'TRAINING' => 'Training', 'OUTSTATION' => 'Outstation', 'SUPPORT' => 'Support'];

    public function __construct(private HolidayService $holidays) {}

    /** Everything on the calendar, oldest first. */
    public function all(): array
    {
        $list = array_merge(
            $this->leaves(DB::select(self::LEAVE_SQL."WHERE lr.status IN ('APPROVED', 'COMPLETED') ORDER BY lr.start_date ASC")),
            $this->activities(DB::select(self::ACTIVITY_SQL."WHERE ar.status = 'APPROVED' ORDER BY ar.activity_date ASC, ar.start_time ASC")),
            $this->mileage(DB::select(self::MILEAGE_SQL.'AND c.purchase_date IS NOT NULL ORDER BY c.purchase_date ASC')),
            $this->publicHolidays(),
        );

        usort($list, function (array $a, array $b) {
            return ($a['start'] <=> $b['start'])
                ?: (($a['startTime'] !== null) <=> ($b['startTime'] !== null))
                ?: ($a['startTime'] <=> $b['startTime']);
        });

        return $list;
    }

    /** Leave, activities and outstation trips on one day (no holidays, as in Java). */
    public function onDate(string $date): array
    {
        return array_merge(
            $this->leaves(DB::select(self::LEAVE_SQL.'WHERE lr.start_date <= ? AND COALESCE(lr.end_date, lr.start_date) >= ? '
                ."AND lr.status IN ('APPROVED', 'COMPLETED') ORDER BY lr.start_date ASC", [$date, $date])),
            $this->activities(DB::select(self::ACTIVITY_SQL."WHERE ar.activity_date = ? AND ar.status = 'APPROVED' ORDER BY ar.start_time ASC", [$date])),
            $this->mileage(DB::select(self::MILEAGE_SQL.'AND c.purchase_date = ? ORDER BY c.id ASC', [$date])),
        );
    }

    /**
     * Today's two side lists.
     *
     * @return array{0: list<array>, 1: list<array>} [on leave, activities and outstation]
     */
    public function today(array $entries): array
    {
        $today = now()->format('Y-m-d');
        $leaves = $activities = [];

        foreach ($entries as $entry) {
            if ($entry['start'] > $today || $entry['end'] < $today) {
                continue;
            }

            if ($entry['isActivity'] || in_array(strtoupper($entry['leaveType']), ['OUTSTATION', 'MILEAGE'], true)) {
                $activities[] = $entry;
            } elseif (! $entry['isHoliday']) {
                $leaves[] = $entry;
            }
        }

        return [$leaves, $activities];
    }

    /** The event objects FullCalendar reads; keys as in CalendarDAO.toJson. */
    public function events(array $entries): array
    {
        return array_map(function (array $e) {
            $next = fn (string $date) => CarbonImmutable::parse($date)->addDay()->format('Y-m-d');
            $end = null;

            if (! $e['isActivity']) {
                $start = $e['start'];
                $end = $next($e['end']);
            } else {
                $start = $e['startTime'] !== null ? $e['start'].'T'.$e['startTime'] : $e['start'];

                if ($e['endTime'] !== null) {
                    // An end at or before the start is left out.
                    $end = $e['startTime'] !== null && $e['endTime'] <= $e['startTime'] ? null : $e['start'].'T'.$e['endTime'];
                } elseif ($e['startTime'] === null) {
                    $end = $next($e['start']);
                }
            }

            $flat = fn ($value) => str_replace(["\n", "\r", "\t"], ' ', (string) $value);
            [$startTime, $endTime] = [$this->time12($e['startTime']), $this->time12($e['endTime'])];
            $formatted = $this->formattedTime($startTime, $endTime);
            $department = $flat($e['department'] ?? 'General');
            $details = $flat($e['details']);
            $common = [
                'applicantName' => $flat($e['applicantName']), 'department' => $department, 'details' => $details,
                'category' => $flat($e['category']), 'activityTitle' => $flat($e['activityTitle']),
                'location' => $flat($e['location']), 'clientName' => $flat($e['clientName']),
                'formattedTime' => $formatted, 'typeLabel' => $flat($e['typeLabel']), 'status' => $e['status'],
                'startDate' => $e['start'], 'endDate' => $e['end'],
            ];

            return ['id' => $e['id'], 'title' => $flat($this->title($e)), 'leaveType' => $e['leaveType']] + $common
                + ['start' => $start] + ($end === null ? [] : ['end' => $end]) + [
                    'allDay' => $e['allDay'],
                    'backgroundColor' => $e['color'],
                    'borderColor' => $e['borderColor'],
                    'textColor' => '#ffffff',
                    'className' => $e['isActivity'] ? 'bg-indigo-600 text-white' : '',
                    'extendedProps' => $common + [
                        'isActivity' => $e['isActivity'], 'isHoliday' => $e['isHoliday'],
                        'categoryLabel' => $flat($e['typeLabel']), 'description' => $details,
                        'startTime' => $startTime, 'endTime' => $endTime,
                        'dateRange' => $e['start'] === $e['end'] ? $e['start'] : $e['start'].' to '.$e['end'],
                        'date' => $e['start'],
                    ],
                ];
        }, array_values($entries));
    }

    private function leaves(array $rows): array
    {
        return array_map(fn ($r) => $this->entry((int) $r->id, $r->applicant_name, $r->start_date, $r->end_date,
            $r->leave_type ?? 'AL', $r->department_name, $r->remarks, ['status' => $r->status ?? 'APPROVED']), $rows);
    }

    private function mileage(array $rows): array
    {
        return array_map(fn ($r) => $this->entry((int) $r->id + 200000, $r->applicant_name, $r->purchase_date, $r->purchase_date,
            'OUTSTATION', $r->department_name, $r->details), $rows);
    }

    private function activities(array $rows): array
    {
        return array_map(function ($r) {
            $category = $r->category !== null ? strtoupper($r->category) : 'SUPPORT';
            $label = self::CATEGORIES[$category] ?? $category;

            return $this->entry((int) $r->id + 100000, $r->applicant_name, $r->activity_date, $r->activity_date,
                'ACTIVITY', $r->department_name, $r->activity_details, [
                    'isActivity' => true, 'category' => $category, 'activityTitle' => $r->activity_name,
                    'startTime' => $r->start_time, 'endTime' => $r->end_time, 'location' => $r->location,
                    'clientName' => $r->client_name, 'allDay' => $r->start_time === null && $r->end_time === null,
                    'typeLabel' => $label, 'badgeText' => $label, 'badgeBg' => 'bg-indigo-600 text-white',
                    'color' => '#4f46e5', 'borderColor' => '#4338ca',
                ]);
        }, $rows);
    }

    /** Last, this and next year. */
    private function publicHolidays(): array
    {
        $list = [];

        try {
            for ($year = now()->year - 1; $year <= now()->year + 1; $year++) {
                $id = 300000 + $year * 1000;
                $found = $this->holidays->between(CarbonImmutable::create($year, 1, 1), CarbonImmutable::create($year, 12, 31));

                foreach ($found as $date => $name) {
                    $list[] = $this->entry($id++, $name, $date, $date, 'HOLIDAY', 'National', $name, ['isHoliday' => true]);
                }
            }
        } catch (Throwable $e) {
            report($e);
        }

        return $list;
    }

    private function entry(int $id, ?string $name, ?string $start, ?string $end, string $type, ?string $department, ?string $details, array $extra = []): array
    {
        [$label, $color, $border, $badgeBg, $badgeText] = self::STYLES[strtoupper($type)] ?? self::STYLES['AL'];

        return $extra + [
            'id' => $id, 'applicantName' => $name, 'start' => (string) $start, 'end' => (string) ($end ?? $start),
            'leaveType' => $type, 'department' => $department, 'details' => $details,
            'typeLabel' => $label, 'color' => $color, 'borderColor' => $border, 'badgeBg' => $badgeBg, 'badgeText' => $badgeText,
            'isActivity' => false, 'isHoliday' => false, 'category' => null, 'activityTitle' => null,
            'startTime' => null, 'endTime' => null, 'location' => null, 'clientName' => null,
            'allDay' => true, 'status' => 'APPROVED',
        ];
    }

    private function title(array $e): string
    {
        if ($e['isHoliday']) {
            return '[Holiday] '.($e['details'] ?? $e['applicantName']);
        }

        if (! $e['isActivity']) {
            return $e['applicantName'].' ('.$e['badgeText'].')';
        }

        $name = trim((string) $e['applicantName']) ?: 'Employee';
        $what = trim((string) $e['activityTitle']) ?: trim((string) $e['details']);

        return '['.$e['typeLabel'].'] '.$name.($what !== '' ? ' - '.$what : '');
    }

    private function time12(?string $time): string
    {
        return $time === null ? '' : date('h:i A', strtotime($time));
    }

    private function formattedTime(string $start, string $end): string
    {
        if ($start !== '' && $end !== '') {
            return $start.' - '.$end;
        }

        return $start !== '' ? $start : ($end !== '' ? 'Until '.$end : 'All Day');
    }
}
