/**
 * claim.js — Frontend Logic for the Glosev HRMS Claims Module
 *
 * Responsibilities:
 *  1. Tab switching (Mileage, Purchase, Meal, Cash Advance)
 *  2. Mileage: Google Maps Platform (2026 Routes API: Route.computeRoutes, Places Autocomplete)
 *  3. Mileage: Live fare calculation based on RM 0.65/km rate
 *  4. Mileage: Dynamic "Add Toll" rows with live grand total update; up to 10 points on a one-way trip (new, 28 Dec 2026)
 *  5. Purchase: "Others" category reveal, dynamic item rows, live subtotal
 *  6. General: Receipt upload drag-and-drop UX
 *  7. Form: Grand total live computation per panel
 */

'use strict';

// ─── Google Maps Configuration & Rate ─────────────────────────────────────────

// Centralized API Key placeholder (can be overridden by window.GOOGLE_MAPS_API_KEY from claim.jsp)
var GOOGLE_MAPS_API_KEY = (typeof window !== 'undefined' && window.GOOGLE_MAPS_API_KEY)
    ? window.GOOGLE_MAPS_API_KEY
    : "";
window.GOOGLE_MAPS_API_KEY = GOOGLE_MAPS_API_KEY;

const MILEAGE_RATE = 0.65; // RM 0.65 per km (standard company mileage rate)

// ─── Google Maps State ────────────────────────────────────────────────────────

let map = null;
const MAX_TRIP_POINTS = 10; // the same limit as ClaimService::MAX_POINTS

let originLatLng = null;
let destLatLng = null;

const _mileage = {
    get map() { return map; },
    set map(m) { map = m; },
    Route: null,
    originAutocomplete: null,
    destAutocomplete: null,
    originAddress: '',
    destAddress: '',
    currentPolyline: null,
    currentRoute: null,
    currentKm: 0,
    tripType: 'ONE_WAY',
    stops: [],          // points C, D, ... of a one-way trip: { at: {lat,lng}|null, name, row }
    ticket: 0,          // the newest route calculation; an older answer is dropped
    calculating: false,
    isInitialized: false,
    placeAutocompleteInitialized: false
};

// ─── 1. TAB SWITCHING ────────────────────────────────────────────────────────

function initTabs() {
    const tabButtons = document.querySelectorAll('[data-tab-btn]');
    const tabPanels  = document.querySelectorAll('[data-tab-panel]');
    const claimTypeDropdown = document.getElementById('claimTypeDropdown');

    const tabToTypeMap = {
        'mileage': 'MILEAGE',
        'purchase': 'PURCHASE',
        'meal': 'MEAL',
        'accommodation': 'ACCOMMODATION',
        'medical': 'MEDICAL',
        'cash_adv': 'CASH_ADV'
    };

    const typeToTabMap = {
        'MILEAGE': 'mileage',
        'PURCHASE': 'purchase',
        'MEAL': 'meal',
        'ACCOMMODATION': 'accommodation',
        'MEDICAL': 'medical',
        'CASH_ADV': 'cash_adv',
        'ADVANCE': 'cash_adv'
    };

    function activateTab(tabId) {
        if (!tabToTypeMap[tabId]) {
            tabId = typeToTabMap[String(tabId).toUpperCase()] || 'mileage';
        }
        tabButtons.forEach(btn => {
            const active = btn.dataset.tabBtn === tabId;
            if (active) {
                btn.classList.add('bg-white', 'text-gray-900', 'shadow-sm', 'border-primary');
                btn.classList.remove('text-gray-500', 'border-transparent', 'hover:bg-gray-50', 'hover:text-gray-900');
            } else {
                btn.classList.add('text-gray-500', 'border-transparent', 'hover:bg-gray-50', 'hover:text-gray-900');
                btn.classList.remove('bg-white', 'text-gray-900', 'shadow-sm', 'border-primary');
            }
        });
        tabPanels.forEach(panel => {
            panel.classList.toggle('hidden', panel.dataset.tabPanel !== tabId);
        });

        if (claimTypeDropdown && tabToTypeMap[tabId]) {
            claimTypeDropdown.value = tabToTypeMap[tabId];
        }

        // Safe Google Maps handling on tab switch - isolated so tabs never fail
        if (tabId === 'mileage') {
            setTimeout(() => {
                try {
                    if (!_mileage.isInitialized) {
                        if (typeof window.initMileageMap === 'function') {
                            window.initMileageMap();
                        }
                    } else if (_mileage.map && typeof google !== 'undefined' && google.maps) {
                        google.maps.event.trigger(_mileage.map, 'resize');
                        if (_mileage.currentRoute) {
                            if (_mileage.currentRoute.viewport) {
                                _mileage.map.fitBounds(_mileage.currentRoute.viewport);
                            } else if (_mileage.currentRoute.bounds) {
                                _mileage.map.fitBounds(_mileage.currentRoute.bounds);
                            }
                        } else {
                            _mileage.map.setCenter({ lat: 3.1390, lng: 101.6869 });
                        }
                    }
                } catch (mapErr) {
                    console.error('[Google Maps] Error refreshing map on tab activation:', mapErr);
                }
            }, 80);
        }
    }

    window.activateClaimTab = activateTab;
    window.handleClaimTypeDropdownChange = function(claimTypeVal) {
        const targetTab = typeToTabMap[String(claimTypeVal || '').toUpperCase()] || 'mileage';
        activateTab(targetTab);
    };

    if (claimTypeDropdown) {
        claimTypeDropdown.addEventListener('change', (e) => {
            window.handleClaimTypeDropdownChange(e.target.value);
        });
    }

    tabButtons.forEach(btn => {
        btn.addEventListener('click', () => {
            try {
                activateTab(btn.dataset.tabBtn);
            } catch (err) {
                console.error('Error activating tab:', err);
            }
        });
    });

    const rawDefaultTab = document.body.dataset.activeTab || 'mileage';
    const resolvedTab = tabToTypeMap[rawDefaultTab] ? rawDefaultTab : (typeToTabMap[rawDefaultTab.toUpperCase()] || 'mileage');
    activateTab(resolvedTab);
}

// ─── 2. GOOGLE MAPS & MODERN ROUTES LIBRARY INITIALIZATION ────────────────────

/**
 * Global callback invoked when Google Maps JavaScript API has finished loading.
 * Asynchronously loads Maps, Routes, and Places libraries via importLibrary.
 */
