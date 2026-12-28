<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/*
 * Replaces: hrms-java/.../service/AnalyticsMetrics.java
 * Record shapes: attendance {date, status, workMode, in, out, hours, remarks}; leave {type, start, end, days, status,
 * remarks, converted}; claim {category, tripType, amount, date, status, remarks, penalty}. Dates are "Y-m-d".
 */
class AnalyticsMetrics
{
    public const LATE_AFTER = '09:15';
    public const SHIFT_START = '09:00';
    /** Changed on request (28 Dec 2026): by purpose, and flagged as soon as it has passed (CashAdvanceSettlement). */
    public const CASH_ADVANCE_RECEIPT_PERIOD = '48 hours (purchase) or 2 weeks (outstation)';
    public const LONG_DAY_HOURS = 11.0;
    public const LONG_DAY_CLOCK_OUT = '20:30:00';
    public const LONG_DAYS_CHECK_IN = 3;
    public const LOW_CONFIDENCE_DAYS = 10;
    public const HIGH_CONFIDENCE_DAYS = 30;
    public const TREND_MIN_DAYS = 5;
    public const MIN_BASELINE_PEOPLE = 5;

    private const EMAIL = '/[\w.+-]+@[\w-]+(?:\.[\w-]+)+/';
    private const URL = '/\b(?:https?:\/\/|www\.)\S+/i';
    private const NRIC = '/\b\d{6}-?\d{2}-?\d{4}\b/';
    private const PHONE = '/(?<![\w-])(?:\+?6?0)(?:1\d|[2-9])[- ]?\d{3,4}[- ]?\d{4}\b/';
    private const LONG_NUMBER = '/\b\d{8,}\b/';
    private const NOT_NAMES = ['bin', 'binti', 'bte', 'a/l', 'a/p', 'anak', 'the', 'and', 'staff', 'tech', 'hod', 'admin',
        'manager', 'supervisor', 'user', 'test', 'super', 'finance', 'office', 'team', 'ceo'];

    public static function isMissedPunch(array $a, string $today): bool
    {
        return strcasecmp((string) $a['status'], 'MISSED_PUNCH') === 0
            || ($a['in'] !== null && $a['out'] === null && $a['date'] < $today);
    }

    public static function isLate(array $a): bool
    {
        return strcasecmp((string) $a['status'], 'LATE') === 0;
    }

    public static function isLongDay(array $a): bool
    {
        return $a['hours'] >= self::LONG_DAY_HOURS
            || ($a['out'] !== null && substr($a['out'], 11, 8) > self::LONG_DAY_CLOCK_OUT);
    }

    public static function isAutoConvertedMc(array $l): bool
    {
        return ! empty($l['converted'])
            || strcasecmp((string) $l['status'], 'AUTO_CONVERTED') === 0
            || str_contains(mb_strtolower((string) $l['remarks']), 'auto-converted');
    }

    /** Emergency Leave and auto-converted Medical Leave only. */
    public static function isUnplanned(array $l): bool
    {
        return strcasecmp((string) $l['type'], 'EL') === 0 || self::isAutoConvertedMc($l);
    }

    public static function counts(?string $status): bool
    {
        return $status === null || ! in_array(strtoupper($status), ['REJECTED', 'EXPIRED', 'CANCELLED', 'DRAFT'], true);
    }

    /** One entry per calendar month from $from to $today; nothing after today is counted. */
    public static function monthlyTrend(array $attendance, array $leaves, array $claims, string $from, string $today): array
    {
        $months = [];
        $last = substr($today, 0, 7);
        for ($m = CarbonImmutable::parse($from)->startOfMonth(); $m->format('Y-m') <= $last; $m = $m->addMonth()) {
            $months[$m->format('Y-m')] = self::month($m->format('Y-m'));
        }
        $inWindow = fn (?string $date) => $date !== null && $date >= $from && $date <= $today ? substr($date, 0, 7) : null;

        foreach ($attendance as $a) {
            if (($key = $inWindow($a['date'])) === null) {
                continue;
            }
            $months[$key]['attendanceDays']++;
            $months[$key]['lateArrivals'] += (int) self::isLate($a);
            $months[$key]['missedPunches'] += (int) self::isMissedPunch($a, $today);
            $months[$key]['longDays'] += (int) self::isLongDay($a);
            if ($a['hours'] > 0) {
                $months[$key]['hoursSum'] += $a['hours'];
                $months[$key]['hoursDays']++;
            }
        }
        foreach ($leaves as $l) {
            if (self::counts($l['status']) && self::isUnplanned($l) && ($key = $inWindow($l['start'])) !== null) {
                $months[$key]['unplannedLeaveDays'] += max(1, $l['days']);
            }
        }
        foreach ($claims as $c) {
            if (self::counts($c['status']) && ($key = $inWindow($c['date'])) !== null) {
                $months[$key]['claimCount']++;
            }
        }

        return array_values($months);
    }

    public static function month(string $month): array
    {
        return ['month' => $month, 'attendanceDays' => 0, 'lateArrivals' => 0, 'missedPunches' => 0, 'longDays' => 0,
            'unplannedLeaveDays' => 0, 'claimCount' => 0, 'hoursSum' => 0.0, 'hoursDays' => 0];
    }

    public static function averageHours(array $m): float
    {
        return $m['hoursDays'] === 0 ? 0.0 : $m['hoursSum'] / $m['hoursDays'];
    }

