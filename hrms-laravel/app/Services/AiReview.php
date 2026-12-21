<?php

namespace App\Services;

use App\Services\AnalyticsMetrics as M;
use Carbon\CarbonImmutable;

/*
 * Replaces: the local analysis of hrms-java/.../service/GeminiAnalyticsService.java (analyzeSingleLocally,
 * writeLocalReview, conflictReviewText). Works with the token EMP_TARGET only, never the real name.
 */
class AiReview
{
    public const LOOKBACK_DAYS = 100;

    private const CLOSED = ['REJECTED', 'CANCELLED'];

    public function analyse(array $ds, string $today, bool $self): array
    {
        $attendance = $ds['attendances'];
        $leaves = $ds['leaves'];
        $claims = $ds['claims'];
        $la = ['conflicts' => [], 'patterns' => [], 'strengths' => [], 'areas' => [], 'actions' => [], 'reviews' => []];
        $la['months'] = M::monthlyTrend($attendance, $leaves, $claims, $ds['from'], $today);
        $la['trend'] = M::trend($la['months']);
        $la['confidence'] = M::dataConfidence(count($attendance), $la['months']);

        $isAdvance = fn ($c) => in_array(strtoupper($c['category']), ['ADVANCE', 'CASH_ADV'], true);
        $unreconciled = fn ($c) => $isAdvance($c) && (strcasecmp($c['status'], 'INCOMPLETE') === 0 || ! empty($c['penalty']));
        $within = fn (string $date, array $l) => $date >= $l['start'] && $date <= $l['end'];

        // Claim on leave dates, and unreconciled cash advances
        foreach ($claims as $c) {
            if ($unreconciled($c)) {
                $this->conflict($la, 'HIGH', 'INCOMPLETE_CASH_ADVANCE', 'EMP_TARGET has an unreconciled Cash Advance (RM '.$this->money($c['amount'])
                    ." for use date {$c['date']}) flagged INCOMPLETE: no receipt ".M::CASH_ADVANCE_FLAG_WEEKS.' weeks after the use date (receipts are due within '
                    .M::CASH_ADVANCE_RECEIPT_HOURS.' hours).');
            }
            if (! M::counts($c['status'])) {
                continue;
            }
            foreach ($leaves as $l) {
                if (! M::counts($l['status']) || ! $within($c['date'], $l) || ($c['category'] === 'MC_EXPENSE' && $l['type'] === 'MC')) {
                    continue;
                }
                $approved = $l['status'] === 'APPROVED';
                $this->conflict($la, $approved ? 'HIGH' : 'MEDIUM', 'CLAIM_ON_LEAVE_DATE', 'EMP_TARGET submitted a '.$this->label($c['category'])
                    .' Claim (RM '.$this->money($c['amount']).") on {$c['date']} while on ".($approved ? 'approved ' : 'pending ').$this->leaveLabel($l['type'])
                    .($l['start'] === $l['end'] ? " ({$l['start']})." : " ({$l['start']} to {$l['end']})."));
            }
        }

        // Activity logged during leave
        foreach ($ds['activities'] as $a) {
            if (! M::counts($a['status'])) {
                continue;
            }
            foreach ($leaves as $l) {
                if (M::counts($l['status']) && $within($a['date'], $l)) {
                    $approved = $l['status'] === 'APPROVED';
                    $this->conflict($la, $approved ? 'HIGH' : 'MEDIUM', 'OVERLAPPING_ABSENCE', 'EMP_TARGET logged an '.$this->label($a['category'])
                        ." activity on {$a['date']} during ".($approved ? 'approved ' : 'pending ').$this->leaveLabel($l['type']).'.');
                }
            }
        }

        // Overlapping leave applications
        for ($i = 0; $i < count($leaves); $i++) {
            for ($j = $i + 1; $j < count($leaves); $j++) {
                [$a, $b] = [$leaves[$i], $leaves[$j]];
                if (M::counts($a['status']) && M::counts($b['status']) && $a['end'] >= $b['start'] && $b['end'] >= $a['start']) {
                    $this->conflict($la, 'MEDIUM', 'OVERLAPPING_ABSENCE', "EMP_TARGET has overlapping leave applications ({$a['type']} {$a['start']} to {$a['end']} and {$b['type']} {$b['start']} to {$b['end']}).");
                }
            }
        }

        // Mileage or outstation claim against the day's work mode
        foreach ($claims as $c) {
            if (! M::counts($c['status']) || ! in_array(strtoupper($c['category']), ['MILEAGE', 'OUTSTATION'], true)) {
                continue;
            }
            foreach ($attendance as $att) {
                if ($c['date'] === $att['date'] && in_array(strtoupper($att['workMode']), ['WFH', 'OFFICE'], true)) {
                    $this->conflict($la, 'HIGH', 'WORK_MODE_CLAIM_MISMATCH', 'EMP_TARGET submitted an Outstation/Mileage Claim (RM '.$this->money($c['amount'])
                        .") on {$c['date']} while attendance shows the day as {$att['workMode']}.");
                }
            }
        }

        // Clocked in during approved leave
        foreach ($leaves as $l) {
            if ($l['status'] !== 'APPROVED') {
                continue;
            }
            foreach ($attendance as $att) {
                if ($within($att['date'], $l) && $att['in'] !== null) {
                    $this->conflict($la, 'MEDIUM', 'ATTENDANCE_DURING_LEAVE', "EMP_TARGET clocked in on {$att['date']} ({$att['workMode']}) during approved ".$this->leaveLabel($l['type']).'.');
                }
            }
        }

        // Absence patterns
        $bridge = $emergency = 0;
        $windowStart = CarbonImmutable::parse($today)->subDays(self::LOOKBACK_DAYS)->toDateString();
        foreach ($leaves as $l) {
            if (! M::counts($l['status']) || $l['start'] > $today || $l['start'] < $windowStart) {
                continue;
            }
            $adjacent = CarbonImmutable::parse($l['start'])->isMonday() || CarbonImmutable::parse($l['end'])->isFriday();
            $bridge += (int) (in_array($l['type'], ['AL', 'EL'], true) && $l['days'] <= 1 && $adjacent);
            $emergency += (int) ($l['type'] === 'EL');
        }
        if ($bridge >= 2) {
            $this->pattern($la, "Repeated single-day bridge leaves adjacent to weekends ($bridge instances).");
        }
        if ($emergency >= 1) {
            $this->pattern($la, "Emergency leave usage detected ($emergency EL application in reporting period).");
        }

        // Attendance figures
        $days = count($attendance);
        $present = $perfect = $late = $missed = $over9 = $longDays = $office = $wfh = $outstation = $completed = 0;
        $hours = $otHours = 0.0;
        $lateRemarks = [];
        foreach ($attendance as $att) {
            if (strcasecmp($att['status'], 'PRESENT') === 0) {
                $present++;
                $perfect += (int) ($att['out'] !== null || $att['hours'] > 0);
            }
            if (M::isLate($att)) {
                $late++;
                if (trim((string) $att['remarks']) !== '' && count($lateRemarks) < 2) {
                    $lateRemarks[] = $att['date'].' ("'.trim($att['remarks']).'")';
                }
            }
            $missed += (int) M::isMissedPunch($att, $today);
            match (strtoupper($att['workMode'])) {
                'WFH' => $wfh++,
                'OUTSTATION' => $outstation++,
                default => $office++,
            };
            if ($att['hours'] > 0) {
                $hours += $att['hours'];
                $completed++;
            }
            $minutes = 0;
            if ($att['in'] !== null && $att['out'] !== null) {
                $seconds = strtotime($att['out']) - strtotime($att['in']);
                $minutes = $seconds > 0 ? (int) round($seconds / 60) : 0;
            } elseif ($att['in'] === null && $att['hours'] > 0) {
                $minutes = (int) round($att['hours'] * 60);
            }
            if ($minutes - 570 > 0) {
                $otHours += ($minutes - 570) / 60;
            }
            $over9 += (int) ($att['hours'] > 9.0);
            $longDays += (int) M::isLongDay($att);
        }
        $averageHours = $completed > 0 ? $hours / $completed : 0.0;
        $la['totalOtHours'] = round($otHours, 1);
        $la['perfectAttendanceDays'] = $perfect;

        // Compliance score
        $incomplete = count(array_filter($claims, $unreconciled));
        $autoMc = $unplanned = 0;
        foreach ($leaves as $l) {
            if (in_array($l['status'], self::CLOSED, true)) {
                continue;
            }
            $autoMc += (int) M::isAutoConvertedMc($l);
            if (M::isUnplanned($l)) {
                $unplanned += max(1, $l['days']);
            }
        }
        $infractions = $late + $missed;
        $score = max(0, min(100, 100 - ($incomplete * 10 + $autoMc * 5 + $infractions * 2)));
        $grade = $score >= 90 ? 'A' : ($score >= 80 ? 'B' : ($score >= 70 ? 'C' : ($score >= 60 ? 'D' : 'F')));
        $la['complianceScore'] = $score;
        $la['complianceGrade'] = $grade;
        $la['incompleteCashAdvances'] = $incomplete;
        $la['autoConvertedMcCount'] = $autoMc;
        $la['attendanceInfractionsCount'] = $infractions;
        if ($autoMc > 0) {
            $this->conflict($la, 'MEDIUM', 'AUTO_CONVERTED_MC', "EMP_TARGET had $autoMc Medical Leave(s) auto-converted to Annual/Unpaid Leave due to missing medical certificate after 48 hours (-".($autoMc * 5).' compliance pts).');
        }

        // Availability score
        $ratio = round($unplanned * 100 / max(20, $days + $unplanned), 1);
        $la['unplannedLeaveRatio'] = $ratio;
        $rate = $days > 0 ? $perfect / $days : 0.0;
        $ot = $la['totalOtHours'];
        $high = 'Highly Engaged / High Availability';
        $level = 'Consistent Availability';
        if ($days === 0 && $unplanned === 0) {
            $availability = 50;
        } elseif (($ot >= 10.0 || $over9 >= 4) && $rate >= 0.70 && $ratio <= 10.0) {
            $availability = min(100, max(82, 70 + (int) min(20, round($ot * 0.8)) + (int) round($rate * 15) - $unplanned * 2));
            $level = $high;
        } elseif ($ratio >= 20.0 || $unplanned >= 5 || ($days > 0 && $rate < 0.50 && $ot < 2.0)) {
            $availability = max(15, min(59, 55 - $unplanned * 4 + (int) min(10, round($ot))));
            $level = 'Low Availability / High Disruption Risk';
        } else {
            $base = 68 + (int) min(12, round($ot * 0.6)) + (int) round($rate * 10) - $unplanned * 3;
            if ($ot >= 15.0 && $ratio <= 5.0) {
                $availability = min(100, max(85, $base + 12));
                $level = $high;
            } else {
                $availability = max(60, min(81, $base));
            }
        }
        $la['availabilityScore'] = $availability;
        $la['engagementLevel'] = $level;

        // Patterns
        if ($ot > 0 || $over9 > 0) {
            $this->pattern($la, 'Hours: EMP_TARGET logged '.$this->oneDp($ot)." net overtime hours (after the 30-minute daily grace buffer); $over9 day(s) over 9h and $longDays long day(s) (11h+ or clock-out after 20:30).");
        }
        if ($late >= 1 || $missed >= 1) {
            $note = $lateRemarks === [] ? '' : ' (e.g., '.implode('; ', $lateRemarks).')';
            $this->pattern($la, "Punctuality Pattern: $late late arrival(s) after ".M::LATE_AFTER."$note and $missed missed punch(es) across $days logged working days ($present standard on-time days).");
        } elseif ($days > 0) {
            $this->pattern($la, "Punctuality Pattern: Consistent on-time arrival across all $days logged attendance days (0 late arrivals, 0 missed punches).");
        }
        if ($wfh > 0 || $outstation > 0) {
            $withActivity = $wfhClaims = 0;
            foreach ($attendance as $att) {
                if (strcasecmp($att['workMode'], 'OUTSTATION') === 0) {
                    foreach ($ds['activities'] as $a) {
                        if ($a['date'] === $att['date'] && M::counts($a['status'])) {
                            $withActivity++;
                            break;
                        }
                    }
                } elseif (strcasecmp($att['workMode'], 'WFH') === 0) {
                    foreach ($claims as $c) {
                        $wfhClaims += (int) ($c['date'] === $att['date'] && M::counts($c['status']) && in_array(strtoupper($c['category']), ['MILEAGE', 'OUTSTATION'], true));
                    }
                }
            }
            $this->pattern($la, "Work modes: $office OFFICE, $wfh WFH and $outstation OUTSTATION day(s); $withActivity of $outstation outstation day(s) have a field activity report; $wfhClaims mileage/outstation claim(s) fall on WFH days.");
        }

        // Off-site activity
        $offsite = $peak = 0.0;
        $weeks = [];
        $categories = ['MEETING' => [0.0, 0], 'TRAINING' => [0.0, 0], 'OUTSTATION' => [0.0, 0], 'SUPPORT' => [0.0, 0]];
        foreach ($ds['activities'] as $a) {
            if (in_array($a['status'], self::CLOSED, true)) {
                continue;
            }
            $h = $this->activityHours($a);
            $offsite += $h;
            $week = CarbonImmutable::parse($a['date'])->format('o-W');
            $weeks[$week] = ($weeks[$week] ?? 0) + $h;
            $peak = max($peak, $weeks[$week]);
            $categories[$a['category']] ??= [0.0, 0];
            $categories[$a['category']][0] += $h;
            $categories[$a['category']][1]++;
        }
        if ($peak >= 25 || $offsite >= 50) {
            $this->pattern($la, 'Strong off-site commitment: logged '.$this->oneDp($offsite).' total field activity hours (peak '.$this->oneDp($peak).'h in a single week) supporting client and operational engagements.');
        }
        $workload = $days > 0
            ? 'Last '.self::LOOKBACK_DAYS." days attendance: $days days logged (".$this->oneDp($hours).' total hrs, avg '.$this->oneDp($averageHours).'h/day; '
                .$this->oneDp($ot)." net OT hrs across $over9 extended shifts; Modes: $office Office, $wfh WFH, $outstation Outstation). "
            : '';
        $parts = [];
        $top = null;
        $topHours = -1;
        foreach ($categories as $name => [$h, $count]) {
            $parts[] = $this->label($name).' '.$this->oneDp($h)."h ($count)";
            if ($h > $topHours) {
                [$topHours, $top] = [$h, $name];
            }
        }
        $la['workload'] = $workload.'Off-site activity breakdown: '.implode(', ', $parts).'.'
            .($topHours > 0 ? ' Most field hours: '.$this->label($top).'.' : '');

        $this->writeReview($la, [
            'days' => $days, 'late' => $late, 'missed' => $missed, 'incomplete' => $incomplete, 'autoMc' => $autoMc, 'unplanned' => $unplanned,
            'advances' => count(array_filter($claims, fn ($c) => $isAdvance($c) && M::counts($c['status']))),
        ], $self);

        return $la;
    }

