<?php

namespace App\Http\Controllers;

use App\Exceptions\PayoutTotalChangedException;
use App\Http\Controllers\Concerns\ReadsParameters;
use App\Models\Claim;
use App\Models\User;
use App\Services\AdminContext;
use App\Services\ClaimNotifier;
use App\Services\ClaimService;
use App\Services\FileVault;
use App\Services\PayoutService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use InvalidArgumentException;
use LogicException;
use Throwable;

/*
 * Replaces: hrms-java/.../controller/claim/PayoutController.java and web/finance/payouts.jsp
 * Access (changed on request, 2026-12-16, P1): Finance department staff only. Admin logins (including a Superadmin who
 * signed in through the staff login) and every other staff member are refused.
 * JSON keys: kept as the Java camelCase names (claimType, receiptUrl, ...) so the page script is unchanged.
 * block() is new (stakeholders, 22 Dec 2026): Finance blocks the payment of approved claims, with a required remark.
 * New (28 Dec 2026): action=recordRepayment records money a staff member paid back from a cash advance.
 */
class PayoutController extends Controller
{
    use ReadsParameters;

    private const MAX_RECEIPT_BYTES = 25 * 1024 * 1024;

    private const EXTENSIONS = ['.pdf', '.png', '.jpg', '.jpeg', '.webp'];

    public function __construct(private PayoutService $payouts, private AdminContext $admins) {}

    /** The page; the old "?action=" JSON addresses still work. */
    public function index(Request $request): View|RedirectResponse|JsonResponse
    {
        if (($denied = $this->denied($request)) !== null) {
            return $denied;
        }

        return match (trim((string) $this->param($request, 'action'))) {
            'staffList' => $this->staffList($request),
            'staffClaims' => $this->staffClaims($request),
            'transactionClaims' => $this->transactionClaims($request),
            'recentTransactions' => $this->recentTransactions($request),
            default => view('finance.payouts', [
                'pageTitle' => 'Finance Payouts',
                'staffList' => $this->payouts->staffWithPendingPayouts(),
                'recentTransactions' => $this->payouts->recent(10),
                'blockedClaims' => $this->payouts->recentBlocked(50),
                'mapsKey' => (string) config('services.google.maps_key'),
                'toast' => $this->queryString($request, 'success') ?? $this->queryString($request, 'error'),
                'toastType' => $this->queryString($request, 'success') !== null ? 'success' : 'error',
            ]),
        };
    }

    public function staffList(Request $request): JsonResponse
    {
        if (($denied = $this->denied($request)) !== null) {
            return $denied instanceof JsonResponse ? $denied : $this->jsonError('Unauthorized access. Please log in.', 401);
        }

        return response()->json($this->payouts->staffWithPendingPayouts()->map(fn ($s) => [
            'userId' => (int) $s->user_id, 'fullName' => $s->full_name, 'email' => $s->email, 'departmentName' => $s->department_name,
            'claimCount' => (int) $s->claim_count, 'totalAmount' => (float) ClaimService::money((string) $s->total_amount),
        ])->all());
    }

    public function staffClaims(Request $request): JsonResponse
    {
        if (($denied = $this->denied($request)) !== null) {
            return $denied instanceof JsonResponse ? $denied : $this->jsonError('Unauthorized access. Please log in.', 401);
        }
        $text = $this->param($request, 'userId');
        if ($text === null || trim($text) === '') {
            return $this->jsonError('Missing required parameter: userId', 400);
        }
        if (preg_match('/^[+-]?\d{1,10}$/D', trim($text)) !== 1 || abs((int) $text) > 2147483647) {
            return $this->jsonError('Invalid userId format: '.$text, 400);
        }
        $userId = (int) trim($text);

        return response()->json([
            'success' => true, 'userId' => $userId,
            'claims' => $this->payouts->awaitingClaims($userId)->map(fn (Claim $c) => $this->claimJson($c))->all(),
        ]);
    }

    public function transactionClaims(Request $request): JsonResponse
    {
        if (($denied = $this->denied($request)) !== null) {
            return $denied instanceof JsonResponse ? $denied : $this->jsonError('Unauthorized access. Please log in.', 401);
        }
        $text = $this->param($request, 'transactionId');
        if ($text === null || trim($text) === '') {
            return $this->jsonError('Missing transactionId', 400);
        }
        if (preg_match('/^[+-]?\d{1,10}$/D', trim($text)) !== 1 || abs((int) $text) > 2147483647) {
            return $this->jsonError('Invalid transactionId format: '.$text, 400);
        }
        $id = (int) trim($text);

        return response()->json([
            'success' => true, 'transactionId' => $id,
            'claims' => $this->payouts->claimsForTransaction($id)->map(fn (Claim $c) => [
                'id' => $c->id, 'claimType' => $c->claim_type, 'amount' => (float) $this->money($c->paid_amount),
                'kind' => $c->is_transfer ? 'TRANSFER' : ($c->advanceDifference() !== null ? 'DIFFERENCE' : 'CLAIM'),
                'purchaseDate' => $c->purchase_date?->format('Y-m-d') ?? '', 'remarks' => $c->remarks,
            ])->all(),
        ]);
    }

