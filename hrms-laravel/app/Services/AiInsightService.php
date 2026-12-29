<?php

namespace App\Services;

use App\Services\AnalyticsMetrics as M;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/*
 * Replaces: hrms-java/.../service/GeminiAnalyticsService.java (access check, caching, request, reply parsing) and
 * model/CachedAIInsight.java (the JSON shape). Results are cached in the Laravel cache for the day, not in memory.
 * Only the token EMP_TARGET and scrubbed text are sent to Gemini.
 */
class AiInsightService
{
    private const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.8-flash:generateContent';
    private const MIN_REFRESH_SECONDS = 60;
    private const FREE_TEXT_CHARS = 80;
    private const ACTIVITY_NAME_CHARS = 60;
    private const CONFLICTS_KEY = 'ai:conflicts';

    public function __construct(private AiDataset $data, private AiReview $review) {}

    public function cachedToday(int $targetUserId, bool $self): ?array
    {
        $entry = Cache::get($this->key($targetUserId, $self));

        return $entry !== null && $entry['date'] === CarbonImmutable::today()->toDateString() ? $entry['insight'] : null;
    }

    /** Today's cached pre-check conflicts by employee id, for the approval queue badges. @return array<int, list<string>> */
    public static function cachedConflicts(): array
    {
        $index = Cache::get(self::CONFLICTS_KEY);
        if ($index === null || $index['date'] !== CarbonImmutable::today()->toDateString()) {
            return [];
        }
        $out = [];
        foreach ($index['rows'] as [$userId, $descriptions]) {
            $out[$userId] = array_values(array_unique([...($out[$userId] ?? []), ...$descriptions]));
        }

        return $out;
    }

    public function insight(int $supervisorId, int $targetUserId, bool $orgWide, bool $forceRefresh, bool $self): array
    {
        if ($targetUserId <= 0) {
            throw new InvalidArgumentException('Invalid target user ID.');
        }
        if ($self) {
            if ($supervisorId !== $targetUserId) {
                throw new AuthorizationException('Unauthorized: Staff self-analysis can only query your own employee ID.');
            }
        } else {
            $this->verifySupervisorAccess($supervisorId, $targetUserId, $orgWide);
        }

        $key = $this->key($targetUserId, $self);
        $cached = $this->cachedToday($targetUserId, $self);
        if ($cached !== null && ! $forceRefresh) {
            return $cached;
        }

        $last = Cache::get("$key:last");
        if ($cached !== null && $last !== null && time() - $last < self::MIN_REFRESH_SECONDS) {
            $cached['statusMessage'] = 'Refresh throttled to protect API quota. Try again in '.(self::MIN_REFRESH_SECONDS - (time() - $last) + 1).'s.';
            Cache::put($key, ['date' => CarbonImmutable::today()->toDateString(), 'insight' => $cached], CarbonImmutable::now()->endOfDay());

            return $cached;
        }

        $fresh = $this->generate($targetUserId, $self);
        $this->remember($key, $targetUserId, $fresh);

        return $fresh;
    }

    private function verifySupervisorAccess(int $supervisorId, int $targetUserId, bool $orgWide): void
    {
        if ($orgWide || $supervisorId === $targetUserId) {
            return;
        }
        $row = DB::selectOne("SELECT manager_id FROM users WHERE id = ? AND account_status IN ('ENABLED','ACTIVE')", [$targetUserId]);
        if ($row === null) {
            throw new InvalidArgumentException('Target employee not found or inactive.');
        }
        if ((int) $row->manager_id !== $supervisorId) {
            throw new AuthorizationException('Unauthorized: Target employee is not in your direct reporting line.');
        }
    }

    private function key(int $targetUserId, bool $self): string
    {
        return 'ai:'.($self ? 'SELF_' : 'MGR_').$targetUserId;
    }

    private function remember(string $key, int $targetUserId, array $insight): void
    {
        $today = CarbonImmutable::today()->toDateString();
        $until = CarbonImmutable::now()->endOfDay();
        Cache::put($key, ['date' => $today, 'insight' => $insight], $until);

        $index = Cache::get(self::CONFLICTS_KEY);
        if ($index === null || $index['date'] !== $today) {
            $index = ['date' => $today, 'rows' => []];
        }
        $index['rows'][$key] = [$targetUserId, array_column($insight['crossModuleConflicts'], 'description')];
        Cache::put(self::CONFLICTS_KEY, $index, $until);
    }