    /** The review used when Gemini is not available, and for any field the model leaves out. */
    private function writeReview(array &$la, array $f, bool $self): void
    {
        $days = $f['days'];
        $in = " in $days attendance day".($days === 1 ? '' : 's');
        $lateAfter = M::LATE_AFTER;
        $hours = M::CASH_ADVANCE_RECEIPT_HOURS;
        $months = $la['months'];
        $strengths = [];

        if ($days > 0 && $f['late'] === 0) {
            $strengths[] = ['Consistent on-time arrival', "0 arrivals after $lateAfter$in"];
        } elseif ($days >= M::LOW_CONFIDENCE_DAYS && $f['late'] * 10 <= $days) {
            $strengths[] = ['Mostly on time', "{$f['late']} arrival(s) after $lateAfter$in"];
        }
        if ($days > 0 && $f['missed'] === 0) {
            $strengths[] = ['Complete clock-in and clock-out records', "0 missed punches$in"];
        }
        if ($la['trend'][0] === 'IMPROVING') {
            $strengths[] = ['Punctuality improving', $la['trend'][1]];
        }
        if ($f['advances'] > 0 && $f['incomplete'] === 0) {
            $strengths[] = ['Cash advances settled', "0 of {$f['advances']} cash advance(s) flagged INCOMPLETE"];
        }
        if ($days > 0 && $f['unplanned'] === 0) {
            $strengths[] = ['No unplanned absences', '0 emergency leave days in the review window'];
        }
        if ($strengths === []) {
            // Nothing stands out over the whole window: name the best full month, if it was a good one
            $best = null;
            foreach ($months as $m) {
                if ($m['attendanceDays'] >= M::TREND_MIN_DAYS && ($best === null
                    || ($m['lateArrivals'] + $m['missedPunches']) * $best['attendanceDays'] < ($best['lateArrivals'] + $best['missedPunches']) * $m['attendanceDays'])) {
                    $best = $m;
                }
            }
            if ($best !== null && ($best['lateArrivals'] + $best['missedPunches']) * 10 <= $best['attendanceDays']) {
                $strengths[] = ['Good punctuality in '.M::label($best['month']), ($best['lateArrivals'] + $best['missedPunches'])
                    ." late arrival(s) or missed punch(es) in {$best['attendanceDays']} attendance days in ".M::label($best['month'])];
            }
        }
        $la['strengths'] = array_slice($strengths, 0, 3);

        // Each area: [point, evidence, suggested action, 30-day goal (self) or follow-up (manager), check-in question]
        $areas = [];
        if (($n = $f['incomplete']) > 0) {
            $areas[] = ['Cash advance receipts outstanding', "$n cash advance(s) flagged INCOMPLETE: no receipt ".M::CASH_ADVANCE_FLAG_WEEKS.' weeks after the use date',
                $self ? "Upload the missing receipt(s), and send future receipts within $hours hours of the use date." : 'Check with Finance whether the receipt(s) now exist.',
                $self ? "Upload the $n missing cash advance receipt(s) within 7 days, and every new receipt within $hours hours." : "Follow up: the $n outstanding cash advance receipt(s), with Finance.",
                'Is anything stopping the cash advance receipts from being uploaded?'];
        }
        if (($n = $f['autoMc']) > 0) {
            $areas[] = ['Medical certificate not uploaded in time', "$n MC(s) auto-converted to AL/UL because no certificate was uploaded within 48 hours",
                $self ? 'Upload the certificate within 48 hours of any future MC.' : 'Check whether a certificate exists for the converted MC(s).',
                $self ? 'Upload any MC certificate within 48 hours: 0 auto-conversions in the next 30 days.' : "Follow up: whether a certificate exists for the $n auto-converted MC(s).",
                'Was there a problem uploading the medical certificate?'];
        }
        if (($n = $f['missed']) > 0) {
            $areas[] = ['Missed punches', "$n missed punch(es)$in".$this->peakMonth($months, 'missedPunches'),
                $self ? 'Set a daily reminder to clock out before leaving.' : 'Ask what gets in the way of clocking out.',
                $self ? 'Clock in and out every working day: 0 missed punches in the next 30 days.' : "Follow up: missed punches over the next 30 days (currently $n).",
                'What usually gets in the way of clocking out at the end of the day?'];
        }
        if ($f['late'] >= 3 || ($days > 0 && $f['late'] * 10 > $days)) {
            $perMonth = (int) ceil($f['late'] / max(1, count(array_filter($months, fn ($m) => $m['attendanceDays'] > 0))));
            $goal = max(0, $perMonth - 1);
            $areas[] = ['Late arrivals', "{$f['late']} arrival(s) after $lateAfter$in".$this->peakMonth($months, 'lateArrivals'),
                $self ? "Plan to clock in by $lateAfter." : 'Ask whether the start time or the commute is the issue.',
                $self ? "Clock in by $lateAfter: no more than $goal late arrival(s) in the next 30 days (about $perMonth a month now)." : "Follow up: late arrivals next month (about $perMonth a month now).",
                'Is the '.M::SHIFT_START.' start working, or is something making mornings difficult?'];
        }
        if ($la['trend'][0] === 'DECLINING') {
            $areas[] = ['Late arrivals and missed punches rising', $la['trend'][1],
                $self ? 'Look at what changed between those months.' : 'Ask what changed between those months.',
                $self ? "Bring late arrivals and missed punches back to the earlier month's level within 30 days." : 'Follow up: compare next month with the earlier level.',
                'Has anything changed recently that affects your start or end of day?'];
        }
        if ($long = M::longDayMonths($months)) {
            $m = $long[count($long) - 1];
            $areas[] = ['Several long days', "{$m['longDays']} long days (11h+ or clock-out after 20:30) in ".M::label($m['month']),
                $self ? 'If long days keep happening, talk to your manager about planning the workload.' : 'Check in on how the workload is planned.',
                $self ? 'Agree any day longer than 11 hours with your manager in advance over the next 30 days.' : 'Follow up: whether the long days were planned.',
                'Were the long days in '.M::label($m['month']).' planned, and is the workload manageable?'];
        }
        $la['areas'] = array_slice($areas, 0, 3);

        // Actions
        $actions = [];
        if ($self) {
            $actions = array_slice(array_column($areas, 3), 0, 3);
            if (count($actions) < 2 && $days > 0) {
                $actions[] = "Keep 0 missed punches and clock in by $lateAfter every day for the next 30 days.";
            }
            if (count($actions) < 2) {
                $actions[] = "Upload every claim receipt within $hours hours of the use date for the next 30 days.";
            }
            if ($days === 0) {
                array_unshift($actions, 'Clock in and out every working day for the next 30 days so there is enough data for a review.');
            }
            $actions = array_slice($actions, 0, 3);
        } else {
            $actions[] = $la['strengths'] !== []
                ? 'Recognise: '.lcfirst($la['strengths'][0][0]).' ('.$la['strengths'][0][1].').'
                : 'Recognise: any work done in this period that the records do not show.';
            $actions[] = 'Ask: '.($areas === [] ? 'What would help you most over the next month?' : $areas[0][4]);
            foreach ($areas as $area) {
                if (count($actions) < 4) {
                    $actions[] = $area[3];
                }
            }
        }
        $la['actions'] = $actions;

        foreach ($la['conflicts'] as [, $type, $detail]) {
            [$likely, $verify] = self::conflictReviewText($type);
            $la['reviews'][] = [$type, $likely, "$verify ($detail)"];
        }

        $who = $self ? 'You' : 'EMP_TARGET';
        $compliance = "the compliance score is {$la['complianceScore']}/100 (Grade {$la['complianceGrade']}).";
        $first = $days === 0
            ? ($self ? 'You have' : 'EMP_TARGET has').' no attendance records in the last '.self::LOOKBACK_DAYS." days, so there is too little data for a full review; $compliance"
            : "$who logged $days attendance day".($days === 1 ? '' : 's').' in the last '.self::LOOKBACK_DAYS." days, with {$f['late']} late arrival(s) and {$f['missed']} missed punch(es); $compliance";
        $second = match (true) {
            $la['areas'] !== [] => ($self ? 'Your main point to work on: ' : 'Main point for the 1:1: ').lcfirst($la['areas'][0][0]).'.',
            $la['strengths'] !== [] => ($self ? 'Keep it up: ' : 'No areas to watch; recognise ').lcfirst($la['strengths'][0][0]).'.',
            default => $self ? 'Keep your attendance records complete so the next review has more to go on.'
                : 'Check that attendance is being recorded before drawing conclusions.',
        };
        $la['summary'] = "$first $second";
    }

