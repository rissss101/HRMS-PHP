<?php

namespace App\Services;

use App\Models\CashAdvanceSettlement;
use App\Models\Claim;
use App\Models\ClaimItem;
use App\Models\ClaimToll;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/*
 * Replaces: hrms-java/.../dao/claim/ClaimDAO.java (the employee side: submit, history, receipt,
 * edit, medical total) and the file saving of ClaimController.java / DocumentUploadController.java.
 * Money is handled as decimal strings (bcmath), never as floats.
 */
class ClaimService
{
    public const MEDICAL_LIMIT = '300.00';

    /** New (28 Dec 2026): Point A, Point B and up to 8 more points on a one-way trip. */
    public const MAX_POINTS = 10;

    /** The browser may differ from the server by this much because JavaScript rounds floats (S7). */
    private const TOLERANCE = '0.02';

    // ── Money helpers ───────────────────────────────────────────────────────────

    /** A plain decimal string to 2 places, rounded half up; null when it is not a number. */
    public static function money(?string $value): ?string
    {
        $value = trim((string) $value);

        if (! preg_match('/^[+-]?(\d+\.?\d*|\.\d+)$/D', $value)) {
            return null;
        }
        $value = ltrim($value, '+');
        $value = preg_replace(['/^(-?)\./', '/\.$/'], ['${1}0.', ''], $value);
        $negative = str_starts_with($value, '-');
        $value = ltrim($value, '-');
        $rounded = bcadd($value, '0.005', 3);
        $rounded = substr($rounded, 0, strpos($rounded, '.') + 3);

        return ($negative && bccomp($rounded, '0', 2) !== 0 ? '-' : '').$rounded;
    }

    public static function positive(string $value): bool
    {
        return bccomp($value, '0', 2) > 0;
    }

    // ── S7: the server checks the totals the browser calculated ─────────────────

    /**
     * The mileage amount the claim form should have produced: 0.65 per km, rounded per leg, plus tolls above zero.
     * Round trips use the two leg distances in the trip breakdown (as claim.js does); so does a one-way trip with stops.
     *
     * @param  list<string>  $tollAmounts
     * @return array{amount: string, distance: string}
     */
    public function mileageTotals(string $tripType, ?string $totalDistance, ?string $breakdown, array $tollAmounts): array
    {
        $rate = Claim::MILEAGE_RATE_PER_KM;
        $perLeg = fn (string $km) => self::money(bcmul($km, $rate, 4)) ?? '0.00';
        $distance = self::money($totalDistance) ?? '0.00';
        $claim = $perLeg(bccomp($distance, '0', 2) > 0 ? $distance : '0');

        if ($tripType === 'ROUND_TRIP' && is_string($breakdown) && ($data = json_decode($breakdown, true)) && is_array($data)) {
            $one = self::money((string) ($data['leg1']['distanceKm'] ?? ''));
            $two = self::money((string) ($data['leg2']['distanceKm'] ?? ''));

            if ($one !== null && $two !== null && bccomp($one, '0', 2) >= 0 && bccomp($two, '0', 2) >= 0) {
                $distance = bcadd($one, $two, 2);
                $claim = bcadd($perLeg($one), $perLeg($two), 2);
            }
        } elseif ($tripType === 'ONE_WAY' && ($legs = $this->stopLegs($breakdown)) !== []) {
            $distance = $claim = '0.00';
            foreach ($legs as $leg) {
                $distance = bcadd($distance, $leg['distanceKm'], 2);
                $claim = bcadd($claim, $perLeg($leg['distanceKm']), 2);
            }
        }

        $tolls = '0.00';
        foreach ($tollAmounts as $amount) {
            if (self::positive($amount)) {
                $tolls = bcadd($tolls, $amount, 2);
            }
        }

        return ['amount' => bcadd($claim, $tolls, 2), 'distance' => $distance];
    }

    // ── One-way trips with stops (new, 28 Dec 2026) ─────────────────────────────