    /** [direction, explanation]: the first against the last month that has enough attendance days. */
    public static function trend(array $months): array
    {
        $usable = array_values(array_filter($months, fn ($m) => $m['attendanceDays'] >= self::TREND_MIN_DAYS));
        if (count($usable) < 2) {
            return ['INSUFFICIENT_DATA', 'Fewer than 2 months have '.self::TREND_MIN_DAYS.' or more attendance days to compare.'];
        }
        [$first, $last] = [$usable[0], $usable[count($usable) - 1]];
        $issues = fn ($m) => $m['lateArrivals'] + $m['missedPunches'];
        $before = $issues($first) / $first['attendanceDays'];
        $after = $issues($last) / $last['attendanceDays'];
        $direction = $after <= $before - 0.10 ? 'IMPROVING' : ($after >= $before + 0.10 ? 'DECLINING' : 'STABLE');

        return [$direction, 'Late arrivals and missed punches: '.$issues($first)." of {$first['attendanceDays']} days in "
            .self::label($first['month']).', '.$issues($last)." of {$last['attendanceDays']} days in ".self::label($last['month']).'.'];
    }

    /** "Nov 2026" from "2026-11". */
    public static function label(string $month): string
    {
        return CarbonImmutable::parse($month.'-01')->format('M Y');
    }

    public static function longDayMonths(array $months): array
    {
        return array_values(array_filter($months, fn ($m) => $m['longDays'] >= self::LONG_DAYS_CHECK_IN));
    }

    /** Department averages per person per month, or null when too few colleagues have attendance. @param array<array> $colleagues */
    public static function baseline(array $colleagues): ?array
    {
        $b = ['people' => 0, 'lateArrivals' => 0.0, 'missedPunches' => 0.0, 'averageHours' => 0.0, 'longDays' => 0.0,
            'unplannedLeaveDays' => 0.0, 'claimCount' => 0.0];
        $fields = ['lateArrivals', 'missedPunches', 'longDays', 'unplannedLeaveDays', 'claimCount'];

        foreach ($colleagues as $months) {
            $active = array_filter($months, fn ($m) => $m['attendanceDays'] > 0);
            if ($active === []) {
                continue;
            }
            $b['people']++;
            foreach ($fields as $field) {
                $b[$field] += array_sum(array_column($active, $field)) / count($active);
            }
            $days = array_sum(array_column($active, 'hoursDays'));
            $b['averageHours'] += $days === 0 ? 0 : array_sum(array_column($active, 'hoursSum')) / $days;
        }
        if ($b['people'] < self::MIN_BASELINE_PEOPLE) {
            return null;
        }
        foreach ([...$fields, 'averageHours'] as $field) {
            $b[$field] /= $b['people'];
        }

        return $b;
    }

    /** [HIGH|MEDIUM|LOW, reason]. */
    public static function dataConfidence(int $attendanceDays, array $months): array
    {
        $full = count(array_filter($months, fn ($m) => $m['attendanceDays'] >= self::TREND_MIN_DAYS));
        $basis = "$attendanceDays attendance day(s) across $full month(s) with ".self::TREND_MIN_DAYS.' or more days';

        if ($attendanceDays < self::LOW_CONFIDENCE_DAYS) {
            return ['LOW', "Only $basis; fewer than ".self::LOW_CONFIDENCE_DAYS.' days is too little to judge.'];
        }

        return [$attendanceDays < self::HIGH_CONFIDENCE_DAYS || $full < 2 ? 'MEDIUM' : 'HIGH', "$basis."];
    }

    /** Free text without contact details, ID or account numbers, links and staff names, cut to $maxLength. */
    public static function scrub(?string $text, array $names, int $maxLength): ?string
    {
        if ($text === null || trim($text) === '') {
            return null;
        }
        $s = preg_replace([self::EMAIL, self::URL, self::NRIC, self::PHONE, self::LONG_NUMBER], ['[email]', '[link]', '[id]', '[phone]', '[number]'], $text);
        foreach (self::nameWords($names) as $word) {
            $s = preg_replace(self::wordPattern($word), '[name]', $s) ?? $s;
        }
        $s = trim(preg_replace(['/(\[name\]\s*)+/', '/\s+/'], ['[name] ', ' '], $s));
        if (mb_strlen($s) > $maxLength) {
            $s = trim(mb_substr($s, 0, max(0, $maxLength - 1))).'…';
        }

        return $s === '' ? null : $s;
    }

    /** Full names first (longest first), then their single words of 3 or more letters. */
    public static function nameWords(array $names): array
    {
        $full = $words = [];
        foreach ($names as $name) {
            $name = trim((string) $name);
            if (mb_strlen($name) < 3) {
                continue;
            }
            $full[] = $name;
            foreach (preg_split('/[\s,.]+/', $name) as $word) {
                if (mb_strlen($word) >= 3 && ! in_array(mb_strtolower($word), self::NOT_NAMES, true) && ! in_array($word, $words, true)) {
                    $words[] = $word;
                }
            }
        }
        usort($full, fn ($a, $b) => mb_strlen($b) - mb_strlen($a));

        return [...$full, ...$words];
    }

    /** What the outbound text still holds that looks like personal data. */
    public static function findPersonalData(string $outbound, array $names): array
    {
        $found = [];
        foreach ([[self::EMAIL, 'an e-mail address'], [self::NRIC, 'an IC number'], [self::PHONE, 'a phone number']] as [$pattern, $what]) {
            if (preg_match($pattern, $outbound)) {
                $found[] = $what;
            }
        }
        foreach (self::nameWords($names) as $word) {
            if (preg_match(self::wordPattern($word), $outbound)) {
                $found[] = 'a staff name';
                break;
            }
        }

        return $found;
    }

    private static function wordPattern(string $word): string
    {
        return '/(?<![\p{L}\p{N}])'.preg_quote($word, '/').'(?![\p{L}\p{N}])/iu';
    }
}
