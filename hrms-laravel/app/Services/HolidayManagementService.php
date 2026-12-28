<?php

namespace App\Services;

use App\Exceptions\LeaveRuleException;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 * Replaces: hrms-java/.../service/HolidayManagementService.java, dao/HolidayDAO.java and model/Holiday.java
 * (branch feature/el-to-ul-split). Changing a holiday never changes leave by itself: affected() is a preview and
 * recalculate() changes only the requests the Superadmin confirmed.
 */
class HolidayManagementService
{
    private const AFFECTED = "('PENDING','PENDING_VERIFICATION','INCOMPLETE','APPROVED','COMPLETED','PENDING_CANCELLATION')";

    public function __construct(
        private HolidayService $holidays,
        private LeaveBalanceService $balances,
        private EmergencyLeaveSplit $split,
        private NotificationService $notifications,
        private AmendmentNotifier $amendments,
    ) {}

    /** Holidays that apply in the year, plus the removed ones so they can be restored. @return array<int, object> */
    public function list(int $year): array
    {
        $byDate = [];
        foreach ($this->holidays->baseHolidays($year) as $date => $name) {
            $byDate[$date] = $this->entry(0, $date, $name);
        }

        foreach (DB::table('public_holidays')->whereBetween('holiday_date', ["$year-01-01", "$year-12-31"])->get() as $row) {
            $holiday = $this->fromRow($row);
            if ($holiday->manual || $holiday->excluded) {
                $byDate[$holiday->date] = $holiday;
            } elseif (isset($byDate[$holiday->date])) {
                $byDate[$holiday->date]->id = $holiday->id;
            }
        }
        ksort($byDate);

        return array_values($byDate);
    }

    public function add(string $dateText, string $name, string $note, string $admin): string
    {
        $date = $this->parseDate($dateText);
        $name = $this->clean($name, 'Holiday name', 150, true);
        $note = $this->clean($note, 'Note', 255, false);
        $this->holidays->baseHolidays($this->year($date)); // load before locking: loading copies Google's list into the table

        $this->transaction(function () use ($date, $name, $note, $admin) {
            $existing = $this->requireFree($date, 0);
            $values = ['holiday_date' => $date, 'description' => $name, 'source' => 'MANUAL', 'note' => $note, 'is_excluded' => 0, 'created_by' => $admin];

            if ($existing === null) {
                $id = (int) DB::table('public_holidays')->insertGetId($values);
            } else { // a saved Google row that Google no longer lists
                $id = $existing->id;
                DB::table('public_holidays')->where('id', $id)->update($values);
            }
            $this->audit('HOLIDAY', $id, 'HOLIDAY_ADD', $admin, 'new: '.$this->summary($date, $name, 'MANUAL', $note));
        });
        $this->holidays->refresh($this->year($date));

        return $date;
    }

    /** @return array{0: string, 1: string} the old and the new date */
    public function edit(int $id, string $dateText, string $name, string $note, string $admin): array
    {
        $date = $this->parseDate($dateText);
        $name = $this->clean($name, 'Holiday name', 150, true);
        $note = $this->clean($note, 'Note', 255, false);
        $this->holidays->baseHolidays($this->year($date));
        $old = $date;

        $this->transaction(function () use ($id, $date, $name, $note, $admin, &$old) {
            $holiday = $this->requireManual($id);
            $old = $holiday->date;

            if ($date !== $holiday->date && ($stale = $this->requireFree($date, $id)) !== null) {
                DB::table('public_holidays')->where('id', $stale->id)->delete();
            }
            DB::table('public_holidays')->where('id', $id)->update(['holiday_date' => $date, 'description' => $name, 'note' => $note]);
            $this->audit('HOLIDAY', $id, 'HOLIDAY_EDIT', $admin, 'old: '.$this->summary($holiday->date, $holiday->name, $holiday->source, $holiday->note)
                .' | new: '.$this->summary($date, $name, $holiday->source, $note));
        });
        $this->holidays->refresh($this->year($old));
        $this->holidays->refresh($this->year($date));

        return [$old, $date];
    }

    public function delete(int $id, string $admin): string
    {
        $date = '';
        $this->transaction(function () use ($id, $admin, &$date) {
            $holiday = $this->requireManual($id);
            $date = $holiday->date;
            DB::table('public_holidays')->where('id', $id)->delete();
            $this->audit('HOLIDAY', $id, 'HOLIDAY_DELETE', $admin, 'old: '.$this->summary($date, $holiday->name, $holiday->source, $holiday->note));
        });
        $this->holidays->refresh($this->year($date));

        return $date;
    }

