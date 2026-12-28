{{-- One row of the claim history. Replaces the scriptlet loop of hrms-java/HRMS/web/claim/claims.jsp --}}
@php
    $statusRaw = (string) $c->status;
    $statusLower = strtolower($statusRaw);
    // Filter key = the state the status chip displays: PENDING / PENDING_SV are one "Pending" state,
    // and an advance waiting for its use date is shown as "Approved".
    $filterKey = $statusLower === 'pending_sv' ? 'pending' : $statusLower;
    if ($c->isAwaitingProposedDate()) {
        $filterKey = 'approved';
    }

    $money = fn ($value) => number_format((float) $value, 2, '.', '');
    $ct = (string) $c->claim_type;
    $typeLabel = $c->historyLabel();
    $amount = $c->amount !== null ? $money($c->amount) : '0.00';
    $proposed = $c->effectiveProposedDate()?->format('Y-m-d');
    $createdAt = $c->created_at?->format('Y-m-d H:i:s');
    $approvedFull = $c->stage1_approved_at?->format('Y-m-d H:i:s');
    $approvedShort = $c->stage1_approved_at?->format('Y-m-d H:i');
    $amendedShort = $c->last_amended_at?->format('Y-m-d H:i');
    $tollsJson = json_encode($c->tolls->map(fn ($toll) => ['name' => $toll->toll_name, 'amount' => (float) $money($toll->amount)])->values()->all(), JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

    $pdfAttrs = '';
    if (strcasecmp($ct, 'PURCHASE') === 0) {
        $itemsJson = json_encode($c->items->map(fn ($item) => [
            'category' => $item->item_category, 'description' => $item->item_description, 'amount' => (float) $money($item->item_amount),
        ])->values()->all(), JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        $pdfAttrs = ' data-pdf-items="'.e($itemsJson).'" data-pdf-remarks="'.e((string) $c->remarks).'"';
    }

    $canEdit = in_array(strtoupper($statusRaw ?: 'PENDING'), ['PENDING', 'PENDING_SV'], true);
    // What the edit dialog adds the tolls to: the distance part of a mileage claim.
    $distanceAmount = $canEdit && strcasecmp($ct, 'MILEAGE') === 0
        ? app(\App\Services\ClaimService::class)->mileageTotals(strtoupper((string) $c->trip_type), (string) $c->total_distance, $c->trip_breakdown, [])['amount'] : '';
    $cStatus = strtoupper($statusRaw ?: 'PENDING');
    $payoutReceipt = (string) ($c->payout_receipt_url ?? '');
    // Cash advance (new, 28 Dec 2026): the slip of the transfer, the deadline and the difference
    $advanceReceipt = (string) ($c->advance_receipt_url ?? '');
    $awaitingTransfer = $c->isAwaitingTransfer();
    $due = $c->isAdvance() && ! $c->hasReceipt() && in_array($cStatus, ['PENDING', 'PENDING_SV', 'APPROVED', 'INCOMPLETE'], true) ? $c->evidenceDueDate()?->format('Y-m-d') : null;
    $difference = $c->advanceDifference();
    $slip = $cStatus === 'COMPLETED' && $payoutReceipt !== '' ? $payoutReceipt : $advanceReceipt;
    $receiptActive = $slip !== '';
    $receiptPending = in_array($cStatus, ['AWAITING_PAYOUT', 'APPROVED'], true)
        && ! $c->canUploadAdvanceReceipt() && ! $c->isAwaitingProposedDate();
@endphp
                        <tr class="claim-history-row hover:bg-surface-container-lowest transition-colors"
                            data-status="{{ $filterKey }}"{!! $pdfAttrs !!}>
                            <td class="py-md px-lg font-semibold">
                                <span class="flex items-center gap-[8px]">
                                    <span class="w-2 h-2 rounded-full bg-primary shrink-0"></span>
                                    {{ $typeLabel }}
                                    @if (strcasecmp($ct, 'MILEAGE') === 0 && $c->isRoundTrip())
                                        <span class="ml-1 px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-300">Round Trip</span>
                                    @endif
                                    @if (($legs = count($c->tripLegs())) > 0)
                                        <span class="ml-1 px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-300">{{ $legs + 1 }} Points</span>
                                    @endif
                                    @if ($c->isAdvance() && $c->advance !== null)
                                        <span class="ml-1 px-1.5 py-0.5 rounded text-[10px] font-bold bg-blue-50 text-blue-700 border border-blue-200">{{ $c->advancePurposeLabel() }}</span>
                                    @endif
                                    @if (strcasecmp($ct, 'ACCOMMODATION') === 0 && $c->location !== null && $c->location !== '')
                                        <span class="ml-1 px-1.5 py-0.5 rounded text-[10px] font-bold bg-blue-50 text-blue-700 border border-blue-200">{{ $c->location }}</span>
                                    @endif
                                </span>
                            </td>
                            <td class="py-md px-lg text-secondary max-w-xs truncate"
                                title="{{ $c->remarks ?? '' }}">
                                {{ $c->remarks ?? '—' }}
                            </td>
                            <td class="py-md px-lg text-right font-semibold">
                                RM {{ $amount }}
                                @if ($difference !== null)
                                    <span class="block text-[11px] font-normal text-secondary whitespace-nowrap">Used RM {{ $money($c->advance->actual_amount) }}</span>
                                @endif
                                @if ($difference !== null && $cStatus === 'AWAITING_PAYOUT')
                                    <span class="block text-[11px] font-semibold whitespace-nowrap {{ $c->isBalanceOwed() ? 'text-red-700' : 'text-emerald-700' }}">{{ $c->isBalanceOwed() ? 'You return' : 'You receive' }} RM {{ ltrim($difference, '-') }}</span>
                                @endif
                            </td>
                            <td class="py-md px-lg text-center">
                                @if ($c->canUploadAdvanceReceipt())
                                    <div class="inline-flex flex-col items-center gap-1">
                                        <button type="button"
                                                class="bg-red-600 text-white px-3.5 py-1.5 rounded-md font-bold text-xs shadow hover:bg-red-700 transition inline-flex items-center gap-1"
                                                data-id="{{ $c->id }}"
                                                data-type="{{ $c->uniformType() }}"
                                                data-created="{{ $createdAt }}"
                                                data-approved="{{ $approvedFull }}"
                                                data-proposed="{{ $proposed }}"
                                                data-due="{{ $due }}"
                                                data-period="{{ \App\Models\CashAdvanceSettlement::EVIDENCE_PERIOD[$c->advancePurpose()] }}"
                                                data-amount="{{ $amount }}"
                                                onclick="openUploadModal(this)">
                                            <span class="material-symbols-outlined text-[15px]">upload_file</span>
                                            Upload Receipt
                                        </button>
                                        @if ($due !== null)
                                            <span class="text-[10px] font-semibold text-secondary whitespace-nowrap">Due by {{ $due }}</span>
                                        @endif
                                        @if ($statusRaw === 'INCOMPLETE')
                                            <span class="text-[10px] font-extrabold text-red-700 bg-red-50 border border-red-200 px-2 py-0.5 rounded-full">Incomplete (Flagged)</span>
                                        @endif
                                    </div>
                                @elseif ($c->isAwaitingProposedDate())
                                    <div class="inline-flex flex-col items-center gap-1">
                                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border bg-emerald-50 text-emerald-700 border-emerald-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                            Approved
                                        </span>
                                        <button type="button" disabled
                                                title="Upload Receipt unlocks on Proposed Use Date ({{ $proposed }})"
                                                class="bg-gray-100 text-gray-400 border border-gray-200 px-2.5 py-1 rounded-md font-semibold text-[11px] cursor-not-allowed inline-flex items-center gap-1">
                                            <span class="material-symbols-outlined text-[13px]">lock_clock</span>
                                            Upload Receipt ({{ $proposed }})
                                        </button>
                                        <span class="text-[10px] font-semibold text-secondary">{{ $awaitingTransfer ? 'Waiting for Finance to transfer' : 'Receipt due by '.$due }}</span>
                                    </div>
                                @elseif ($statusRaw === 'INCOMPLETE')
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border bg-red-50 text-red-700 border-red-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-red-500"></span>
                                        Incomplete
                                    </span>
                                @elseif ($statusRaw === 'EXPIRED')
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-600 border border-slate-300">
                                        <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                        Expired
                                    </span>
                                @elseif ($c->isBalanceOwed())
                                    {{-- New (28 Dec 2026): less was used than given; settled from the next claims or by a repayment --}}
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border bg-amber-50 text-amber-800 border-amber-200"
                                          title="Deducted from your next approved claims, or return it to Finance">
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                        Balance to Return
                                    </span>
                                @elseif ($statusRaw === 'AWAITING_PAYOUT')
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border bg-indigo-50 text-indigo-700 border-indigo-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-indigo-500"></span>
                                        Awaiting Payout
                                    </span>
                                @elseif ($statusRaw === 'APPROVED' || $statusRaw === 'COMPLETED')
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border bg-emerald-50 text-emerald-700 border-emerald-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                        {{ $statusRaw === 'COMPLETED' ? 'Paid / Completed' : 'Approved' }}
                                    </span>
                                    @if ($awaitingTransfer)
                                        <span class="block mt-1 text-[10px] font-semibold text-secondary">Waiting for Finance to transfer</span>
                                    @endif
                                @elseif ($statusRaw === 'BLOCKED')
                                    {{-- New (22 Dec 2026): Finance blocked the payment; the remark says why --}}
                                    <div class="inline-flex flex-col items-center gap-1 max-w-[220px]">
                                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border bg-red-50 text-red-700 border-red-200">
                                            <span class="material-symbols-outlined text-[14px]">block</span>
                                            Payment Blocked
                                        </span>
                                        <span class="text-[11px] leading-snug text-red-700 line-clamp-2 text-center" title="{{ $c->block_reason }}">{{ $c->block_reason }}</span>
                                    </div>
                                @elseif ($statusRaw === 'REJECTED')
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border bg-red-50 text-red-700 border-red-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-red-500"></span>
                                        Rejected
                                    </span>
                                @elseif ($statusRaw === 'PENDING_VERIFICATION')
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border bg-blue-50 text-blue-700 border-blue-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-blue-500"></span>
                                        Pending Verification
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border bg-amber-50 text-amber-700 border-amber-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                        Pending
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-right">
                                {{-- Fixed slots: Details is always first, Edit / Receipt always second (see action-slots.css) --}}
                                <div class="act-cell">
                                    <span class="act-slot act-w-details">
                                            <button type="button"
                                                    class="px-3 py-1 rounded-md text-sm font-medium text-gray-700 bg-white border border-gray-300 hover:bg-gray-50 flex items-center gap-1.5 transition-colors"
                                                    data-id="{{ $c->id }}"
                                                    data-type="{{ $ct }}"
                                                    data-type-label="{{ $typeLabel }}"
                                                    data-amount="{{ $amount }}"
                                                    data-date="{{ $c->purchase_date?->format('Y-m-d') }}"
                                                    data-remarks="{{ $c->remarks ?? '' }}"
                                                    data-receipt="{{ $c->receipt_url ?? '' }}"
                                                    data-payout-receipt="{{ $payoutReceipt }}"
                                                    data-status="{{ $statusRaw !== '' ? $statusRaw : 'PENDING' }}"
                                                    data-origin="{{ $c->origin ?? '' }}"
                                                    data-destination="{{ $c->destination ?? '' }}"
                                                    data-location="{{ $c->location ?? '' }}"
                                                    data-distance="{{ $c->total_distance ?? '' }}"
                                                    data-trip-type="{{ $c->trip_type ?: 'ONE_WAY' }}"
                                                    data-trip-breakdown="{{ $c->trip_breakdown ?? '' }}"
                                                    data-amended-at="{{ $amendedShort }}"
                                                    data-amended-reason="{{ $c->amendment_reason ?? '' }}"
                                                    data-blocked-at="{{ $c->blocked_at?->format('Y-m-d H:i') }}"
                                                    data-blocked-reason="{{ $c->block_reason ?? '' }}"
                                                    data-proposed="{{ $proposed }}"
                                                    data-approved-at="{{ $approvedShort }}"
                                                    data-escalation="{{ (int) $c->escalation_level }}"
                                                    data-purpose-label="{{ $c->isAdvance() && $c->advance !== null ? $c->advancePurposeLabel() : '' }}"
                                                    data-due="{{ $due }}"
                                                    data-actual-amount="{{ $difference !== null ? $money($c->advance->actual_amount) : '' }}"
                                                    data-awaiting-transfer="{{ $awaitingTransfer ? '1' : '0' }}"
                                                    data-advance-receipt="{{ $advanceReceipt }}"
                                                    data-tolls="{{ $tollsJson }}"
                                                    onclick="openClaimDetailsModal(this)">
                                                <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                                </svg>
                                                Details
                                            </button>
                                    </span>
                                    <span class="act-slot act-w-receipt">
                                        @if ($canEdit)
                                        <button type="button"
                                                class="px-3 py-1 rounded-md text-sm font-medium text-amber-700 bg-white border border-amber-200 hover:bg-amber-50 flex items-center gap-1.5 transition-colors"
                                                data-id="{{ $c->id }}"
                                                data-type="{{ $ct }}"
                                                data-amount="{{ $c->amount !== null ? $money($c->amount) : '' }}"
                                                data-date="{{ $c->purchase_date?->format('Y-m-d') }}"
                                                data-location="{{ $c->location ?? '' }}"
                                                data-remarks="{{ $c->remarks ?? '' }}"
                                                data-tolls="{{ $tollsJson }}"
                                                data-distance-amount="{{ $distanceAmount }}"
                                                data-has-receipt="{{ $c->hasReceipt() ? '1' : '0' }}"
                                                data-purpose="{{ $c->isAdvance() ? $c->advancePurpose() : '' }}"
                                                onclick="openEditClaimModal(this)">
                                            <svg class="w-4 h-4 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                            </svg>
                                            Edit
                                        </button>
                                        @elseif ($receiptActive)
                                        <a href="{{ $slip }}" target="_blank" rel="noopener"
                                           class="px-3 py-1 rounded-md text-sm font-medium text-emerald-700 bg-white border border-emerald-200 hover:bg-emerald-50 flex items-center gap-1.5 transition-colors no-underline">
                                            <svg class="w-4 h-4 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                            </svg>
                                            Receipt
                                        </a>
                                        @elseif ($receiptPending)
                                        <span class="act-disabled-wrap" title="Receipt available after payment">
                                            <button type="button" disabled aria-disabled="true"
                                                    class="px-3 py-1 rounded-md text-sm font-medium flex items-center gap-1.5 act-btn-disabled">
                                                <svg class="w-4 h-4 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                                </svg>
                                                Receipt
                                            </button>
                                        </span>
                                        @endif
                                    </span>
                                </div>
                            </td>
                        </tr>
