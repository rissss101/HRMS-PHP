/**
 * Glosev HRMS - Shared "View Details" modal
 *
 * One modal for every View Details button in the system. The shell and the class
 * strings below were extracted, unchanged, from the View Details modal on the
 * Approval page (supervisor_approvals.jsp), which is the visual reference:
 *   overlay -> dialog (max-w-lg) -> header (title [+ status chip] + close)
 *           -> scrollable body (max-h-[75vh]) -> footer (Close)
 *
 * Usage (page JS):
 *   GlosevModal.open({
 *       title:  'Purchase Claim Details',
 *       badge:  GlosevModal.claimStatus('COMPLETED'),   // optional status chip in the header
 *       body:   GlosevModal.claimBody({...}),           // or any HTML built from GlosevModal.h
 *       onOpen: function (bodyEl) {},                   // optional
 *       onClose: function () {}                         // optional
 *   });
 *
 * Needs the Tailwind theme from tailwind-config.js and assets/css/details-modal.css.
 */
(function (root) {
    'use strict';

    var MODAL_ID = 'glosevDetailsModal';

    // ── Class strings (Approval page View Details modal) ────────────────────────
    var K = {
        overlay:   'fixed inset-0 z-50 hidden items-center justify-center bg-black/50 backdrop-blur-sm transition-opacity',
        dialog:    'bg-surface rounded-2xl shadow-xl w-full max-w-lg mx-4 overflow-hidden flex flex-col',
        header:    'flex justify-between items-center px-lg py-md border-b border-outline-variant bg-surface-container-lowest',
        title:     'font-headline-sm text-headline-sm text-on-surface',
        titleWrap: 'flex items-center gap-sm min-w-0 flex-wrap',
        closeIcon: 'text-secondary hover:text-on-surface transition-colors appearance-none',
        body:      'max-h-[75vh] overflow-y-auto overflow-x-hidden p-4 flex flex-col gap-md',
        footer:    'px-lg py-md border-t border-outline-variant bg-surface-container-lowest flex justify-end',
        button:    'gdm-btn appearance-none',

        label:     'font-label-sm text-label-sm text-secondary uppercase tracking-wider mb-xs',
        labelTight:'font-label-sm text-label-sm text-secondary uppercase tracking-wider mb-1',
        value:     'font-body-md text-body-md text-on-surface',
        name:      'font-body-lg text-body-lg text-on-surface font-semibold',
        grid2:     'grid grid-cols-2 gap-md',
        remarks:   'font-body-md text-body-md text-on-surface bg-surface-container-lowest p-sm rounded-lg border border-outline-variant break-words',
        section:   'flex flex-col gap-xs mt-xs',
        card:      'bg-gray-50 p-2.5 rounded-lg border border-gray-200 text-sm',
        total:     'bg-primary/5 p-3 rounded-lg border border-primary/20 flex justify-between items-center mt-3',
        receiptBtn:'gdm-btn appearance-none inline-flex items-center gap-xs no-underline',
        attachLink:'inline-flex items-center gap-xs text-primary font-medium hover:underline text-body-md',
        warning:   'bg-amber-50 text-amber-800 border border-amber-300 text-xs px-2.5 py-1 rounded-md flex items-center gap-1.5',
        notice:    'bg-amber-50 text-amber-800 border-l-4 border-amber-400 p-2 text-xs rounded',
        blocked:   'bg-red-50 text-red-800 border-l-4 border-red-500 p-3 text-xs rounded'
    };

    // ── Small helpers ───────────────────────────────────────────────────────────
    function esc(v) {
        if (v === null || v === undefined) return '';
        return String(v)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function has(v) {
        return v !== null && v !== undefined && String(v).trim() !== '' &&
               String(v) !== 'null' && String(v) !== 'undefined';
    }

    function money(n) {
        return 'RM ' + (parseFloat(n) || 0).toFixed(2);
    }

    function icon(name, size) {
        return '<span class="material-symbols-outlined text-[' + (size || 18) + 'px]">' + name + '</span>';
    }

    // ── Status chips (same pills as the history tables) ─────────────────────────
    var TONES = {
        amber:   ['bg-amber-50 text-amber-700 border-amber-200',       'bg-amber-500'],
        emerald: ['bg-emerald-50 text-emerald-700 border-emerald-200', 'bg-emerald-500'],
        red:     ['bg-red-50 text-red-700 border-red-200',             'bg-red-500'],
        blue:    ['bg-blue-50 text-blue-700 border-blue-200',          'bg-blue-500'],
        indigo:  ['bg-indigo-50 text-indigo-700 border-indigo-200',    'bg-indigo-500'],
        orange:  ['bg-orange-50 text-orange-700 border-orange-200',    'bg-orange-500'],
        purple:  ['bg-purple-50 text-purple-700 border-purple-200',    'bg-purple-500'],
        slate:   ['bg-slate-100 text-slate-600 border-slate-300',      'bg-slate-400'],
        gray:    ['bg-gray-100 text-gray-800 border-gray-200',         'bg-gray-500']
    };

    function chip(badge) {
        var t = TONES[badge.tone] || TONES.amber;
        return '<span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border ' + t[0] + '">' +
                   '<span class="w-1.5 h-1.5 rounded-full ' + t[1] + '"></span>' + esc(badge.label) +
               '</span>';
    }

    // Claim status: key = claims.status in lower case (PENDING_SV is shown as "pending")
    var CLAIM_STATUS = {
        pending:              { label: 'Pending',              tone: 'amber' },
        pending_verification: { label: 'Pending Verification', tone: 'blue' },
        incomplete:           { label: 'Incomplete',           tone: 'red' },
        approved:             { label: 'Approved',             tone: 'emerald' },
        awaiting_payout:      { label: 'Awaiting Payout',      tone: 'indigo' },
        completed:            { label: 'Paid / Completed',     tone: 'emerald' },
        rejected:             { label: 'Rejected',             tone: 'red' },
        blocked:              { label: 'Payment Blocked',      tone: 'red' },
        expired:              { label: 'Expired',              tone: 'slate' }
    };

    function claimStatus(raw) {
        var key = String(raw || 'pending').toLowerCase();
        if (key === 'pending_sv') key = 'pending';
        return CLAIM_STATUS[key] || CLAIM_STATUS.pending;
    }

    var LEAVE_STATUS = {
        APPROVED:             { label: 'Approved',               tone: 'emerald' },
        REJECTED:             { label: 'Rejected',               tone: 'red' },
        INCOMPLETE:           { label: 'Incomplete (MC)',        tone: 'red' },
        PENDING_VERIFICATION: { label: 'Pending Verification',   tone: 'blue' },
        PENDING_CANCELLATION: { label: 'Cancellation Requested', tone: 'orange' },
        AUTO_CONVERTED:       { label: 'Auto Converted',         tone: 'purple' },
        COMPLETED:            { label: 'Completed',              tone: 'gray' },
        EXPIRED:              { label: 'Expired',                tone: 'slate' },
        CANCELLED:            { label: 'Cancelled',              tone: 'slate' }  // new, 29 Dec 2026 (B6)
    };

    function leaveStatus(raw) {
        return LEAVE_STATUS[String(raw || '').toUpperCase()] || { label: 'Pending', tone: 'amber' };
    }

    var ACTIVITY_STATUS = {
        APPROVED: { label: 'Approved', tone: 'emerald' },
        REJECTED: { label: 'Rejected', tone: 'red' },
        EXPIRED:  { label: 'Expired',  tone: 'slate' },
        COMPLETED:{ label: 'Completed',tone: 'gray' }
    };

    function activityStatus(raw) {
        return ACTIVITY_STATUS[String(raw || '').toUpperCase()] || { label: 'Pending', tone: 'amber' };
    }

    // ── Body building blocks (all text arguments are escaped here) ──────────────
    var h = {
        esc: esc, has: has, money: money,

        /** label + single value */
        field: function (label, text, o) {
            o = o || {};
            var cls = K.value + (o.bold ? ' font-semibold' : '') + (o.primary ? ' text-primary' : '');
            return '<div><p class="' + K.label + '">' + esc(label) + '</p><p class="' + cls + '">' + esc(text) + '</p></div>';
        },
        /** two fields side by side */
        pair: function (a, b) {
            return '<div class="' + K.grid2 + '">' + a + b + '</div>';
        },
        /** remarks-style bordered text block */
        remarks: function (label, text, emptyText) {
            return '<div><p class="' + K.label + '">' + esc(label) + '</p>' +
                   '<p class="' + K.remarks + '">' + esc(has(text) ? text : (emptyText || 'No remarks provided.')) + '</p></div>';
        },
        /** amber "amended by admin" notice */
        notice: function (innerHtml) {
            return '<div class="' + K.notice + '">' + innerHtml + '</div>';
        },
        /** one amber conflict warning line */
        warning: function (text, small) {
            return '<div class="' + K.warning + (small ? ' font-normal' : '') + '">' +
                   '<span class="material-symbols-outlined text-amber-600 text-[' + (small ? 14 : 15) + 'px] shrink-0" style="font-variation-settings:\'FILL\' 1;">warning</span>' +
                   '<span>' + esc(text) + '</span></div>';
        },
        /** employee name (+ optional sub line and conflict warnings) */
        employee: function (name, sub, conflicts, smallWarn) {
            var html = '<div><p class="' + K.label + '">Employee Name</p><p class="' + K.name + '">' + esc(name) + '</p>';
            if (has(sub)) html += '<p class="text-xs text-secondary">' + esc(sub) + '</p>';
            if (conflicts && conflicts.length) {
                html += '<div class="mt-2 space-y-1">';
                conflicts.forEach(function (c) { html += h.warning(c, smallWarn); });
                html += '</div>';
            }
            return html + '</div>';
        },
        /** titled group, e.g. Claim Items / Mileage Verification */
        section: function (label, inner) {
            return '<div class="' + K.section + '"><p class="' + K.labelTight + '">' + esc(label) + '</p>' + inner + '</div>';
        },
        /** grey card; `parts` is {title, text, amount, footer} */
        itemCard: function (p) {
            var html = '<div class="' + K.card + '"><div class="flex justify-between items-start gap-2">' +
                       '<div class="min-w-0 break-words">' +
                           '<span class="text-xs font-semibold text-gray-500 uppercase block mb-1">' + p.title + '</span>' +
                           '<span class="text-gray-700 font-medium block break-words">' + esc(p.text) + '</span>' +
                       '</div>' +
                       '<span class="font-bold text-gray-900 shrink-0">' + money(p.amount) + '</span></div>';
            if (p.footer) html += '<div class="mt-2 pt-2 border-t border-gray-200 text-xs text-gray-500">' + p.footer + '</div>';
            return html + '</div>';
        },
        /** name + amount row (toll expenses) */
        lineCard: function (name, amount) {
            return '<div class="' + K.card + ' flex justify-between items-center">' +
                   '<span class="text-gray-700 font-medium">' + esc(name) + '</span>' +
                   '<span class="font-bold text-gray-900">' + money(amount) + '</span></div>';
        },
        emptyCard: function (text, amountText) {
            return '<div class="' + K.card + ' flex justify-between items-center">' +
                   '<span class="text-gray-500 italic">' + esc(text) + '</span>' +
                   (amountText ? '<span class="font-semibold text-gray-500">' + esc(amountText) + '</span>' : '') + '</div>';
        },
        total: function (label, valueText) {
            return '<div class="' + K.total + '"><span class="text-sm font-bold text-on-surface">' + esc(label) + '</span>' +
                   '<span class="text-base font-bold text-primary">' + esc(valueText) + '</span></div>';
        },
        /** the single receipt button for a whole claim */
        receiptButton: function (href, text) {
            return '<a href="' + esc(href) + '" target="_blank" class="' + K.receiptBtn + '">' +
                   icon('receipt_long', 18) + ' ' + esc(text || 'View Receipt') + '</a>';
        },
        /** labelled attachment link */
        attachment: function (label, href, text) {
            return '<div class="mt-xs"><p class="' + K.label + '">' + esc(label) + '</p>' +
                   '<a href="' + esc(href) + '" target="_blank" class="' + K.attachLink + '">' +
                   icon('open_in_new', 18) + ' ' + esc(text || 'View Document') + '</a></div>';
        }
    };

    // ── Shared claim body (Purchase, Mileage, Cash Advance, Accommodation, Medical...) ──

    function purchaseSection(d) {
        var items = d.items || [];
        var cards = '';
        if (!items.length) {
            cards += h.emptyCard('No line items recorded for this claim');
        }
        // Each item shows category, description, date and amount - and no receipt link
        items.forEach(function (it, i) {
            cards += h.itemCard({
                title: 'Item ' + (i + 1) + ' &middot; ' + esc(it.category),
                text: has(it.description) ? it.description : '—',
                amount: it.amount,
                footer: '<span>Date: ' + esc(has(d.date) ? d.date : 'N/A') + '</span>'
            });
        });
        var itemsTotal = items.reduce(function (s, it) { return s + (parseFloat(it.amount) || 0); }, 0);
        var inner = '<div class="space-y-2">' + cards +
                    h.total('Grand Total (All Items)', money(items.length ? itemsTotal : d.amount)) + '</div>';
        // One receipt file covers every item in the claim
        inner += '<div class="mt-3">' +
                 (has(d.receipt)
                     ? h.receiptButton((d.uploadsBase || '') + encodeURI(String(d.receipt).trim()), 'View Receipt')
                     : '<span class="text-xs text-gray-500 italic">No receipt attached</span>') +
                 '</div>';
        return h.section('Claim Items', inner);
    }

    /** New (28 Dec 2026): the points and legs of a one-way trip with stops; null for every other trip. */
    function tripStops(tripBreakdown) {
        if (!has(tripBreakdown)) return null;
        try {
            var b = JSON.parse(tripBreakdown);
            return b && Array.isArray(b.points) && Array.isArray(b.legs) && b.points.length > 2 ? b : null;
        } catch (e) { return null; }
    }

    function pointName(i) { return String.fromCharCode(65 + i); }

    function mileageSection(d) {
        var isRT = d.tripType === 'ROUND_TRIP';
        var stops = isRT ? null : tripStops(d.tripBreakdown);
        var tolls = d.tolls || [];
        var distanceCell = (isRT
            ? '<div class="flex items-center gap-2"><span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-indigo-100 text-indigo-800">Round Trip</span>' +
              '<span class="text-base font-bold text-red-600">' + esc(has(d.distance) ? d.distance : '0') + ' KM</span></div>'
            : '<span class="text-base font-bold text-red-600">' + esc(has(d.distance) ? d.distance : '0') + ' KM</span>');

        var html = '<div class="grid grid-cols-1 md:grid-cols-2 gap-4 bg-gray-50 p-3 rounded-lg border border-gray-200">' +
            '<div class="break-words"><span class="text-xs font-semibold text-gray-500 uppercase block mb-1">Origin (Point A)</span>' +
                '<span class="origin-text-class text-sm font-semibold text-gray-900 block break-words">' + esc(d.origin) + '</span></div>' +
            '<div class="break-words"><span class="text-xs font-semibold text-gray-500 uppercase block mb-1">Destination (Point ' + (stops ? pointName(stops.points.length - 1) : 'B') + ')</span>' +
                '<span class="dest-text-class text-sm font-semibold text-gray-900 block break-words">' + esc(d.destination) + '</span></div>' +
            '<div class="col-span-1 md:col-span-2 pt-2 border-t border-gray-200 flex justify-between items-center">' +
                '<span class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Calculated Distance</span>' + distanceCell +
            '</div></div>';

        // One-way trip with stops: every point, with the distance and fare of each leg
        if (stops) {
            html += '<div class="trip-legs ' + K.card + '"><span class="text-xs font-semibold text-gray-500 uppercase block mb-2">' +
                    stops.points.length + ' Points, ' + stops.legs.length + ' Legs</span><div class="space-y-2">' +
                stops.legs.map(function (l, i) {
                    return '<div class="flex justify-between items-start gap-3"><span class="min-w-0 break-words text-gray-800"><strong>' +
                        pointName(i) + ' &rarr; ' + pointName(i + 1) + '</strong> &nbsp;' + esc(l.origin) + ' &rarr; ' + esc(l.destination) + '</span>' +
                        '<span class="shrink-0 text-right font-bold text-gray-900">' + esc(l.distanceKm) + ' km' +
                        '<span class="block text-xs font-normal text-gray-500">' + money(l.amount) + '</span></span></div>';
                }).join('') + '</div></div>';
        }

        // Round trip: the two legs, when the breakdown is stored
        if (isRT && has(d.tripBreakdown)) {
            try {
                var b = JSON.parse(d.tripBreakdown);
                var leg = function (l) { return money(l ? l.amount : 0) + ' (' + esc(l ? (l.distanceKm || l.distance_km || '0') : '0') + ' km)'; };
                html += '<div class="grid grid-cols-2 gap-md">' +
                        h.itemCardLeg('Leg 1 (A → B)', leg(b.leg1)) + h.itemCardLeg('Leg 2 (B → A)', leg(b.leg2)) + '</div>';
            } catch (e) { /* breakdown not valid JSON: the distance above still shows */ }
        }

        // Opt-in fare breakdown (Finance): rate, and what the distance alone comes to
        if (d.fare && has(d.distance)) {
            var rate = parseFloat(d.fare.rate) || 0;
            var km = parseFloat(d.distance) || 0;
            html += '<div class="grid grid-cols-2 gap-md">' +
                    h.itemCardLeg('Mileage Rate', money(rate) + ' / km') +
                    h.itemCardLeg('Distance Fare', money(km * rate) + ' (' + esc(km) + ' km)') + '</div>';
        }

        if (d.map) {
            html += '<p class="' + K.labelTight + ' mt-3">Route Map Preview</p>' +
                    '<div class="modal-route-map w-full h-48 rounded-xl border border-gray-200 bg-gray-50 flex items-center justify-center">' +
                    '<span class="text-xs text-secondary">Loading route preview...</span></div>';
        }

        var tollCards = '';
        if (tolls.length) {
            tolls.forEach(function (t) { tollCards += h.lineCard(t.name || 'Toll', t.amount); });
        } else if (d.fare && parseFloat(d.fare.tollTotal) > 0) {
            // Finance: no itemised tolls were stored, but the claim amount includes a toll balance
            tollCards += h.lineCard('Tolls (total, not itemised)', d.fare.tollTotal);
        } else {
            tollCards += h.emptyCard('No individual tolls submitted', 'RM 0.00');
        }
        html += '<div class="modal-toll-container mt-4 border-t border-gray-200 pt-4">' +
                '<h4 class="text-xs font-semibold text-gray-500 mb-2 uppercase tracking-wide">Toll Expenses</h4>' +
                '<div class="space-y-2">' + tollCards + h.total('Grand Total (Distance + Tolls)', money(d.amount)) + '</div></div>';

        return h.section('Mileage Verification', html);
    }

    h.itemCardLeg = function (label, valueText) {
        return '<div class="' + K.card + '"><span class="text-xs font-semibold text-gray-500 uppercase block mb-1">' + esc(label) + '</span>' +
               '<span class="font-bold text-gray-900">' + valueText + '</span></div>';
    };

    /** New (28 Dec 2026): what the advance is for, whether it was transferred, and what was really spent. */
    function advanceSection(d) {
        var html = '';
        if (has(d.purpose) || has(d.receiptDue)) {
            html += h.pair(has(d.purpose) ? h.field('Purpose', d.purpose) : '<div></div>',
                           has(d.receiptDue) ? h.field('Receipt Due By', d.receiptDue) : '<div></div>');
        }
        if (d.awaitingTransfer) html += h.notice('Finance has not transferred this cash advance yet.');
        if (has(d.actualAmount)) {
            var diff = Math.round((parseFloat(d.actualAmount) || 0) * 100) - Math.round((parseFloat(d.amount) || 0) * 100);
            html += h.pair(h.field('Actual Amount Used', money(d.actualAmount), { bold: true }),
                h.field(diff === 0 ? 'Difference' : diff > 0 ? 'Company Owes Staff Member' : 'Staff Member Owes Company',
                    diff === 0 ? 'None' : money(Math.abs(diff) / 100), { bold: true, primary: diff < 0 }));
        }
        if (has(d.advanceReceipt)) html += h.attachment('Transfer Slip of the Advance', String(d.advanceReceipt).trim(), 'View Transfer Slip');
        return html;
    }

    /**
     * Body for any claim. d = {employee, employeeSub, conflicts[], type, typeLabel, amount, date, dateLabel,
     *   remarks, status, location, receipt, payoutReceipt, origin, destination, distance, tripType, tripBreakdown,
     *   tolls[{name,amount}], items[{category,description,amount}], approvedAt, escalation,
     *   purpose, receiptDue, actualAmount, awaitingTransfer, advanceReceipt (cash advance, new 28 Dec 2026),
     *   amendedAt, amendedReason, blockedAt, blockedReason, uploadsBase, map}
     * Order follows the Approval page: employee, date + amount, remarks, items / mileage, receipt.
     */
    function claimBody(d) {
        var type = String(d.type || '').toUpperCase();
        var isAdvance = type === 'ADVANCE' || type === 'CASH_ADV';
        var html = '';

        // Finance blocked the payment (new, 22 Dec 2026): the remark tells the staff member why
        if (String(d.status || '').toUpperCase() === 'BLOCKED' || has(d.blockedReason)) {
            html += '<div class="' + K.blocked + '"><p class="font-bold flex items-center gap-1.5">' +
                    '<span class="material-symbols-outlined text-[16px]">block</span>Payment blocked by Finance' +
                    (has(d.blockedAt) ? ' on ' + esc(String(d.blockedAt).trim()) : '') + '</p>' +
                    '<p class="mt-1 whitespace-pre-line break-words"><span class="font-semibold">Reason:</span> ' +
                    esc(has(d.blockedReason) ? String(d.blockedReason).trim() : 'Not given') + '</p>' +
                    '<p class="mt-1 text-red-700/80">This claim will not be paid.</p></div>';
        }
        if (has(d.amendedAt)) {
            html += h.notice('Amended by Admin on <span class="font-semibold">' + esc(String(d.amendedAt).trim()) + '</span> &mdash; Reason: ' +
                             '<span class="font-semibold">' + esc(has(d.amendedReason) ? String(d.amendedReason).trim() : 'Administrative adjustment') + '</span>');
        }
        if (has(d.employee)) html += h.employee(d.employee, d.employeeSub, d.conflicts);

        html += h.pair(
            h.field(d.dateLabel || (isAdvance ? 'Proposed Use Date' : 'Purchase / Claim Date'), has(d.date) ? d.date : 'N/A'),
            h.field('Total Amount', money(d.amount), { bold: true, primary: true }));

        if (isAdvance && (has(d.approvedAt) || Number(d.escalation) > 0)) {
            html += h.pair(
                has(d.approvedAt) ? h.field('Approved On', d.approvedAt) : '<div></div>',
                Number(d.escalation) > 0 ? h.field('Receipt', Number(d.escalation) >= 3 ? 'Flagged: not uploaded in time' : 'Overdue', { bold: true }) : '<div></div>');
        }
        if (isAdvance) html += advanceSection(d);
        if (has(d.location)) html += h.field('Location', d.location);

        html += h.remarks('Remarks / Reason', d.remarks, 'No remarks provided.');

        if (type === 'PURCHASE') html += purchaseSection(d);
        // d.mileage === false lets a page that does not load route/toll data skip this section
        if (d.mileage !== false && (type === 'MILEAGE' || has(d.origin) || has(d.destination))) html += mileageSection(d);

        // Purchase shows its single receipt button inside the items section; other types use the attachment link
        if (type !== 'PURCHASE' && has(d.receipt)) {
            html += h.attachment('Attachment / Receipt', (d.uploadsBase || '') + encodeURI(String(d.receipt).trim()), 'View Document');
        }

        // Finance has paid this claim
        if (String(d.status || '').toLowerCase() === 'completed') {
            html += '<div class="bg-emerald-50/70 p-3 rounded-xl border border-emerald-200 space-y-2">' +
                '<div class="flex items-center justify-between">' +
                    '<span class="text-[11px] font-bold text-emerald-800 uppercase tracking-wider flex items-center gap-1.5">' +
                        icon('check_circle', 16) + ' Payout Information</span>' +
                    '<span class="px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-300">' + (isAdvance && has(d.actualAmount) ? 'Settled' : 'Disbursed') + '</span>' +
                '</div>' +
                '<p class="text-xs text-emerald-900">' + (isAdvance && has(d.actualAmount) ? 'This cash advance is fully settled.' : 'Payment has been processed by Finance.') + '</p>';
            if (has(d.payoutReceipt)) {
                html += '<div class="pt-1"><a href="' + esc(String(d.payoutReceipt).trim()) + '" target="_blank" ' +
                        'class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-sm transition-colors w-full sm:w-auto">' +
                        icon('download', 16) + ' Download Payout Receipt</a></div>';
            }
            html += '</div>';
        }
        return html;
    }

    // ── Leave / Activity request body (the Approval page's generic modal) ───────
    function formatTime12Hour(timeStr) {
        if (!has(timeStr)) return '';
        timeStr = String(timeStr).trim();
        if (/AM|PM/i.test(timeStr)) return timeStr;
        var match = timeStr.match(/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/);
        if (!match) return timeStr;
        var hour = parseInt(match[1], 10);
        var ampm = hour >= 12 ? 'PM' : 'AM';
        hour = hour % 12;
        if (hour === 0) hour = 12;
        return (hour < 10 ? '0' + hour : '' + hour) + ':' + match[2] + ' ' + ampm;
    }

    function resolveFileUrl(file, contextPath) {
        var url = String(file).trim();
        if (/^https?:\/\//.test(url)) return url;
        if (url.indexOf('uploads/') === 0) return contextPath + '/' + url;
        if (url.charAt(0) !== '/') return contextPath + '/uploads/' + url;
        return contextPath + url;
    }

    /**
     * Builds the leave / activity body from a button's data-* attributes.
     * opts: contextPath, defaultEmployee, employeeSub, dateLabel, valueLabel, activityTitle,
     *       remarksLabel, attachLabel, attachText, usePurchaseDate, useConflicts, useAudit
     */
    function requestBody(btn, opts) {
        opts = opts || {};
        var a = function (n) { return btn.getAttribute(n); };
        var type = a('data-type'), category = a('data-category'), title = a('data-title');
        var startTime = a('data-start-time'), endTime = a('data-end-time'), timeAttr = a('data-time');
        var location = a('data-location'), client = a('data-client');

        var displayDate = 'N/A';
        if (opts.usePurchaseDate && has(a('data-purchasedate'))) displayDate = a('data-purchasedate').trim();
        else if (has(a('data-date'))) displayDate = a('data-date').trim();
        else if (has(a('data-dates'))) displayDate = a('data-dates').trim();

        var displayTime = '';
        var isActivity = (type === 'activity') || has(category) || has(startTime) || has(endTime);
        if (has(timeAttr)) {
            displayTime = timeAttr.trim();
        } else if (startTime || endTime) {
            var s = formatTime12Hour(startTime), e = formatTime12Hour(endTime);
            if (s && e) displayTime = s + ' - ' + e;
            else if (s) displayTime = s;
            else if (e) displayTime = 'Until ' + e;
        }

        var conflicts = [];
        if (opts.useConflicts && has(a('data-conflicts'))) {
            a('data-conflicts').split('|||').forEach(function (c) { if (c.trim() !== '') conflicts.push(c.trim()); });
        }

        var html = '';
        if (opts.useAudit && has(a('data-amended-at'))) {
            html += h.notice(esc('Amended by Admin on ' + a('data-amended-at') + ' — Reason: ' + (a('data-amended-reason') || 'N/A')));
        }
        html += h.employee(has(a('data-emp')) ? a('data-emp') : (opts.defaultEmployee || 'N/A'), opts.employeeSub, conflicts, true);

        if (isActivity) {
            html += h.pair(h.field('Activity Date', displayDate), h.field('Time', displayTime || 'All Day', { bold: true }));
            var catText = category || '';
            if (has(title)) catText = catText ? (catText + ' - ' + title) : title;
            var locClient = '';
            if (has(location)) locClient = location;
            if (has(client)) locClient = locClient ? (locClient + ' (' + client + ')') : client;
            html += h.pair(h.field('Category / Title', catText || opts.activityTitle || 'General Activity', { bold: true }),
                           h.field('Location / Client', locClient || '—'));
        } else {
            html += h.pair(h.field(opts.dateLabel || 'Date Range / Info', displayDate),
                           h.field(opts.valueLabel || 'Amount / Duration', has(a('data-amount')) && a('data-amount').trim() !== '' ? a('data-amount') : 'N/A', { bold: true }));
        }

        html += h.remarks(opts.remarksLabel || 'Remarks / Reason', a('data-remarks'), 'No remarks provided.');

        if (has(a('data-file'))) {
            html += h.attachment(opts.attachLabel || 'Attachment', resolveFileUrl(a('data-file'), opts.contextPath || ''), opts.attachText || 'View Document');
        }
        return html;
    }

    // ── Leave and Activity bodies (own-record history and the Team page) ────────
    function amendedNotice(at, reason) {
        return h.notice('Amended by Admin on <span class="font-semibold">' + esc(String(at).trim()) + '</span> &mdash; Reason: ' +
                        '<span class="font-semibold">' + esc(has(reason) ? String(reason).trim() : 'Administrative adjustment') + '</span>');
    }

    /** d = {employee, typeLabel, start, end, days, remarks, slipUrl, uploadsBase, amendedAt, amendedReason} */
    function leaveBody(d) {
        var html = '';
        if (has(d.amendedAt)) html += amendedNotice(d.amendedAt, d.amendedReason);
        if (has(d.employee)) html += h.employee(d.employee);
        html += h.pair(h.field('Leave Type', has(d.typeLabel) ? d.typeLabel : '—', { bold: true }),
                       h.field('Working Days', (has(d.days) ? d.days : '—') + ' Day(s)', { bold: true }));
        html += h.field('Date Range', (has(d.start) ? d.start : '—') + ' to ' + (has(d.end) ? d.end : '—'));
        html += h.remarks('Remarks / Reason', d.remarks, 'No remarks provided.');
        if (has(d.slipUrl)) {
            html += h.attachment('MC Slip Attachment', (d.uploadsBase || '') + encodeURI(String(d.slipUrl).trim()), 'View Document');
        }
        return html;
    }

    /** d = {employee, category, activityName, date, time, location, client, details, docUrl, uploadsBase} */
    function activityBody(d) {
        var html = '';
        if (has(d.employee)) html += h.employee(d.employee);
        html += h.pair(h.field('Activity Date', has(d.date) ? d.date : 'N/A'),
                       h.field('Time', has(d.time) ? d.time : 'All Day', { bold: true }));
        var title = has(d.category) ? d.category : '';
        if (has(d.activityName)) title = title ? (title + ' - ' + d.activityName) : d.activityName;
        var locClient = '';
        if (has(d.location)) locClient = d.location;
        if (has(d.client)) locClient = locClient ? (locClient + ' (' + d.client + ')') : d.client;
        html += h.pair(h.field('Category / Title', title || 'General Activity', { bold: true }),
                       h.field('Location / Client', locClient || '—'));
        html += h.remarks('Remarks / Reason', d.details, 'No remarks provided.');
        if (has(d.docUrl)) {
            html += h.attachment('Attachment', (d.uploadsBase || '') + encodeURI(String(d.docUrl).trim()), 'View Document');
        }
        return html;
    }

    // ── Route map preview (mileage claims; needs the Google Maps JS API on the page) ──
    // Same behaviour as the Approval page's route preview, shared so other pages need not copy it.
    // tripBreakdown (new, 28 Dec 2026): a one-way trip with stops is drawn through all its points.
    async function renderRoute(origin, destination, container, tripBreakdown) {
        if (!container) return;
        container.innerHTML = '';

        if (typeof google === 'undefined' || !google.maps) {
            container.innerHTML = '<div class="p-4 text-center text-xs text-gray-500">Google Maps Platform API is loading or key is pending configuration.</div>';
            return;
        }
        if (!has(origin) || !has(destination)) {
            container.innerHTML = '<div class="p-4 text-center text-xs text-gray-400">No route coordinates specified for this claim.</div>';
            return;
        }
        try {
            var mapsLib = await google.maps.importLibrary('maps');
            var routesLib = await google.maps.importLibrary('routes');
            var map = new mapsLib.Map(container, {
                zoom: 7, center: { lat: 3.1390, lng: 101.6869 },
                mapTypeControl: false, streetViewControl: false, fullscreenControl: true
            });
            var stops = tripStops(tripBreakdown);
            var request = {
                origin: String(origin).trim(), destination: String(destination).trim(),
                travelMode: 'DRIVING', fields: ['distanceMeters', 'path']
            };
            if (stops) {
                var place = function (p) { return p.lat != null && p.lng != null ? { lat: Number(p.lat), lng: Number(p.lng) } : String(p.name).trim(); };
                request.origin = place(stops.points[0]);
                request.destination = place(stops.points[stops.points.length - 1]);
                request.intermediates = stops.points.slice(1, -1).map(function (p) { return { location: place(p) }; });
                request.fields.push('viewport');
            }
            var result = await routesLib.Route.computeRoutes(request);
            if (result.routes && result.routes.length > 0) {
                var route = result.routes[0];
                if (typeof route.createPolyline === 'function') {
                    route.createPolyline({ map: map, strokeColor: '#b7131a', strokeWeight: 5 });
                } else if (route.path) {
                    new mapsLib.Polyline({ path: route.path, map: map, strokeColor: '#b7131a', strokeWeight: 5 });
                }
                if (route.viewport) map.fitBounds(route.viewport);
                else if (route.bounds) map.fitBounds(route.bounds);
            } else {
                container.innerHTML = '<div class="p-4 text-center text-xs text-amber-600">No driving route found between these locations.</div>';
            }
        } catch (err) {
            console.warn('Route.computeRoutes failed for modal:', err);
            container.innerHTML = '<div class="p-4 text-center text-xs text-amber-600">Unable to display route: ' + esc(err && err.message ? err.message : 'Route lookup error') + '</div>';
        }
    }

    // ── The modal itself ────────────────────────────────────────────────────────
    var onCloseHandler = null;

    function ensureShell() {
        var el = document.getElementById(MODAL_ID);
        if (el) return el;
        el = document.createElement('div');
        el.id = MODAL_ID;
        el.className = K.overlay;
        el.setAttribute('role', 'dialog');
        el.setAttribute('aria-modal', 'true');
        el.setAttribute('aria-labelledby', MODAL_ID + 'Title');
        el.innerHTML =
            '<div class="' + K.dialog + '">' +
                '<div class="' + K.header + '" data-gdm="header">' +
                    '<h3 class="' + K.title + '" id="' + MODAL_ID + 'Title"></h3>' +
                    '<button type="button" data-gdm="close" class="' + K.closeIcon + '" aria-label="Close">' + icon('close', 20) + '</button>' +
                '</div>' +
                '<div class="' + K.body + '" data-gdm="body"></div>' +
                '<div class="' + K.footer + '">' +
                    '<button type="button" data-gdm="close" class="' + K.button + '">Close</button>' +
                '</div>' +
            '</div>';
        el.addEventListener('click', function (e) {
            if (e.target === el || (e.target.closest && e.target.closest('[data-gdm="close"]'))) close();
        });
        document.body.appendChild(el);
        return el;
    }

    function open(o) {
        var el = ensureShell();
        var header = el.querySelector('[data-gdm="header"]');
        var titleEl = el.querySelector('#' + MODAL_ID + 'Title');
        var oldChip = header.querySelector('[data-gdm="chip"]');
        if (oldChip) oldChip.remove();

        // With a status chip the title and chip share a wrapper; without one the header matches the Approval page exactly
        var wrap = header.querySelector('[data-gdm="titlewrap"]');
        if (o.badge) {
            if (!wrap) {
                wrap = document.createElement('div');
                wrap.className = K.titleWrap;
                wrap.setAttribute('data-gdm', 'titlewrap');
                header.insertBefore(wrap, titleEl);
                wrap.appendChild(titleEl);
            }
            var holder = document.createElement('span');
            holder.setAttribute('data-gdm', 'chip');
            holder.innerHTML = chip(o.badge);
            wrap.appendChild(holder);
        } else if (wrap) {
            header.insertBefore(titleEl, wrap);
            wrap.remove();
        }

        titleEl.textContent = o.title || 'Details';
        var bodyEl = el.querySelector('[data-gdm="body"]');
        bodyEl.innerHTML = o.body || '';
        bodyEl.scrollTop = 0;
        onCloseHandler = o.onClose || null;
        el.classList.remove('hidden');
        el.classList.add('flex');
        if (typeof o.onOpen === 'function') o.onOpen(bodyEl);
    }

    function close() {
        var el = document.getElementById(MODAL_ID);
        if (!el || el.classList.contains('hidden')) return;
        el.classList.add('hidden');
        el.classList.remove('flex');
        var bodyEl = el.querySelector('[data-gdm="body"]');
        if (bodyEl) bodyEl.innerHTML = '';
        var cb = onCloseHandler;
        onCloseHandler = null;
        if (typeof cb === 'function') cb();
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') close();
    });
    // Build the (hidden) shell up front so Tailwind has generated its classes before first use
    document.addEventListener('DOMContentLoaded', ensureShell);

    root.GlosevModal = {
        open: open,
        close: close,
        h: h,
        claimBody: claimBody,
        leaveBody: leaveBody,
        activityBody: activityBody,
        requestBody: requestBody,
        renderRoute: renderRoute,
        claimStatus: claimStatus,
        leaveStatus: leaveStatus,
        activityStatus: activityStatus,
        classes: K
    };
})(window);
