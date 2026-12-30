{{-- Replaces: hrms-java/HRMS/web/claim/claims.jsp --}}
@extends('layouts.app')

@section('mainId', 'claimsMain')

@php
    $toast = $errorMsg ?? $successMsg;
    $toastType = $errorMsg !== null ? 'error' : 'success';
    $toastBg = $toastType === 'error'
        ? 'bg-error-container border-outline-variant text-on-error-container'
        : 'bg-tertiary-fixed border-outline-variant text-on-tertiary-fixed';
    $toastIcon = $toastType === 'error' ? 'error' : 'check_circle';
    // Java looks for the status "APPROVED_INCOMPLETE", which no claim has, so this banner never shows (B35).
    $hasIncompleteAdvance = $history->contains(fn ($claim) => $claim->status === 'APPROVED_INCOMPLETE');
@endphp

@push('head')
    <script>
        window.GOOGLE_MAPS_API_KEY = {{ \Illuminate\Support\Js::from($mapsKey) }};
    </script>
    <link rel="stylesheet" href="{{ asset('assets/css/details-modal.css') }}" />
    <link rel="stylesheet" href="{{ asset('assets/css/action-slots.css') }}" />

    <!-- jsPDF & AutoTable for Personal History PDF Export -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.8.2/jspdf.plugin.autotable.min.js"></script>
    <script>
        window.PERSONAL_PDF_CONFIG = {{ \Illuminate\Support\Js::from($pdfUser) }};
    </script>
    <script src="{{ asset('assets/js/pdf-utils.js') }}"></script>
    <style>
        /* Google Maps Places (New) Web Component - Standard CSS properties */
        gmp-place-autocomplete {
            width: 100%;
            display: block;
            box-sizing: border-box;
            height: 42px;

            /* Use standard CSS - The component passes these into the Shadow DOM */
            background-color: #ffffff;
            color: #1f2937; /* Tailwind gray-800 */
            border: 1px solid #d1d5db; /* Tailwind gray-300 - Creates the box outline! */
            border-radius: 0.5rem; /* Tailwind rounded-lg */

            font-family: 'Inter', sans-serif;
            font-size: 0.875rem; /* Tailwind text-sm */
            color-scheme: light;

            /* Google draws its focus outline on a very high layer: keep it inside the field, under the top bar (z-index 30) */
            position: relative;
            isolation: isolate;
        }

        /* The field in use lies above the fields and the map below it, so its suggestions stay readable */
        gmp-place-autocomplete:focus-within {
            z-index: 20;
        }

        /* Maintain the search icon color */
        gmp-place-autocomplete::part(search-icon) {
            color: #b7131a; /* Glosev Red */
        }

        #originContainer, #destContainer {
            width: 100%;
        }
    </style>
@endpush

@section('content')
@if ($toast !== null)
<div id="claimToast" role="alert" aria-live="assertive"
     class="fixed top-4 left-1/2 -translate-x-1/2 z-50 flex items-center gap-sm px-md py-sm
            rounded-lg shadow-lg border font-semibold max-w-sm w-[calc(100%-2rem)] {{ $toastBg }}">
    <span class="material-symbols-outlined text-[20px] shrink-0"
          style="font-variation-settings:'FILL' 1;">{{ $toastIcon }}</span>
    <span class="flex-1">{{ $toast }}</span>
    <button onclick="document.getElementById('claimToast').classList.add('toast-hidden')"
            aria-label="Dismiss"
            class="appearance-none ml-auto hover:opacity-60 transition-opacity">
        <span class="material-symbols-outlined text-[18px]">close</span>
    </button>