window.initMileageMap = async function() {
    try {
        const mapEl = document.getElementById('mileageMap');
        const mileagePanel = document.getElementById('panel-mileage');

        if (!mapEl) {
            console.warn('[Google Maps] #mileageMap container not found in DOM.');
            return;
        }

        if (typeof google === 'undefined' || !google.maps) {
            console.warn('[Google Maps] google.maps API not yet available.');
            return;
        }

        // If mileage panel is hidden, postpone initialization until tab is active
        if (mileagePanel && mileagePanel.classList.contains('hidden')) {
            console.log('[Google Maps] Mileage panel hidden; deferring map init until tab clicked.');
            return;
        }

        // If already initialized, trigger resize
        if (_mileage.isInitialized && _mileage.map) {
            google.maps.event.trigger(_mileage.map, 'resize');
            return;
        }

        // Task 1: Modern Library Imports
        const { Place } = await google.maps.importLibrary("places");
        const { Route } = await google.maps.importLibrary("routes");
        const { Map } = await google.maps.importLibrary("maps");

        _mileage.Place = Place;
        _mileage.Route = Route;

        // Ensure Route has createPolyline available
        if (Route && Route.prototype && !Route.prototype.createPolyline) {
            Route.prototype.createPolyline = function(options) {
                const targetMap = (options && options.map) || map;
                if (typeof this.createPolylines === 'function') {
                    return this.createPolylines({
                        polylineOptions: {
                            map: targetMap,
                            strokeColor: (options && options.strokeColor) || '#b7131a',
                            strokeWeight: (options && options.strokeWeight) || 5
                        }
                    });
                }
                if (this.polyline && this.polyline.encodedPath && typeof google !== 'undefined' && google.maps && google.maps.geometry) {
                    const decoded = google.maps.geometry.encoding.decodePath(this.polyline.encodedPath);
                    return new google.maps.Polyline({
                        path: decoded,
                        map: targetMap,
                        strokeColor: (options && options.strokeColor) || '#b7131a',
                        strokeWeight: (options && options.strokeWeight) || 5
                    });
                }
            };
        }

        const defaultCoords = { lat: 3.1390, lng: 101.6869 };
        map = new Map(mapEl, {
            center: defaultCoords,
            zoom: 11,
            mapTypeControl: false,
            streetViewControl: false,
            fullscreenControl: true
        });
        _mileage.map = map;

        await initPlacesAutocomplete();
        _mileage.isInitialized = true;

        setTimeout(() => {
            if (_mileage.map && typeof google !== 'undefined' && google.maps) {
                google.maps.event.trigger(_mileage.map, 'resize');
                _mileage.map.setCenter(defaultCoords);
            }
        }, 150);

        if (originLatLng && destLatLng) {
            calculateModernRoute();
        }
    } catch (err) {
        console.error('[Google Maps] Failed to initialize Google Maps & Libraries:', err);
    }
};

// Also expose as function declaration for backward compatibility
function initMileageMap() {
    window.initMileageMap();
}

// ─── 3. PLACES API (NEW) WEB COMPONENTS ───────────────────────────────────────

/**
 * Initializes PlaceAutocompleteElement web components for Origin and Destination.
 * Restricts queries to Malaysia ("my") and attaches 'gmp-select' listeners.
 */
async function initPlacesAutocomplete() {
    try {
        if (_mileage.placeAutocompleteInitialized) return;

        const originContainer = document.getElementById('originContainer');
        const destContainer   = document.getElementById('destContainer');

        if (!originContainer || !destContainer) {
            return;
        }

        const { PlaceAutocompleteElement } = await google.maps.importLibrary("places");
        if (!PlaceAutocompleteElement) {
            console.warn('[Places (New)] PlaceAutocompleteElement web component not available.');
            return;
        }

        // Task 1 & 2: Instantiate/configure web component elements & set full-width + country restriction
        let originAutocomplete = document.getElementById('originAutocomplete');
        let destAutocomplete   = document.getElementById('destAutocomplete');

        if (!originAutocomplete) {
            originAutocomplete = new PlaceAutocompleteElement();
            originAutocomplete.id = 'originAutocomplete';
            originContainer.appendChild(originAutocomplete);
        }

        if (!destAutocomplete) {
            destAutocomplete = new PlaceAutocompleteElement();
            destAutocomplete.id = 'destAutocomplete';
            destContainer.appendChild(destAutocomplete);
        }

        bindPlaceInput(originAutocomplete, setOrigin);
        bindPlaceInput(destAutocomplete, setDestination);

        _mileage.PlaceAutocompleteElement = PlaceAutocompleteElement;
        _mileage.originAutocomplete = originAutocomplete;
        _mileage.destAutocomplete = destAutocomplete;
        _mileage.placeAutocompleteInitialized = true;
    } catch (err) {
        console.error('[Places (New)] Failed to initialize PlaceAutocompleteElement:', err);
    }
}

/** Full width, Malaysia only; onSelect gets the coordinates and the name of the chosen place. */
function bindPlaceInput(element, onSelect) {
    element.style.width = '100%';
    element.style.display = 'block';
    element.includedRegionCodes = ["my"];

    const pick = async (event) => {
        const place = event.place || (event.placePrediction && event.placePrediction.toPlace ? event.placePrediction.toPlace() : null);
        if (!place) return;
        await place.fetchFields({ fields: ['location', 'displayName', 'formattedAddress'] });
        onSelect({ lat: place.location.lat(), lng: place.location.lng() }, place.displayName || place.formattedAddress || '');
        calculateModernRoute();
    };
    // Which of the two fires depends on the version of the Google Maps API
    element.addEventListener('gmp-placeselect', pick);
    element.addEventListener('gmp-select', pick);
}

function setOrigin(at, name) {
    originLatLng = at;
    _mileage.originAddress = name;
}

function setDestination(at, name) {
    destLatLng = at;
    _mileage.destAddress = name;
}

// ─── 3B. STOPS OF A ONE-WAY TRIP (new, 28 Dec 2026) ───────────────────────────
// Point A and B are always there. "Add Stop" adds Point C, D, ... up to 10 points, on a one-way trip only.

const pointLetter = index => String.fromCharCode(65 + index);

/** The points of the trip in the order entered. A round trip has only A and B; its stops are kept but not used. */
function tripPoints() {
    const points = [
        { at: originLatLng, name: _mileage.originAddress },
        { at: destLatLng, name: _mileage.destAddress }
    ];
    return _mileage.tripType === 'ROUND_TRIP' ? points : points.concat(_mileage.stops);
}

