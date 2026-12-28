<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsParameters;
use App\Http\Controllers\Concerns\ReadsUploads;
use App\Models\CashAdvanceSettlement;
use App\Models\User;
use App\Services\AdminContext;
use App\Services\ClaimNotifier;
use App\Services\ClaimService;
use App\Services\LeaveSweepService;
use App\Services\PdfExport;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

// Replaces: hrms-java/.../controller/claim/ClaimController.java
class ClaimController extends Controller
{
    use ReadsParameters, ReadsUploads;

    private const PAGE_SIZE = 10;

    private const TYPES = [
        'MILEAGE' => 'MILEAGE', 'OFFICE_STATIONARY' => 'OFFICE_STATIONARY', 'OFFICE_FOOD' => 'OFFICE_FOOD',
        'OTHERS' => 'OTHERS', 'MEAL' => 'MEAL', 'ACCOMMODATION' => 'ACCOMMODATION', 'MEDICAL' => 'MEDICAL',
        'MC_EXPENSE' => 'MEDICAL', 'ADVANCE' => 'ADVANCE', 'CASH_ADV' => 'ADVANCE', 'PURCHASE' => 'PURCHASE',
    ];

    private const DB_ERROR = 'A database error occurred. Please try again.';

    private const RECEIPT_REQUIRED = 'A receipt is required for this type of claim. Please attach a PDF, PNG, or JPG file.';

    private const PURPOSE_REQUIRED = 'Please select what the cash advance is for: Purchase or Outstation.';

    public function __construct(private ClaimService $claims) {}

    public function index(Request $request, LeaveSweepService $sweep, AdminContext $admins): View|RedirectResponse
    {
        $sweep->run(); // Java: "lazy sweep" = expireOverduePendingRequests(), the same sweep as the leave page

        $user = $this->staff();
        if ($user !== null && ! $user->is_onboarded) {
            return redirect()->route('onboarding.show');
        }
        // S6: an admin without a staff login has no claims of their own; 0 matches no rows.
        $userId = (int) ($user?->id ?? 0);
        $admin = $user ? null : $admins->current();

        $page = max(1, $this->integer($request->query('page')) ?? 1);
        $totalPages = (int) ceil($this->claims->count($userId) / self::PAGE_SIZE);
        $used = $userId > 0 ? $this->claims->yearlyMedicalTotal($userId) : '0.00';

        $tab = $request->query('tab');
        $tab = is_string($tab) && $tab !== '' ? $tab : 'office';

        // A query value wins: Java redirects with ?message= and ?error=.
        $value = fn (string $key) => is_string($request->query($key)) ? $request->query($key) : session($key);

        return view('claim.index', [
            'pageTitle' => 'Claims',
            'history' => $this->claims->history($userId, $page, self::PAGE_SIZE),
            'currentPage' => $page,
            'totalPages' => $totalPages,
            'medicalUsed' => $used,
            'medicalRemaining' => $this->claims->medicalRemaining($used),
            'activeTab' => $tab,
            'year' => today()->year,
            'minClaimDate' => today()->subMonthsNoOverflow(3)->format('Y-m-d'),
            'maxClaimDate' => today()->format('Y-m-d'),
            'minProposedDate' => today()->addDay()->format('Y-m-d'),
            'mapsKey' => (string) config('services.google.maps_key'),
            'errorMsg' => $value('error'),
            'successMsg' => $value('message'),
            'pdfUser' => [
                'moduleName' => 'Claim',
                'userName' => $user?->full_name ?? $admin?->username ?? 'Super Admin',
                'staffId' => 'EMP-'.($user?->id ?? $admin?->id),
                'department' => $user ? ((string) $user->sessionDepartment() ?: '—') : 'Management',
                'logoBase64' => PdfExport::logoBase64(),
            ],
        ]);
    }