    private function generate(int $targetUserId, bool $self): array
    {
        $today = CarbonImmutable::today();
        $ds = $this->data->load($targetUserId, $today);
        $local = $this->review->analyse($ds, $today->toDateString(), $self);
        $payload = $this->payload($ds, $local, $today->toDateString(), $self);

        // Privacy guard: nothing is sent if a real name or e-mail is still in the request
        if ($this->piiLeaks($payload, $ds) !== []) {
            Log::warning('AI privacy guard blocked the Gemini request; no data was sent.', ['user_id' => $targetUserId]);

            return $this->fromLocal($ds, $local, $self, 'Privacy guard blocked external call; showing local analysis.');
        }

        Cache::put($this->key($targetUserId, $self).':last', time(), self::MIN_REFRESH_SECONDS);

        try {
            $result = $this->parse($this->callGemini($payload), $ds, $local, $self);
            $result['source'] = 'GEMINI';
            $result['statusMessage'] = ($self ? 'Self-Analysis' : 'Manager-Analysis').' generated by Gemini AI on anonymized data (EMP_TARGET).';

            return $result;
        } catch (RuntimeException $e) {
            // The message is one of the fixed texts of callGemini() / parse()
            Log::warning('Gemini unavailable, using the local review: '.$e->getMessage(), ['user_id' => $targetUserId]);

            return $this->fromLocal($ds, $local, $self, $e->getMessage());
        }
    }

    /** The model's text reply. Every failure is a RuntimeException carrying the message shown to the user. */
    private function callGemini(array $payload): string
    {
        try {
            $response = Http::connectTimeout(5)->timeout(30)
                ->withHeaders(['x-goog-api-key' => (string) config('services.gemini.key')])
                ->withBody($this->json($payload), 'application/json')
                ->post(self::ENDPOINT);
        } catch (Throwable $e) {
            throw new RuntimeException(str_contains($e->getMessage(), 'timed out')
                ? 'Gemini timed out (15s) — showing local analysis.'
                : 'Gemini unreachable (network) — showing local analysis.');
        }

        $code = $response->status();
        if ($code === 404) {
            throw new RuntimeException('Gemini model endpoint not found — showing local analysis.');
        }
        if ($code === 429) {
            throw new RuntimeException('Gemini quota reached — showing local analysis. Try refreshing later.');
        }
        if ($code === 401 || $code === 403) {
            throw new RuntimeException('Gemini API key rejected — showing local analysis.');
        }
        if ($code >= 400) {
            throw new RuntimeException("Gemini service error (HTTP $code) — showing local analysis.");
        }

        $candidates = $response->json('candidates');
        if (! is_array($candidates) || $candidates === []) {
            throw new RuntimeException('Gemini returned no analysis — showing local analysis.');
        }
        $text = '';
        foreach ((array) data_get($candidates[0], 'content.parts', []) as $part) {
            if (is_array($part) && ($part['thought'] ?? false) !== true) {
                $text .= (string) ($part['text'] ?? '');
            }
        }
        if ($text === '') {
            throw new RuntimeException('Gemini returned an empty analysis — showing local analysis.');
        }

        return $text;
    }