function initStops() {
    const addBtn = document.getElementById('addStopBtn');
    if (addBtn) addBtn.addEventListener('click', addStop);
}

function addStop() {
    const container = document.getElementById('stopsContainer');
    if (!container || _mileage.tripType === 'ROUND_TRIP' || tripPoints().length >= MAX_TRIP_POINTS) return;
    if (!_mileage.PlaceAutocompleteElement) {
        setMileageStatus('error', 'Google Maps is still loading. Please try again in a moment.');
        return;
    }

    const stop = { at: null, name: '', row: document.createElement('div') };
    stop.row.className = 'stop-row flex flex-col gap-xs w-full';
    stop.row.innerHTML = `
        <div class="flex items-center justify-between">
            <span class="glosev-label"><span class="stop-label"></span> <span class="text-primary">*</span></span>
            <button type="button" class="stop-remove text-secondary hover:text-error transition-colors flex items-center gap-1 text-xs font-semibold">
                <span class="material-symbols-outlined text-[16px]">close</span> Remove
            </button>
        </div>`;
    const input = new _mileage.PlaceAutocompleteElement();
    stop.row.appendChild(input);
    bindPlaceInput(input, (at, name) => { stop.at = at; stop.name = name; });
    stop.row.querySelector('.stop-remove').addEventListener('click', () => {
        _mileage.stops.splice(_mileage.stops.indexOf(stop), 1);
        stop.row.remove();
        calculateModernRoute();
    });

    container.appendChild(stop.row);
    _mileage.stops.push(stop);
    calculateModernRoute(); // the old total no longer fits the trip
}

/** Labels, hidden fields and the "Add Stop" button follow the points and the trip type. */
function syncStops() {
    const points = tripPoints();
    const oneWay = _mileage.tripType !== 'ROUND_TRIP';
    const text = (id, value) => { const el = document.getElementById(id); if (el) el.textContent = value; };

    const section = document.getElementById('stopsSection');
    if (section) section.classList.toggle('hidden', !oneWay);
    text('destLabelText', points.length > 2 ? 'Stop (Point B)' : 'To (Point B)');
    _mileage.stops.forEach((stop, i) => {
        const last = i === _mileage.stops.length - 1;
        stop.row.querySelector('.stop-label').textContent = (last ? 'To' : 'Stop') + ' (Point ' + pointLetter(i + 2) + ')';
        stop.row.querySelector('.stop-remove').setAttribute('aria-label', 'Remove Point ' + pointLetter(i + 2));
    });

    const addBtn = document.getElementById('addStopBtn');
    if (addBtn) addBtn.disabled = points.length >= MAX_TRIP_POINTS;
    text('stopsHint', points.length >= MAX_TRIP_POINTS
        ? 'This trip has the maximum of ' + MAX_TRIP_POINTS + ' points.'
        : 'Points are visited in the order entered, up to ' + MAX_TRIP_POINTS + ' in total. One-way trips only.');

    const origin = document.getElementById('originInput');
    if (origin) origin.value = points[0].name || '';
    const destination = document.getElementById('destinationInput');
    if (destination) destination.value = points[points.length - 1].name || '';
}

/** The distance, amount and breakdown of the trip, on the page and in the fields that are sent. */
function setTripResult(km, amount, breakdown) {
    const distInput = document.getElementById('totalDistance');
    if (distInput) distInput.value = km;
    const amtInput = document.getElementById('claimAmount');
    if (amtInput) amtInput.value = amount;
    const tripBreakdownInput = document.getElementById('tripBreakdownInput');
    if (tripBreakdownInput) tripBreakdownInput.value = breakdown ? JSON.stringify(breakdown) : '';
    showLegs(breakdown && breakdown.points ? breakdown.legs : []);
}

/** One line per leg of a trip with stops. Place names come from Google: written as text, not as HTML. */
function showLegs(legs) {
    const box = document.getElementById('stopsBreakdown');
    const list = document.getElementById('stopsLegs');
    if (!box || !list) return;
    box.classList.toggle('hidden', legs.length === 0);
    list.innerHTML = '';
    legs.forEach((leg, i) => {
        const row = document.createElement('div');
        row.className = 'flex items-start justify-between gap-3 bg-white p-3 rounded-lg border border-slate-200';
        const route = document.createElement('span');
        route.className = 'min-w-0 break-words text-slate-600';
        route.textContent = pointLetter(i) + ' → ' + pointLetter(i + 1) + ': ' + leg.origin + ' → ' + leg.destination;
        const value = document.createElement('span');
        value.className = 'shrink-0 font-extrabold text-slate-900';
        value.textContent = 'RM ' + leg.amount + ' (' + leg.distanceKm + ' km)';
        row.append(route, value);
        list.appendChild(row);
    });
}

function mileageRemarks() {
    const names = tripPoints().map(point => (point.name || '').trim()).filter(Boolean);
    return _mileage.tripType === 'ROUND_TRIP' && names.length === 2
        ? `${names[0]} <-> ${names[1]} (Round Trip)`
        : names.join(' -> ');
}

/** The Clear button: no points, no stops, one-way, nothing calculated. */
function resetMileageTrip() {
    _mileage.ticket++; // a calculation that is still running no longer counts
    _mileage.calculating = false;
    setOrigin(null, '');
    setDestination(null, '');
    _mileage.stops.forEach(stop => stop.row.remove());
    _mileage.stops = [];
    // The Google inputs are not part of the form reset, so they are replaced by empty ones
    [['originContainer', 'originAutocomplete', setOrigin], ['destContainer', 'destAutocomplete', setDestination]].forEach(([box, id, onSelect]) => {
        const container = document.getElementById(box);
        if (!container || !_mileage.PlaceAutocompleteElement) return;
        const input = new _mileage.PlaceAutocompleteElement();
        input.id = id;
        container.replaceChildren(input);
        bindPlaceInput(input, onSelect);
    });
    if (window.currentRouteLine) window.currentRouteLine.setMap(null);
    setTripType('ONE_WAY');
    syncStops();
    setTripResult('0.00', '0.00', null);
    const status = document.getElementById('mileageStatus');
    if (status) status.classList.add('hidden');
    calculateGrandTotal();
}

