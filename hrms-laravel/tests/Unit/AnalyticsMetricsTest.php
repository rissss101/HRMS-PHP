<?php

namespace Tests\Unit;

use App\Services\AiDataset;
use App\Services\AiInsightService;
use App\Services\AiReview;
use App\Services\AnalyticsMetrics as M;
use Carbon\CarbonImmutable;
use Tests\TestCase;

// Ported from hrms-java/HRMS/test/com/glosev/hrs/service/AnalyticsMetricsTest.java. No database, no network.
class AnalyticsMetricsTest extends TestCase
{
    private const TODAY = '2026-12-14';

    private function att(string $date, string $status, ?string $in, ?string $out, float $hours): array
    {
        return ['date' => $date, 'status' => $status, 'workMode' => 'OFFICE', 'in' => $in ? "$date $in:00" : null,
            'out' => $out ? "$date $out:00" : null, 'hours' => $hours, 'remarks' => null];
    }

    private function day(string $date): array
    {
        return $this->att($date, 'PRESENT', '08:55', '18:00', 9.0);
    }

    private function leave(string $type, string $start, int $days, string $status, ?string $remarks, bool $converted = false): array
    {
        return ['type' => $type, 'start' => $start, 'end' => CarbonImmutable::parse($start)->addDays($days - 1)->toDateString(),
            'days' => $days, 'status' => $status, 'remarks' => $remarks, 'converted' => $converted];
    }

    private function claim(string $category, string $date, string $status, ?string $remarks): array
    {
        return ['category' => $category, 'date' => $date, 'status' => $status, 'remarks' => $remarks, 'amount' => '100.00', 'tripType' => null, 'penalty' => false];
    }

    private function workdays(int $month, int $n): array
    {
        $out = [];
        for ($d = CarbonImmutable::create(2026, $month, 1); $d->month === $month && count($out) < $n; $d = $d->addDay()) {
            if (! $d->isWeekend()) {
                $out[] = $d->toDateString();
            }
        }

        return $out;
    }

    private function dataset(array $overrides = []): array
    {
        return $overrides + ['targetUserId' => 4242, 'realName' => 'Wan Aini', 'email' => 'wan.aini@example.com', 'dept' => 'HR', 'role' => 'Staff',
            'from' => '2026-09-06', 'staffNames' => ['Wan Aini', 'Jane Doe', 'Tech Staff'], 'leaves' => [], 'claims' => [], 'activities' => [],
            'attendances' => [], 'baseline' => null];
    }

    private function service(): AiInsightService
    {
        return new AiInsightService(new AiDataset, new AiReview);
    }

    public function test_shared_rules_and_leave_handling(): void
    {
        $past = '2026-12-11';
        $this->assertTrue(M::isMissedPunch($this->att($past, 'PRESENT', '09:00', null, 0), self::TODAY));
        $this->assertFalse(M::isMissedPunch($this->att(self::TODAY, 'PRESENT', '09:00', null, 0), self::TODAY));
        $this->assertTrue(M::isLongDay($this->att($past, 'PRESENT', '10:00', '20:31', 10.5)));
        $this->assertFalse(M::isLongDay($this->att($past, 'PRESENT', '08:00', '18:00', 10.0)));
        $this->assertFalse(M::isUnplanned($this->leave('MC', $past, 1, 'APPROVED', 'Fever')));
        $this->assertTrue(M::isUnplanned($this->leave('EL', $past, 1, 'APPROVED', null)));
        $converted = $this->leave('UL', $past, 1, 'APPROVED', 'Fever [System: Auto-converted from Medical Leave]');
        $this->assertTrue(M::isUnplanned($converted));

        $s = $this->service();
        $this->assertNull($s->leaveReason($this->leave('MC', $past, 1, 'APPROVED', 'Fever'), []));
        $this->assertNull($s->leaveReason($this->leave('HAJJ', $past, 40, 'APPROVED', 'Hajj'), []));
        $this->assertNull($s->leaveReason($converted, []));
        $this->assertSame('Family emergency', $s->leaveReason($this->leave('EL', $past, 1, 'APPROVED', 'Family emergency'), []));
        $this->assertNull($s->claimPurpose($this->claim('MEDICAL', $past, 'APPROVED', 'Dental scaling'), []));
    }

