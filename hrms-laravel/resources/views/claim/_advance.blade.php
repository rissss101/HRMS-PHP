{{-- New (28 Dec 2026), no Java original: what a cash advance is for and, once its receipt is in, what was really spent.
     Shown to the approver in the claim details. --}}
@php
    $difference = $claim->advanceDifference();
    $rm = fn ($value) => 'RM '.(\App\Services\ClaimService::money(ltrim((string) $value, '-')) ?? '0.00');
@endphp
@if ($claim->isAdvance() && $claim->advance !== null)
    <div class="advance-info bg-gray-50 p-3 rounded-lg border border-gray-200 text-sm space-y-2">
        <div class="grid grid-cols-2 gap-md">
            <div>
                <span class="text-xs font-semibold text-gray-500 uppercase block mb-1">Purpose</span>
                <span class="font-semibold text-gray-900">{{ $claim->advancePurposeLabel() }}</span>
            </div>
            <div>
                <span class="text-xs font-semibold text-gray-500 uppercase block mb-1">Date of Use</span>
                <span class="font-semibold text-gray-900">{{ $claim->effectiveProposedDate()?->format('Y-m-d') ?? 'N/A' }}</span>
            </div>
        </div>
        @if ($difference !== null)
            <div class="grid grid-cols-2 gap-md pt-2 border-t border-gray-200">
                <div>
                    <span class="text-xs font-semibold text-gray-500 uppercase block mb-1">Actual Amount Used</span>
                    <span class="font-bold text-gray-900">{{ $rm($claim->advance->actual_amount) }}</span>
                    <span class="text-gray-500">of {{ $rm($claim->amount) }}</span>
                </div>
                <div>
                    <span class="text-xs font-semibold text-gray-500 uppercase block mb-1">Difference</span>
                    @if (bccomp($difference, '0', 2) === 0)
                        <span class="font-bold text-emerald-700">None</span>
                    @elseif (bccomp($difference, '0', 2) > 0)
                        <span class="font-bold text-gray-900">{{ $rm($difference) }}</span> <span class="text-gray-500">to pay to the staff member</span>
                    @else
                        <span class="font-bold text-red-600">{{ $rm($difference) }}</span> <span class="text-gray-500">to be returned to the company</span>
                    @endif
                </div>
            </div>
            @if ($claim->status === 'PENDING_VERIFICATION')
                <p class="text-xs text-gray-600 pt-2 border-t border-gray-200">Check that the receipt matches the actual amount used. If you reject it, it goes back to the staff member, who has to upload it again: the advance itself has already been paid.</p>
            @endif
        @endif
    </div>
@endif