// ─── 4. TRIP TYPE SELECTOR & ROUTE CALCULATION (ONE-WAY VS ROUND-TRIP) ────────

/**
 * Toggles between ONE_WAY and ROUND_TRIP mode.
 * Recomputes routes and dynamic reversals automatically.
 */
function setTripType(type) {
    if (type === _mileage.tripType) return; // the button calls this twice (onclick and listener): calculate once
    _mileage.tripType = type;
    syncStops();
    const oneWayBtn = document.getElementById('btn-one-way') || document.getElementById('tripTypeOneWayBtn') || document.getElementById('tripTypeOneWayLabel');
    const roundTripBtn = document.getElementById('btn-round-trip') || document.getElementById('tripTypeRoundBtn') || document.getElementById('tripTypeRoundLabel');
    const tripTypeInput = document.getElementById('trip-type-input');
    const tripTypeInputLegacy = document.getElementById('tripTypeInput');

    if (type === 'ROUND_TRIP') {
        // Update active button styles
        if (roundTripBtn) {
            roundTripBtn.classList.add('bg-blue-600', 'text-white', 'shadow-sm', 'font-bold');
            roundTripBtn.classList.remove('bg-gray-100', 'text-gray-700', 'font-medium', 'text-gray-600', 'hover:text-gray-900');
        }
        if (oneWayBtn) {
            oneWayBtn.classList.remove('bg-blue-600', 'text-white', 'shadow-sm', 'font-bold');
            oneWayBtn.classList.add('bg-gray-100', 'text-gray-700', 'font-medium');
        }
        if (tripTypeInput) tripTypeInput.value = 'ROUND_TRIP';
        if (tripTypeInputLegacy) tripTypeInputLegacy.value = 'ROUND_TRIP';
    } else {
        if (oneWayBtn) {
            oneWayBtn.classList.add('bg-blue-600', 'text-white', 'shadow-sm', 'font-bold');
            oneWayBtn.classList.remove('bg-gray-100', 'text-gray-700', 'font-medium', 'text-gray-600', 'hover:text-gray-900');
        }
        if (roundTripBtn) {
            roundTripBtn.classList.remove('bg-blue-600', 'text-white', 'shadow-sm', 'font-bold');
            roundTripBtn.classList.add('bg-gray-100', 'text-gray-700', 'font-medium');
        }
        if (tripTypeInput) tripTypeInput.value = 'ONE_WAY';
        if (tripTypeInputLegacy) tripTypeInputLegacy.value = 'ONE_WAY';

        const breakdownContainer = document.getElementById('roundTripBreakdown');
        if (breakdownContainer) breakdownContainer.classList.add('hidden');
    }

    // Re-trigger mileage calculation
    if (typeof calculateMileage === 'function') {
        calculateMileage();
    } else if (typeof calculateModernRoute === 'function') {
        calculateModernRoute();
    }
}
window.setTripType = setTripType;

/**
 * Computes a driving route between Origin and Destination coordinates via the
 * modern Routes API.
 * In ONE_WAY mode: Computes Point A -> Point B; with stops (new, 28 Dec 2026) Google returns every leg in the order
 * entered and each leg is rounded and paid on its own, as the server checks it.
 * In ROUND_TRIP mode: Computes Leg 1 (Point A -> Point B) and automatically swaps
 * destinations in background to compute Leg 2 (Point B -> Point A), sums distances and
 * amounts, displays breakdown, and stores JSON payload.
 */
async function calculateModernRoute() {
    syncStops();
    const points = tripPoints();
    const ticket = ++_mileage.ticket;
    const outdated = () => ticket !== _mileage.ticket;
    _mileage.calculating = false;

    const missing = points.findIndex(point => !point.at);
    if (missing !== -1) {
        if (points.length > 2) {
            setTripResult('0.00', '0.00', null);
            calculateGrandTotal();
            setMileageStatus('info', 'Please select Point ' + pointLetter(missing) + (missing > 1 ? ', or remove it.' : '.'));
        }
        return;
    }

    _mileage.calculating = true;
    const tripType = _mileage.tripType || 'ONE_WAY';

    try {
        const { Route } = await google.maps.importLibrary("routes");
        const { Polyline } = await google.maps.importLibrary("maps");
        if (outdated()) return;

        if (points.length > 2) {
            await calculateRouteWithStops(points, Route, Polyline, outdated);
            return;
        }

        setMileageStatus('loading', tripType === 'ROUND_TRIP' ? 'Computing round trip & reverse route...' : 'Calculating driving route...');

        // Leg 1: Point A -> Point B
        const requestLeg1 = {
            origin: originLatLng,
            destination: destLatLng,
            travelMode: 'DRIVING',
            fields: ['distanceMeters', 'path']
        };

        const resLeg1 = await Route.computeRoutes(requestLeg1);
        if (outdated()) return;

        if (resLeg1 && resLeg1.routes && resLeg1.routes.length > 0) {
            const leg1Route = resLeg1.routes[0];
            const leg1Km = parseFloat((leg1Route.distanceMeters / 1000).toFixed(2));
            const leg1RM = (leg1Km * MILEAGE_RATE).toFixed(2);

            if (tripType === 'ROUND_TRIP') {
                // Leg 2: Automatically reverse destinations in the background (Point B -> Point A)
                const requestLeg2 = {
                    origin: destLatLng,
                    destination: originLatLng,
                    travelMode: 'DRIVING',
                    fields: ['distanceMeters', 'path']
                };

                let leg2Km = leg1Km;
                let leg2RM = leg1RM;

                try {
                    const resLeg2 = await Route.computeRoutes(requestLeg2);
                    if (resLeg2 && resLeg2.routes && resLeg2.routes.length > 0) {
                        const leg2Route = resLeg2.routes[0];
                        leg2Km = parseFloat((leg2Route.distanceMeters / 1000).toFixed(2));
                        leg2RM = (leg2Km * MILEAGE_RATE).toFixed(2);
                    }
                } catch (revErr) {
                    console.warn('[Routes] Reverse route calculation fallback to symmetric distance:', revErr);
                }
                if (outdated()) return;

                const totalKm = (leg1Km + leg2Km).toFixed(2);
                const totalClaimAmount = (parseFloat(leg1RM) + parseFloat(leg2RM)).toFixed(2);


                // Update breakdown display
                const breakdownContainer = document.getElementById('roundTripBreakdown');
                if (breakdownContainer) breakdownContainer.classList.remove('hidden');

                const leg1Summary = document.getElementById('leg1Summary');
                if (leg1Summary) leg1Summary.textContent = 'RM ' + leg1RM + ' (' + leg1Km.toFixed(2) + ' km)';

                const leg2Summary = document.getElementById('leg2Summary');
                if (leg2Summary) leg2Summary.textContent = 'RM ' + leg2RM + ' (' + leg2Km.toFixed(2) + ' km)';

                const totalSummary = document.getElementById('roundTripTotalSummary');
                if (totalSummary) totalSummary.textContent = 'RM ' + totalClaimAmount + ' (' + totalKm + ' km)';

                // Form breakdown payload for DB persistence
                setTripResult(totalKm, totalClaimAmount, {
                    tripType: 'ROUND_TRIP',
                    leg1: {
                        origin: _mileage.originAddress,
                        destination: _mileage.destAddress,
                        distanceKm: leg1Km,
                        amount: leg1RM
                    },
                    leg2: {
                        origin: _mileage.destAddress,
                        destination: _mileage.originAddress,
                        distanceKm: leg2Km,
                        amount: leg2RM
                    },
                    totalKm: totalKm,
                    totalDistanceClaim: totalClaimAmount
                });


                setMileageStatus('success', 'Round Trip: Leg 1 (RM ' + leg1RM + ') + Leg 2 (RM ' + leg2RM + ') = RM ' + totalClaimAmount);
            } else {
                // ONE_WAY
                const totalKm = leg1Km.toFixed(2);
                const totalClaimAmount = leg1RM;

                const breakdownContainer = document.getElementById('roundTripBreakdown');
                if (breakdownContainer) breakdownContainer.classList.add('hidden');

                setTripResult(totalKm, totalClaimAmount, null);

                setMileageStatus('success', 'One-Way Route: ' + totalKm + ' km (RM ' + totalClaimAmount + ')');
            }

            // Clear previous polyline if it exists
            if (window.currentRouteLine) {
                window.currentRouteLine.setMap(null);
            }

            // Render primary path
            window.currentRouteLine = new Polyline({
                path: leg1Route.path, 
                map: map,
                strokeColor: '#b7131a', // Glosev Red
                strokeWeight: 5
            });

            // Append call to calculateGrandTotal()
            calculateGrandTotal();
        }
    } catch (error) {
        console.error("CRITICAL ROUTES API ERROR:", error);
        if (!outdated()) {
            if (points.length > 2) { // never leave the total of an earlier route behind
                setTripResult('0.00', '0.00', null);
                calculateGrandTotal();
            }
            setMileageStatus('error', 'Routing computation error: ' + error.message);
        }
    } finally {
        if (!outdated()) _mileage.calculating = false;
    }
}