    public function store(Request $request, ClaimNotifier $notifier): RedirectResponse
    {
        $user = $this->staff();
        $userId = (int) ($user?->id ?? 0);

        $typeRaw = $this->param($request, 'claimType');
        $amountText = $this->param($request, 'amount');
        if ($amountText === null || trim($amountText) === '') {
            $amountText = $this->param($request, 'claimAmount');
        }
        $remarks = $this->param($request, 'remarks');
        $origin = $this->param($request, 'origin');
        $destination = $this->param($request, 'destination');

        if ($typeRaw === null || $typeRaw === '') {
            return $this->error('Please select a claim type.');
        }
        $type = self::TYPES[strtoupper($typeRaw)] ?? null;
        if ($type === null) {
            return $this->error('Invalid claim type: '.$typeRaw);
        }

        // Amount
        if ($type === 'ACCOMMODATION' && ($amountText === null || trim($amountText) === '')) {
            $amount = '0.00';
        } else {
            if ($amountText === null || trim($amountText) === '') {
                return $this->error('Claim amount is required.');
            }
            if (($amount = ClaimService::money($amountText)) === null) {
                return $this->error('Invalid amount value. Please enter a valid number.');
            }
            if ($type === 'ACCOMMODATION') {
                if (bccomp($amount, '0', 2) < 0) {
                    return $this->error('Claim amount cannot be negative.');
                }
            } elseif (! ClaimService::positive($amount)) {
                return $this->error('Claim amount must be greater than zero.');
            }
        }

        // Remarks, then the title, then "origin -> destination"
        if ($remarks === null || trim($remarks) === '') {
            $title = $this->param($request, 'title');
            if ($title !== null && trim($title) !== '') {
                $remarks = trim($title);
            } elseif ($type === 'MILEAGE' && $origin !== null && $destination !== null) {
                $remarks = trim($origin).' -> '.trim($destination);
            } else {
                return $this->error('Remarks / purpose description is required.');
            }
        }

        // Date
        $purchaseText = null;
        foreach (['purchaseDate', 'claimDate', 'mealDate', 'tripDate', 'accommodationDate', 'medicalDate'] as $field) {
            $candidate = $this->param($request, $field);
            if ($candidate !== null && trim($candidate) !== '') {
                $purchaseText = $candidate;
                break;
            }
        }

        $purchaseDate = null;
        $proposedDate = null;
        $purpose = null;
        if ($type === 'ADVANCE') {
            if (($purpose = $this->purpose($request)) === null) { // new (28 Dec 2026)
                return $this->error(self::PURPOSE_REQUIRED);
            }
            $proposedText = null;
            foreach ([$this->param($request, 'proposedDate'), $this->param($request, 'useDate'), $purchaseText] as $candidate) {
                if ($candidate !== null && trim($candidate) !== '') {
                    $proposedText = $candidate;
                    break;
                }
            }
            if ($proposedText === null) {
                return $this->error('Proposed Date of Use is required for Cash Advance requests.');
            }
            $proposed = $this->date($proposedText);
            if ($proposed === null) {
                return $this->error('Invalid Proposed Date of Use format.');
            }
            if ($proposed <= today()->toImmutable()) {
                return $this->error('Proposed Date of Use must be in the future.');
            }
            $purchaseDate = $proposedDate = $proposed->format('Y-m-d');
        } elseif ($purchaseText !== null) {
            $claimDate = $this->date($purchaseText);
            if ($claimDate === null) {
                return $this->error('Invalid claim date format.');
            }
            if ($claimDate < today()->subMonthsNoOverflow(3)->toImmutable()) {
                return $this->error('Claims cannot be made for expenses older than 3 months.');
            }
            $purchaseDate = $claimDate->format('Y-m-d');
        } else {
            return $this->error('Claim date is required.');
        }

        // Medical: RM 300.00 a calendar year
        if ($type === 'MEDICAL' && $userId > 0) {
            $existing = $this->claims->yearlyMedicalTotal($userId);
            if (bccomp(bcadd($existing, $amount, 2), ClaimService::MEDICAL_LIMIT, 2) > 0) {
                return $this->error('Annual medical claim limit of RM300 exceeded. Remaining balance: RM'.$this->claims->medicalRemaining($existing).'.');
            }
        }

        $location = $this->param($request, 'location');
        if ($type === 'ACCOMMODATION' && ($location === null || trim($location) === '')) {
            return $this->error('Location is required for Accommodation claims.');
        }

        $filled = fn (?string $value) => $value !== null && trim($value) !== '' ? trim($value) : null;
        $distance = ($d = $filled($this->param($request, 'totalDistance'))) !== null ? ClaimService::money($d) : null;
        $tripType = ($t = $filled($this->param($request, 'tripType'))) !== null ? strtoupper($t) : 'ONE_WAY';
        $breakdown = $filled($this->param($request, 'tripBreakdown'));

        $tolls = [];
        $items = null;

        if ($type === 'PURCHASE') {
            $items = $this->purchaseItems($request);
            if ($items === null) {
                return $this->error(self::DB_ERROR);
            }
            // S7: the total is the sum of the items, as the form calculates it.
            $amount = $this->claims->verified($amount, $this->claims->itemsTotal($items));
        } elseif ($type === 'MILEAGE') {
            // New (28 Dec 2026): a one-way trip may have stops; a round trip is Point A to Point B and back.
            if ($breakdown !== null && is_array($sent = json_decode($breakdown, true)) && isset($sent['points'])) {
                if ($tripType !== 'ONE_WAY') {
                    return $this->error('Extra points can only be added to a one-way trip.');
                }
                $stops = $this->claims->readStops($breakdown);
                if (! is_array($stops)) {
                    return $this->error($stops === 'tooMany'
                        ? 'A trip can have at most '.ClaimService::MAX_POINTS.' points.'
                        : 'The route could not be read. Please select the points again.');
                }
                $breakdown = $stops['json'];
                $origin = $stops['points'][0];
                $destination = $stops['points'][count($stops['points']) - 1];
                $distance ??= '0.00'; // replaced by the sum of the legs below
            }
            $tolls = $this->tolls($request);
            // S7: the amount is 0.65 per km plus the tolls, as the form calculates it.
            $totals = $this->claims->mileageTotals($tripType, $distance, $breakdown, array_column($tolls, 'amount'));
            $amount = $this->claims->verified($amount, $totals['amount']);
            $distance = $distance !== null ? $totals['distance'] : null;
        }
        if ($type !== 'ACCOMMODATION' && ! ClaimService::positive($amount)) {
            return $this->error('Claim amount must be greater than zero.');
        }

        $file = $type === 'ADVANCE' ? null : $this->upload($request, 'receipt');
        $needsReceipt = $this->claims->needsReceipt($type);
        if ($user !== null && $needsReceipt && ($file === null || ! $this->isImageOrPdf($file))) { // B38
            return $this->error(self::RECEIPT_REQUIRED);
        }

        $data = [
            'user_id' => $userId,
            'claim_type' => $type,
            'amount' => $amount,
            'remarks' => trim($remarks),
            'purchase_date' => $purchaseDate,
            'proposed_date' => $proposedDate,
            'location' => $filled($location),
            'origin' => $filled($origin),
            'destination' => $filled($destination),
            'total_distance' => $distance,
            'trip_type' => $tripType,
            'trip_breakdown' => $breakdown,
        ];

        try {
            $claimId = $user === null ? null : DB::transaction(function () use ($type, $data, $items, $tolls, $file, $userId, $needsReceipt, $purpose) {
                $claimId = $type === 'PURCHASE' ? $this->claims->submitPurchase($data, $items) : $this->claims->submit($data, $tolls, $purpose);

                if ($claimId !== null && $file !== null) {
                    try {
                        $url = $this->claims->storeReceipt($file, "receipt_{$userId}_{$claimId}_".$this->random());
                        $this->claims->updateReceiptUrl($claimId, $url);
                    } catch (Throwable $e) {
                        if ($needsReceipt) {
                            throw $e; // B38: no claim without the receipt it needs
                        }
                        report($e); // an optional receipt: the claim stays saved without its file, as in Java
                    }
                }

                return $claimId;
            });
        } catch (Throwable $e) {
            report($e);

            return $this->error('Claim was not submitted because its receipt could not be saved. Please try again.');
        }

        if ($claimId === null) {
            return $this->error(self::DB_ERROR);
        }

        $notifier->submitted($user, $type, $amount);

        return $this->success($type === 'ADVANCE'
            ? 'Cash Advance submitted. Awaiting manager approval. After use, upload your receipt within '.CashAdvanceSettlement::EVIDENCE_PERIOD[$purpose].'.'
            : 'Claim submitted successfully and is awaiting supervisor approval.');
    }