    public function test_monthly_trend_baseline_and_confidence(): void
    {
        $att = array_map($this->day(...), $this->workdays(10, 10));
        $att[0] = $this->att($att[0]['date'], 'LATE', '09:30', '18:00', 8.5);
        foreach ($this->workdays(11, 10) as $i => $d) {
            $att[] = $i < 3 ? $this->att($d, 'LATE', '09:40', '18:00', 8.3) : ($i === 3 ? $this->att($d, 'MISSED_PUNCH', '09:00', null, 0) : $this->day($d));
        }
        $att[] = $this->day('2026-09-01');
        $att[] = $this->day('2026-12-20');
        $leaves = [$this->leave('EL', '2026-11-20', 2, 'APPROVED', null), $this->leave('MC', '2026-11-24', 1, 'APPROVED', null),
            $this->leave('EL', '2026-10-20', 1, 'REJECTED', null), $this->leave('UL', '2026-10-21', 1, 'APPROVED', 'Auto-converted from MC')];
        $claims = [$this->claim('MEAL', '2026-10-05', 'APPROVED', null), $this->claim('MEAL', '2026-10-06', 'REJECTED', null)];

        $months = M::monthlyTrend($att, $leaves, $claims, '2026-09-06', self::TODAY);
        $this->assertCount(4, $months);
        $this->assertSame([0, 10, 10, 0], array_column($months, 'attendanceDays'));
        $this->assertSame([0, 1, 3, 0], array_column($months, 'lateArrivals'));
        $this->assertSame([0, 1, 2, 0], array_column($months, 'unplannedLeaveDays'));
        $this->assertSame(1, $months[1]['claimCount']);
        $this->assertSame('DECLINING', M::trend($months)[0]);

        $person = fn (int $late) => [array_replace(M::month('2026-11'), ['attendanceDays' => 20, 'lateArrivals' => $late, 'hoursSum' => 180.0, 'hoursDays' => 20, 'claimCount' => 2])];
        $this->assertNull(M::baseline(array_map($person, [1, 2, 3, 4])));
        $b = M::baseline(array_map($person, [1, 2, 3, 4, 5]));
        $this->assertSame(5, $b['people']);
        $this->assertEqualsWithDelta(3.0, $b['lateArrivals'], 1e-9);

        $two = [array_replace(M::month('2026-10'), ['attendanceDays' => 20]), array_replace(M::month('2026-11'), ['attendanceDays' => 20])];
        $this->assertSame('LOW', M::dataConfidence(9, $two)[0]);
        $this->assertSame('MEDIUM', M::dataConfidence(20, $two)[0]);
        $this->assertSame('HIGH', M::dataConfidence(40, $two)[0]);
    }

    public function test_free_text_is_scrubbed_and_the_privacy_guard_catches_leaks(): void
    {
        $names = ['Ahmad Faizal bin Rahman', 'Wan Aini', 'Tech Staff'];
        foreach ([
            'Send to ahmad.f@glosev.com.my today' => 'Send to [email] today', 'Call 012-345 6789' => 'Call [phone]', 'Call +60123456789' => 'Call [phone]',
            'IC 900101-14-5678' => 'IC [id]', 'See https://example.com/x?y=1' => 'See [link]', 'Acct 1234567890123' => 'Acct [number]',
            'Meeting with Ahmad Faizal bin Rahman re budget' => 'Meeting with [name] re budget', 'Lunch with AHMAD' => 'Lunch with [name]',
            'Wandering' => 'Wandering', 'Staff meeting bin collection' => 'Staff meeting bin collection', '2026-12-01 RM 300.00' => '2026-12-01 RM 300.00',
        ] as $in => $out) {
            $this->assertSame($out, M::scrub($in, $names, 200));
        }
        $this->assertStringEndsWith('…', M::scrub('Quarterly audit reconciliation and reporting submission', $names, 30));
        $this->assertNull(M::scrub('   ', $names, 50));
        $this->assertContains('a staff name', M::findPersonalData('met Faizal yesterday', $names));
        $this->assertContains('a phone number', M::findPersonalData('call 0123456789', $names));
        $this->assertSame([], M::findPersonalData('{"Role":"Staff","date":"2026-12-01"}', $names));
    }