/** One request for the whole trip: Google keeps the order entered and returns the distance of every leg. */
async function calculateRouteWithStops(points, Route, Polyline, outdated) {
    setMileageStatus('loading', 'Calculating the route through ' + points.length + ' points...');

    const result = await Route.computeRoutes({
        origin: points[0].at,
        destination: points[points.length - 1].at,
        intermediates: points.slice(1, -1).map(point => ({ location: point.at })),
        travelMode: 'DRIVING',
        fields: ['distanceMeters', 'path', 'legs']
    });
    if (outdated()) return;

    const route = result && result.routes && result.routes[0];
    if (!route || !route.legs || route.legs.length !== points.length - 1) {
        throw new Error('no driving route was found between these points');
    }

    // Whole numbers (hundredths of a km, sen), so the total is exactly the sum of the lines shown
    let totalKm = 0;
    let totalSen = 0;
    const legs = route.legs.map((leg, i) => {
        const km = Math.round(leg.distanceMeters / 10);
        const sen = Math.floor((km * 65 + 50) / 100); // RM 0.65 per km
        totalKm += km;
        totalSen += sen;
        return { origin: points[i].name, destination: points[i + 1].name, distanceKm: (km / 100).toFixed(2), amount: (sen / 100).toFixed(2) };
    });
    const km = (totalKm / 100).toFixed(2);
    const amount = (totalSen / 100).toFixed(2);

    setTripResult(km, amount, {
        tripType: 'ONE_WAY',
        points: points.map(point => ({ name: point.name, lat: point.at.lat, lng: point.at.lng })),
        legs: legs
    });
    setMileageStatus('success', 'One-Way Route, ' + points.length + ' points: ' + km + ' km (RM ' + amount + ')');

    if (window.currentRouteLine) window.currentRouteLine.setMap(null);
    window.currentRouteLine = new Polyline({ path: route.path, map: map, strokeColor: '#b7131a', strokeWeight: 5 });
    if (map && route.path && route.path.length) {
        const bounds = new google.maps.LatLngBounds();
        route.path.forEach(point => bounds.extend(point));
        map.fitBounds(bounds);
    }
    calculateGrandTotal();
}

window.calculateModernRoute = calculateModernRoute;
window.calculateMileage = calculateModernRoute;
const calculateAndDisplayRoute = calculateModernRoute;

/** Show a status message below the address fields */
function setMileageStatus(type, message) {
    const el = document.getElementById('mileageStatus');
    if (!el) return;
    el.className = 'flex items-center gap-xs text-body-md mt-xs ';
    const icons  = { loading: 'sync', success: 'check_circle', error: 'error' };
    const colors = { loading: 'text-secondary', success: 'text-tertiary', error: 'text-error' };
    el.className += colors[type] || 'text-secondary';
    el.innerHTML = `
        <span class="material-symbols-outlined text-[16px] ${type === 'loading' ? 'animate-spin' : ''}"
              style="${type !== 'loading' ? "font-variation-settings:'FILL' 1;" : ''}">${icons[type] || 'info'}</span>
        <span>${message}</span>`;
    el.classList.remove('hidden');
}

/** Update the distance read-only display field */
function setDistanceDisplay(km) {
    const distEl = document.getElementById('mileageKmDisplay');
    if (distEl) distEl.textContent = km != null ? km.toFixed(2) + ' km' : '0.00 km';
}

// ─── 5. ISOLATED GRAND TOTAL LOGIC ──────────────────────────────────────────

/**
 * Task 3: Isolated Grand Total Logic
 * Extracts the current Distance Claim value and adds all dynamic toll inputs.
 * Strictly avoids modifying the red Distance Claim input (#claimAmount).
 */
