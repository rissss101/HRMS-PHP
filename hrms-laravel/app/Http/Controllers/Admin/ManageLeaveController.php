<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\LeaveRuleException;
use App\Http\Controllers\Concerns\ReadsParameters;
use App\Http\Controllers\Controller;
use App\Models\SuperAdmin;
use App\Services\AdminActionNotifier;
use App\Services\AdminContext;
use App\Services\Balance;
use App\Services\HolidayManagementService;
use App\Services\HolidayService;
use App\Services\LeaveBalanceService;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

// Replaces: hrms-java/.../controller/admin/ManageLeaveController.java and dao/StaffQuotaDAO.java (Superadmin only).
class ManageLeaveController extends Controller
{
    use ReadsParameters;

    private const FAILED = 'Something went wrong and nothing was changed. See the server log.';

    public function __construct(
        private HolidayManagementService $service,
        private LeaveBalanceService $balances,
        private AdminContext $admins,
        private AdminActionNotifier $log,
    ) {}

    public function index(Request $request, HolidayService $holidays)
    {
        if (($admin = $this->superadmin()) instanceof RedirectResponse) {
            return $admin;
        }
        $year = $this->year($request);
        $data = [
            'pageTitle' => 'Manage Leave', 'activePage' => 'manage_leave', 'year' => $year,
            'tab' => $this->param($request, 'tab') === 'quota' ? 'quota' : 'holidays',
            'adminSuccess' => session('manageLeave.success'), 'adminError' => session('manageLeave.error'),
        ];

        if ($data['tab'] === 'quota') {
            return view('admin.manage-leave', $data + $this->quotaData($request, $year));
        }

        $data += ['holidays' => [], 'reviewDates' => [], 'affected' => [], 'fromGoogle' => true];
        try {
            $review = trim((string) $this->param($request, 'review'));
            if ($review !== '') {
                $data['reviewDates'] = array_values(array_unique(array_map(fn ($d) => $this->service->parseDate($d), explode(',', $review))));
                $data['affected'] = $this->service->affected($data['reviewDates']);
            }
            $data['holidays'] = $this->service->list($year);
            $data['fromGoogle'] = $holidays->isFromGoogle($year);
        } catch (LeaveRuleException $e) {
            $data['adminError'] = $e->getMessage();
        } catch (Throwable $e) {
            report($e);
            $data['adminError'] = 'Could not load holidays. If this is a new installation, run DB Patch/alter_public_holidays_manage_leave.sql.';
        }

        return view('admin.manage-leave', $data);
    }