    /** [likely innocent explanation, what to verify]. */
    public static function conflictReviewText(string $type): array
    {
        return match ($type) {
            'CLAIM_ON_LEAVE_DATE' => ['The claim may be dated by the purchase or a booking made before the leave, or the leave dates changed.', 'Check the receipt date and any amendments to the leave.'],
            'OVERLAPPING_ABSENCE' => ['The activity may have been planned before the leave was applied for, or one of the dates was entered wrongly.', 'Confirm which of the two records is correct and update the other.'],
            'WORK_MODE_CLAIM_MISMATCH' => ['The employee may have travelled for part of the day, or picked the wrong work mode when clocking in.', 'Compare the trip details with the activity report for that day.'],
            'ATTENDANCE_DURING_LEAVE' => ['The employee may have come in briefly, or the leave was not cancelled after plans changed.', 'Cancel the leave or correct the attendance record, whichever is wrong.'],
            'INCOMPLETE_CASH_ADVANCE' => ['The receipt may exist but was not uploaded in time.', 'Ask for the receipt and confirm the status with Finance.'],
            'AUTO_CONVERTED_MC' => ['The certificate may not have been uploaded within 48 hours.', 'Check whether a certificate exists now.'],
            default => ['There may be a simple data-entry reason.', 'Check the records involved.'],
        };
    }