function calculateGrandTotal() {
    // 1. Extract the current Distance Claim value
    const distanceClaimEl = document.getElementById('claimAmount');
    const distanceClaim = distanceClaimEl ? (parseFloat(distanceClaimEl.value) || 0) : 0;

    // 2. Query all dynamic toll input fields and calculate the sum of all tolls
    let totalTolls = 0;
    const tollInputs = document.querySelectorAll('.toll-amount, .toll-amount-input');
    tollInputs.forEach(input => {
        const val = parseFloat(input.value);
        if (!isNaN(val) && val > 0) {
            totalTolls += val;
        }
    });

    // 3. Add the Distance Claim and Total Tolls together
    const grandTotal = distanceClaim + totalTolls;

    // 4. Update the dedicated Grand Total display element
    const grandTotalEl = document.getElementById('grandTotalAmount') || document.getElementById('mileageGrandTotal');
    if (grandTotalEl) {
        grandTotalEl.innerText = 'RM ' + grandTotal.toFixed(2);
    }

    // Update breakdown in footer
    const baseAmtFooterEl = document.getElementById('mileageBaseAmtFooter');
    if (baseAmtFooterEl) {
        baseAmtFooterEl.textContent = 'RM ' + distanceClaim.toFixed(2);
    }

    const tollTotalEl = document.getElementById('mileageTollTotal');
    if (tollTotalEl) {
        tollTotalEl.textContent = 'RM ' + totalTolls.toFixed(2);
    }

    // Synchronize hidden form submission values
    const hiddenAmt = document.getElementById('mileageHiddenAmount');
    if (hiddenAmt) {
        hiddenAmt.value = grandTotal.toFixed(2);
    }

    const hiddenRem = document.getElementById('mileageHiddenRemarks');
    if (hiddenRem) hiddenRem.value = mileageRemarks();
}

function updateMileageTotals() {
    calculateGrandTotal();
}

function refreshMileageTotals() {
    calculateGrandTotal();
}

// ─── 6. MILEAGE: DYNAMIC TOLL ROWS ───────────────────────────────────────────

function initTollRows() {
    const container = document.getElementById('tollContainer');
    const addBtn    = document.getElementById('addTollBtn');
    if (!container || !addBtn) return;

    // Bind calculateGrandTotal to any existing toll input fields
    container.querySelectorAll('.toll-amount, .toll-amount-input').forEach(input => {
        input.addEventListener('input', calculateGrandTotal);
    });

    addBtn.addEventListener('click', () => {
        const row = document.createElement('div');
        row.className = 'toll-row flex items-center gap-sm bg-surface-container-low p-sm rounded-lg border border-outline-variant animate-fadeIn';
        row.innerHTML = `
            <div class="relative flex-1">
                <span class="material-symbols-outlined absolute left-sm top-1/2 -translate-y-1/2 text-secondary text-[18px]">toll</span>
                <input type="text" name="tollName[]" placeholder="Toll Plaza Name (e.g. Damansara Toll)"
                       class="glosev-input pl-[38px] py-[8px] w-full text-body-md text-on-surface" />
            </div>
            <div class="relative w-40 shrink-0">
                <span class="absolute left-sm top-1/2 -translate-y-1/2 font-body-md text-secondary text-[13px] font-semibold">RM</span>
                <input type="number" min="0" step="0.10" placeholder="0.00" name="tollAmount[]"
                       class="toll-amount toll-amount-input glosev-input pl-9 pr-sm py-[8px] w-full text-body-md text-on-surface"
                       oninput="calculateGrandTotal()" />
            </div>
            <button type="button" onclick="removeTollRow(this)"
                    class="shrink-0 p-xs text-secondary hover:text-error hover:bg-error-container rounded-lg transition-colors"
                    aria-label="Remove toll row">
                <span class="material-symbols-outlined text-[20px]">delete</span>
            </button>`;
        container.appendChild(row);

        // Task 4: Bind calculateGrandTotal to the input event of every toll amount field
        const tollInput = row.querySelector('.toll-amount, .toll-amount-input');
        if (tollInput) {
            tollInput.addEventListener('input', calculateGrandTotal);
            tollInput.focus();
        }
        calculateGrandTotal();
    });
}

function removeTollRow(btn) {
    btn.closest('.toll-row').remove();
    calculateGrandTotal();
}

window.calculateGrandTotal = calculateGrandTotal;
window.removeTollRow = removeTollRow;
window.refreshMileageTotals = calculateGrandTotal;

// ─── 7. ADDRESS INPUT — LISTENERS ─────────────────────────────────────────────

function initAddressListeners() {
    const fromInput = document.getElementById('originInput') || document.getElementById('mileageFrom');
    const toInput   = document.getElementById('destinationInput') || document.getElementById('mileageTo');

    if (fromInput) {
        fromInput.addEventListener('blur', () => {
            if (fromInput.value.trim() && toInput && toInput.value.trim()) {
                calculateAndDisplayRoute();
            }
        });
    }
    if (toInput) {
        toInput.addEventListener('blur', () => {
            if (toInput.value.trim() && fromInput && fromInput.value.trim()) {
                calculateAndDisplayRoute();
            }
        });
    }

    // Ensure remarks strictly captures "Origin Name -> Destination Name" upon submission
    const mileageForm = document.querySelector('#panel-mileage form');
    if (mileageForm) {
        mileageForm.addEventListener('submit', (e) => {
            // With stops the breakdown must belong to the points shown (new, 28 Dec 2026)
            const withStops = tripPoints().length > 2;
            if (_mileage.calculating || (withStops && !document.getElementById('tripBreakdownInput').value)) {
                e.preventDefault();
                alert(_mileage.calculating
                    ? 'The route is still being calculated. Please wait a moment and submit again.'
                    : 'Please select every point of the trip, or remove the stops you do not need.');
                return;
            }
            const hiddenRem = document.getElementById('mileageHiddenRemarks');
            if (hiddenRem) hiddenRem.value = mileageRemarks();
        });
        // After the browser has emptied the normal fields
        mileageForm.addEventListener('reset', () => setTimeout(resetMileageTrip, 0));
    }
}

// ─── 9. PURCHASE: DYNAMIC ITEM ROWS & "OTHERS" REVEAL ────────────────────────

// Single source of truth for Purchase item categories. Every row (first and added)
// is built from this list; the option value is saved as-is to claim_items.item_category.
const PURCHASE_CATEGORIES = ['Office (Pantry)', 'Office (Stationery)', 'Others'];

