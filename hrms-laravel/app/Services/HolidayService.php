<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/*
 * Replaces: hrms-java/.../util/HolidayAPIService.java
 * A year = Google's list (or, when Google is unreachable, the saved copy in public_holidays; the built-in list only
 * when there is no copy), minus the dates the Superadmin removed, plus the ones the Superadmin added.
 * A live Google result is cached for a day; a fallback is retried after an hour.
 */
class HolidayService
{
    private const URL = 'https://www.googleapis.com/calendar/v3/calendars/en.malaysia%23holiday%40group.v.calendar.google.com/events';

    /** Used when Google cannot be reached and there is no saved copy. */
    private const BASELINE = [
        2025 => [
            '01-01' => "New Year's Day", '05-01' => 'Labour Day', '08-31' => 'National Day (Merdeka)',
            '09-16' => 'Malaysia Day', '12-25' => 'Christmas Day',
        ],
        2026 => [
            '01-01' => "New Year's Day", '01-27' => 'Chinese New Year Day 1', '01-28' => 'Chinese New Year Day 2',
            '02-01' => 'Federal Territory Day', '03-21' => 'Nuzul Al-Quran', '04-03' => 'Hari Raya Aidilfitri Day 1',
            '04-04' => 'Hari Raya Aidilfitri Day 2', '05-01' => 'Labour Day', '05-12' => 'Wesak Day',
            '06-01' => "Yang di-Pertuan Agong's Birthday", '06-10' => 'Hari Raya Aidiladha', '07-01' => 'Awal Muharram',
            '08-31' => 'National Day (Merdeka)', '09-09' => 'Maulidur Rasul', '09-16' => 'Malaysia Day',
            '10-28' => 'Deepavali', '12-25' => 'Christmas Day',
        ],
        2027 => [
            '01-01' => "New Year's Day", '05-01' => 'Labour Day', '08-31' => 'National Day (Merdeka)',
            '09-16' => 'Malaysia Day', '12-25' => 'Christmas Day',
        ],
    ];

    public function name(CarbonInterface $date): ?string
    {
        return $this->forYear($date->year)[$date->format('Y-m-d')] ?? null;
    }

    /** @return array<string, string> holidays from $start to $end, in date order */
    public function between(CarbonInterface $start, CarbonInterface $end): array
    {
        $found = [];
        for ($year = $start->year; $year <= $end->year; $year++) {
            foreach ($this->forYear($year) as $date => $name) {
                if ($date >= $start->format('Y-m-d') && $date <= $end->format('Y-m-d')) {
                    $found[$date] = $name;
                }
            }
        }
        ksort($found);

        return $found;
    }

    /** Days from $start to $end that are not a Saturday, Sunday or public holiday. */
    public function workingDays(CarbonInterface $start, CarbonInterface $end): int
    {
        $holidays = $this->between($start, $end);
        $days = 0;
        for ($day = $start->toImmutable(); $day <= $end; $day = $day->addDay()) {
            if (! $day->isWeekend() && ! isset($holidays[$day->format('Y-m-d')])) {
                $days++;
            }
        }

        return $days;
    }

    /** @return array<string, string> date (Y-m-d) => holiday name */
    public function forYear(int $year): array
    {
        return $this->load($year)['holidays'];
    }

    /** Google (or fallback) holidays of the year, before what the Superadmin added or removed. */
    public function baseHolidays(int $year): array
    {
        return $this->load($year)['base'];
    }

    /** False when the year is served from the saved copy because Google could not be reached. */
    public function isFromGoogle(int $year): bool
    {
        return $this->load($year)['google'];
    }

    /** Applies changes in public_holidays to a cached year at once, without calling Google again. */
    public function refresh(int $year): void
    {
        $cached = Cache::get($this->key($year));
        if ($cached === null) {
            return;
        }
        $rows = $this->savedRows($year);
        $base = $cached['google'] ? $cached['base'] : $this->fallback($year, $rows);
        $this->remember($year, $base, $rows, $cached['google'], $cached['until']);
    }

