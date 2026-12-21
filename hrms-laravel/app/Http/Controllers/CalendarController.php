<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsParameters;
use App\Services\CalendarService;
use Illuminate\Http\Request;
use Throwable;

// Replaces: hrms-java/.../controller/CalendarController.java
// Public on purpose, as in Java (P8 in the plan).
class CalendarController extends Controller
{
    use ReadsParameters;

    public function __construct(private CalendarService $calendar) {}

    public function index(Request $request)
    {
        // The old "?action=absences&date=" address of the JSON list.
        if (trim((string) $this->param($request, 'date')) !== '') {
            return $this->absences($request);
        }

        $entries = $this->calendar->all();
        [$todayLeaves, $todayActivities] = $this->calendar->today($entries);

        return view('calendar.index', [
            'events' => $this->calendar->events($entries),
            'todayLeaves' => $todayLeaves,
            'todayActivities' => $todayActivities,
        ]);
    }

    /** JSON list for one day. A missing or unreadable date gives an empty list. */
    public function absences(Request $request)
    {
        $date = trim((string) $this->param($request, 'date'));

        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return response()->json([]);
        }

        try {
            return response()->json($this->calendar->events($this->calendar->onDate($date)));
        } catch (Throwable $e) {
            report($e);

            return response()->json([]);
        }
    }
}