    /** Removes a Google holiday. The row stays, flagged, so the next sync cannot bring it back. */
    public function removeGoogle(string $dateText, string $admin): string
    {
        $date = $this->parseDate($dateText);
        $googleName = $this->holidays->baseHolidays($this->year($date))[$date] ?? null;

        $this->transaction(function () use ($date, $googleName, $admin) {
            $holiday = $this->byDate($date);
            if ($holiday?->manual) {
                throw new LeaveRuleException('That is a manual holiday. Delete it instead.');
            }
            if ($holiday?->excluded) {
                throw new LeaveRuleException('That holiday is already removed.');
            }
            if ($holiday === null) {
                if ($googleName === null) {
                    throw new LeaveRuleException("There is no holiday on $date.");
                }
                $name = $googleName;
                $id = (int) DB::table('public_holidays')->insertGetId(['holiday_date' => $date, 'description' => $name, 'source' => 'GOOGLE', 'is_excluded' => 1]);
            } else {
                $name = $holiday->name;
                $id = $holiday->id;
                DB::table('public_holidays')->where('id', $id)->update(['is_excluded' => 1]);
            }
            $this->audit('HOLIDAY', $id, 'HOLIDAY_REMOVE', $admin, 'old: '.$this->summary($date, $name, 'GOOGLE', $holiday?->note).' | new: removed');
        });
        $this->holidays->refresh($this->year($date));

        return $date;
    }

    public function restore(string $dateText, string $admin): string
    {
        $date = $this->parseDate($dateText);
        $this->holidays->baseHolidays($this->year($date));

        $this->transaction(function () use ($date, $admin) {
            $holiday = $this->byDate($date);
            if ($holiday === null || ! $holiday->excluded) {
                throw new LeaveRuleException("There is no removed holiday on $date.");
            }
            DB::table('public_holidays')->where('id', $holiday->id)->update(['is_excluded' => 0]);
            $this->audit('HOLIDAY', $holiday->id, 'HOLIDAY_RESTORE', $admin,
                'old: removed | new: '.$this->summary($date, $holiday->name, $holiday->source, $holiday->note));
        });
        $this->holidays->refresh($this->year($date));

        return $date;
    }