    /** Stage 2 of a cash advance, from the claim form's own upload (the page itself uses documents.upload). */
    public function uploadReceipt(Request $request): RedirectResponse
    {
        $idText = $this->param($request, 'claimId');
        if ($idText === null || trim($idText) === '') {
            return $this->error('Invalid claim ID.');
        }
        if (($claimId = $this->integer(trim($idText))) === null) {
            return $this->error('Invalid claim ID format.');
        }

        $existing = $this->claims->find($claimId);
        if (($refusal = $this->claims->evidenceRefusal($existing)) !== null) { // B8
            return $this->error($refusal);
        }

        $file = $this->upload($request, 'receiptFile', 'receipt');
        if ($file === null) {
            return $this->error('Please select a receipt file to upload.');
        }
        if (! $this->isImageOrPdf($file)) {
            return $this->error('Invalid file type. Please upload a PDF, PNG, or JPG file (max 5 MB).');
        }
        [$actualAmount, $problem] = $this->claims->actualAmount($this->param($request, 'actualAmount'));
        if ($problem !== null) {
            return $this->error($problem);
        }

        $userId = (int) ($this->staff()?->id ?? 0);

        try {
            $url = $this->claims->storeReceipt($file, "receipt_{$userId}_{$claimId}_".$this->random());
        } catch (Throwable $e) {
            report($e);

            return $this->error('Receipt was not uploaded. Please try again.');
        }

        return $this->claims->uploadReceipt($claimId, $userId, $url, $actualAmount)
            ? $this->success('Receipt uploaded and claim marked as Completed. Awaiting final acknowledgement.')
            : $this->error('Failed to upload receipt. Please ensure the claim is in APPROVED or INCOMPLETE status.');
    }