</div>
@endif

        <!-- ── Page Header ───────────────────────────────────────────── -->
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-md mb-xl">
            <div>
                <h1 class="font-display-lg text-display-lg text-on-surface tracking-tight leading-tight mb-xs">
                    Claims Management
                </h1>
                <p class="font-body-lg text-body-lg text-secondary">
                    Submit and track expense claims — mileage, purchases, meals, and cash advances.
                </p>
            </div>
        </div>

        <!-- ── Incomplete Cash Advance Alert ────────────────────────── -->
        @if ($hasIncompleteAdvance)
        <div class="claim-alert-banner mb-xl">
            <div class="flex items-center gap-sm">
                <span class="material-symbols-outlined text-primary text-[22px]"
                      style="font-variation-settings:'FILL' 1;">warning</span>
                <p class="font-body-md text-body-md font-medium text-on-surface">
                    <strong>Action Required:</strong> You have an incomplete Cash Advance.
                    Please upload your receipt to reconcile.
                </p>
            </div>
            <a href="#claimHistorySection"
               class="font-label-sm text-label-sm text-primary hover:underline font-bold whitespace-nowrap shrink-0">
                View &rarr;
            </a>
        </div>
        @endif
        <!-- ── New Claim Form Card ───────────────────────────────────── -->
        <section class="widget-card mb-xl" aria-labelledby="newClaimHeading">
            <div class="widget-header flex flex-wrap items-center justify-between gap-sm">
                <!-- Tab Navigation (Segmented Pill) -->
                <div class="inline-flex flex-wrap bg-gray-100 p-1 rounded-xl gap-1" role="tablist">
                    <button type="button" data-tab-btn="mileage"
                            class="px-5 py-2 bg-white text-gray-900 shadow-sm rounded-lg font-medium border-b-2 border-primary transition-all text-sm" role="tab"
                            aria-controls="panel-mileage">Mileage</button>
                    <button type="button" data-tab-btn="purchase"
                            class="px-5 py-2 text-gray-500 hover:text-gray-900 font-medium border-b-2 border-transparent hover:bg-gray-50 rounded-lg transition-all text-sm" role="tab"
                            aria-controls="panel-purchase">Purchase</button>
                    <button type="button" data-tab-btn="meal"
                            class="px-5 py-2 text-gray-500 hover:text-gray-900 font-medium border-b-2 border-transparent hover:bg-gray-50 rounded-lg transition-all text-sm" role="tab"
                            aria-controls="panel-meal">Meal</button>
                    <button type="button" data-tab-btn="accommodation"
                            class="px-5 py-2 text-gray-500 hover:text-gray-900 font-medium border-b-2 border-transparent hover:bg-gray-50 rounded-lg transition-all text-sm" role="tab"
                            aria-controls="panel-accommodation">Accommodation</button>
                    <button type="button" data-tab-btn="medical"
                            class="px-5 py-2 text-gray-500 hover:text-gray-900 font-medium border-b-2 border-transparent hover:bg-gray-50 rounded-lg transition-all text-sm" role="tab"
                            aria-controls="panel-medical">Medical</button>
                    <button type="button" data-tab-btn="cash_adv"
                            class="px-5 py-2 text-gray-500 hover:text-gray-900 font-medium border-b-2 border-transparent hover:bg-gray-50 rounded-lg transition-all text-sm" role="tab"
                            aria-controls="panel-cash_adv">Cash Advance</button>
                </div>
                <div class="flex items-center gap-sm shrink-0">
                    <label for="claimTypeDropdown" class="sr-only">Claim Type</label>
                    <select id="claimTypeDropdown" name="claimTypeSelect"
                            aria-label="Claim Type"
                            onchange="if (typeof window.handleClaimTypeDropdownChange === 'function') window.handleClaimTypeDropdownChange(this.value);"
                            class="glosev-input py-1.5 px-3 text-xs font-semibold w-auto bg-white border border-gray-300 rounded-lg">
                        <option value="MILEAGE">Mileage Claim</option>
                        <option value="PURCHASE">Purchase Claim</option>
                        <option value="MEAL">Meal Claim</option>
                        <option value="ACCOMMODATION">Accommodation Claim</option>
                        <option value="MEDICAL">Medical Claim</option>
                        <option value="CASH_ADV">Cash Advance</option>
                    </select>
                    <span class="role-badge staff shrink-0">Self-Service</span>
                </div>
            </div>

            <!-- ══════════════════════════════════════════════════════
                 PANEL 1: MILEAGE
                 ══════════════════════════════════════════════════════ -->
            <div id="panel-mileage" data-tab-panel="mileage" class="widget-body" role="tabpanel">
                <form action="{{ route('claim.store') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="claimType" value="MILEAGE" />
                    <input type="hidden" name="amount"  id="mileageHiddenAmount"  value="0.00" />
                    <input type="hidden" name="remarks" id="mileageHiddenRemarks" value="" />

                    <div class="flex flex-col gap-lg">

                        <!-- Trip Type Toggle (One-Way vs Round-Trip) -->
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-gray-50 p-3.5 rounded-xl border border-gray-200">
                            <div class="flex items-center gap-2">
                                <span class="material-symbols-outlined text-primary text-[22px]">swap_horiz</span>
                                <div>
                                    <span class="text-xs font-bold text-gray-900 uppercase tracking-wider block">Trip Type</span>
                                    <span class="text-[11px] text-gray-500">One-way: up to 10 points. Round trip: two points, there and back</span>
                                </div>
                            </div>

                            <!-- Segmented Pill Toggle using Styled Buttons -->
                            <div class="inline-flex bg-gray-200 p-1 rounded-lg relative z-10" role="group" aria-label="Trip Type" style="pointer-events: auto !important;">
                                <button type="button" id="btn-one-way"
                                        onclick="setTripType('ONE_WAY')"
                                        class="px-4 py-1.5 rounded-md text-xs font-bold transition-all bg-blue-600 text-white shadow-sm flex items-center justify-center cursor-pointer select-none"
                                        style="pointer-events: auto !important;">
                                    One-Way Trip
                                </button>
                                <button type="button" id="btn-round-trip"
                                        onclick="setTripType('ROUND_TRIP')"
                                        class="px-4 py-1.5 rounded-md text-xs font-medium transition-all bg-gray-100 text-gray-700 hover:text-gray-900 flex items-center justify-center cursor-pointer select-none"
                                        style="pointer-events: auto !important;">
                                    Round Trip
                                </button>
                            </div>
                            <input type="hidden" name="tripType" id="trip-type-input" value="ONE_WAY" />
                            <input type="hidden" id="tripTypeInput" value="ONE_WAY" />
                            <input type="hidden" name="tripBreakdown" id="tripBreakdownInput" value="" />
                        </div>

                        <!-- Trip Address Inputs -->
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-md">

                            <!-- Point A -->
                            <div class="flex flex-col gap-xs w-full">
                                <label class="glosev-label" for="originAutocomplete">
                                    From (Point A) <span class="text-primary">*</span>
                                </label>
                                <input type="hidden" id="originInput" name="origin" required />
                                <div id="originContainer" class="w-full" style="width: 100%; display: block;">
                                    <gmp-place-autocomplete id="originAutocomplete" style="width: 100%; display: block;"></gmp-place-autocomplete>
                                </div>
                            </div>

                            <!-- Point B -->
                            <div class="flex flex-col gap-xs w-full">
                                <label class="glosev-label" for="destAutocomplete">
                                    <span id="destLabelText">To (Point B)</span> <span class="text-primary">*</span>
                                </label>
                                <input type="hidden" id="destinationInput" name="destination" required />
                                <div id="destContainer" class="w-full" style="width: 100%; display: block;">
                                    <gmp-place-autocomplete id="destAutocomplete" style="width: 100%; display: block;"></gmp-place-autocomplete>
                                </div>
                            </div>

                            <!-- Trip Date -->
                            <div class="flex flex-col gap-xs">
                                <label class="glosev-label" for="mileageDate">
                                    Trip Date <span class="text-primary">*</span>
                                </label>
                                <input class="glosev-input cursor-pointer" id="mileageDate"
                                       name="tripDate" type="date" min="{{ $minClaimDate }}" max="{{ $maxClaimDate }}" required />
                            </div>

                        </div>

                        <!-- Stops of a one-way trip (new, 28 Dec 2026): Point C, D, ... are added by claim.js -->
                        <div id="stopsSection" class="flex flex-col gap-sm">
                            <div id="stopsContainer" class="grid grid-cols-1 md:grid-cols-3 gap-md"></div>
                            <div class="flex flex-wrap items-center gap-sm">
                                <button type="button" id="addStopBtn"
                                        class="appearance-none inline-flex items-center gap-1 px-3 py-1.5 rounded-lg border border-outline-variant text-sm font-semibold
                                               text-primary hover:border-primary disabled:opacity-50 disabled:cursor-not-allowed transition-colors">
                                    <span class="material-symbols-outlined text-[18px]">add_location_alt</span>
                                    Add Stop
                                </button>
                                <span id="stopsHint" class="text-xs text-secondary">Points are visited in the order entered, up to 10 in total. One-way trips only.</span>
                            </div>
                            <div id="stopsBreakdown" class="hidden bg-slate-50 border border-slate-200 rounded-xl p-4 flex flex-col gap-2.5">
                                <span class="text-xs font-bold text-slate-800 uppercase tracking-wider border-b border-slate-200 pb-2">Distance of Each Leg</span>
                                <div id="stopsLegs" class="flex flex-col gap-2 text-xs"></div>
                            </div>
                        </div>

                        <!-- Round-Trip Route Reversal Breakdown -->
                        <div id="roundTripBreakdown" class="hidden bg-slate-50 border border-slate-200 rounded-xl p-4 flex flex-col gap-2.5">
                            <div class="flex items-center justify-between border-b border-slate-200 pb-2">
                                <span class="text-xs font-bold text-slate-800 uppercase tracking-wider flex items-center gap-1.5">
                                    <span class="material-symbols-outlined text-primary text-[18px]">sync_alt</span>
                                    Round Trip Fare Breakdown (Route Reversal Computed)
                                </span>
                                <span class="text-[11px] font-semibold text-primary bg-red-50 border border-red-200 px-2.5 py-0.5 rounded-full">Automated Route Swap</span>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                                <div class="bg-white p-3 rounded-lg border border-slate-200 shadow-xs">
                                    <p class="text-slate-400 font-bold uppercase text-[10px]">Leg 1 (Point A &rarr; Point B)</p>
                                    <p id="leg1Summary" class="font-extrabold text-slate-900 mt-1 text-sm">RM 0.00 (0.00 km)</p>
                                </div>
                                <div class="bg-white p-3 rounded-lg border border-slate-200 shadow-xs">
                                    <p class="text-slate-400 font-bold uppercase text-[10px]">Leg 2 (Point B &rarr; Point A &mdash; Reversed)</p>
                                    <p id="leg2Summary" class="font-extrabold text-slate-900 mt-1 text-sm">RM 0.00 (0.00 km)</p>
                                </div>
                            </div>
                            <div class="flex items-center justify-between pt-1 text-xs">
                                <span class="font-bold text-slate-700">Combined Total Distance Claim:</span>
                                <span id="roundTripTotalSummary" class="font-black text-primary text-base">RM 0.00</span>
                            </div>
                        </div>

                        <!-- Geocode / Route Status Indicator -->
                        <div id="mileageStatus" class="hidden flex items-center gap-xs text-body-md text-secondary">
                            <!-- Populated dynamically by claim.js -->
                        </div>

                        <!-- Google Map Container -->
                        <div id="mileageMap" class="w-full h-64 rounded-xl border border-gray-200"></div>

                        <!-- Distance & Rate Summary Bar -->
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-sm">
                            <div class="flex items-center gap-sm bg-surface-container-lowest rounded-lg border border-outline-variant px-md py-sm">
                                <span class="material-symbols-outlined text-primary text-[22px]">route</span>
                                <div class="w-full">
                                    <p class="font-label-sm text-label-sm text-secondary uppercase">Distance (KM)</p>
                                    <div class="flex items-baseline gap-xs">
                                        <input type="text" id="totalDistance" name="totalDistance" readonly
                                               value="0.00" class="w-24 font-headline-md text-headline-md text-on-surface bg-transparent border-0 p-0 focus:ring-0 font-bold" />
                                        <span class="text-body-md text-secondary">km</span>
                                    </div>
                                    <span id="mileageKmDisplay" class="hidden">0.00 km</span>
                                </div>
                            </div>
                            <div class="flex items-center gap-sm bg-surface-container-lowest rounded-lg border border-outline-variant px-md py-sm">
                                <span class="material-symbols-outlined text-secondary text-[22px]">speed</span>
                                <div>
                                    <p class="font-label-sm text-label-sm text-secondary uppercase">Rate</p>
                                    <p class="font-headline-md text-headline-md text-on-surface">RM 0.65 / km</p>
                                </div>
                            </div>
                            <div class="flex items-center gap-sm bg-primary-fixed rounded-lg border border-outline-variant px-md py-sm">
                                <span class="material-symbols-outlined text-primary text-[22px]"
                                      style="font-variation-settings:'FILL' 1;">directions_car</span>
                                <div class="w-full">
                                    <p class="font-label-sm text-label-sm text-secondary uppercase">Distance Claim (RM)</p>
                                    <div class="flex items-baseline gap-xs">
                                        <span class="font-headline-md text-headline-md text-primary font-bold">RM</span>
                                        <input type="text" id="claimAmount" name="claimAmount" readonly
                                               value="0.00" class="w-28 font-headline-md text-headline-md text-primary font-bold bg-transparent border-0 p-0 focus:ring-0" />
                                    </div>
                                    <span id="mileageBaseAmt" class="hidden">RM 0.00</span>
                                </div>
                            </div>
                        </div>

                        <!-- Dynamic Toll Rows -->
                        <div>
                            <p class="glosev-label mb-sm">Toll Expenses</p>
                            <div class="flex flex-col gap-sm" id="tollContainer">
                                <!-- Rows added dynamically by claim.js -->
                            </div>
                            <button type="button" id="addTollBtn"
                                    class="appearance-none w-full mt-sm py-sm border-2 border-dashed border-outline-variant
                                           rounded-lg text-secondary text-body-md hover:border-primary hover:text-primary
                                           transition-colors flex items-center justify-center gap-xs">
                                <span class="material-symbols-outlined text-[20px]">add</span>
                                Add Toll / Highway Entry
                            </button>
                        </div>

                        <!-- Receipt Upload -->
                        <div>
                            <p class="glosev-label mb-sm">
                                Touch 'n Go / Toll Receipt
                                <span class="font-normal normal-case text-secondary">(optional)</span>
                            </p>
                            <div class="claim-upload-zone">
                                <input type="file" name="receipt" accept=".pdf,.png,.jpg,.jpeg" class="hidden" />
                                <span class="material-symbols-outlined upload-zone-icon text-secondary text-[40px] mb-sm block">cloud_upload</span>
                                <p class="font-semibold text-on-surface">
                                    <span class="text-primary">Click to upload</span> or drag &amp; drop
                                </p>
                                <p class="font-body-md text-body-md text-secondary mt-xs upload-zone-label">PDF, PNG, JPG (max 5 MB)</p>
                            </div>
                        </div>

                        <!-- Grand Total Footer -->
                        <div class="flex items-center justify-between flex-wrap gap-md pt-sm border-t border-outline-variant">
                            <div class="flex flex-col gap-[2px]">
                                <div class="flex items-center gap-md text-body-md text-secondary">
                                    <span>Travel Amount</span>
                                    <span id="mileageBaseAmtFooter" class="text-on-surface font-semibold">RM 0.00</span>
                                </div>
                                <div class="flex items-center gap-md text-body-md text-secondary">
                                    <span>Tolls</span>
                                    <span id="mileageTollTotal" class="text-on-surface font-semibold">RM 0.00</span>
                                </div>
                                <div class="flex items-center gap-md mt-xs pt-xs border-t border-outline-variant">
                                    <span class="font-headline-md text-headline-md text-on-surface">Grand Total</span>
                                    <span class="font-headline-md text-headline-md text-primary font-bold"
                                          id="grandTotalAmount">RM 0.00</span>
                                </div>
                            </div>
                            <div class="flex items-center gap-sm">
                                <button type="reset" class="btn-secondary appearance-none">Clear</button>
                                <button type="submit" class="btn-primary appearance-none">
                                    <span class="material-symbols-outlined text-[18px]">send</span>
                                    Submit Mileage Claim
                                </button>
                            </div>
                        </div>

                    </div>
                </form>
            </div>

            <!-- ══════════════════════════════════════════════════════
                 PANEL 2: PURCHASE
                 ══════════════════════════════════════════════════════ -->
            <div id="panel-purchase" data-tab-panel="purchase" class="widget-body hidden" role="tabpanel">
                <form action="{{ route('claim.store') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="claimType" value="PURCHASE" />
                    <input type="hidden" name="amount"   id="purchaseHiddenAmount" value="0.00" />
                    <input type="hidden" name="remarks"  id="purchaseHiddenRemarks" value="" />

                    <div class="flex flex-col gap-lg">

                        <!-- Claim title + date -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-md">
                            <div class="flex flex-col gap-xs">
                                <label class="glosev-label" for="purchaseTitle">
                                    Claim Title / Purpose <span class="text-primary">*</span>
                                </label>
                                <input class="glosev-input" id="purchaseTitle" name="title" type="text"
                                       placeholder="e.g. Q3 Office Supplies" required
                                       oninput="document.getElementById('purchaseHiddenRemarks').value=this.value" />
                            </div>
                            <div class="flex flex-col gap-xs">
                                <label class="glosev-label" for="purchaseDate">
                                    Date of Purchase <span class="text-primary">*</span>
                                </label>
                                <input class="glosev-input cursor-pointer" id="purchaseDate"
                                       name="purchaseDate" type="date" min="{{ $minClaimDate }}" max="{{ $maxClaimDate }}" required />
                            </div>
                        </div>

                        <!-- Item rows -->
                        <div>
                            <p class="glosev-label mb-sm">Claim Items</p>
                            <div class="flex flex-col gap-sm" id="purchaseItemsContainer">
                                <!-- Rows (including the default first row) are built by claim.js
                                     from PURCHASE_CATEGORIES so every row shares one category list -->
                            </div>

                            <button type="button" id="addPurchaseItemBtn"
                                    class="appearance-none w-full mt-sm py-sm border-2 border-dashed border-outline-variant
                                           rounded-lg text-secondary text-body-md hover:border-primary hover:text-primary
                                           transition-colors flex items-center justify-center gap-xs">
                                <span class="material-symbols-outlined text-[20px]">add</span>
                                Add Another Item
                            </button>
                        </div>

                        <!-- Receipt upload + grand total -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-lg pt-sm border-t border-outline-variant">
                            <div>
                                <p class="glosev-label mb-sm">Receipt / Invoice <span class="text-primary">*</span></p>
                                <div class="claim-upload-zone">
                                    <input type="file" name="receipt" accept=".pdf,.png,.jpg,.jpeg" class="hidden" required />
                                    <span class="material-symbols-outlined text-secondary text-[36px] mb-xs block"
                                          style="font-variation-settings:'FILL' 0;">upload_file</span>
                                    <p class="font-semibold text-on-surface">
                                        <span class="text-primary">Click to upload</span> or drag &amp; drop
                                    </p>
                                    <p class="text-secondary font-body-md text-body-md mt-xs upload-zone-label">
                                        PDF, PNG, JPG (max 5MB)
                                    </p>
                                </div>
                            </div>
                            <div class="flex flex-col justify-between bg-surface p-lg rounded-xl border border-outline-variant">
                                <div class="flex flex-col gap-sm">
                                    <div class="flex justify-between font-body-md text-body-md text-secondary">
                                        <span>Subtotal</span>
                                        <span id="purchaseSubtotal">RM 0.00</span>
                                    </div>
                                    <div class="flex justify-between font-headline-md text-headline-md text-on-surface font-bold border-t border-outline-variant pt-sm">
                                        <span>Grand Total</span>
                                        <span id="purchaseGrandTotal" class="text-primary">RM 0.00</span>
                                    </div>
                                </div>
                                <div class="flex items-center gap-sm mt-lg justify-end">
                                    <button type="reset" class="btn-secondary appearance-none">Clear</button>
                                    <button type="submit" class="btn-primary appearance-none">
                                        <span class="material-symbols-outlined text-[18px]">send</span>
                                        Submit Purchase Claim
                                    </button>
                                </div>
                            </div>
                        </div>

                    </div>
                </form>
            </div>

            <!-- ══════════════════════════════════════════════════════
                 PANEL 3: MEAL
                 ══════════════════════════════════════════════════════ -->
            <div id="panel-meal" data-tab-panel="meal" class="widget-body hidden" role="tabpanel">
                <form action="{{ route('claim.store') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="claimType" value="MEAL" />

                    <div class="flex flex-col gap-lg">

                        <!-- Remarks (first, per business rule) -->
                        <div class="flex flex-col gap-xs">
                            <label class="glosev-label" for="mealRemarks">
                                Remarks / Purpose <span class="text-primary">*</span>
                            </label>
                            <textarea class="glosev-input resize-none" id="mealRemarks" name="remarks" rows="2"
                                      placeholder="e.g. Team lunch — client meeting, 24 Sept 2026" required></textarea>
                        </div>

                        <!-- Amount (second) -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-md">
                            <div class="flex flex-col gap-xs">
                                <label class="glosev-label" for="mealAmount">
                                    Total Amount (RM) <span class="text-primary">*</span>
                                </label>
                                <div class="relative">
                                    <span class="absolute left-sm top-1/2 -translate-y-1/2 font-body-md text-secondary text-[13px]">RM</span>
                                    <input class="glosev-input pl-8" id="mealAmount" name="amount"
                                           type="number" min="0.01" step="0.01" placeholder="0.00" required />
                                </div>
                            </div>
                            <div class="flex flex-col gap-xs">
                                <label class="glosev-label" for="mealDate">
                                    Date <span class="text-primary">*</span>
                                </label>
                                <input class="glosev-input cursor-pointer" id="mealDate"
                                       name="mealDate" type="date" min="{{ $minClaimDate }}" max="{{ $maxClaimDate }}" required />
                            </div>
                        </div>

                        <!-- Receipt upload (third) -->
                        <div>
                            <p class="glosev-label mb-sm">
                                Receipt Attachment <span class="text-primary">*</span>
                            </p>
                            <div class="claim-upload-zone">
                                <input type="file" name="receipt" accept=".pdf,.png,.jpg,.jpeg" class="hidden" required />
                                <span class="material-symbols-outlined text-secondary text-[36px] mb-xs block"
                                      style="font-variation-settings:'FILL' 0;">receipt_long</span>
                                <p class="font-semibold text-on-surface">
                                    <span class="text-primary">Click to upload</span> or drag &amp; drop receipt
                                </p>
                                <p class="text-secondary font-body-md text-body-md mt-xs upload-zone-label">
                                    PDF, PNG, JPG (max 5MB)
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center justify-end gap-sm pt-sm border-t border-outline-variant">
                            <button type="reset" class="btn-secondary appearance-none">Clear</button>
                            <button type="submit" class="btn-primary appearance-none">
                                <span class="material-symbols-outlined text-[18px]">send</span>
                                Submit Meal Claim
                            </button>
                        </div>

                    </div>
                </form>
            </div>

            <!-- ══════════════════════════════════════════════════════
                 PANEL 4: ACCOMMODATION
                 ══════════════════════════════════════════════════════ -->
            <div id="panel-accommodation" data-tab-panel="accommodation" class="widget-body hidden" role="tabpanel">
                <form action="{{ route('claim.store') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="claimType" value="ACCOMMODATION" />

                    <div class="flex flex-col gap-lg">

                        <!-- Location & Date -->
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-md">
                            <div class="flex flex-col gap-xs">
                                <label class="glosev-label" for="accommodationLocation">
                                    Location <span class="text-primary">*</span>
                                </label>
                                <input class="glosev-input" id="accommodationLocation" name="location" type="text"
                                       placeholder="e.g. Hilton Hotel Kuala Lumpur / City" required />
                            </div>
                            <div class="flex flex-col gap-xs">
                                <label class="glosev-label" for="accommodationDate">
                                    Date <span class="text-primary">*</span>
                                </label>
                                <input class="glosev-input cursor-pointer" id="accommodationDate"
                                       name="purchaseDate" type="date" min="{{ $minClaimDate }}" max="{{ $maxClaimDate }}" required />
                            </div>
                            <div class="flex flex-col gap-xs">
                                <label class="glosev-label" for="accommodationAmount">
                                    Total Amount (RM) <span class="text-primary">*</span>
                                </label>
                                <div class="relative">
                                    <span class="absolute left-sm top-1/2 -translate-y-1/2 font-body-md text-secondary text-[13px]">RM</span>
                                    <input class="glosev-input pl-8" id="accommodationAmount" name="amount"
                                           type="number" min="0.00" step="0.01" placeholder="0.00" required />
                                </div>
                            </div>
                        </div>

                        <!-- Remarks -->
                        <div class="flex flex-col gap-xs">
                            <label class="glosev-label" for="accommodationRemarks">
                                Remarks / Purpose <span class="text-primary">*</span>
                            </label>
                            <textarea class="glosev-input resize-none" id="accommodationRemarks" name="remarks" rows="2"
                                      placeholder="e.g. Outstation hotel stay — 2 nights for client project" required></textarea>
                        </div>

                        <!-- Receipt upload -->
                        <div>
                            <p class="glosev-label mb-sm">
                                Hotel Invoice / Receipt Attachment
                                <span class="font-normal normal-case text-secondary">(optional)</span>
                            </p>
                            <div class="claim-upload-zone">
                                <input type="file" name="receipt" accept=".pdf,.png,.jpg,.jpeg" class="hidden" />
                                <span class="material-symbols-outlined text-secondary text-[36px] mb-xs block"
                                      style="font-variation-settings:'FILL' 0;">hotel</span>
                                <p class="font-semibold text-on-surface">
                                    <span class="text-primary">Click to upload</span> or drag &amp; drop hotel receipt
                                </p>
                                <p class="text-secondary font-body-md text-body-md mt-xs upload-zone-label">
                                    PDF, PNG, JPG (max 5MB)
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center justify-end gap-sm pt-sm border-t border-outline-variant">
                            <button type="reset" class="btn-secondary appearance-none">Clear</button>
                            <button type="submit" class="btn-primary appearance-none">
                                <span class="material-symbols-outlined text-[18px]">send</span>
                                Submit Accommodation Claim
                            </button>
                        </div>

                    </div>
                </form>
            </div>

            <!-- ══════════════════════════════════════════════════════
                 PANEL 5: MEDICAL (RM 300.00 Annual Cap)
                 ══════════════════════════════════════════════════════ -->
            <div id="panel-medical" data-tab-panel="medical" class="widget-body hidden" role="tabpanel">
                <!-- Annual Medical Quota Banner -->
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 bg-rose-50/70 rounded-xl p-3.5 border border-rose-200 mb-lg">
                    <div class="flex items-center gap-2">
                        <span class="material-symbols-outlined text-primary text-[22px]">medical_services</span>
                        <div>
                            <p class="text-xs font-bold text-gray-900 uppercase tracking-wider">Annual Medical Claim Entitlement (RM 300.00 / Year)</p>
                            <p class="text-xs text-gray-600">Covers clinic consultations, prescriptions, and outpatient medical expenses within the last 3 months.</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-3 shrink-0 bg-white px-3 py-1.5 rounded-lg border border-rose-200 text-xs">
                        <div>
                            <span class="text-gray-400 font-semibold block text-[10px] uppercase">Used ({{ $year }})</span>
                            <span class="font-bold text-gray-800">RM {{ $medicalUsed }}</span>
                        </div>
                        <div class="h-6 w-px bg-gray-200"></div>
                        <div>
                            <span class="text-gray-400 font-semibold block text-[10px] uppercase">Remaining</span>
                            <span class="font-extrabold text-primary">RM {{ $medicalRemaining }}</span>
                        </div>
                    </div>
                </div>

                <form action="{{ route('claim.store') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="claimType" value="MEDICAL" />

                    <div class="flex flex-col gap-lg">

                        <!-- Remarks (first, matching Meal category) -->
                        <div class="flex flex-col gap-xs">
                            <label class="glosev-label" for="medicalRemarks">
                                Remarks / Purpose <span class="text-primary">*</span>
                            </label>
                            <textarea class="glosev-input resize-none" id="medicalRemarks" name="remarks" rows="2"
                                      placeholder="e.g. Clinic consultation and prescribed medication" required></textarea>
                        </div>

                        <!-- Amount & Date (second, matching Meal category) -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-md">
                            <div class="flex flex-col gap-xs">
                                <label class="glosev-label" for="medicalAmount">
                                    Total Amount (RM) <span class="text-primary">*</span>
                                </label>
                                <div class="relative">
                                    <span class="absolute left-sm top-1/2 -translate-y-1/2 font-body-md text-secondary text-[13px]">RM</span>
                                    <input class="glosev-input pl-8" id="medicalAmount" name="amount"
                                           type="number" min="0.01" max="300.00" step="0.01" placeholder="0.00" required />
                                </div>
                            </div>
                            <div class="flex flex-col gap-xs">
                                <label class="glosev-label" for="medicalDate">
                                    Date <span class="text-primary">*</span>
                                </label>
                                <input class="glosev-input cursor-pointer" id="medicalDate"
                                       name="purchaseDate" type="date" min="{{ $minClaimDate }}" max="{{ $maxClaimDate }}" required />
                            </div>
                        </div>

                        <!-- Receipt upload (third, matching Meal category) -->
                        <div>
                            <p class="glosev-label mb-sm">
                                Medical Receipt Attachment <span class="text-primary">*</span>
                            </p>
                            <div class="claim-upload-zone">
                                <input type="file" name="receipt" accept=".pdf,.png,.jpg,.jpeg" class="hidden" required />
                                <span class="material-symbols-outlined text-secondary text-[36px] mb-xs block"
                                      style="font-variation-settings:'FILL' 0;">receipt_long</span>
                                <p class="font-semibold text-on-surface">
                                    <span class="text-primary">Click to upload</span> or drag &amp; drop medical receipt
                                </p>
                                <p class="text-secondary font-body-md text-body-md mt-xs upload-zone-label">
                                    PDF, PNG, JPG (max 5MB)
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center justify-end gap-sm pt-sm border-t border-outline-variant">
                            <button type="reset" class="btn-secondary appearance-none">Clear</button>
                            <button type="submit" class="btn-primary appearance-none">
                                <span class="material-symbols-outlined text-[18px]">send</span>
                                Submit Medical Claim
                            </button>
                        </div>

                    </div>
                </form>
            </div>

            <!-- ══════════════════════════════════════════════════════
                 PANEL 6: CASH ADVANCE
                 ══════════════════════════════════════════════════════ -->
            <div id="panel-cash_adv" data-tab-panel="cash_adv" class="widget-body hidden" role="tabpanel">

                <!-- Info banner -->
                <div class="flex items-start gap-sm bg-tertiary-fixed rounded-lg p-sm border border-outline-variant mb-lg">
                    <span class="material-symbols-outlined text-tertiary text-[20px] shrink-0 mt-[2px]"
                          style="font-variation-settings:'FILL' 1;">info</span>
                    <p class="font-body-md text-body-md text-on-surface">
                        Once your approver agrees, Finance transfers the money before the <strong>Date of Use</strong>. Afterwards, upload your receipt with the <strong>actual amount used</strong>: within <strong>48 hours</strong> after the Date of Use for a purchase, or within <strong>2 weeks</strong> for an outstation trip. If you used less, the balance is deducted from your next approved claims or returned to Finance. If you used more, the company pays you the difference.
                    </p>
                </div>

                <form id="cashAdvanceForm" action="{{ route('claim.store') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="claimType" value="CASH_ADV" />

                    <div class="flex flex-col gap-lg">

                        <!-- What the advance is for (new, 28 Dec 2026): it decides the receipt deadline -->
                        <div class="flex flex-col gap-xs" role="radiogroup" aria-labelledby="cashPurposeLabel">
                            <span class="glosev-label" id="cashPurposeLabel">
                                Cash Advance For <span class="text-primary">*</span>
                            </span>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-md">
                                @foreach ([\App\Models\CashAdvanceSettlement::PURCHASE => ['shopping_cart', 'Buying items or services'], \App\Models\CashAdvanceSettlement::OUTSTATION => ['luggage', 'Travel and stay away from the office']] as $purpose => [$icon, $about])
                                <label class="flex items-start gap-sm p-md rounded-lg border border-outline-variant cursor-pointer hover:border-primary transition-colors has-[:checked]:border-primary has-[:checked]:bg-red-50">
                                    <input type="radio" name="advancePurpose" value="{{ $purpose }}" required
                                           data-days="{{ \App\Models\CashAdvanceSettlement::EVIDENCE_DAYS[$purpose] }}" data-period="{{ \App\Models\CashAdvanceSettlement::EVIDENCE_PERIOD[$purpose] }}"
                                           class="mt-1 text-primary focus:ring-primary" />
                                    <span class="flex-1">
                                        <span class="flex items-center gap-xs font-semibold text-on-surface">
                                            <span class="material-symbols-outlined text-[18px] text-primary">{{ $icon }}</span>
                                            {{ \App\Models\CashAdvanceSettlement::LABELS[$purpose] }}
                                        </span>
                                        <span class="block text-xs text-secondary mt-[2px]">{{ $about }}. Receipt within {{ \App\Models\CashAdvanceSettlement::EVIDENCE_PERIOD[$purpose] }} after the date of use.</span>
                                    </span>
                                </label>
                                @endforeach
                            </div>
                        </div>

                        <!-- Remarks (first, per business rule) -->
                        <div class="flex flex-col gap-xs">
                            <label class="glosev-label" for="cashRemarks">
                                Reason / Purpose <span class="text-primary">*</span>
                            </label>
                            <textarea class="glosev-input resize-none" id="cashRemarks" name="remarks" rows="3"
                                      placeholder="Describe the business purpose for this advance..." required></textarea>
                        </div>

                        <!-- Amount & Proposed Date of Use -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-md">
                            <div class="flex flex-col gap-xs">
                                <label class="glosev-label" for="cashAmount">
                                    Amount Requested (RM) <span class="text-primary">*</span>
                                </label>
                                <div class="relative">
                                                                        <span class="absolute left-sm top-1/2 -translate-y-1/2 font-body-md text-secondary text-[13px]">RM</span>
                                    <input class="glosev-input pl-8" id="cashAmount" name="amount"
                                           type="number" min="0.01" step="0.01" placeholder="0.00" required />
                                </div>
                                <p class="font-body-sm text-body-sm text-secondary mt-[2px]">
                                    Finance transfers this amount to you before the Date of Use.
                                </p>
                            </div>
                            <div class="flex flex-col gap-xs">
                                <label class="glosev-label" for="cashProposedDate">
                                    Date of Use (Proposed Date) <span class="text-primary">*</span>
                                </label>
                                <input class="glosev-input cursor-pointer" id="cashProposedDate"
                                       name="proposedDate" type="date" min="{{ $minProposedDate }}" required />
                                <p class="font-body-sm text-body-sm text-secondary mt-[2px]">
                                    Must be in the future. <span id="cashDeadlineHint" class="font-semibold"></span>
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center justify-end gap-sm pt-sm border-t border-outline-variant">
                            <button type="reset" class="btn-secondary appearance-none">Clear</button>
                            <button type="submit" class="btn-primary appearance-none">
                                <span class="material-symbols-outlined text-[18px]">bolt</span>
                                Request Cash Advance
                            </button>
                        </div>

                    </div>
                </form>
            </div>

        </section>

        <!-- ── Claim History Table ───────────────────────────────────── -->
        <section id="claimHistorySection" class="widget-card" aria-labelledby="claimHistoryHeading">
            <div class="widget-header flex flex-col sm:flex-row sm:items-center sm:justify-between gap-sm">
                <div>
                    <h2 id="claimHistoryHeading" class="font-headline-md text-headline-md text-on-surface">
                        Claim History
                    </h2>
                    <p class="font-body-md text-body-md text-secondary mt-[2px]">
                        Overview of all submitted claims and their approval status.
                    </p>
                </div>
                <div class="flex items-center gap-xs m-toolbar">
                    <button type="button" class="text-sm bg-gray-100 hover:bg-gray-200 text-gray-700 border border-gray-300 font-semibold py-1 px-3 rounded inline-flex items-center" onclick="exportPersonalPdf('Claim')">Export to PDF</button>
                    <span class="font-body-sm text-body-sm text-secondary ml-1">Filter:</span>
                    <select id="claimStatusFilter"
                            class="appearance-none pr-8 text-body-sm font-body-sm bg-surface-container-lowest
                                   border border-outline-variant rounded-lg px-sm py-[6px] text-on-surface
                                   focus:outline-none focus:ring-1 focus:ring-primary">
                        <!-- Values are the stored claims.status values in lower case.
                             PENDING and PENDING_SV are one "Pending" state (see data-status on each row). -->
                        <option value="all">All Claims</option>
                        <option value="pending">Pending</option>
                        <option value="pending_verification">Pending Verification</option>
                        <option value="incomplete">Action Required / Needs Receipt</option>
                        <option value="approved">Approved</option>
                        <option value="awaiting_payout">Awaiting Payout</option>
                        <option value="completed">Paid / Completed</option>
                        <option value="rejected">Rejected</option>
                        <option value="blocked">Payment Blocked</option>
                        <option value="expired">Expired</option>
                    </select>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table id="personalHistoryTable" class="w-full text-left border-collapse m-cards">
                    <thead>
                        <tr class="bg-surface-container border-b border-outline-variant text-[11px] font-bold uppercase tracking-wider text-secondary">
                            <th class="py-[14px] px-lg">Type</th>
                            <th class="py-[14px] px-lg">Remarks</th>
                            <th class="py-[14px] px-lg text-right">Amount</th>
                            <th class="py-[14px] px-lg text-center">Status</th>
                            <th class="py-[14px] px-lg text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-outline-variant text-body-md font-body-md text-on-surface">
                        @forelse ($history as $c)
                            @include('claim._row', ['c' => $c])
                        @empty
                        <tr>
                            <td colspan="5" class="py-xl text-center text-secondary">
                                No claims submitted yet.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