    public function parseDate(string $text): string
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', trim($text), $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            throw new LeaveRuleException('Enter a valid date.');
        }
        if ((int) $m[1] < 2000 || (int) $m[1] > 2100) {
            throw new LeaveRuleException('The year must be between 2000 and 2100.');
        }

        return trim($text);
    }

    /** Requests covering one of the dates whose stored day count differs from the current holiday list. */
    public function affected(array $dates): array
    {
        $found = [];
        foreach ($dates as $date) {
            if (CarbonImmutable::parse($date)->isWeekend()) {
                continue; // a holiday on a weekend cannot change any count
            }
            $rows = DB::select('SELECT lr.id, lr.user_id, u.full_name, lr.leave_type, lr.status, lr.start_date, lr.end_date, lr.total_days
                FROM leave_requests lr JOIN users u ON u.id = lr.user_id
                WHERE lr.status IN '.self::AFFECTED.' AND lr.start_date <= ? AND lr.end_date >= ? ORDER BY lr.start_date, u.full_name', [$date, $date]);

            foreach ($rows as $row) {
                $row->current_days = (float) $row->total_days;
                $row->new_days = $this->workingDays($row->start_date, $row->end_date);
                $row->remaining_after = null;
                if (abs($row->new_days - $row->current_days) > 0.0001) {
                    $found[$row->id] = $row;
                }
            }
        }

        // What each balance would be afterwards, for the requests that count against one.
        $running = [];
        foreach ($found as $row) {
            $type = $this->balances->normalize($row->leave_type);
            if (! in_array($row->status, ['APPROVED', 'COMPLETED', 'PENDING_CANCELLATION'], true) || ! in_array($type, ['AL', 'MC', 'EL'], true)) {
                continue;
            }
            $year = $this->year($row->start_date);
            $key = "{$row->user_id}|$type|$year";
            $running[$key] ??= $this->balances->get((int) $row->user_id, $type, $year)->remaining();
            $running[$key] -= $row->new_days - $row->current_days;
            $row->remaining_after = $running[$key];
        }

        return array_values($found);
    }

    /**
     * Applies the confirmed part of a preview in one transaction. A request is skipped when its new count no longer
     * matches what was shown.
     *
     * @param  array<int, int>  $confirmed  leave id => new day count shown
     * @return int number of requests changed
     */
    public function recalculate(array $confirmed, string $admin): int
    {
        ksort($confirmed);
        $notices = [];
        $changes = [];

        $this->transaction(function () use ($confirmed, $admin, &$notices, &$changes) {
            foreach ($confirmed as $leaveId => $shown) {
                $this->balances->lockForLeave($leaveId); // balance row first, then the leave row
                $row = DB::selectOne('SELECT user_id, leave_type, start_date, end_date, total_days, status FROM leave_requests
                    WHERE id = ? AND status IN '.self::AFFECTED.' FOR UPDATE', [$leaveId]);
                if ($row === null) {
                    continue;
                }
                $old = (float) $row->total_days;
                $new = $this->workingDays($row->start_date, $row->end_date);
                if ($new !== $shown || abs($new - $old) < 0.0001) {
                    continue;
                }

                DB::update('UPDATE leave_requests SET total_days = ? WHERE id = ?', [$new, $leaveId]);
                $this->balances->lock((int) $row->user_id, $row->leave_type, $this->year($row->start_date));
                // A day added back to emergency leave that no longer fits goes to unpaid leave.
                $split = $new > $old ? $this->split->enforce($leaveId, $row->status, $old, $admin) : null;
                $this->audit('LEAVE', $leaveId, 'HOLIDAY_RECALC', $admin, 'old: total_days='.Balance::days($old)." | new: total_days=$new");
                $changes[] = ['id' => $leaveId, 'userId' => (int) $row->user_id, 'type' => (string) $row->leave_type, 'start' => $row->start_date,
                    'end' => $row->end_date, 'old' => $old, 'new' => (float) $new, 'status' => (string) $row->status];
                $notices[] = [(int) $row->user_id, "Your {$row->leave_type} leave ({$row->start_date} to {$row->end_date}) is now $new day(s), was "
                    .Balance::days($old).', because the public holiday list changed.'.($split ? ' '.$split->describe() : '')];
            }
        });

        foreach ($notices as [$userId, $message]) {
            $this->notifications->create($userId, 'LEAVE_DAYS_UPDATED', 'Leave days updated', $message);
        }
        $this->amendments->leaveDaysRecalculated($changes); // new (28 Dec 2026): the HODs and the admins are e-mailed

        return count($notices);
    }

    private function workingDays(string $start, string $end): int
    {
        return $this->holidays->workingDays(CarbonImmutable::parse($start), CarbonImmutable::parse($end));
    }

    private function year(string $date): int
    {
        return (int) substr($date, 0, 4);
    }

    private function entry(int $id, string $date, ?string $name, ?string $note = null, ?string $source = 'GOOGLE', bool $excluded = false, ?string $createdBy = null): object
    {
        $day = CarbonImmutable::parse($date);

        return (object) [
            'id' => $id, 'date' => $date, 'name' => $name ?? 'Public Holiday', 'note' => $note, 'source' => $source ?? 'GOOGLE',
            'manual' => strcasecmp((string) $source, 'MANUAL') === 0, 'excluded' => $excluded, 'createdBy' => $createdBy,
            'weekend' => $day->isWeekend(), 'dateLabel' => $day->format('D, j M Y'),
        ];
    }

    private function fromRow(object $row): object
    {
        return $this->entry((int) $row->id, (string) $row->holiday_date, $row->description, $row->note ?? null, $row->source ?? 'GOOGLE',
            (bool) ($row->is_excluded ?? false), $row->created_by ?? null);
    }

    private function byDate(string $date): ?object
    {
        $row = DB::table('public_holidays')->where('holiday_date', $date)->lockForUpdate()->first();

        return $row ? $this->fromRow($row) : null;
    }

    private function requireManual(int $id): object
    {
        $row = DB::table('public_holidays')->where('id', $id)->lockForUpdate()->first();
        if ($row === null) {
            throw new LeaveRuleException('That holiday no longer exists.');
        }
        $holiday = $this->fromRow($row);
        if (! $holiday->manual) {
            throw new LeaveRuleException('Only manual holidays can be changed.');
        }

        return $holiday;
    }

    /** Refuses a date that is already a holiday or was removed. Returns a saved row that can be reused, or null. */
    private function requireFree(string $date, int $ignoreId): ?object
    {
        $row = $this->byDate($date);
        if ($row?->id === $ignoreId) {
            $row = null;
        }
        if ($row?->excluded) {
            throw new LeaveRuleException("A removed holiday exists on $date ({$row->name}). Use Restore instead.");
        }
        if ($row?->manual || isset($this->holidays->baseHolidays($this->year($date))[$date])) {
            throw new LeaveRuleException("$date is already a public holiday.");
        }

        return $row;
    }

    /** Text without characters that could break the HTML or JSON it is later shown in. */
    private function clean(string $value, string $label, int $max, bool $required): ?string
    {
        $value = trim($value);
        if ($value === '') {
            if ($required) {
                throw new LeaveRuleException("$label is required.");
            }

            return null;
        }
        if (mb_strlen($value) > $max) {
            throw new LeaveRuleException("$label is too long (maximum $max characters).");
        }
        if (preg_match('/[<>"\\\\\x00-\x1F\x7F]/', $value)) {
            throw new LeaveRuleException("$label cannot contain < > \" \\ or line breaks.");
        }

        return $value;
    }

    private function summary(string $date, ?string $name, ?string $source, ?string $note): string
    {
        return "date=$date; name=$name; source=$source".($note === null ? '' : "; note=$note");
    }

    private function audit(string $entity, int $id, string $action, string $by, string $details): void
    {
        DB::insert('INSERT INTO audit_logs (entity_type, entity_id, action, user_id, performed_by, details) VALUES (?, ?, ?, NULL, ?, ?)',
            [$entity, $id, $action, $by, $details]);
    }

    private function transaction(callable $work): void
    {
        try {
            DB::transaction($work);
        } catch (QueryException $e) {
            match ($e->errorInfo[1] ?? null) {
                1062 => throw new LeaveRuleException('There is already a record for that date.'),
                1054 => throw new LeaveRuleException('The database is not ready: run DB Patch/alter_public_holidays_manage_leave.sql first.'),
                default => throw $e,
            };
        }
    }
}