    public function update(Request $request): RedirectResponse
    {
        $userId = (int) ($this->staff()?->id ?? 0);
        $idText = $this->param($request, 'claimId');

        if ($idText === null || trim($idText) === '') {
            return $this->error('Invalid claim ID.');
        }
        if (($claimId = $this->integer(trim($idText))) === null) {
            return $this->error('Invalid claim ID format.');
        }
        if (($existing = $this->claims->find($claimId)) === null) {
            return $this->error('Claim record not found.');
        }
        abort_if((int) $existing->user_id !== $userId, 403, 'Unauthorized: You can only edit your own claims.');

        if (! in_array(strtoupper((string) $existing->status), ['PENDING', 'PENDING_SV'], true)) {
            return $this->error('Editing is only permitted for claims in PENDING status.');
        }

        $typeRaw = $this->param($request, 'claimType');
        $amountText = $this->param($request, 'amount');
        $remarks = $this->param($request, 'remarks');
        $purchaseText = $this->param($request, 'purchaseDate');
        $location = $this->param($request, 'location');

        if ($typeRaw === null || trim($typeRaw) === '' || $remarks === null || trim($remarks) === '') {
            return $this->error('Please fill in all required fields to edit the claim.');
        }

        $type = self::TYPES[strtoupper(trim($typeRaw))] ?? null;
        if ($type === null) {
            return $this->error('Invalid claim type: '.$typeRaw);
        }
        $oldType = self::TYPES[strtoupper((string) $existing->claim_type)] ?? (string) $existing->claim_type;

        // New (28 Dec 2026): an advance keeps its purpose when the form does not send one; another type turned into one needs it.
        $purpose = null;
        if ($type === 'ADVANCE' && ($purpose = $this->purpose($request)
            ?? ($oldType === 'ADVANCE' && trim((string) $this->param($request, 'advancePurpose')) === '' ? $existing->advancePurpose() : null)) === null) {
            return $this->error(self::PURPOSE_REQUIRED);
        }

        // B37: the lines are edited with the claim, and a claim with lines always totals what its lines add up to.
        $linesSent = $this->param($request, 'linesEdited') === '1';
        $items = [];
        $tolls = [];

        if ($type === 'MILEAGE') {
            if ($oldType !== 'MILEAGE') {
                return $this->error('A claim cannot be changed into a Mileage claim because it has no route. Please submit a new Mileage claim.');
            }
            $tolls = $linesSent ? $this->tolls($request) : $existing->tolls->map(fn ($t) => [
                'name' => (string) $t->toll_name, 'amount' => ClaimService::money((string) $t->amount) ?? '0.00'])->all();
            $amount = $this->claims->mileageTotals(strtoupper((string) $existing->trip_type), (string) $existing->total_distance,
                $existing->trip_breakdown, array_column($tolls, 'amount'))['amount'];
        } elseif ($type === 'PURCHASE') {
            $items = $linesSent ? $this->purchaseItems($request) : $existing->items->map(fn ($i) => [
                'category' => (string) $i->item_category, 'description' => (string) $i->item_description,
                'amount' => ClaimService::money((string) $i->item_amount) ?? '0.00'])->all();
            if ($items === null) {
                return $this->error('Invalid amount value.');
            }
            if ($items === []) {
                return $this->error('Please add at least one item to the Purchase claim.');
            }
            $amount = $this->claims->itemsTotal($items);
        }

        if ($type === 'MILEAGE' || $type === 'PURCHASE') {
            if (! ClaimService::positive($amount)) {
                return $this->error('Claim amount must be greater than zero.');
            }
        } elseif ($type === 'ACCOMMODATION' && ($amountText === null || trim($amountText) === '')) {
            $amount = '0.00';
        } else {
            if ($amountText === null || trim($amountText) === '') {
                return $this->error('Claim amount is required.');
            }
            if (($amount = ClaimService::money($amountText)) === null) {
                return $this->error('Invalid amount value.');
            }
            if ($type === 'ACCOMMODATION') {
                if (bccomp($amount, '0', 2) < 0) {
                    return $this->error('Claim amount cannot be negative.');
                }
            } elseif (! ClaimService::positive($amount)) {
                return $this->error('Claim amount must be greater than zero.');
            }
        }

        $purchaseDate = null;
        $dateGiven = $purchaseText !== null && trim($purchaseText) !== '';
        if (! $dateGiven && $type !== $oldType && in_array('ADVANCE', [$type, $oldType], true)) {
            return $this->error($type === 'ADVANCE' ? 'Proposed Date of Use is required for Cash Advance requests.' : 'Claim date is required.');
        }
        if ($dateGiven && $type === 'ADVANCE') {
            // The date of an advance is its future date of use; the date already stored may stay.
            $claimDate = $this->date($purchaseText);
            if ($claimDate === null) {
                return $this->error('Invalid Proposed Date of Use format.');
            }
            $purchaseDate = $claimDate->format('Y-m-d');
            if ($claimDate <= today()->toImmutable()
                && ($oldType !== 'ADVANCE' || $purchaseDate !== $existing->effectiveProposedDate()?->format('Y-m-d'))) {
                return $this->error('Proposed Date of Use must be in the future.');
            }
        } elseif ($dateGiven) {
            $claimDate = $this->date($purchaseText);
            if ($claimDate === null) {
                return $this->error('Invalid claim date format.');
            }
            if ($claimDate < today()->subMonthsNoOverflow(3)->toImmutable()) {
                return $this->error('Claims cannot be made for expenses older than 3 months.');
            }
            $purchaseDate = $claimDate->format('Y-m-d');
        }

        if ($type === 'MEDICAL') {
            $existingSum = $this->claims->yearlyMedicalTotal($userId, $claimId);
            if (bccomp(bcadd($existingSum, $amount, 2), ClaimService::MEDICAL_LIMIT, 2) > 0) {
                return $this->error('Annual medical claim limit of RM300 exceeded. Remaining balance: RM'.$this->claims->medicalRemaining($existingSum).'.');
            }
        }

        if ($type === 'ACCOMMODATION' && ($location === null || trim($location) === '')) {
            return $this->error('Location is required for Accommodation claims.');
        }

        // A replacement receipt: a file of the wrong type is ignored, as in Java. An advance takes its receipt after use (B8).
        $receiptUrl = null;
        $file = $type === 'ADVANCE' ? null : $this->upload($request, 'receipt');

        if ($file !== null && $this->isImageOrPdf($file)) {
            try {
                $receiptUrl = $this->claims->storeReceipt($file, (string) \Illuminate\Support\Str::uuid());
            } catch (Throwable $e) {
                report($e);
            }
        }

        if ($receiptUrl === null && ! $existing->hasReceipt() && $this->claims->needsReceipt($type)) { // B38
            return $this->error(self::RECEIPT_REQUIRED);
        }

        $values = ['claim_type' => $type, 'amount' => $amount, 'remarks' => trim($remarks)];
        if ($purchaseDate !== null) {
            $values['purchase_date'] = $purchaseDate;
            $values['proposed_date'] = $type === 'ADVANCE' ? $purchaseDate : null;
        }
        if ($location !== null) {
            $values['location'] = trim($location);
        }
        if ($type === 'ADVANCE') {
            $values['receipt_url'] = null;
        } elseif ($receiptUrl !== null) {
            $values['receipt_url'] = $receiptUrl;
        }
        if ($oldType === 'MILEAGE' && $type !== 'MILEAGE') {
            $values += ['origin' => null, 'destination' => null, 'total_distance' => null, 'trip_type' => 'ONE_WAY', 'trip_breakdown' => null];
        }

        return $this->claims->updatePending($claimId, $userId, $values, $items, $tolls, $purpose)
            ? $this->success("Claim #$claimId successfully updated.")
            : $this->error('Failed to update claim. It may no longer be in PENDING status.');
    }