function buildPurchaseCategoryOptions() {
    return PURCHASE_CATEGORIES
        .map(cat => '<option value="' + cat + '">' + cat + '</option>')
        .join('');
}

function initPurchasePanel() {
    const addItemBtn = document.getElementById('addPurchaseItemBtn');
    const container  = document.getElementById('purchaseItemsContainer');
    if (!addItemBtn || !container) return;

    // The default first row is built here too, so it can never drift from added rows
    if (!container.querySelector('.purchase-item')) {
        container.appendChild(buildPurchaseItemRow());
    }

    addItemBtn.addEventListener('click', () => {
        container.appendChild(buildPurchaseItemRow());
        updatePurchaseTotal();
    });

    updatePurchaseTotal();
}

function buildPurchaseItemRow() {
    const row = document.createElement('div');
    row.className = 'purchase-item grid grid-cols-12 gap-sm items-center bg-surface p-sm rounded-lg border border-outline-variant';
    row.innerHTML = `
        <div class="col-span-3">
            <select name="itemCategory[]" class="glosev-input py-[8px] purchase-category-select" onchange="handleCategoryChange(this)">
                ${buildPurchaseCategoryOptions()}
            </select>
        </div>
        <div class="col-span-5 flex flex-col gap-xs">
            <input type="text" name="itemDescription[]" placeholder="Description"
                   class="glosev-input py-[8px] purchase-desc-input" required />
            <input type="text" placeholder="Please specify..."
                   class="glosev-input py-[8px] purchase-others-input hidden" />
        </div>
        <div class="col-span-3 relative">
            <span class="absolute left-sm top-1/2 -translate-y-1/2 font-body-md text-secondary text-[13px] font-semibold">RM</span>
            <input type="number" name="itemAmount[]" min="0" step="0.01" placeholder="0.00"
                   class="glosev-input pl-9 py-[8px] purchase-amount-input w-full"
                   oninput="updatePurchaseTotal()" required />
        </div>
        <div class="col-span-1 flex justify-center">
            <button type="button" onclick="removePurchaseItem(this)"
                    class="p-xs text-secondary hover:text-error hover:bg-error-container rounded-lg transition-colors"
                    aria-label="Remove item">
                <span class="material-symbols-outlined text-[20px]">delete</span>
            </button>
        </div>`;
    return row;
}

function handleCategoryChange(select) {
    const item         = select.closest('.purchase-item');
    const othersInput  = item ? item.querySelector('.purchase-others-input') : null;
    if (othersInput) {
        const isOthers = select.value === 'Others';
        othersInput.classList.toggle('hidden', !isOthers);
        othersInput.required = isOthers;
    }
}

function removePurchaseItem(btn) {
    btn.closest('.purchase-item').remove();
    updatePurchaseTotal();
}

function updatePurchaseTotal() {
    let total = 0;
    document.querySelectorAll('.purchase-amount-input').forEach(input => {
        const val = parseFloat(input.value);
        if (!isNaN(val) && val > 0) total += val;
    });
    const grandTotalEl = document.getElementById('purchaseGrandTotal');
    const subtotalEl   = document.getElementById('purchaseSubtotal');
    const hiddenAmt    = document.getElementById('purchaseHiddenAmount');

    if (grandTotalEl) grandTotalEl.textContent = 'RM ' + total.toFixed(2);
    if (subtotalEl)   subtotalEl.textContent   = 'RM ' + total.toFixed(2);
    if (hiddenAmt)    hiddenAmt.value          = total.toFixed(2);
}

// ─── 10. CLAIM HISTORY: LIVE STATUS FILTER ────────────────────────────────────

function initHistoryFilter() {
    const filter = document.getElementById('claimStatusFilter');
    if (!filter) return;
    filter.addEventListener('change', function () {
        const val = this.value.toLowerCase();
        document.querySelectorAll('.claim-history-row').forEach(row => {
            const status = (row.dataset.status || '').toLowerCase();
            row.style.display = (val === 'all' || status === val) ? '' : 'none';
        });
    });
}

// ─── 11. UPLOAD ZONE DRAG-AND-DROP ───────────────────────────────────────────

function initUploadZones() {
    document.querySelectorAll('.claim-upload-zone').forEach(zone => {
        const input = zone.querySelector('input[type="file"]');

        // Prevent the click from bubbling when clicking the input directly
        zone.addEventListener('click', e => {
            if (e.target !== input) input && input.click();
        });

        zone.addEventListener('dragover',  e => { e.preventDefault(); zone.classList.add('drag-over'); });
        zone.addEventListener('dragleave', () => zone.classList.remove('drag-over'));
        zone.addEventListener('drop', e => {
            e.preventDefault();
            zone.classList.remove('drag-over');
            if (input && e.dataTransfer.files.length) {
                // FileList is read-only; use DataTransfer workaround
                const dt = new DataTransfer();
                dt.items.add(e.dataTransfer.files[0]);
                input.files = dt.files;
                updateUploadLabel(zone, e.dataTransfer.files[0].name);
            }
        });

        if (input) {
            input.addEventListener('change', () => {
                if (input.files.length) {
                    updateUploadLabel(zone, input.files[0].name);
                    showReceiptError(zone, false);
                }
            });
            // The file box is hidden, so the browser blocks the form without saying why (B97).
            input.addEventListener('invalid', () => {
                showReceiptError(zone, true);
                zone.scrollIntoView({ behavior: 'smooth', block: 'center' });
            });
        }
    });
}

function showReceiptError(zone, show) {
    let msg = zone.parentElement.querySelector('.upload-zone-error');
    if (!msg && show) {
        msg = document.createElement('p');
        msg.className = 'upload-zone-error text-error font-semibold text-[13px] mt-xs';
        msg.setAttribute('role', 'alert');
        msg.textContent = 'A receipt is required for this type of claim. Please attach a PDF, PNG, or JPG file.';
        zone.insertAdjacentElement('afterend', msg);
    }
    if (msg) msg.classList.toggle('hidden', !show);
    zone.style.borderColor = show ? '#b7131a' : '';
}

function updateUploadLabel(zone, filename) {
    const label = zone.querySelector('.upload-zone-label');
    const icon  = zone.querySelector('.upload-zone-icon');
    if (label) {
        label.textContent = filename;
        label.classList.add('text-on-surface', 'font-semibold');
        label.classList.remove('text-secondary');
    }
    if (icon) {
        icon.textContent = 'check_circle';
        icon.style.color = '#006578';
    }
}