    /**
     * The trip as claim.js sends it, checked and written again: 3 to 10 points in the order they were visited, and
     * Google's distance between each two. Null when it cannot be read. "tooMany" when there are more than 10 points.
     *
     * @return array{points: list<string>, json: string}|'tooMany'|null
     */
    public function readStops(string $breakdown): array|string|null
    {
        $data = json_decode($breakdown, true);
        $points = is_array($data) && is_array($data['points'] ?? null) ? array_values($data['points']) : [];
        $legs = is_array($data) && is_array($data['legs'] ?? null) ? array_values($data['legs']) : [];

        if (count($points) > self::MAX_POINTS) {
            return 'tooMany';
        }
        if (count($points) < 3 || count($legs) !== count($points) - 1) {
            return null;
        }

        $clean = [];
        foreach ($points as $point) {
            $name = is_array($point) && is_string($point['name'] ?? null) ? mb_substr(trim($point['name']), 0, 255) : '';
            if ($name === '') {
                return null;
            }
            $number = fn (string $key) => is_int($point[$key] ?? null) || is_float($point[$key] ?? null) ? round((float) $point[$key], 7) : null;
            $clean[] = ['name' => $name, 'lat' => $number('lat'), 'lng' => $number('lng')];
        }

        $out = [];
        foreach ($legs as $i => $leg) {
            $km = is_array($leg) && is_scalar($leg['distanceKm'] ?? null) ? self::money((string) $leg['distanceKm']) : null;
            if ($km === null || bccomp($km, '0', 2) < 0) {
                return null;
            }
            $out[] = [
                'origin' => $clean[$i]['name'], 'destination' => $clean[$i + 1]['name'], 'distanceKm' => $km,
                'amount' => self::money(bcmul($km, Claim::MILEAGE_RATE_PER_KM, 4)) ?? '0.00',
            ];
        }

        return [
            'points' => array_column($clean, 'name'),
            'json' => json_encode(['tripType' => 'ONE_WAY', 'points' => $clean, 'legs' => $out], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        ];
    }

    /** The legs of a stored one-way trip with stops; empty for every other claim. @return list<array{origin: string, destination: string, distanceKm: string, amount: string}> */
    public function stopLegs(?string $breakdown): array
    {
        $stops = trim((string) $breakdown) === '' ? null : $this->readStops((string) $breakdown);

        return is_array($stops) ? json_decode($stops['json'], true)['legs'] : [];
    }

    /** The submitted amount when it is within the rounding tolerance of the expected one, else the expected one. */
    public function verified(string $submitted, string $expected): string
    {
        $difference = bcsub($submitted, $expected, 2);
        $difference = str_starts_with($difference, '-') ? substr($difference, 1) : $difference;

        return bccomp($difference, self::TOLERANCE, 2) <= 0 ? $submitted : $expected;
    }

    /** Sum of purchase items. @param list<array{amount: string}> $items */
    public function itemsTotal(array $items): string
    {
        return array_reduce($items, fn ($sum, $item) => bcadd($sum, $item['amount'], 2), '0.00');
    }

    /** B38: the types whose form requires a receipt. Mileage and accommodation are optional; an advance takes its receipt after use. */
    public function needsReceipt(string $type): bool
    {
        return ! in_array($type, ['MILEAGE', 'ACCOMMODATION', 'ADVANCE'], true);
    }

    // ── Reading ─────────────────────────────────────────────────────────────────

    /** Newest first, with the Finance payout receipt joined in. */
    public function history(int $userId, int $page, int $size): Collection
    {
        $claims = Claim::query()
            ->leftJoin('payout_transactions as pt', 'claims.payout_transaction_id', '=', 'pt.id')
            ->where('claims.user_id', $userId)
            ->orderByDesc('claims.id')
            ->select('claims.*', 'pt.receipt_url as payout_receipt_url', 'pt.total_amount as payout_total')
            ->selectRaw('(SELECT t.receipt_url FROM cash_advance_settlements s JOIN payout_transactions t ON t.id = s.paid_transaction_id
                WHERE s.claim_id = claims.id) AS advance_receipt_url')
            ->with(['tolls', 'advance'])
            ->skip(($page - 1) * $size)
            ->take($size)
            ->get();

        $claims->filter(fn (Claim $claim) => strtoupper((string) $claim->claim_type) === 'PURCHASE')->load('items');

        return $claims;
    }

    public function count(int $userId): int
    {
        return Claim::where('user_id', $userId)->count();
    }

    public function find(int $id): ?Claim
    {
        return Claim::query()
            ->leftJoin('payout_transactions as pt', 'claims.payout_transaction_id', '=', 'pt.id')
            ->where('claims.id', $id)
            ->select('claims.*', 'pt.receipt_url as payout_receipt_url')
            ->first();
    }

    /** Medical claims of this calendar year that count against the limit, those awaiting payout included (B7), as a decimal string. */
    public function yearlyMedicalTotal(int $userId, int $excludeClaimId = 0): string
    {
        $sql = "SELECT COALESCE(SUM(amount), 0) AS total FROM claims
                WHERE user_id = ? AND claim_type IN ('MEDICAL', 'MC_EXPENSE')
                  AND YEAR(COALESCE(purchase_date, DATE(created_at))) = YEAR(CURRENT_DATE)
                  AND status IN ('PENDING', 'PENDING_SV', 'PENDING_VERIFICATION', 'APPROVED', 'AWAITING_PAYOUT', 'COMPLETED')"
            .($excludeClaimId > 0 ? ' AND id <> ?' : '');
        $row = DB::selectOne($sql, $excludeClaimId > 0 ? [$userId, $excludeClaimId] : [$userId]);

        return self::money((string) ($row->total ?? '0')) ?? '0.00';
    }

    /** What is left of the annual medical limit, never below zero. */
    public function medicalRemaining(string $used): string
    {
        $left = bcsub(self::MEDICAL_LIMIT, $used, 2);

        return bccomp($left, '0', 2) < 0 ? '0.00' : $left;
    }

    // ── Writing ─────────────────────────────────────────────────────────────────

    /**
     * Saves a claim as PENDING_SV with its tolls and returns the new id, or null on a database error.
     * Tolls that cannot be saved do not undo the claim, as in Java.
     *
     * @param  array<string, mixed>  $data
     * @param  list<array{name: string, amount: string}>  $tolls
     * @param  string|null  $purpose  what a cash advance is for (new, 28 Dec 2026)
     */
    public function submit(array $data, array $tolls = [], ?string $purpose = null): ?int
    {
        try {
            $claim = DB::transaction(function () use ($data, $purpose) {
                $claim = Claim::create($data + ['status' => 'PENDING_SV']);
                if ($purpose !== null) {
                    CashAdvanceSettlement::create(['claim_id' => $claim->id, 'purpose' => $purpose]);
                }

                return $claim;
            });
        } catch (QueryException $e) {
            report($e);

            return null;
        }

        try {
            foreach ($tolls as $toll) {
                ClaimToll::create(['claim_id' => $claim->id, 'toll_name' => $toll['name'], 'amount' => $toll['amount']]);
            }
        } catch (QueryException $e) {
            report($e);
        }

        return (int) $claim->id;
    }

    /**
     * Saves a purchase claim and all its items in one transaction (ClaimDAO.savePurchaseClaim).
     *
     * @param  array<string, mixed>  $data
     * @param  list<array{category: string, description: string, amount: string}>  $items
     */
    public function submitPurchase(array $data, array $items): ?int
    {
        try {
            return DB::transaction(function () use ($data, $items) {
                $claim = Claim::create([
                    'user_id' => $data['user_id'], 'claim_type' => $data['claim_type'], 'amount' => $data['amount'],
                    'remarks' => $data['remarks'], 'status' => 'PENDING_SV', 'purchase_date' => $data['purchase_date'],
                ]);

                foreach ($items as $item) {
                    ClaimItem::create([
                        'claim_id' => $claim->id, 'item_category' => $item['category'],
                        'item_description' => $item['description'], 'item_amount' => $item['amount'],
                    ]);
                }

                return (int) $claim->id;
            });
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    public function updateReceiptUrl(int $claimId, string $url): bool
    {
        return Claim::where('id', $claimId)->update(['receipt_url' => $url]) > 0;
    }

    /**
     * Why the receipt of this cash advance cannot be handed in now, or null when it can. The rules of the two upload
     * dialogs: approved (B8), date of use reached, and (new, 28 Dec 2026) transferred by Finance.
     */
    public function evidenceRefusal(?Claim $claim): ?string
    {
        return match (true) {
            $claim === null => null, // the upload itself reports a claim that is not there
            $claim->isAwaitingProposedDate() => 'Receipt can only be uploaded on or after the Proposed Use Date ('.$claim->effectiveProposedDate()->format('Y-m-d').').',
            $claim->isBeforeApproval() => 'Receipt can only be uploaded after the cash advance has been approved.',
            $claim->isAwaitingTransfer() => 'Receipt can only be uploaded after Finance has transferred the cash advance.',
            default => null,
        };
    }

    /**
     * New (28 Dec 2026): the "Actual amount used" typed with the receipt. Zero is allowed: nothing was spent.
     *
     * @return array{0: string|null, 1: string|null} the amount, or the message to show
     */
    public function actualAmount(?string $text): array
    {
        if ($text === null || trim($text) === '') {
            return [null, 'Actual amount used is required.'];
        }
        $amount = self::money($text);
        if ($amount === null || bccomp($amount, '99999999.99', 2) > 0) {
            return [null, 'Invalid actual amount. Please enter a valid number.'];
        }

        return bccomp($amount, '0', 2) < 0 ? [null, 'Actual amount used cannot be negative.'] : [$amount, null];
    }

    /**
     * Stage 2 of a cash advance: the receipt and the amount really spent arrive, and the claim waits for verification.
     * Only after the first approval (B8), the transfer by Finance and the date of use. Late evidence clears the flag.
     */
    public function uploadReceipt(int $claimId, int $userId, string $url, string $actualAmount): bool
    {
        return DB::transaction(function () use ($claimId, $userId, $url, $actualAmount) {
            $claim = Claim::where('id', $claimId)->where('user_id', $userId)->lockForUpdate()->first();

            if ($claim === null || ! $claim->isAdvance() || $claim->isAwaitingTransfer()
                || ! in_array(strtoupper((string) $claim->status), ['APPROVED', 'INCOMPLETE'], true)
                || ($claim->proposed_date !== null && today()->lt($claim->proposed_date))) {
                return false;
            }

            Claim::where('id', $claimId)->update(['receipt_url' => $url, 'status' => 'PENDING_VERIFICATION', 'performance_penalty' => 0]);
            // An advance without a row was made and transferred before the table existed.
            $row = $claim->advance ?? new CashAdvanceSettlement([
                'claim_id' => $claimId, 'purpose' => CashAdvanceSettlement::PURCHASE, 'paid_at' => $claim->stage1_approved_at ?? now(),
            ]);
            $row->fill(['actual_amount' => $actualAmount])->save();

            return true;
        });
    }

    /**
     * Edits a claim that is still pending, together with its lines, in one transaction (B37). The lists replace the
     * stored lines. False when the claim is no longer pending or the database refuses it.
     *
     * @param  array<string, mixed>  $values
     * @param  list<array{category: string, description: string, amount: string}>  $items
     * @param  list<array{name: string, amount: string}>  $tolls
     * @param  string|null  $purpose  for a cash advance; null for every other type
     */
    public function updatePending(int $claimId, int $userId, array $values, array $items, array $tolls, ?string $purpose = null): bool
    {
        try {
            return DB::transaction(function () use ($claimId, $userId, $values, $items, $tolls, $purpose) {
                if (Claim::where('id', $claimId)->where('user_id', $userId)->whereIn('status', ['PENDING', 'PENDING_SV'])->lockForUpdate()->first() === null) {
                    return false;
                }
                Claim::where('id', $claimId)->update($values);

                if ($purpose !== null) {
                    CashAdvanceSettlement::updateOrCreate(['claim_id' => $claimId], ['purpose' => $purpose]);
                } else {
                    CashAdvanceSettlement::where('claim_id', $claimId)->delete(); // no longer an advance
                }

                ClaimItem::where('claim_id', $claimId)->delete();
                foreach ($items as $item) {
                    ClaimItem::create(['claim_id' => $claimId, 'item_category' => $item['category'],
                        'item_description' => $item['description'], 'item_amount' => $item['amount']]);
                }
                ClaimToll::where('claim_id', $claimId)->delete();
                foreach ($tolls as $toll) {
                    ClaimToll::create(['claim_id' => $claimId, 'toll_name' => $toll['name'], 'amount' => $toll['amount']]);
                }

                return true;
            });
        } catch (QueryException $e) {
            report($e);

            return false;
        }
    }

    /**
     * Saves a receipt in the private uploads folder (encrypted) and returns the value for receipt_url: Claim/<name>.
     * Only a plain extension is taken from the name the browser sends (S4).
     */
    public function storeReceipt(UploadedFile $file, string $name): string
    {
        $original = (string) $file->getClientOriginalName();
        $extension = preg_match('/\.[A-Za-z0-9]{1,10}$/D', $original, $match) ? $match[0] : '.bin';

        if (! app(FileVault::class)->store($file, 'Claim', $name.$extension)) {
            throw new RuntimeException('The receipt could not be saved.');
        }

        return 'Claim/'.$name.$extension;
    }
}