    /**
     * The purchase rows of the form, or null when a row cannot be saved (Java fails the whole claim).
     * An item amount below zero is saved as zero (S7); the form only allows zero or more.
     *
     * @return list<array{category: string, description: string, amount: string}>|null
     */
    private function purchaseItems(Request $request): ?array
    {
        $values = fn (string $name) => is_array($request->input($name)) ? array_values($request->input($name)) : [];
        $categories = $values('itemCategory');
        $descriptions = $values('itemDescription');
        $amounts = $values('itemAmount');
        $items = [];

        foreach ($categories as $i => $category) {
            $text = trim((string) ($amounts[$i] ?? ''));
            $amount = ClaimService::money($text === '' ? '0' : $text);

            if ($amount === null) {
                return null;
            }
            $items[] = [
                'category' => is_string($category) ? trim($category) : '',
                'description' => is_string($descriptions[$i] ?? null) ? trim($descriptions[$i]) : '',
                'amount' => ClaimService::positive($amount) ? $amount : '0.00',
            ];
        }

        return $items;
    }

    /**
     * Toll rows with a name, or with an amount other than zero. A name alone is saved as an RM 0.00 "Toll Expense".
     * A negative toll is saved as zero (S7).
     *
     * @return list<array{name: string, amount: string}>
     */
    private function tolls(Request $request): array
    {
        $names = is_array($request->input('tollName')) ? array_values($request->input('tollName')) : [];
        $amounts = is_array($request->input('tollAmount')) ? array_values($request->input('tollAmount')) : [];
        $tolls = [];

        for ($i = 0; $i < min(count($names), count($amounts)); $i++) {
            $name = is_string($names[$i]) ? trim($names[$i]) : '';
            $text = is_string($amounts[$i]) ? trim($amounts[$i]) : '';

            if ($name !== '' || ($text !== '' && $text !== '0' && $text !== '0.00')) {
                $amount = ClaimService::money($text) ?? '0.00';
                $tolls[] = ['name' => $name === '' ? 'Toll Expense' : $name, 'amount' => ClaimService::positive($amount) ? $amount : '0.00'];
            }
        }

        return $tolls;
    }

    /** What a cash advance is for (new, 28 Dec 2026), or null when it is missing or not on the list. */
    private function purpose(Request $request): ?string
    {
        $value = strtoupper(trim((string) $this->param($request, 'advancePurpose')));

        return isset(CashAdvanceSettlement::LABELS[$value]) ? $value : null;
    }

    private function date(string $value): ?CarbonImmutable
    {
        $value = trim($value);

        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return CarbonImmutable::parse($value)->startOfDay();
    }

    private function integer(mixed $value): ?int
    {
        return is_string($value) && preg_match('/^[+-]?\d{1,9}$/D', $value) ? (int) $value : null;
    }

    private function random(): string
    {
        return bin2hex(random_bytes(4));
    }

    private function staff(): ?User
    {
        return auth('web')->user();
    }

    private function success(string $message): RedirectResponse
    {
        return redirect()->route('claim.index')->with('message', $message);
    }

    private function error(string $message): RedirectResponse
    {
        return redirect()->route('claim.index')->with('error', $message);
    }
}
