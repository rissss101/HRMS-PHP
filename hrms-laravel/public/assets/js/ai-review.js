/*
 * Renders the AI staff review (strengths, areas to watch, trend, data confidence, points to verify, actions)
 * into the markup used on team.jsp (prefix "team") and dashboard.jsp (prefix "self").
 *
 * Element ids: {prefix}TrendBadge, {prefix}TrendText, {prefix}ConfidenceBadge, {prefix}ConfidenceText,
 * {prefix}StrengthsTitle, {prefix}Strengths, {prefix}AreasCard, {prefix}Areas, {prefix}ReviewsCard, {prefix}Reviews,
 * {prefix}ActionsTitle, {prefix}Actions.
 *
 * Older results (only key_insights / improvement_tips) are still shown: the insights go in the first card
 * and the tips in the actions card.
 */
(function (w) {
    'use strict';

    function esc(s) {
        if (s === null || s === undefined) return '';
        return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }

    function el(prefix, name) { return document.getElementById(prefix + name); }

    var BADGE = 'inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase ';

    var TREND = {
        IMPROVING:         { label: 'Trend: improving', cls: 'bg-emerald-100 text-emerald-700', icon: 'trending_up' },
        STABLE:            { label: 'Trend: stable', cls: 'bg-blue-100 text-blue-700', icon: 'trending_flat' },
        DECLINING:         { label: 'Trend: declining', cls: 'bg-amber-100 text-amber-700', icon: 'trending_down' },
        INSUFFICIENT_DATA: { label: 'Trend: not enough data', cls: 'bg-gray-100 text-gray-600', icon: 'more_horiz' }
    };

    var CONFIDENCE = {
        HIGH:   { label: 'Data confidence: high', cls: 'bg-emerald-50 text-emerald-700 border border-emerald-200' },
        MEDIUM: { label: 'Data confidence: medium', cls: 'bg-amber-50 text-amber-700 border border-amber-200' },
        LOW:    { label: 'Data confidence: low', cls: 'bg-rose-50 text-rose-700 border border-rose-200' }
    };

    var CHECK_TYPES = {
        CLAIM_ON_LEAVE_DATE: 'Claim dated during leave',
        OVERLAPPING_ABSENCE: 'Activity during leave',
        WORK_MODE_CLAIM_MISMATCH: 'Work mode and claim differ',
        ATTENDANCE_DURING_LEAVE: 'Clock-in during leave',
        INCOMPLETE_CASH_ADVANCE: 'Cash advance without receipt',
        AUTO_CONVERTED_MC: 'MC auto-converted'
    };

    function checkLabel(type) {
        if (CHECK_TYPES[type]) return CHECK_TYPES[type];
        var t = String(type || 'Check').replace(/_/g, ' ').toLowerCase();
        return t.charAt(0).toUpperCase() + t.slice(1);
    }

    function fill(ul, items, render, emptyText) {
        if (!ul) return;
        if (!items || items.length === 0) {
            ul.innerHTML = '<li class="list-none -ml-5 text-gray-500 italic">' + esc(emptyText) + '</li>';
            return;
        }
        var html = '';
        for (var i = 0; i < items.length; i++) html += '<li>' + render(items[i]) + '</li>';
        ul.innerHTML = html;
    }

    function setBadge(node, spec, iconName) {
        if (!node) return;
        if (!spec) { node.classList.add('hidden'); return; }
        node.className = BADGE + spec.cls;
        node.innerHTML = (iconName ? '<span class="material-symbols-outlined text-[14px]">' + iconName + '</span>' : '') + esc(spec.label);
    }

    function setText(node, text) {
        if (!node) return;
        node.textContent = text || '';
        node.classList.toggle('hidden', !text);
    }

    /** Puts "Recognise:", "Ask:" and "Follow up:" in bold. */
    function action(text) {
        var m = /^(Recognise|Recognize|Ask|Follow up):\s*/i.exec(text || '');
        if (!m) return esc(text);
        return '<span class="font-semibold">' + esc(m[1]) + ':</span> ' + esc(text.slice(m[0].length));
    }

    w.clearAiReview = function (prefix) {
        ['Strengths', 'Areas', 'Reviews', 'Actions'].forEach(function (n) {
            var ul = el(prefix, n);
            if (ul) ul.innerHTML = '';
        });
        ['TrendBadge', 'ConfidenceBadge'].forEach(function (n) {
            var b = el(prefix, n);
            if (b) b.classList.add('hidden');
        });
        setText(el(prefix, 'TrendText'), '');
        setText(el(prefix, 'ConfidenceText'), '');
    };

    w.renderAiReview = function (d, prefix) {
        d = d || {};
        var self = d.persona === 'Self-Analysis';
        var legacy = !Array.isArray(d.strengths) && !Array.isArray(d.areas_to_watch);

        var strengthsTitle = el(prefix, 'StrengthsTitle');
        var actionsTitle = el(prefix, 'ActionsTitle');
        var areasCard = el(prefix, 'AreasCard');
        var reviewsCard = el(prefix, 'ReviewsCard');

        if (legacy) {
            if (strengthsTitle) strengthsTitle.textContent = 'Key insights';
            if (actionsTitle) actionsTitle.textContent = 'Improvement tips';
            if (areasCard) areasCard.classList.add('hidden');
            if (reviewsCard) reviewsCard.classList.add('hidden');
            setBadge(el(prefix, 'TrendBadge'), null);
            setBadge(el(prefix, 'ConfidenceBadge'), null);
            setText(el(prefix, 'TrendText'), '');
            setText(el(prefix, 'ConfidenceText'), '');
            fill(el(prefix, 'Strengths'), d.key_insights, esc, 'No insights available.');
            fill(el(prefix, 'Actions'), d.improvement_tips, esc, 'No tips available.');
            return;
        }

        if (strengthsTitle) strengthsTitle.textContent = 'Strengths';
        if (actionsTitle) actionsTitle.textContent = self ? 'Your 30-day goals' : '1:1 preparation';
        if (areasCard) areasCard.classList.remove('hidden');

        var trend = d.trend || {};
        var t = TREND[trend.direction] || TREND.INSUFFICIENT_DATA;
        setBadge(el(prefix, 'TrendBadge'), t, t.icon);
        setText(el(prefix, 'TrendText'), trend.explanation);

        var c = CONFIDENCE[d.data_confidence] || CONFIDENCE.LOW;
        setBadge(el(prefix, 'ConfidenceBadge'), c, 'database');
        setText(el(prefix, 'ConfidenceText'), d.data_confidence_reason);

        fill(el(prefix, 'Strengths'), d.strengths, function (s) {
            return '<span class="font-semibold">' + esc(s.point) + '</span>'
                + (s.evidence ? '<div class="text-xs text-gray-500 mt-0.5">' + esc(s.evidence) + '</div>' : '');
        }, 'Not enough data to name a strength yet.');

        fill(el(prefix, 'Areas'), d.areas_to_watch, function (a) {
            return '<span class="font-semibold">' + esc(a.point) + '</span>'
                + (a.evidence ? '<div class="text-xs text-gray-500 mt-0.5">' + esc(a.evidence) + '</div>' : '')
                + (a.suggested_action ? '<div class="text-xs text-blue-800 mt-0.5">&rarr; ' + esc(a.suggested_action) + '</div>' : '');
        }, 'Nothing to watch in this period.');

        var reviews = d.conflict_reviews || [];
        if (reviewsCard) reviewsCard.classList.toggle('hidden', reviews.length === 0);
        fill(el(prefix, 'Reviews'), reviews, function (r) {
            return '<span class="font-semibold">' + esc(checkLabel(r.type)) + '</span>'
                + (r.likely_explanation ? '<div class="text-xs text-gray-600 mt-0.5">Likely: ' + esc(r.likely_explanation) + '</div>' : '')
                + (r.what_to_verify ? '<div class="text-xs text-gray-600 mt-0.5">Verify: ' + esc(r.what_to_verify) + '</div>' : '');
        }, '');

        fill(el(prefix, 'Actions'), d.actions && d.actions.length ? d.actions : d.improvement_tips, action, 'No actions suggested.');
    };
})(window);