    public function recentTransactions(Request $request): JsonResponse
    {
        if (($denied = $this->denied($request)) !== null) {
            return $denied instanceof JsonResponse ? $denied : $this->jsonError('Unauthorized access. Please log in.', 401);
        }

        return response()->json($this->payouts->recent(20)->map(fn ($t) => [
            'id' => (int) $t->id, 'staffId' => (int) $t->staff_id, 'staffName' => $t->staff_name, 'departmentName' => $t->department_name,
            'totalAmount' => (float) $this->money($t->total_amount), 'receiptUrl' => $t->receipt_url,
            'claimCount' => (int) $t->claim_count, 'createdAt' => (string) ($t->created_at ?? ''),
        ])->all());
    }

    /**
     * POST: individual or bulk payout with a mandatory proof-of-payment file. New (28 Dec 2026): with a total below zero
     * only action=recordRepayment is accepted (the file is the proof of the repayment); a total of zero needs no file.
     */
    public function process(Request $request): JsonResponse|RedirectResponse
    {
        if (($denied = $this->denied($request)) !== null) {
            return $denied;
        }
        $action = $this->param($request, 'action');
        $repayment = strcasecmp((string) $action, 'recordRepayment') === 0;
        if ($action !== null && trim($action) !== '' && ! $repayment && strcasecmp($action, 'processPayout') !== 0) {
            return $this->jsonError('Unknown action: '.$action, 400);
        }

        $ajax = strcasecmp((string) $request->header('X-Requested-With'), 'XMLHttpRequest') === 0
            || str_contains((string) $request->header('Accept'), 'application/json');

        $staffText = $this->param($request, 'staffId');
        if ($staffText === null || trim($staffText) === '') {
            return $this->fail($ajax, 400, 'Staff ID is required.');
        }
        if (preg_match('/^[+-]?\d{1,10}$/D', trim($staffText)) !== 1 || abs((int) $staffText) > 2147483647) {
            return $this->fail($ajax, 400, 'Invalid staff ID.');
        }
        $staffId = (int) trim($staffText);

        $claimIds = $this->claimIds($request);
        if ($claimIds === []) {
            return $this->fail($ajax, 400, 'At least one claim must be selected for payout.');
        }

        $shownTotal = ClaimService::money($this->param($request, 'shownTotal')); // B51
        $sign = $shownTotal === null ? 1 : bccomp($shownTotal, '0', 2);

        $file = $this->receipt($request);
        if ($file === null && $sign !== 0) {
            return $this->fail($ajax, 400, $repayment ? 'Proof of the repayment is mandatory.' : 'Proof of payment receipt file is mandatory.');
        }
        $stored = '';
        if ($file !== null) {
            $name = (string) $file->getClientOriginalName();
            $extension = str_contains($name, '.') ? strtolower(substr($name, (int) strrpos($name, '.'))) : '.pdf';
            if (! in_array($extension, self::EXTENSIONS, true)) {
                return $this->fail($ajax, 400, 'Only PDF, PNG, JPG, or WEBP receipts are permitted.');
            }
            $stored = 'payout_'.$staffId.'_'.(int) (microtime(true) * 1000).'_'.substr(Str::uuid()->toString(), 0, 8).$extension;
        }
        if ($shownTotal === null) {
            return $this->fail($ajax, 400, 'The payout total is missing. Please reload the page and try again.');
        }
        if ($repayment !== ($sign < 0)) {
            return $this->fail($ajax, 400, $repayment
                ? 'There is no balance to return in the selected claims. Please reload the page and try again.'
                : 'The staff member owes the company more than the selected claims, so there is nothing to pay out. Use Record Repayment, or wait for their next approved claims.');
        }

        if ($file !== null && ! app(FileVault::class)->store($file, 'Payout', $stored)) {
            return $this->fail($ajax, 500, 'Failed to save receipt file to storage.');
        }
        $drop = fn () => $stored === '' || Storage::disk('uploads')->delete('Payout/'.$stored);

        try {
            $transaction = $this->payouts->process($staffId, $claimIds, $stored === '' ? '' : 'Payout/'.$stored, $this->processedBy(), $shownTotal);
        } catch (PayoutTotalChangedException|DomainException $e) {
            $drop();

            return $this->fail($ajax, 409, 'Payout was not processed. '.$e->getMessage());
        } catch (Throwable $e) {
            report($e);
            $drop(); // the payout was rolled back, so the slip goes too
            // The detailed reason goes to the log; the page gets a plain message.
            $message = $e instanceof InvalidArgumentException || $e instanceof LogicException
                ? 'One or more selected claims are no longer awaiting payout. Please reload the page and try again.'
                : 'Please try again.';

            return $this->fail($ajax, 500, 'Payout was not processed. '.$message);
        }

        // New (23 Dec 2026): the staff member is e-mailed that the claims are complete and the money was released.
        app(ClaimNotifier::class)->paidOut((int) $transaction->id);

        $total = ClaimService::money((string) $transaction->total_amount) ?? '0.00';
        $message = match ($sign) {
            -1 => 'Repayment of RM '.ltrim($total, '-').' successfully recorded',
            0 => 'Claims successfully settled. No payment was needed',
            default => 'Payout of RM '.$total.' successfully processed',
        };
        if ($ajax) {
            return response()->json([
                'success' => true, 'message' => $message.'.',
                'transactionId' => $transaction->id, 'staffId' => $transaction->staff_id, 'claimCount' => count($claimIds),
                'totalAmount' => (float) $total, 'receiptUrl' => $transaction->receipt_url,
            ]);
        }

        return redirect()->route('payouts.index', ['success' => $message.' (Ref #'.$transaction->id.').']);
    }