    public function update(Request $request): RedirectResponse
    {
        if (($admin = $this->superadmin()) instanceof RedirectResponse) {
            return $admin;
        }
        $action = (string) $this->param($request, 'action');
        $who = $admin->username ?? 'Superadmin';
        $year = $this->year($request);
        $text = fn (string $name) => (string) $this->param($request, $name);

        if ($text('tab') === 'quota') {
            $this->changeQuota($request, $action, $year, $who);
            $filters = array_filter(['q' => trim($text('q')), 'dept' => trim($text('dept')), 'type' => trim($text('type'))], fn ($v) => $v !== '');

            return redirect()->route('admin.leave.manage', ['tab' => 'quota', 'year' => $year] + $filters);
        }

        $review = [];
        // For the admins' security log (new, 28 Dec 2026): the holiday as it was before the change.
        $holiday = in_array($action, ['edit', 'delete'], true) ? DB::table('public_holidays')->where('id', $this->id($text('id')))->first() : null;
        try {
            switch ($action) {
                case 'add':
                    $date = $this->service->add($text('date'), $text('name'), $text('note'), $who);
                    $review = [$date];
                    $this->flash('success', "Holiday added on $date.");
                    $this->logHoliday('Added', ['Holiday' => $text('name'), 'Date' => $date, 'Note' => $text('note')]);
                    break;
                case 'edit':
                    [$old, $new] = $this->service->edit($this->id($text('id')), $text('date'), $text('name'), $text('note'), $who);
                    $review = $old !== $new ? [$old, $new] : [];
                    $this->flash('success', 'Holiday updated.');
                    $this->logHoliday('Changed', ['Holiday' => [$holiday?->description, $text('name')], 'Date' => [$old, $new], 'Note' => [$holiday?->note, $text('note')]]);
                    break;
                case 'delete':
                    $date = $this->service->delete($this->id($text('id')), $who);
                    $review = [$date];
                    $this->flash('success', "Holiday on $date deleted.");
                    $this->logHoliday('Deleted', ['Holiday' => $holiday?->description, 'Date' => $date]);
                    break;
                case 'removeGoogle':
                    if ($text('confirm') !== 'yes') {
                        $this->flash('error', 'Removing a Google holiday needs to be confirmed.');
                        break;
                    }
                    $date = $this->service->removeGoogle($text('date'), $who);
                    $review = [$date];
                    $this->flash('success', "Google holiday on $date removed. It stays removed after the next sync.");
                    $this->logHoliday('Removed', ['Holiday' => $this->holidayName($date), 'Date' => $date]);
                    break;
                case 'restore':
                    $date = $this->service->restore($text('date'), $who);
                    $review = [$date];
                    $this->flash('success', "Holiday on $date restored.");
                    $this->logHoliday('Restored', ['Holiday' => $this->holidayName($date), 'Date' => $date]);
                    break;
                case 'recalculate':
                    $confirmed = [];
                    foreach ((array) $request->input('leaveId', []) as $id) {
                        if (is_string($id)) {
                            $confirmed[$this->id($id)] = $this->id($text("newDays_$id"));
                        }
                    }
                    $changed = $this->service->recalculate($confirmed, $who);
                    $this->flash('success', "$changed leave request(s) recalculated and balances updated."
                        .($changed < count($confirmed) ? ' '.(count($confirmed) - $changed).' had changed since the preview and were left alone.' : ''));
                    break;
                default:
                    $this->flash('error', 'Unknown action.');
            }
        } catch (LeaveRuleException $e) {
            $this->flash('error', $e->getMessage());
        } catch (Throwable $e) {
            report($e);
            $this->flash('error', self::FAILED);
        }

        return redirect()->route('admin.leave.manage', $review === []
            ? ['year' => $year]
            : ['year' => (int) substr(end($review), 0, 4), 'review' => implode(',', $review)]);
    }