@endsection

@push('scripts')
<script>
    document.body.dataset.activeTab = {{ \Illuminate\Support\Js::from($activeTab) }};
</script>
<!-- ========== Stage 2 Document Upload Modal ========== -->
<div id="uploadDocumentModal" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" onclick="closeUploadModal()"></div>
    <div class="absolute left-1/2 top-1/2 -translate-x-1/2 -translate-y-1/2 w-full max-w-md bg-white rounded-2xl shadow-2xl p-6 flex flex-col gap-4 border border-outline-variant">
        <div class="flex items-center justify-between">
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined text-red-600 text-[26px]">upload_file</span>
                <h3 id="uploadModalTitle" class="text-lg font-bold text-gray-900">Upload Receipt</h3>
            </div>
            <button type="button" onclick="closeUploadModal()" class="p-1 rounded text-gray-400 hover:text-gray-600 hover:bg-gray-100 transition">
                <span class="material-symbols-outlined text-[20px]">close</span>
            </button>
        </div>

        <!-- Prominent Warning Banner with Countdown Timer -->
        <div class="p-3 bg-red-50 border border-red-200 rounded-xl text-sm text-red-800 flex items-start gap-2">
            <span class="material-symbols-outlined text-red-600 text-[22px] shrink-0 mt-0.5">timer</span>
            <div class="flex-1">
                <p class="font-bold text-red-900" id="uploadModalSubtitle">Action Required: Receipt Upload</p>
                <p class="text-xs text-red-700 mt-0.5">
                    Time Remaining: <span id="countdownTimer" class="font-bold text-red-600">Calculating...</span>
                </p>
            </div>
        </div>

        <form id="uploadDocForm" action="{{ route('documents.upload') }}" method="POST" enctype="multipart/form-data" class="flex flex-col gap-4">
            @csrf
            <input type="hidden" name="id" id="uploadModalRecordId" value="" />
            <input type="hidden" name="type" id="uploadModalRecordType" value="CASH_ADV" />

            <div class="border-2 border-dashed border-gray-300 hover:border-blue-500 rounded-xl p-6 text-center cursor-pointer transition" onclick="document.getElementById('uploadDocFileInput').click()">
                <input accept=".pdf,.png,.jpg,.jpeg" class="hidden" id="uploadDocFileInput" name="documentFile" type="file" onchange="showUploadedDocName(this)" required />
                <span class="material-symbols-outlined text-gray-400 text-4xl mb-2 block">cloud_upload</span>
                <p class="text-sm font-semibold text-gray-700">
                    <span class="text-blue-600 hover:underline">Click to upload</span> or drag &amp; drop
                </p>
                <p class="text-xs text-gray-500 mt-1" id="uploadDocFileNameDisplay">PDF, PNG, JPG (max 10 MB)</p>
                <p class="text-xs text-gray-500 mt-1">One file only: combine several receipts into one file first.</p>
            </div>

            <!-- New (28 Dec 2026): what was really spent decides who owes whom -->
            <div class="flex flex-col gap-1">
                <label class="text-sm font-semibold text-gray-800" for="uploadActualAmount">Actual Amount Used (RM) <span class="text-red-600">*</span></label>
                <input type="number" step="0.01" min="0" name="actualAmount" id="uploadActualAmount" class="glosev-input py-2 text-sm" placeholder="0.00" required oninput="showUploadDifference()" />
                <p class="text-xs text-gray-600" id="uploadDifference" aria-live="polite"></p>
            </div>

            <div class="flex items-center justify-end gap-2 pt-2 border-t border-gray-100">
                <button type="button" class="px-4 py-2 text-sm font-medium text-gray-700 bg-gray-100 rounded-lg hover:bg-gray-200 transition" onclick="closeUploadModal()">Cancel</button>
                <button type="submit" id="uploadModalSubmitBtn" class="px-4 py-2 text-sm font-medium text-white bg-blue-600 rounded-lg hover:bg-blue-700 transition flex items-center gap-1 shadow">
                    <span class="material-symbols-outlined text-[18px]">upload</span>
                    Submit Receipt
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ========== Edit Claim Modal (Staff Self-Service for PENDING only) ========== -->
<div id="editClaimModal" class="fixed inset-0 z-50 hidden">
    <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" onclick="closeEditClaimModal()"></div>
    <div class="absolute left-1/2 top-1/2 -translate-x-1/2 -translate-y-1/2 w-full max-w-lg bg-white rounded-2xl shadow-2xl p-6 flex flex-col gap-4 border border-outline-variant max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between pb-3 border-b border-gray-100">
            <div class="flex items-center gap-2">
                <span class="material-symbols-outlined text-primary text-[24px]">edit_note</span>
                <h3 class="font-bold text-gray-900 text-base">Edit Claim Application</h3>
            </div>
            <button type="button" onclick="closeEditClaimModal()" class="text-gray-400 hover:text-gray-600 p-1 rounded">
                <span class="material-symbols-outlined text-[20px]">close</span>
            </button>
        </div>

        <form id="editClaimForm" action="{{ route('claim.update') }}" method="POST" enctype="multipart/form-data" class="flex flex-col gap-4">
            @csrf
            <input type="hidden" name="action" value="editClaim" />
            <input type="hidden" name="claimId" id="editClaimId" value="" />
            <input type="hidden" name="linesEdited" value="1" />

            <div class="grid grid-cols-2 gap-3">
                <div class="flex flex-col gap-1">
                    <label class="glosev-label font-bold text-xs" for="editClaimType">Claim Type <span class="text-primary">*</span></label>
                    <select name="claimType" id="editClaimType" class="glosev-input py-2 text-sm" onchange="toggleEditClaimFields()" required>
                        <option value="PURCHASE">Purchase Claim</option>
                        <option value="MILEAGE">Mileage Claim</option>
                        <option value="MEAL">Meal Claim</option>
                        <option value="ACCOMMODATION">Accommodation Claim</option>
                        <option value="MEDICAL">Medical Claim</option>
                        <option value="CASH_ADV">Cash Advance</option>
                        <option value="OFFICE_STATIONARY">Office (Stationary)</option>
                        <option value="OFFICE_FOOD">Office (Food)</option>
                        <option value="OTHERS">Others</option>
                    </select>
                </div>
                <div class="flex flex-col gap-1" id="editClaimAmountGroup">
                    <label class="glosev-label font-bold text-xs" for="editClaimAmount">Expense Amount (RM) <span class="text-primary">*</span></label>
                    <input type="number" step="0.01" min="0.00" name="amount" id="editClaimAmount" class="glosev-input py-2 text-sm" required />
                </div>
            </div>

            <!-- Purchase items / mileage tolls: the amount above is their total -->
            <div class="flex flex-col gap-2 hidden" id="editClaimLinesGroup">
                <div class="flex items-center justify-between">
                    <span class="glosev-label font-bold text-xs" id="editClaimLinesLabel">Items</span>
                    <button type="button" onclick="addEditClaimLine()" class="text-xs font-semibold text-primary hover:underline flex items-center gap-1">
                        <span class="material-symbols-outlined text-[16px]">add</span> <span id="editClaimLinesAdd">Add Item</span>
                    </button>
                </div>
                <div id="editClaimLines" class="flex flex-col gap-2"></div>
                <p class="text-[11px] text-gray-500" id="editClaimLinesHint"></p>
            </div>

            <div class="flex flex-col gap-1 hidden" id="editClaimPurposeGroup">
                <label class="glosev-label font-bold text-xs" for="editClaimPurpose">Cash Advance For <span class="text-primary">*</span></label>
                <select name="advancePurpose" id="editClaimPurpose" class="glosev-input py-2 text-sm" disabled>
                    @foreach (\App\Models\CashAdvanceSettlement::LABELS as $purpose => $label)
                    <option value="{{ $purpose }}">{{ $label }} (receipt within {{ \App\Models\CashAdvanceSettlement::EVIDENCE_PERIOD[$purpose] }})</option>
                    @endforeach
                </select>
            </div>

            <div class="flex flex-col gap-1 hidden" id="editClaimLocationGroup">
                <label class="glosev-label font-bold text-xs" for="editClaimLocation">Location <span class="text-primary">*</span></label>
                <input type="text" name="location" id="editClaimLocation" class="glosev-input py-2 text-sm" placeholder="e.g. Hilton Hotel Kuala Lumpur / City" />
            </div>

            <div class="flex flex-col gap-1">
                <label class="glosev-label font-bold text-xs" for="editClaimDate" id="editClaimDateLabel">Date of Expense / Purchase</label>
                <input type="date" name="purchaseDate" id="editClaimDate" min="{{ $minClaimDate }}" max="{{ $maxClaimDate }}" class="glosev-input py-2 text-sm" />
            </div>

            <div class="flex flex-col gap-1">
                <label class="glosev-label font-bold text-xs" for="editClaimRemarks">Reason / Description <span class="text-primary">*</span></label>
                <textarea name="remarks" id="editClaimRemarks" rows="3" class="glosev-input resize-none text-sm" required placeholder="Describe the expense purpose..."></textarea>
            </div>

            <div class="flex flex-col gap-1" id="editClaimReceiptGroup">
                <label class="glosev-label font-bold text-xs" for="editClaimReceipt" id="editClaimReceiptLabel">Receipt File (Optional Replacement)</label>
                <input type="file" name="receipt" id="editClaimReceipt" accept=".pdf,.png,.jpg,.jpeg" class="text-xs text-gray-500 file:mr-2 file:py-1 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-primary hover:file:bg-blue-100" />
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-gray-100">
                <button type="button" onclick="closeEditClaimModal()" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg text-xs font-semibold">Cancel</button>
                <button type="submit" class="px-4 py-2 bg-primary hover:bg-primary-hover text-white rounded-lg text-xs font-bold flex items-center gap-1 shadow-sm">
                    <span class="material-symbols-outlined text-[16px]">save</span> Save Changes
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Shared View Details modal (same modal as the Approval page) -->
<script src="{{ asset('assets/js/details-modal.js') }}"></script>