    /**
     * POST: block the payment of the selected approved claims (new, 22 Dec 2026). The remark is required: the staff
     * member sees it on their claim, in the notice and in the e-mail. Final: a blocked claim is never paid.
     */
    public function block(Request $request): JsonResponse|RedirectResponse
    {
        if (($denied = $this->denied($request)) !== null) {
            return $denied;
        }
        $ajax = strcasecmp((string) $request->header('X-Requested-With'), 'XMLHttpRequest') === 0
            || str_contains((string) $request->header('Accept'), 'application/json');

        $staffText = $this->param($request, 'staffId');
        if ($staffText === null || preg_match('/^[+-]?\d{1,10}$/D', trim($staffText)) !== 1 || (int) $staffText <= 0 || abs((int) $staffText) > 2147483647) {
            return $this->fail($ajax, 400, 'Staff ID is required.');
        }
        $staffId = (int) trim($staffText);

        $claimIds = $this->claimIds($request);
        if ($claimIds === []) {
            return $this->fail($ajax, 400, 'At least one claim must be selected to block.');
        }

        $reason = trim((string) $this->param($request, 'reason'));
        if ($reason === '') {
            return $this->fail($ajax, 422, 'A remark is required to block a payment, so the staff member knows why it was not released.');
        }
        if (mb_strlen($reason) > PayoutService::BLOCK_REASON_MAX) {
            return $this->fail($ajax, 422, 'The remark is too long (at most '.PayoutService::BLOCK_REASON_MAX.' characters).');
        }

        try {
            $result = $this->payouts->block($staffId, $claimIds, $reason, (int) auth('web')->id());
        } catch (DomainException $e) {
            return $this->fail($ajax, 409, 'Payment was not blocked. '.$e->getMessage());
        } catch (InvalidArgumentException|LogicException $e) {
            report($e);

            return $this->fail($ajax, 409, 'Payment was not blocked. One or more selected claims are no longer awaiting payout. Please reload the page and try again.');
        } catch (Throwable $e) {
            report($e);

            return $this->fail($ajax, 500, 'Payment was not blocked. Please try again.');
        }

        app(ClaimNotifier::class)->paymentBlocked($staffId, $result['claims'], $result['total'], $reason);

        $count = count($claimIds);
        $message = 'Payment blocked for '.$count.($count === 1 ? ' claim' : ' claims').' (RM '.$result['total'].'). The staff member has been notified.';
        if ($ajax) {
            return response()->json(['success' => true, 'message' => $message, 'claimIds' => $claimIds, 'totalAmount' => (float) $result['total']]);
        }

        return redirect()->route('payouts.index', ['success' => $message]);
    }

    // ── helpers ────────────────────────────────────────────────────────────────

    /** claimIds: a comma list, or several values (claimIds / claimId); bad parts are skipped. @return list<int> */
    private function claimIds(Request $request): array
    {
        $values = $request->input('claimIds') ?? $request->input('claimId');
        $claimIds = [];
        foreach ((array) $values as $value) {
            foreach (explode(',', is_string($value) ? $value : '') as $part) {
                $part = trim($part);
                if (preg_match('/^[+-]?\d{1,10}$/D', $part) === 1 && abs((int) $part) <= 2147483647 && ! in_array((int) $part, $claimIds, true)) {
                    $claimIds[] = (int) $part;
                }
            }
        }

        return $claimIds;
    }