    public function parse(string $modelText, array $ds, array $local, bool $self): array
    {
        $json = preg_replace(['/^```(?:json)?\s*/', '/\s*```$/'], '', trim($modelText));
        $m = json_decode($json, true);
        if (! is_array($m)) {
            throw new RuntimeException('AI response could not be parsed; showing local analysis.');
        }

        $name = $ds['realName'];
        $text = fn ($value) => is_scalar($value) ? trim((string) $value) : '';
        $objects = fn ($value) => is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
        $de = fn (string $value) => $this->detokenize($value, $name);
        $fallback = $this->fromLocal($ds, $local, $self, '');

        $summary = $text($m['summary'] ?? null);
        $strengths = $areas = $actions = $reviews = [];
        foreach ($objects($m['strengths'] ?? null) as $o) {
            if (count($strengths) < 3 && ($point = $text($o['point'] ?? null)) !== '') {
                $strengths[] = ['point' => $de($point), 'evidence' => $de($text($o['evidence'] ?? null))];
            }
        }
        foreach ($objects($m['areas_to_watch'] ?? null) as $o) {
            if (count($areas) < 3 && ($point = $text($o['point'] ?? null)) !== '') {
                $areas[] = ['point' => $de($point), 'evidence' => $de($text($o['evidence'] ?? null)), 'suggested_action' => $de($text($o['suggested_action'] ?? null))];
            }
        }
        foreach (is_array($m['actions'] ?? null) ? $m['actions'] : [] as $action) {
            if ($text($action) !== '') {
                $actions[] = $de($text($action));
            }
        }
        foreach ($objects($m['conflict_reviews'] ?? null) as $o) {
            if (($type = $text($o['type'] ?? null)) !== '') {
                $reviews[] = ['type' => $type, 'likely_explanation' => $de($text($o['likely_explanation'] ?? null)), 'what_to_verify' => $de($text($o['what_to_verify'] ?? null))];
            }
        }

        // Trend direction and data confidence follow the local rules; the model's wording is kept when it agrees
        $direction = strtoupper($text($m['trend']['direction'] ?? null));
        $explanation = $text($m['trend']['explanation'] ?? null);
        $reason = $text($m['data_confidence_reason'] ?? null);

        $replace = [
            'summary' => $summary === '' ? $fallback['summary'] : $de($summary),
            'strengths' => $strengths ?: $fallback['strengths'],
            'areas_to_watch' => is_array($m['areas_to_watch'] ?? null) ? $areas : $fallback['areas_to_watch'],
            'actions' => $actions ?: $fallback['actions'],
            'conflict_reviews' => count($reviews) < count($fallback['conflict_reviews']) ? $fallback['conflict_reviews'] : $reviews,
            'trend' => [
                'direction' => $local['trend'][0],
                'explanation' => $direction === $local['trend'][0] && $explanation !== '' ? $de($explanation) : $local['trend'][1],
            ],
            'data_confidence_reason' => strtoupper($text($m['data_confidence'] ?? null)) === $local['confidence'][0] && $reason !== ''
                ? $de($reason) : $local['confidence'][1],
        ];

        return $this->withDerived(array_replace($fallback, $replace));
    }

    /** The whole result written from the local review, in the field order of CachedAIInsight.toJson(). */
    public function fromLocal(array $ds, array $la, bool $self, string $status): array
    {
        $name = $ds['realName'];
        $de = fn (string $value) => $this->detokenize($value, $name);

        return $this->withDerived([
            'summary' => $de($la['summary']),
            'compliance_score' => $la['complianceScore'],
            'compliance_grade' => $la['complianceGrade'],
            'availability_score' => $la['availabilityScore'],
            'engagement_score' => $la['availabilityScore'],
            'engagement_level' => $la['engagementLevel'],
            'total_ot_hours' => (float) $la['totalOtHours'],
            'unplanned_leave_ratio' => (float) $la['unplannedLeaveRatio'],
            'perfect_attendance_days' => $la['perfectAttendanceDays'],
            'incomplete_cash_advances' => $la['incompleteCashAdvances'],
            'auto_converted_mc_count' => $la['autoConvertedMcCount'],
            'attendance_infractions_count' => $la['attendanceInfractionsCount'],
            'workload_score' => $la['availabilityScore'],
            'burnout_risk' => 'LOW',
            'key_insights' => [],
            'improvement_tips' => [],
            'strengths' => array_map(fn ($s) => ['point' => $de($s[0]), 'evidence' => $de($s[1])], $la['strengths']),
            'areas_to_watch' => array_map(fn ($a) => ['point' => $de($a[0]), 'evidence' => $de($a[1]), 'suggested_action' => $de($a[2])], $la['areas']),
            'trend' => ['direction' => $la['trend'][0], 'explanation' => $la['trend'][1]],
            'conflict_reviews' => array_map(fn ($r) => ['type' => $r[0], 'likely_explanation' => $de($r[1]), 'what_to_verify' => $de($r[2])], $la['reviews']),
            'actions' => array_map($de, $la['actions']),
            'data_confidence' => $la['confidence'][0],
            'data_confidence_reason' => $la['confidence'][1],
            'persona' => $self ? 'Self-Analysis' : 'Manager-Analysis',
            'executiveSummary' => '',
            'workloadDistribution' => $de($la['workload']),
            'crossModuleConflicts' => array_map(fn ($c) => ['employeeName' => $name, 'severity' => $c[0], 'type' => $c[1], 'description' => $de($c[2])], $la['conflicts']),
            'burnoutAndAbsencePatterns' => array_map(fn ($p) => ['employeeName' => $name, 'pattern' => $de($p)], $la['patterns']),
            'generatedAt' => CarbonImmutable::now()->format('d M Y, H:i'),
            'source' => 'LOCAL_FALLBACK',
            'statusMessage' => $status,
            'scope' => 'EMPLOYEE',
            'targetUserId' => $ds['targetUserId'],
            'targetEmployeeName' => (string) $name,
            'recordCount' => count($ds['leaves']) + count($ds['claims']) + count($ds['activities']) + count($ds['attendances']),
        ]);
    }