    public function activityHours(array $a): float
    {
        if ($a['start'] === null || $a['end'] === null) {
            return 0;
        }
        $minutes = intdiv(strtotime($a['end']) - strtotime($a['start']), 60);

        return ($minutes < 0 ? $minutes + 1440 : $minutes) / 60;
    }

    private function peakMonth(array $months, string $field): string
    {
        $peak = null;
        $with = 0;
        foreach ($months as $m) {
            if ($m[$field] > 0) {
                $with++;
                if ($peak === null || $m[$field] > $peak[$field]) {
                    $peak = $m;
                }
            }
        }

        return $peak === null || $with < 2 ? '' : ' (most in '.M::label($peak['month']).': '.$peak[$field].')';
    }

    private function conflict(array &$la, string $severity, string $type, string $detail): void
    {
        if (count($la['conflicts']) < 20 && ! in_array($detail, array_column($la['conflicts'], 2), true)) {
            $la['conflicts'][] = [$severity, $type, $detail];
        }
    }

    private function pattern(array &$la, string $text): void
    {
        if (count($la['patterns']) < 15) {
            $la['patterns'][] = $text;
        }
    }

    private function leaveLabel(?string $type): string
    {
        return ['AL' => 'Annual Leave', 'MC' => 'Medical Leave', 'EL' => 'Emergency Leave', 'UL' => 'Unpaid Leave', 'HL' => 'Hajj Leave'][$type] ?? 'leave';
    }

    private function label(?string $code): string
    {
        return ucwords(strtolower(str_replace('_', ' ', (string) $code)));
    }

    private function money($amount): string
    {
        return number_format((float) $amount, 2, '.', '');
    }

    private function oneDp(float $value): string
    {
        return number_format($value, 1, '.', '');
    }
}