<!-- Claim logic -->
<script src="{{ asset('assets/js/claim.js') }}"></script>

<!-- Google Maps Platform: Maps JavaScript API with Places Library -->
<script async defer src="https://maps.googleapis.com/maps/api/js?key={{ urlencode($mapsKey) }}&libraries=places&callback=initMileageMap"></script>
<script>
// ── Stage 2 Upload Modal & Countdown Logic ─────────────────────────────────
    var uploadCountdownInterval = null;

    function parseTimestamp(tsStr) {
        if (!tsStr) return null;
        var cleanStr = tsStr.trim().replace(' ', 'T');
        var d = new Date(cleanStr);
        if (!isNaN(d.getTime())) return d;
        var m = tsStr.match(/(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2}):(\d{2})/);
        if (m) {
            return new Date(m[1], m[2] - 1, m[3], m[4], m[5], m[6]);
        }
        return null;
    }

    function openUploadModal(btnOrEl) {
        var id, type, createdStr, approvedStr, proposedStr, dueStr, period = '48 hours';
        uploadAdvance = '';
        if (btnOrEl && btnOrEl.getAttribute) {
            id = btnOrEl.getAttribute('data-id');
            type = btnOrEl.getAttribute('data-type') || 'CASH_ADV';
            createdStr = btnOrEl.getAttribute('data-created');
            approvedStr = btnOrEl.getAttribute('data-approved');
            proposedStr = btnOrEl.getAttribute('data-proposed');
            dueStr = btnOrEl.getAttribute('data-due');
            period = btnOrEl.getAttribute('data-period') || period;
            uploadAdvance = btnOrEl.getAttribute('data-amount') || '';
        } else {
            id = btnOrEl;
            type = 'CASH_ADV';
        }

        document.getElementById('uploadModalRecordId').value = id || '';
        document.getElementById('uploadModalRecordType').value = type || 'CASH_ADV';

        var fileInput = document.getElementById('uploadDocFileInput');
        if (fileInput) fileInput.value = '';
        var display = document.getElementById('uploadDocFileNameDisplay');
        if (display) {
            display.textContent = 'PDF, PNG, JPG (max 10 MB)';
            display.classList.remove('text-blue-600', 'font-semibold');
        }

        var isMC = (type === 'MC' || type.indexOf('MC') === 0);
        var titleEl = document.getElementById('uploadModalTitle');
        var subEl = document.getElementById('uploadModalSubtitle');
        if (isMC) {
            titleEl.textContent = 'Upload MC Slip';
            if (subEl) subEl.textContent = 'Medical certificate must be submitted within 48 hours.';
        } else {
            titleEl.textContent = 'Upload Receipt';
            if (subEl) subEl.textContent = 'Cash advance receipt must be uploaded ' + (dueStr ? 'by ' + dueStr + ' (' : '(') + 'within ' + period + ' after the date of use).';
        }

        document.getElementById('uploadActualAmount').value = '';
        showUploadDifference();

        var submitBtn = document.getElementById('uploadModalSubmitBtn');
        var timerSpan = document.getElementById('countdownTimer');

        var allowedHours = 48;
        var baseTimeStr = isMC ? createdStr : (proposedStr || approvedStr || createdStr);
        var baseDate = parseTimestamp(baseTimeStr);
        // New (28 Dec 2026): the deadline is the end of the due day, which the server calculates from the purpose
        var dueDate = dueStr ? parseTimestamp(dueStr + ' 23:59:59') : null;
        timerSpan.classList.remove('font-extrabold', 'text-red-700');

        if (uploadCountdownInterval) {
            clearInterval(uploadCountdownInterval);
        }

        function updateCountdown() {
            submitBtn.disabled = false;
            submitBtn.classList.remove('opacity-50', 'cursor-not-allowed');
            if (!baseDate && !dueDate) {
                timerSpan.textContent = allowedHours + " hours window";
                return;
            }

            var now = new Date().getTime();
            var remainingMs = (dueDate ? dueDate.getTime() : baseDate.getTime() + allowedHours * 60 * 60 * 1000) - now;

            if (remainingMs <= 0) {
                timerSpan.textContent = "OVERDUE (upload immediately)";
                timerSpan.classList.add('font-extrabold', 'text-red-700');
                if (uploadCountdownInterval) {
                    clearInterval(uploadCountdownInterval);
                }
            } else {
                var totalSecs = Math.floor(remainingMs / 1000);
                var h = Math.floor(totalSecs / 3600);
                var m = Math.floor((totalSecs % 3600) / 60);
                var s = totalSecs % 60;
                timerSpan.textContent = h + "h " + (m < 10 ? "0" + m : m) + "m " + (s < 10 ? "0" + s : s) + "s";
            }
        }

        updateCountdown();
        uploadCountdownInterval = setInterval(updateCountdown, 1000);

        document.getElementById('uploadDocumentModal').classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
    }

    function closeUploadModal() {
        if (uploadCountdownInterval) {
            clearInterval(uploadCountdownInterval);
        }
        document.getElementById('uploadDocumentModal').classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
    }

    var uploadAdvance = ''; // the amount of the advance whose receipt is uploaded

    /** Tells at once who owes whom; the server calculates it again. */
    function showUploadDifference() {
        var used = document.getElementById('uploadActualAmount').value;
        var out = document.getElementById('uploadDifference');
        var advance = Math.round((parseFloat(uploadAdvance) || 0) * 100);
        if (uploadAdvance === '') { out.textContent = ''; return; }
        if (used === '' || isNaN(parseFloat(used))) {
            out.textContent = 'You received RM ' + (advance / 100).toFixed(2) + '. Enter the total of your receipt.';
            return;
        }
        var diff = Math.round(parseFloat(used) * 100) - advance;
        var rm = 'RM ' + (Math.abs(diff) / 100).toFixed(2);
        out.textContent = diff === 0 ? 'Exactly the amount you received: nothing more to settle.'
            : diff > 0 ? rm + ' more than you received: Finance will pay you the difference.'
            : rm + ' less than you received: it is deducted from your next approved claims, or you can return it to Finance.';
    }

    function showUploadedDocName(input) {
        var display = document.getElementById('uploadDocFileNameDisplay');
        if (input.files && input.files[0]) {
            display.textContent = 'Selected: ' + input.files[0].name;
            display.classList.add('text-blue-600', 'font-semibold');
        }
    }

    // ── Edit Claim Modal Handlers (Staff Self-Service) ──────────────────────────
    function toggleEditClaimFields() {
        var typeSelect = document.getElementById('editClaimType');
        var locGroup = document.getElementById('editClaimLocationGroup');
        var locInput = document.getElementById('editClaimLocation');
        if (!typeSelect || !locGroup) return;

        var isAccom = (typeSelect.value === 'ACCOMMODATION');
        locGroup.classList.toggle('hidden', !isAccom);
        if (locInput) {
            locInput.required = isAccom;
        }

        // An advance has a future date of use and no receipt yet; the other types have a past date.
        var isAdvance = typeSelect.value === 'CASH_ADV';
        var wasAdvance = editClaim.type === 'CASH_ADV';
        var dateInput = document.getElementById('editClaimDate');
        var tomorrow = '{{ $minProposedDate }}';
        document.getElementById('editClaimDateLabel').textContent = isAdvance ? 'Proposed Date of Use' : 'Date of Expense / Purchase';
        dateInput.min = isAdvance ? (wasAdvance && editClaim.date && editClaim.date < tomorrow ? editClaim.date : tomorrow) : '{{ $minClaimDate }}';
        dateInput.max = isAdvance ? '' : '{{ $maxClaimDate }}';
        dateInput.required = isAdvance || wasAdvance;
        dateInput.value = isAdvance === wasAdvance ? (dateInput.value || editClaim.date) : '';

        var receiptInput = document.getElementById('editClaimReceipt');
        var needsReceipt = !isAdvance && !editClaim.hasReceipt && ['MILEAGE', 'ACCOMMODATION'].indexOf(typeSelect.value) === -1;
        document.getElementById('editClaimReceiptGroup').classList.toggle('hidden', isAdvance);
        document.getElementById('editClaimPurposeGroup').classList.toggle('hidden', !isAdvance);
        document.getElementById('editClaimPurpose').disabled = !isAdvance; // not sent for the other types
        document.getElementById('editClaimReceiptLabel').textContent = needsReceipt ? 'Receipt File (Required)' : 'Receipt File (Optional Replacement)';
        receiptInput.required = needsReceipt;

        renderEditClaimLines(typeSelect.value);
    }

    // The claim being edited, as it was when the dialog opened
    var editClaim = { type: '', date: '', amount: '', items: [], tolls: [], distanceAmount: 0, hasReceipt: false };

    /** Purchase items or mileage tolls; the amount of such a claim is calculated and cannot be typed. */
    function renderEditClaimLines(type) {
        var isPurchase = type === 'PURCHASE';
        var hasLines = isPurchase || type === 'MILEAGE';
        var amount = document.getElementById('editClaimAmount');

        document.getElementById('editClaimLinesGroup').classList.toggle('hidden', !hasLines);
        document.getElementById('editClaimLines').innerHTML = '';
        amount.readOnly = hasLines;
        amount.classList.toggle('bg-gray-100', hasLines);
        if (!hasLines) return;

        document.getElementById('editClaimLinesLabel').textContent = isPurchase ? 'Purchase Items' : 'Tolls';
        document.getElementById('editClaimLinesAdd').textContent = isPurchase ? 'Add Item' : 'Add Toll';
        document.getElementById('editClaimLinesHint').textContent = isPurchase
            ? 'The amount is the total of the items.'
            : 'The amount is RM ' + editClaim.distanceAmount.toFixed(2) + ' for the distance plus the tolls.';

        (isPurchase ? editClaim.items : editClaim.tolls).forEach(addEditClaimLine);
        if (isPurchase && editClaim.items.length === 0) addEditClaimLine();
        updateEditClaimTotal();
    }

    function addEditClaimLine(line) {
        line = line || {};
        var isPurchase = document.getElementById('editClaimType').value === 'PURCHASE';
        var row = document.createElement('div');
        row.className = 'flex items-center gap-2';

        var field = function (tag, name, value, cls) {
            var el = document.createElement(tag);
            el.name = name;
            el.className = 'glosev-input py-2 text-sm ' + cls;
            if (tag === 'select') {
                var options = PURCHASE_CATEGORIES.slice();
                if (value && options.indexOf(value) === -1) options.push(value);
                options.forEach(function (text) { el.add(new Option(text, text)); });
            }
            if (value !== undefined && value !== null && value !== '') el.value = value;
            row.appendChild(el);
            return el;
        };

        if (isPurchase) {
            field('select', 'itemCategory[]', line.category, 'w-1/3');
            field('input', 'itemDescription[]', line.description, 'flex-1 min-w-0').required = true;
        } else {
            field('input', 'tollName[]', line.name, 'flex-1 min-w-0').placeholder = 'Toll plaza name';
        }
        // A new line starts empty (B96): typing into a pre-filled "0.00" joined onto the zeros.
        var amount = field('input', isPurchase ? 'itemAmount[]' : 'tollAmount[]', line.amount !== undefined ? Number(line.amount).toFixed(2) : '', 'edit-claim-line-amount w-24');
        amount.placeholder = '0.00';
        amount.type = 'number';
        amount.min = '0';
        amount.step = '0.01';
        amount.required = true;
        amount.addEventListener('input', updateEditClaimTotal);

        var remove = document.createElement('button');
        remove.type = 'button';
        remove.setAttribute('aria-label', 'Remove line');
        remove.className = 'text-gray-400 hover:text-red-600 shrink-0';
        remove.innerHTML = '<span class="material-symbols-outlined text-[18px]">delete</span>';
        remove.addEventListener('click', function () { row.remove(); updateEditClaimTotal(); });
        row.appendChild(remove);

        document.getElementById('editClaimLines').appendChild(row);
        updateEditClaimTotal();
    }

    function updateEditClaimTotal() {
        var total = document.getElementById('editClaimType').value === 'MILEAGE' ? editClaim.distanceAmount : 0;
        document.querySelectorAll('.edit-claim-line-amount').forEach(function (input) { total += parseFloat(input.value) || 0; });
        document.getElementById('editClaimAmount').value = total.toFixed(2);
    }

    function openEditClaimModal(btn) {
        var id = btn.getAttribute('data-id');
        var type = btn.getAttribute('data-type');
        var amount = btn.getAttribute('data-amount');
        var date = btn.getAttribute('data-date');
        var location = btn.getAttribute('data-location');
        var remarks = btn.getAttribute('data-remarks');

        var parse = function (text) { try { return JSON.parse(text || '[]') || []; } catch (e) { return []; } };
        var row = btn.closest('tr');
        type = { ADVANCE: 'CASH_ADV', MC_EXPENSE: 'MEDICAL' }[type] || type;
        editClaim = {
            type: type, date: date || '', amount: amount || '',
            items: parse(row && row.getAttribute('data-pdf-items')),
            tolls: parse(btn.getAttribute('data-tolls')),
            distanceAmount: parseFloat(btn.getAttribute('data-distance-amount')) || 0,
            hasReceipt: btn.getAttribute('data-has-receipt') === '1'
        };

        document.getElementById('editClaimId').value = id || '';
        document.getElementById('editClaimReceipt').value = '';
        document.getElementById('editClaimPurpose').value = btn.getAttribute('data-purpose') || 'PURCHASE';
        // A mileage claim needs a route, so another claim cannot be turned into one.
        document.querySelector('#editClaimType option[value="MILEAGE"]').disabled = type !== 'MILEAGE';
        if (type) document.getElementById('editClaimType').value = type;
        document.getElementById('editClaimAmount').value = amount || '';
        document.getElementById('editClaimDate').value = date || '';
        var locInput = document.getElementById('editClaimLocation');
        if (locInput) locInput.value = location || '';
        document.getElementById('editClaimRemarks').value = remarks || '';

        toggleEditClaimFields();

        document.getElementById('editClaimModal').classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
    }

    function closeEditClaimModal() {
        document.getElementById('editClaimModal').classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
    }

    // ── Claim Details (shared View Details modal) ───────────────────────────────
    function openClaimDetailsModal(btn) {
        var row = btn.closest('tr');
        var items = [];
        var tolls = [];
        try { items = JSON.parse((row && row.getAttribute('data-pdf-items')) || '[]'); } catch (e) { items = []; }
        try { tolls = JSON.parse(btn.getAttribute('data-tolls') || '[]'); } catch (e) { tolls = []; }

        // the row's data-status is the displayed state; fall back to the stored status
        var status = (row && row.getAttribute('data-status')) || btn.getAttribute('data-status');
        var type = btn.getAttribute('data-type');
        var isAdvance = type === 'ADVANCE' || type === 'CASH_ADV';
        var proposed = btn.getAttribute('data-proposed');
        var typeLabel = btn.getAttribute('data-type-label') || type || 'Claim';

        GlosevModal.open({
            title: typeLabel + ' Claim Details',
            badge: GlosevModal.claimStatus(status),
            body: GlosevModal.claimBody({
                type:          type,
                typeLabel:     typeLabel,
                amount:        btn.getAttribute('data-amount'),
                date:          (isAdvance && proposed) ? proposed : btn.getAttribute('data-date'),
                status:        status,
                remarks:       btn.getAttribute('data-remarks'),
                location:      btn.getAttribute('data-location'),
                receipt:       btn.getAttribute('data-receipt'),
                payoutReceipt: btn.getAttribute('data-payout-receipt'),
                origin:        btn.getAttribute('data-origin'),
                destination:   btn.getAttribute('data-destination'),
                distance:      btn.getAttribute('data-distance'),
                tripType:      btn.getAttribute('data-trip-type'),
                tripBreakdown: btn.getAttribute('data-trip-breakdown'),
                approvedAt:    btn.getAttribute('data-approved-at'),
                escalation:    btn.getAttribute('data-escalation'),
                purpose:       btn.getAttribute('data-purpose-label'),
                receiptDue:    btn.getAttribute('data-due'),
                actualAmount:  btn.getAttribute('data-actual-amount'),
                awaitingTransfer: btn.getAttribute('data-awaiting-transfer') === '1',
                advanceReceipt: btn.getAttribute('data-advance-receipt'),
                amendedAt:     btn.getAttribute('data-amended-at'),
                amendedReason: btn.getAttribute('data-amended-reason'),
                blockedAt:     btn.getAttribute('data-blocked-at'),
                blockedReason: btn.getAttribute('data-blocked-reason'),
                items:         items,
                tolls:         tolls,
                uploadsBase:   '{{ rtrim(url('/uploads'), '/') }}/'
            })
        });
    }

    // Close on escape (the View Details modal closes itself; this is for the edit dialog)
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeEditClaimModal();
        }
    });
</script>

@endpush