    /** Finance department staff only; never an admin login. */
    private function authorized(): bool
    {
        /** @var User|null $user */
        $user = auth('web')->user();

        return $user !== null && $user->isFinance() && ! $user->isSuperadmin() && ! session(AdminContext::VIA_STAFF);
    }

    /** Null when allowed; otherwise a refusal (JSON for JSON callers, else back to the dashboard with a message). */
    private function denied(Request $request): JsonResponse|RedirectResponse|null
    {
        if ($this->authorized()) {
            return null;
        }
        $message = 'Access denied. Finance Payouts is only available to the Finance department.';

        if (str_contains((string) $request->header('Accept'), 'application/json') || $request->expectsJson()) {
            return auth('web')->check() || $this->admins->current() !== null
                ? $this->jsonError($message, 403)
                : $this->jsonError('Unauthorized access. Please log in.', 401);
        }
        if (auth('web')->check()) {
            return redirect()->route('dashboard', ['error' => $message]);
        }

        return $this->admins->current() !== null
            ? redirect()->route('admin.dashboard', ['error' => $message])
            : redirect()->route('login');
    }
    /** The Finance staff member processing the payout. */
    private function processedBy(): int
    {
        return (int) auth('web')->id();
    }
    private function receipt(Request $request): ?UploadedFile
    {
        foreach (['receipt', 'receiptFile'] as $field) {
            $file = $request->file($field);
            if ($file instanceof UploadedFile && $file->getError() !== UPLOAD_ERR_NO_FILE) {
                abort_if(! $file->isValid() || $file->getSize() > self::MAX_RECEIPT_BYTES, 413);
                if ($file->getSize() > 0) {
                    return $file;
                }
            }
        }

        return null;
    }

    private function fail(bool $ajax, int $status, string $message): JsonResponse|RedirectResponse
    {
        return $ajax ? $this->jsonError($message, $status) : redirect()->route('payouts.index', ['error' => $message]);
    }

    private function jsonError(string $message, int $status): JsonResponse
    {
        return response()->json(['success' => false, 'error' => $message], $status);
    }

    private function queryString(Request $request, string $name): ?string
    {
        $value = $request->query($name);

        return is_string($value) ? $value : null;
    }

    private function money(mixed $value): string
    {
        return ClaimService::money((string) $value) ?? '0.00';
    }

    /** PayoutController.claimToJson(): one claim for the claims table and its View Details pop-up. */
    private function claimJson(Claim $c): array
    {
        $ts16 = fn ($t) => $t ? substr($t->format('Y-m-d H:i:s'), 0, 16) : '';

        return [
            'id' => $c->id,
            'claimType' => $c->claim_type,
            'claimTypeLabel' => $c->typeLabel(),
            'amount' => (float) $this->money($c->amount),
            // New (28 Dec 2026): what Finance settles now; for a cash advance with evidence only the difference
            'payAmount' => (float) $c->payoutAmount(),
            'kind' => $c->isAwaitingTransfer() ? 'TRANSFER' : ($c->advanceDifference() !== null ? 'DIFFERENCE' : 'CLAIM'),
            'purpose' => $c->isAdvance() && $c->advance !== null ? $c->advancePurposeLabel() : '',
            'actualAmount' => $c->advance?->actual_amount !== null ? (float) $c->advance->actual_amount : null,
            'status' => $c->status,
            'remarks' => $c->remarks,
            'purchaseDate' => $c->purchase_date?->format('Y-m-d') ?? '',
            'proposedDate' => $c->proposed_date?->format('Y-m-d') ?? '',
            'origin' => $c->origin,
            'destination' => $c->destination,
            'location' => $c->location,
            'receiptUrl' => $c->receipt_url,
            'createdAt' => $c->created_at?->format('Y-m-d H:i:s') ?? '',
            'distance' => $c->total_distance !== null ? (string) $c->total_distance : '',
            'tripType' => $c->trip_type,
            'tripBreakdown' => $c->trip_breakdown,
            'mileageRate' => Claim::MILEAGE_RATE_PER_KM,
            'totalTolls' => $c->totalTolls(),
            'tolls' => $c->tolls->map(fn ($t) => ['name' => $t->toll_name, 'amount' => (float) $this->money($t->amount)])->all(),
            'approvedAt' => $ts16($c->stage1_approved_at),
            'escalationLevel' => (int) $c->escalation_level,
            'amendedAt' => $ts16($c->last_amended_at),
            'amendmentReason' => $c->amendment_reason,
            'items' => $c->items->map(fn ($i) => [
                'category' => $i->item_category, 'description' => $i->item_description, 'amount' => (float) $this->money($i->item_amount),
            ])->all(),
        ];
    }
}