    public function test_the_outbound_request_holds_no_personal_data(): void
    {
        $attendance = array_map(fn ($d) => ['remarks' => 'Stuck in traffic, call 012-345 6789'] + $this->day($d), $this->workdays(11, 10));
        $ds = $this->dataset(['attendances' => $attendance,
            'leaves' => [$this->leave('MC', '2026-11-20', 1, 'APPROVED', 'Fever and cough'), $this->leave('AL', '2026-12-01', 1, 'APPROVED', 'Trip with Jane Doe')],
            'claims' => [$this->claim('MEAL', '2026-11-03', 'APPROVED', 'Lunch with client, ref 1234567890')]]);
        $s = $this->service();
        $body = $s->payload($ds, (new AiReview)->analyse($ds, self::TODAY, true), self::TODAY, true);
        $message = $body['contents'][0]['parts'][0]['text'];

        $this->assertStringStartsWith("Review EMP_TARGET's records for 2026-09-06 to 2026-12-14 (100 days) in Self-Analysis mode and return the JSON object.", $message);
        foreach (['Stuck in traffic, call [phone]', 'Trip with [name]', 'ref [number]', '"monthlyTrend":[', '"AutoConvertedFromMC":false', 'COMPLIANCE STATUS:'] as $expected) {
            $this->assertStringContainsString($expected, $message);
        }
        foreach (['Fever', 'Jane', 'departmentBaseline', '4242'] as $absent) {
            $this->assertStringNotContainsString($absent, $message);
        }
        $this->assertSame([], $s->piiLeaks($body, $ds));
        $body['contents'][0]['parts'][0]['text'] .= ' Jane Doe';
        $this->assertContains('a staff name', $s->piiLeaks($body, $ds));
        $this->assertSame('low', $body['generationConfig']['thinkingConfig']['thinkingLevel']);
        $this->assertCount(8, $body['generationConfig']['responseSchema']['properties']);
    }

    public function test_the_reply_is_checked_against_the_local_rules(): void
    {
        $ds = $this->dataset(['attendances' => array_map($this->day(...), $this->workdays(11, 6))]);
        $la = (new AiReview)->analyse($ds, self::TODAY, false);
        $s = $this->service();

        $result = $s->parse("```json\n".json_encode([
            'summary' => 'EMP_TARGET was on time.', 'compliance_score' => 12,
            'strengths' => [['point' => 'On time', 'evidence' => '0 late in 6 days']], 'areas_to_watch' => [],
            'trend' => ['direction' => 'IMPROVING', 'explanation' => 'made up'], 'conflict_reviews' => [],
            'actions' => ['Recognise: EMP_TARGET was on time', 'Ask: How is it going?'], 'data_confidence' => 'HIGH', 'data_confidence_reason' => 'lots',
        ])."\n```", $ds, $la, false);

        $this->assertSame('Wan Aini was on time.', $result['summary']);
        $this->assertSame([], $result['areas_to_watch']);
        $this->assertSame('Recognise: Wan Aini was on time', $result['actions'][0]);
        $this->assertSame($la['complianceScore'], $result['compliance_score']);
        $this->assertSame($la['trend'][0], $result['trend']['direction']);
        $this->assertNotSame('made up', $result['trend']['explanation']);
        $this->assertSame('LOW', $result['data_confidence']);
        $this->assertNotEmpty($result['key_insights']);
        $this->assertSame($result['actions'], $result['improvement_tips']);
    }

    public function test_the_local_review_is_neutral_and_evidence_based(): void
    {
        $nov = $this->workdays(11, 15);
        $attendance = [];
        foreach ($nov as $i => $d) {
            $attendance[] = $i < 4 ? $this->att($d, 'PRESENT', '09:00', '21:00', 11.5) : ($i < 6 ? $this->att($d, 'MISSED_PUNCH', '09:00', null, 0) : $this->day($d));
        }
        $ds = $this->dataset(['attendances' => $attendance, 'leaves' => [$this->leave('UL', '2026-10-05', 1, 'APPROVED', 'Auto-converted from MC', true)]]);
        $self = (new AiReview)->analyse($ds, self::TODAY, true);

        $this->assertContains('Medical certificate not uploaded in time', array_column($self['areas'], 0));
        $this->assertContains('Several long days', array_column($self['areas'], 0));
        $this->assertLessThanOrEqual(3, count($self['areas']));
        $this->assertStringStartsWith('You ', $self['summary']);
        foreach ($self['actions'] as $action) {
            $this->assertMatchesRegularExpression('/\d/', $action);
        }
        $text = mb_strtolower(json_encode([$self['summary'], $self['strengths'], $self['areas'], $self['reviews'], $self['actions']]));
        foreach (['fraud', 'burnout', 'commitment', 'overtime'] as $word) {
            $this->assertStringNotContainsString($word, $text);
        }

        $manager = (new AiReview)->analyse($ds, self::TODAY, false);
        $this->assertStringStartsWith('Recognise: ', $manager['actions'][0]);
        $this->assertStringStartsWith('Ask: ', $manager['actions'][1]);

        $empty = (new AiReview)->analyse($this->dataset(), self::TODAY, true);
        $this->assertSame(['LOW', 'INSUFFICIENT_DATA'], [$empty['confidence'][0], $empty['trend'][0]]);
        $this->assertStringContainsString('no attendance records', $empty['summary']);

        $prompt = $this->service()->systemPrompt(false);
        $this->assertStringContainsString('after 09:15', $prompt);
        $this->assertStringContainsString('Overtime is neutral', $prompt);
    }
}