// ─── TOAST AUTO-DISMISS ───────────────────────────────────────────────────────

function initToastDismiss() {
    const toast = document.getElementById('claimToast');
    if (toast) setTimeout(() => toast.classList.add('toast-hidden'), 5000);
}

// ─── 12. CLIENT-SIDE 3-MONTH DATE LOCK & CASH ADVANCE FUTURE DATE LOCK ────────

function initDatePickerLimits() {
    const now = new Date();
    const pad = n => String(n).padStart(2, '0');
    const maxDateStr = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;

    const threeMonthsAgo = new Date(now.getFullYear(), now.getMonth() - 3, now.getDate());
    const minDateStr = `${threeMonthsAgo.getFullYear()}-${pad(threeMonthsAgo.getMonth() + 1)}-${pad(threeMonthsAgo.getDate())}`;

    const tomorrow = new Date(now.getFullYear(), now.getMonth(), now.getDate() + 1);
    const tomorrowStr = `${tomorrow.getFullYear()}-${pad(tomorrow.getMonth() + 1)}-${pad(tomorrow.getDate())}`;

    document.querySelectorAll('input[type="date"]').forEach(input => {
        if (input.id === 'cashProposedDate' || input.name === 'proposedDate') {
            input.setAttribute('min', tomorrowStr);
            input.removeAttribute('max');
        } else {
            input.setAttribute('min', minDateStr);
            input.setAttribute('max', maxDateStr);
        }
    });

    const cashForm = document.getElementById('cashAdvanceForm') || document.querySelector('#panel-cash_adv form');
    if (cashForm) {
        cashForm.addEventListener('submit', (e) => {
            const propInput = document.getElementById('cashProposedDate');
            if (propInput) {
                if (!propInput.value) {
                    e.preventDefault();
                    alert('Proposed Date of Use is required for Cash Advance requests.');
                    return;
                }
                if (propInput.value <= maxDateStr) {
                    e.preventDefault();
                    alert('Proposed Date of Use must be in the future.');
                }
            }
        });
    }
}
window.initDatePickerLimits = initDatePickerLimits;

/** New (28 Dec 2026): the receipt deadline shown under the purpose and the date of use. */
function initAdvanceDeadline() {
    const form = document.getElementById('cashAdvanceForm');
    const hint = document.getElementById('cashDeadlineHint');
    if (!form || !hint) return;
    const show = () => {
        const choice = form.querySelector('input[name="advancePurpose"]:checked');
        const use = document.getElementById('cashProposedDate').value;
        if (!choice) {
            hint.textContent = 'Choose what the advance is for to see when the receipt is due.';
            return;
        }
        let text = 'Receipt due within ' + choice.dataset.period + ' after the date of use';
        if (use) {
            const [y, m, d] = use.split('-').map(Number);
            const due = new Date(y, m - 1, d + Number(choice.dataset.days));
            text += ': by ' + due.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
        }
        hint.textContent = text + '.';
    };
    form.addEventListener('change', show);
    form.addEventListener('reset', () => setTimeout(show, 0));
    show();
}

// ─── BOOT ─────────────────────────────────────────────────────────────────────

document.addEventListener('DOMContentLoaded', () => {
    // 1. Isolate tab switching - MUST NOT fail if Google Maps fails
    try {
        initTabs();
    } catch (err) {
        console.error('Failed to initialize tabs:', err);
    }

    // 2. Enforce 3-Month Past Date Lock on all date inputs
    try {
        initDatePickerLimits();
    } catch (err) {
        console.error('Failed to initialize date picker limits:', err);
    }

    // 3. Initialize Google Maps if already loaded by browser
    try {
        if (typeof google !== 'undefined' && google.maps && typeof window.initMileageMap === 'function') {
            window.initMileageMap();
        }
    } catch (err) {
        console.error('Failed to initialize mileage map on DOM load:', err);
    }

    // 4. Isolated module initializations
    try { initTripTypeListeners(); } catch (err) { console.error('Error in initTripTypeListeners:', err); }
    try { initStops(); syncStops(); } catch (err) { console.error('Error in initStops:', err); }
    try { initAddressListeners(); } catch (err) { console.error('Error in initAddressListeners:', err); }
    try { initAdvanceDeadline(); }  catch (err) { console.error('Error in initAdvanceDeadline:', err); }
    try { initTollRows(); }         catch (err) { console.error('Error in initTollRows:', err); }
    try { initPurchasePanel(); }    catch (err) { console.error('Error in initPurchasePanel:', err); }
    try { initHistoryFilter(); }    catch (err) { console.error('Error in initHistoryFilter:', err); }
    try { initUploadZones(); }      catch (err) { console.error('Error in initUploadZones:', err); }
    try { initToastDismiss(); }     catch (err) { console.error('Error in initToastDismiss:', err); }
});

function initTripTypeListeners() {
    const btnOneWay = document.getElementById('btn-one-way');
    const btnRoundTrip = document.getElementById('btn-round-trip');
    if (btnOneWay) {
        btnOneWay.addEventListener('click', (e) => {
            e.preventDefault();
            setTripType('ONE_WAY');
        });
    }
    if (btnRoundTrip) {
        btnRoundTrip.addEventListener('click', (e) => {
            e.preventDefault();
            setTripType('ROUND_TRIP');
        });
    }

    const radioOneWay = document.getElementById('tripTypeOneWayRadio');
    const radioRound  = document.getElementById('tripTypeRoundRadio');
    if (radioOneWay) {
        radioOneWay.addEventListener('change', () => setTripType('ONE_WAY'));
    }
    if (radioRound) {
        radioRound.addEventListener('change', () => setTripType('ROUND_TRIP'));
    }

    const oneWayLabel = document.getElementById('tripTypeOneWayLabel') || document.getElementById('tripTypeOneWayBtn');
    const roundLabel  = document.getElementById('tripTypeRoundLabel') || document.getElementById('tripTypeRoundBtn');
    if (oneWayLabel) {
        oneWayLabel.addEventListener('click', () => setTripType('ONE_WAY'));
    }
    if (roundLabel) {
        roundLabel.addEventListener('click', () => setTripType('ROUND_TRIP'));
    }
}
window.initTripTypeListeners = initTripTypeListeners;