    private function key(int $year): string
    {
        return 'leave.holidays.'.$year;
    }

    private function load(int $year): array
    {
        $cached = Cache::get($this->key($year));
        if ($cached !== null && $cached['until'] > now()->timestamp) {
            return $cached;
        }

        $google = abs($year - now()->year) <= 5 ? $this->fromGoogle($year) : null;
        $rows = $this->savedRows($year);

        return $this->remember($year, $google ?? $this->fallback($year, $rows), $rows, $google !== null,
            ($google !== null ? now()->addDay() : now()->addHour())->timestamp);
    }

    private function remember(int $year, array $base, array $rows, bool $google, int $until): array
    {
        $holidays = $base;
        foreach ($rows as $row) {
            if ($row->is_excluded ?? false) {
                unset($holidays[$row->holiday_date]);
            } elseif (strcasecmp((string) ($row->source ?? ''), 'MANUAL') === 0) {
                $holidays[$row->holiday_date] = $row->description ?? 'Public Holiday';
            }
        }
        ksort($holidays);

        $value = ['base' => $base, 'holidays' => $holidays, 'google' => $google, 'until' => $until];
        Cache::put($this->key($year), $value, max(1, $until - now()->timestamp));

        return $value;
    }

    /** The year's public_holidays rows. Before the Manage Leave columns exist they are plain saved dates. */
    private function savedRows(int $year): array
    {
        try {
            return DB::table('public_holidays')->whereBetween('holiday_date', ["$year-01-01", "$year-12-31"])->get()->all();
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    private function fromGoogle(int $year): ?array
    {
        try {
            $response = Http::connectTimeout(4)->timeout(5)
                // Java sends this referrer; the API key may be restricted to it.
                ->withHeaders(['Referer' => 'http://localhost:8080/HRMS/'])
                ->acceptJson()
                ->get(self::URL.'?'.http_build_query([
                    'key' => config('services.google.calendar_key'),
                    'timeMin' => $year.'-01-01T00:00:00Z',
                    'timeMax' => $year.'-12-31T23:59:59Z',
                    'singleEvents' => 'true',
                ]));

            if ($response->status() !== 200) {
                Log::warning('Google Calendar returned HTTP '.$response->status().' for '.$year);

                return null;
            }

            $holidays = [];
            foreach ((array) $response->json('items') as $event) {
                $date = (string) ($event['start']['date'] ?? '');
                $observance = str_starts_with(strtolower(trim((string) ($event['description'] ?? ''))), 'observance');

                if (preg_match('/^'.$year.'-\d{2}-\d{2}$/', $date) && ! $observance) {
                    $holidays[$date] = trim((string) ($event['summary'] ?? 'Public Holiday'));
                }
            }

            if ($holidays === []) {
                return null;
            }

            ksort($holidays);
            $this->copyToDatabase($holidays);

            return $holidays;
        } catch (Throwable $e) {
            // The message can contain the request URL and so the key; log the type only.
            Log::warning('Google Calendar request failed for '.$year.': '.$e::class);

            return null;
        }
    }

    /** The saved copy of Google's list, or the built-in list when there is none. */
    private function fallback(int $year, array $rows): array
    {
        $holidays = [];
        foreach ($rows as $row) {
            if (strcasecmp((string) ($row->source ?? ''), 'MANUAL') !== 0) {
                $holidays[(string) $row->holiday_date] = $row->description ?? 'Public Holiday';
            }
        }
        if ($holidays === []) {
            foreach (self::BASELINE[$year] ?? [] as $day => $name) {
                $holidays[$year.'-'.$day] = $name;
            }
        }
        ksort($holidays);

        return $holidays;
    }

    private function copyToDatabase(array $holidays): void
    {
        try {
            DB::table('public_holidays')->insertOrIgnore(array_map(
                fn ($date, $name) => ['holiday_date' => $date, 'description' => $name],
                array_keys($holidays), array_values($holidays),
            ));
        } catch (Throwable $e) {
            report($e); // secondary to the cached list
        }
    }
}