    private function quotaData(Request $request, int $year): array
    {
        $q = trim((string) $this->param($request, 'q'));
        $dept = trim((string) $this->param($request, 'dept'));
        $type = trim((string) $this->param($request, 'type'));
        $historyId = $this->id((string) $this->param($request, 'history'));
        $allTypes = array_keys(LeaveBalanceService::ALLOCATIONS);
        $data = [
            'q' => $q, 'dept' => $dept, 'type' => $type, 'staff' => [], 'departments' => [], 'quotas' => [], 'allTypes' => $allTypes,
            'types' => in_array($type, $allTypes, true) ? [$type] : $allTypes,
            'adjustableTypes' => LeaveBalanceService::ADJUSTABLE_TYPES, 'historyStaff' => null, 'history' => [],
        ];

        try {
            $all = DB::select("SELECT u.id, u.full_name, d.name AS department FROM users u LEFT JOIN departments d ON d.id = u.department_id
                WHERE u.account_status = 'ENABLED' ORDER BY u.full_name, u.id");
            foreach ($all as $person) {
                if ($person->department !== null) {
                    $data['departments'][$person->department] = $person->department;
                }
                if ((int) $person->id === $historyId) {
                    $data['historyStaff'] = $person;
                    $data['history'] = DB::select('SELECT leave_type, year, action, old_allocated, new_allocated, reason, adjusted_by, adjusted_at
                        FROM leave_balance_adjustments WHERE user_id = ? ORDER BY id DESC', [$historyId]);
                }
                $matches = $q === '' || str_contains(mb_strtolower((string) $person->full_name), mb_strtolower($q)) || (string) $person->id === $q;
                if ($matches && ($dept === '' || $dept === $person->department)) {
                    $data['staff'][] = $person;
                }
            }
            sort($data['departments']);
            $data['quotas'] = $this->balances->quotas(array_map(fn ($p) => (int) $p->id, $data['staff']), $year);
        } catch (Throwable $e) {
            report($e);
            $data['staff'] = [];
            $data['adminError'] = 'Could not load leave quotas. See the server log.';
        }

        return $data;
    }

    private function changeQuota(Request $request, string $action, int $year, string $who): void
    {
        $userId = $this->id((string) $this->param($request, 'userId'));
        try {
            if ($action === 'adjust') {
                $days = trim((string) $this->param($request, 'days'));
                if (! preg_match('/^\d{1,3}$/D', $days)) {
                    $this->flash('error', 'Enter a whole number of days greater than 0.');

                    return;
                }
                $expected = trim((string) $this->param($request, 'expectedOld'));
                if (! is_numeric($expected)) {
                    $this->flash('error', 'Please reopen the dialog and try again.');

                    return;
                }
                $balance = $this->balances->adjust($userId, (string) $this->param($request, 'leaveType'), $year, (string) $this->param($request, 'adjustment'),
                    (int) $days, (float) $expected, $this->param($request, 'allowNegative') === 'yes', (string) $this->param($request, 'reason'), $who);
                $allocated = Balance::days($balance->allocated);
                app(NotificationService::class)->create($userId, 'LEAVE_QUOTA_ADJUSTED', 'Leave quota updated',
                    "Your {$balance->type} allocation for $year is now $allocated day(s).");
                $this->flash('success', "{$balance->type} $year allocation is now $allocated day(s).");
                $this->logBalance('Leave Balance Changed', $userId, ['Leave Type' => LeaveBalanceService::LABELS[$balance->type], 'Year' => (string) $year,
                    'Allocation' => [Balance::days((float) $expected).' day(s)', $allocated.' day(s)'], 'Reason' => (string) $this->param($request, 'reason')]);
            } elseif ($action === 'recalcStaff' && $userId > 0) {
                $this->balances->forUser($userId, $year);
                $this->flash('success', 'Used days recalculated from leave records.');
                $this->logBalance('Used Leave Days Recalculated', $userId, ['Year' => (string) $year]);
            } else {
                $this->flash('error', 'Unknown action.');
            }
        } catch (LeaveRuleException $e) {
            $this->flash('error', $e->getMessage());
        } catch (Throwable $e) {
            report($e);
            $this->flash('error', self::FAILED);
        }
    }

    // ── Security log for the admins (new on request, 28 Dec 2026) ───────────────

    private function logHoliday(string $what, array $details): void
    {
        $this->log->done("Public Holiday $what", is_array($details['Holiday']) ? $details['Holiday'][1] : (string) $details['Holiday'],
            'The public holidays were changed in Manage Leave. Existing leave only changes when it is recalculated, which is reported separately.', $details, 'leave');
    }

    private function holidayName(string $date): ?string
    {
        return DB::table('public_holidays')->where('holiday_date', $date)->value('description');
    }

    private function logBalance(string $title, int $userId, array $details): void
    {
        $name = AdminActionNotifier::name($this->log->account($userId));
        $this->log->done($title, $name, 'The leave balance of a staff member was changed in Manage Leave.', ['Staff' => $name] + $details, 'leave');
    }

    private function superadmin(): SuperAdmin|RedirectResponse
    {
        $admin = $this->admins->current();
        if ($admin === null) {
            return redirect()->route('admin.login', ['error' => 'Session expired. Please log in.']);
        }
        abort_unless($admin->isSuperadmin(), 403, 'Superadmin access required.');

        return $admin;
    }

    private function flash(string $key, string $message): void
    {
        session()->flash("manageLeave.$key", $message);
    }

    private function year(Request $request): int
    {
        $year = $this->id((string) $this->param($request, 'year'));

        return $year >= 2000 && $year <= 2100 ? $year : (int) today()->year;
    }

    private function id(string $text): int
    {
        return preg_match('/^-?\d{1,9}$/D', trim($text)) ? (int) $text : -1;
    }
}