    /** The old-format fields, filled from the new ones. */
    private function withDerived(array $insight): array
    {
        $insight['executiveSummary'] = $insight['summary'];
        $insight['key_insights'] = array_map(
            fn ($e) => $e['point'].($e['evidence'] === '' ? '' : " ({$e['evidence']})"),
            [...$insight['strengths'], ...$insight['areas_to_watch']]
        );
        $insight['improvement_tips'] = $insight['actions'];

        return $insight;
    }

    private function detokenize(string $text, ?string $name): string
    {
        return preg_replace_callback('/EMP_TARGET|EMP_\d+/', fn ($match) => $name ?? $match[0], $text);
    }

    private function json(mixed $value): string
    {
        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /** The employee's own name and e-mail anywhere in the request, and any staff name, e-mail, IC or phone number. */
    public function piiLeaks(array $payload, array $ds): array
    {
        $body = $this->json($payload);
        $hay = mb_strtolower($body);
        $leaks = [];
        foreach (['real name' => $ds['realName'], 'email' => $ds['email']] as $what => $value) {
            $value = mb_strtolower(trim((string) $value));
            if (mb_strlen($value) >= 3 && str_contains($hay, $value)) {
                $leaks[] = "$what of EMP_TARGET";
            }
        }

        return [...$leaks, ...M::findPersonalData($body, $ds['staffNames'])];
    }

    public function payload(array $ds, array $local, string $today, bool $self): array
    {
        $token = 'EMP_TARGET';
        $mode = $self ? 'Self-Analysis' : 'Manager-Analysis';
        $names = $ds['staffNames'];
        $reviewDays = (int) CarbonImmutable::parse($ds['from'])->diffInDays(CarbonImmutable::parse($today)) + 1;
        $dayName = fn (string $date) => CarbonImmutable::parse($date)->format('l');
        $oneDp = fn (float $v) => round($v, 1);
        $none = 'No attendance records found';
        $att = $ds['attendances'];

        $data = [
            'referenceDate' => $today,
            'reviewWindow' => ['from' => $ds['from'], 'to' => $today, 'days' => $reviewDays,
                'plannedItemsUpTo' => CarbonImmutable::parse($today)->addDays(AiDataset::LOOKAHEAD_DAYS)->toDateString()],
            'analysisMode' => $mode,
            'employee' => ['EMP_ID' => $token, 'Department' => $ds['dept'], 'Role' => $ds['role']],
        ];

        if ($att === []) {
            $data['attendanceData'] = $none;
            $data['attendanceSummary'] = ['status' => $none, 'TotalDaysLogged' => 0];
            $data['attendanceRecords'] = $none;
        } else {
            $count = fn (callable $test) => count(array_filter($att, $test));
            $completed = array_filter($att, fn ($a) => $a['hours'] > 0);
            $wfh = $count(fn ($a) => strcasecmp($a['workMode'], 'WFH') === 0);
            $outstation = $count(fn ($a) => strcasecmp($a['workMode'], 'OUTSTATION') === 0);
            $data['attendanceData'] = count($att).' days of records logged';
            $data['attendanceSummary'] = [
                'TotalDaysLogged' => count($att),
                'WeekendShiftsLogged' => $count(fn ($a) => CarbonImmutable::parse($a['date'])->isWeekend()),
                'LateArrivalsCount' => $count(fn ($a) => M::isLate($a)),
                'MissedPunchCount' => $count(fn ($a) => M::isMissedPunch($a, $today)),
                'OvertimeDaysOver9Hours' => $count(fn ($a) => $a['hours'] > 9.0),
                'LongDays11HoursOrClockOutAfter2030' => $count(fn ($a) => M::isLongDay($a)),
                'AverageDailyHours' => $completed === [] ? 0.0 : $oneDp(array_sum(array_column($completed, 'hours')) / count($completed)),
                'OfficeDays' => count($att) - $wfh - $outstation,
                'WfhDays' => $wfh,
                'OutstationDays' => $outstation,
            ];
        }

        $data['leaveRecords'] = array_map(fn ($l) => [
            'EMP_ID' => $token, 'LeaveType' => $l['type'], 'StartDate' => $l['start'], 'EndDate' => $l['end'], 'TotalDays' => $l['days'],
            'DayOfWeek' => strtoupper($dayName($l['start'])), 'Status' => $l['status'], 'AutoConvertedFromMC' => M::isAutoConvertedMc($l),
            'Reason' => $this->leaveReason($l, $names),
        ], $ds['leaves']);

        $data['claimRecords'] = array_map(fn ($c) => [
            'EMP_ID' => $token, 'ClaimCategory' => $c['category'], 'TripType' => $c['tripType'] ?? null, 'AmountRM' => round((float) $c['amount'], 2),
            'ClaimDate' => $c['date'], 'DayOfWeek' => strtoupper($dayName($c['date'])), 'Status' => $c['status'], 'Purpose' => $this->claimPurpose($c, $names),
        ], $ds['claims']);

        $data['activityRecords'] = array_map(fn ($a) => [
            'EMP_ID' => $token, 'ActivityCategory' => $a['category'], 'ActivityName' => M::scrub($a['name'], $names, self::ACTIVITY_NAME_CHARS),
            'ActivityDate' => $a['date'], 'DurationHours' => $oneDp($this->review->activityHours($a)), 'Status' => $a['status'],
        ], $ds['activities']);

        if ($att !== []) {
            $data['attendanceRecords'] = array_map(fn ($a) => [
                'EMP_ID' => $token, 'AttendanceDate' => $dayName($a['date']).', '.$a['date'], 'DayOfWeek' => $dayName($a['date']),
                'ClockIn' => $a['in'] !== null ? $a['in'].'.0' : null, 'ClockOut' => $a['out'] !== null ? $a['out'].'.0' : null,
                'TotalHours' => $oneDp($a['hours']), 'WorkMode' => $a['workMode'], 'Status' => $a['status'],
                'Remarks' => M::scrub($a['remarks'], $names, self::FREE_TEXT_CHARS),
            ], $att);
        }

        $data['monthlyTrend'] = array_map(fn ($m) => [
            'month' => $m['month'], 'attendanceDays' => $m['attendanceDays'], 'lateArrivals' => $m['lateArrivals'], 'missedPunches' => $m['missedPunches'],
            'averageHours' => $oneDp(M::averageHours($m)), 'longDays' => $m['longDays'], 'unplannedLeaveDays' => $m['unplannedLeaveDays'], 'claimCount' => $m['claimCount'],
        ], $local['months']);

        if ($b = $ds['baseline']) {
            $data['departmentBaseline'] = ['colleagues' => $b['people'], 'perPersonPerMonth' => array_map($oneDp, array_diff_key($b, ['people' => 0]))];
        }

        $data['deterministicPreChecks'] = array_map(fn ($c) => ['EMP_ID' => $token, 'severity' => $c[0], 'type' => $c[1], 'detail' => $c[2]], $local['conflicts']);
        $data['preComputedMetrics'] = [
            'complianceScore' => $local['complianceScore'], 'complianceGrade' => $local['complianceGrade'],
            'incompleteCashAdvances' => $local['incompleteCashAdvances'], 'autoConvertedMcCount' => $local['autoConvertedMcCount'],
            'attendanceInfractionsCount' => $local['attendanceInfractionsCount'], 'availabilityScore' => $local['availabilityScore'],
            'engagementLevel' => $local['engagementLevel'], 'totalOtHoursAfter30mBuffer' => $oneDp($local['totalOtHours']),
            'perfectAttendanceDays' => $local['perfectAttendanceDays'], 'unplannedLeaveRatioPct' => $oneDp($local['unplannedLeaveRatio']),
        ];

        $format = fn (float $v) => number_format($v, 1, '.', '');
        $notice = ($att === []
            ? "ATTENDANCE STATUS: No attendance records found (0 days logged). EMP_TARGET has no attendance records.\n"
            : 'ATTENDANCE STATUS: '.count($att).' days of attendance records logged (Net buffered OT hours: '.$format($local['totalOtHours'])
                .'h, Perfect attendance days: '.$local['perfectAttendanceDays'].', Unplanned Leave Ratio: '.$format($local['unplannedLeaveRatio'])."%).\n")
            ."COMPLIANCE STATUS: Administrative Compliance Score = {$local['complianceScore']}/100 (Grade {$local['complianceGrade']}; Incomplete Cash Advances: "
            .$local['incompleteCashAdvances'].', Unverified MCs Auto-Converted: '.$local['autoConvertedMcCount']
            .', Late/Missed Punches: '.$local['attendanceInfractionsCount'].").\n";

        $user = "Review EMP_TARGET's records for {$ds['from']} to $today ($reviewDays days) in $mode mode and return the JSON object.";

        return [
            'systemInstruction' => ['parts' => [['text' => $this->systemPrompt($self)]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $user."\n".$notice."DATASET:\n".$this->json($data)]]]],
            'generationConfig' => [
                'responseMimeType' => 'application/json', 'temperature' => 0.3, 'maxOutputTokens' => 4096,
                'thinkingConfig' => ['thinkingLevel' => 'low'], 'responseSchema' => $this->responseSchema(),
            ],
        ];
    }

    /** Leave reasons are dropped for medical, hospitalisation and Hajj leave and scrubbed for the rest. */
    public function leaveReason(array $l, array $names): ?string
    {
        $type = strtoupper((string) $l['type']);
        if (M::isAutoConvertedMc($l) || $type === 'MC' || $type === 'HL' || str_starts_with($type, 'MEDICAL')
            || str_starts_with($type, 'HOSPITAL') || str_contains($type, 'HAJJ')) {
            return null;
        }

        return M::scrub($l['remarks'], $names, self::FREE_TEXT_CHARS);
    }

    /** Medical claim purposes describe health and are not sent. */
    public function claimPurpose(array $c, array $names): ?string
    {
        return str_contains(strtoupper((string) $c['category']), 'MEDICAL') ? null : M::scrub($c['remarks'], $names, self::FREE_TEXT_CHARS);
    }

    /** Scores are not part of the reply: they are computed here and added after parsing. */
    public function responseSchema(): array
    {
        $string = ['type' => 'STRING'];
        $enum = fn (string ...$values) => ['type' => 'STRING', 'format' => 'enum', 'enum' => $values];
        $object = fn (array $properties) => ['type' => 'OBJECT', 'properties' => $properties, 'required' => array_keys($properties)];
        $list = fn (array $item) => ['type' => 'ARRAY', 'items' => $item];

        return $object([
            'summary' => $string,
            'strengths' => $list($object(['point' => $string, 'evidence' => $string])),
            'areas_to_watch' => $list($object(['point' => $string, 'evidence' => $string, 'suggested_action' => $string])),
            'trend' => $object(['direction' => $enum('IMPROVING', 'STABLE', 'DECLINING', 'INSUFFICIENT_DATA'), 'explanation' => $string]),
            'conflict_reviews' => $list($object(['type' => $string, 'likely_explanation' => $string, 'what_to_verify' => $string])),
            'actions' => $list($string),
            'data_confidence' => $enum('HIGH', 'MEDIUM', 'LOW'),
            'data_confidence_reason' => $string,
        ]);
    }

    public function systemPrompt(bool $self): string
    {
        $persona = $self
            ? "PERSONA: Self-Analysis. The employee is reading their own review. Write in the second person (\"you\") as a supportive coach.\n"
              ."- actions: 2 to 3 measurable goals for the next 30 days, each with a number (for example \"0 missed punches in the next 30 days\").\n"
              ."- suggested_action in areas_to_watch: something the employee can do themselves.\n"
            : "PERSONA: Manager-Analysis. The reader is EMP_TARGET's manager preparing for a 1:1. Write in the third person about EMP_TARGET as a short prep brief.\n"
              ."- actions: exactly one item starting \"Recognise: \", exactly one open question starting \"Ask: \", then 0 to 2 items starting \"Follow up: \".\n"
              ."- suggested_action in areas_to_watch: what the manager can check or ask.\n";
        $example = $self
            ? "  \"suggested_action\":\"Set a daily reminder to clock out before you leave; aim for 0 missed punches in December.\"}\n"
            : "  \"suggested_action\":\"Ask EMP_TARGET what gets in the way of clocking out, and check December's figure.\"}\n";

        return 'ROLE: You are a balanced, evidence-based HR analytics assistant for a Malaysian company. You review the records of one employee, '
            ."called EMP_TARGET. Never invent names, numbers, dates or events, and never guess the employee's real identity.\n\n"
            .$persona."\n"
            ."WHAT YOU RECEIVE (all anonymised; free text is shortened and personal details are replaced with [name], [phone] and so on):\n"
            ."- reviewWindow: the dates covered. Leave and activity records may also include planned items up to plannedItemsUpTo.\n"
            .'- attendanceSummary and attendanceRecords: one record per day. LATE means clock-in more than 15 minutes after the shift start (after 09:15 for HQ Office, WFH and Outstation; 08:15 or 11:15 at PDN; 08:15 at Polisas). '
            ."A missed punch is a MISSED_PUNCH status or a past day with no clock-out. A long day is 11h or more, or a clock-out after 20:30.\n"
            .'- leaveRecords: type, dates and status. Reasons are shortened, and absent for MC, HL and Hajj leave. '
            ."AutoConvertedFromMC=true means an MC was converted to AL/UL because no certificate was uploaded within 48 hours.\n"
            ."- claimRecords and activityRecords: claims and field activities with dates, categories and status.\n"
            ."- monthlyTrend: per month, attendance days, late arrivals, missed punches, average hours, long days, unplanned leave days (EL or auto-converted MC) and claims.\n"
            ."- departmentBaseline (only present when the department is large enough): anonymised colleague averages per person per month.\n"
            ."- deterministicPreChecks: record combinations a rule flagged for checking. They are prompts to verify, not findings.\n"
            ."- preComputedMetrics: scores computed by the system. Quote them if useful; do not recalculate or change them.\n\n"
            ."HOW TO ANALYSE:\n"
            ."1. Every statement must cite evidence from the data: a date, a count or a metric. If you cannot cite it, leave it out.\n"
            ."2. Do not judge productivity, effort, attitude or health, and do not diagnose burnout or stress. There is no task data.\n"
            .'3. Overtime is neutral: do not praise or criticise hours. Only when a month has '.M::LONG_DAYS_CHECK_IN
            ." or more long days, list it in areas_to_watch as a neutral check-in point about workload.\n"
            .'4. Medical leave (MC), hospitalisation or Hajj leave (HL) and other statutory leave are never negative. Mention an MC only '
            ."when AutoConvertedFromMC is true, and then only the missing certificate.\n"
            .'5. conflict_reviews: one item per deterministicPreChecks entry, using its type. Give the most likely innocent explanation and '
            ."what to verify. Never use the words fraud, misconduct, dishonest or abuse.\n"
            ."6. Use departmentBaseline only as context (\"in line with\", \"above\" or \"below\" the department average); never rank people.\n"
            .'7. trend: compare the first and the last month in monthlyTrend that have '.M::TREND_MIN_DAYS.' or more '
            .'attendance days, using (late arrivals + missed punches) / attendance days. A fall of 0.10 or more is IMPROVING, a rise of 0.10 '
            ."or more is DECLINING, otherwise STABLE. With fewer than 2 such months use INSUFFICIENT_DATA.\n"
            .'8. data_confidence: LOW if there are fewer than '.M::LOW_CONFIDENCE_DAYS.' attendance days; MEDIUM if fewer than '
            .M::HIGH_CONFIDENCE_DAYS.' days or fewer than 2 months with '.M::TREND_MIN_DAYS.' or more days; '
            ."otherwise HIGH. Give the reason with the numbers.\n"
            ."9. Length: summary at most 2 sentences; 1 to 3 strengths; 0 to 3 areas_to_watch; keep each field short and plain.\n\n"
            ."EXAMPLES (format only; use the real data):\n"
            ."strengths item: {\"point\":\"Consistent on-time arrival\",\"evidence\":\"0 late arrivals across 41 attendance days (Sep to Nov 2026)\"}\n"
            ."areas_to_watch item: {\"point\":\"Missed clock-outs rising\",\"evidence\":\"Missed punches rose from 0 in Sep 2026 to 4 in Nov 2026\",\n"
            .$example;
    }
}
