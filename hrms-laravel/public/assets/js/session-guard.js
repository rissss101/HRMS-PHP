/*
 * session-guard.js: stale-tab guard (new on request, 30 Dec 2026; see "One account per browser" in docs/MIGRATION_PLAN.md).
 *
 * A browser holds one sign-in for all its tabs. When the user comes back to a tab (switches tab or window, or returns
 * with Back), this asks the server which account is signed in now. If it is not the account the page was drawn for,
 * the page is covered by a notice that leads to the new account's dashboard (or to sign-in), so nothing is done in the
 * name of the wrong account.
 * The server refuses forms from such a page anyway (new form token at every sign-in); this makes it visible first.
 */
(function () {
    'use strict';

    var meta = document.querySelector('meta[name="hrms-account"]');
    if (!meta || !window.fetch) return;

    var mine = meta.getAttribute('content');
    var url = meta.getAttribute('data-check');
    var busy = false, last = 0, shown = false;

    function check() {
        if (shown || busy || document.visibilityState === 'hidden') return;
        var now = Date.now();
        if (now - last < 2000) return;
        last = now;
        busy = true;
        fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) { if (d && typeof d.account === 'string' && d.account !== mine) show(d); })
            .catch(function () { /* offline or server busy: try again at the next return to the tab */ })
            .then(function () { busy = false; });
    }

    function el(tag, style, text) {
        var e = document.createElement(tag);
        if (style) e.setAttribute('style', style);
        if (text) e.textContent = text;
        return e;
    }

    function show(d) {
        shown = true;

        // Everything already on the page stops taking clicks and keys.
        Array.prototype.forEach.call(document.body.children, function (child) { child.setAttribute('inert', ''); });

        var overlay = el('div', 'position:fixed;inset:0;z-index:2147483000;background:rgba(17,24,39,.55);display:flex;align-items:center;justify-content:center;padding:16px;');
        overlay.id = 'sessionGuard';
        var box = el('div', 'background:#fff;border-radius:12px;max-width:420px;width:100%;padding:24px;box-shadow:0 20px 40px rgba(0,0,0,.25);font-family:inherit;color:#1f2937;');
        box.setAttribute('role', 'alertdialog');
        box.setAttribute('aria-modal', 'true');
        box.setAttribute('aria-labelledby', 'sessionGuardTitle');
        box.setAttribute('aria-describedby', 'sessionGuardText');

        var title = el('h2', 'margin:0 0 8px;font-size:18px;font-weight:700;line-height:1.3;',
            d.signedIn ? 'You switched account in another tab' : 'You signed out in another tab');
        title.id = 'sessionGuardTitle';

        var text = el('p', 'margin:0 0 20px;font-size:14px;line-height:1.5;color:#4b5563;');
        text.id = 'sessionGuardText';
        if (d.signedIn) {
            text.appendChild(document.createTextNode('This page belongs to the account you used before. This browser is now signed in as '));
            text.appendChild(el('strong', 'color:#1f2937;', d.name || 'another account'));
            text.appendChild(document.createTextNode('. Continue to that account\'s dashboard. Nothing on this page will be saved.'));
        } else {
            text.textContent = 'This page belongs to the account you used before. Sign in again to continue. Nothing on this page will be saved.';
        }

        var button = el('button', 'width:100%;min-height:44px;border:0;border-radius:8px;background:#b91c1c;color:#fff;font-size:15px;font-weight:600;cursor:pointer;',
            d.signedIn ? 'Go to my dashboard' : 'Go to sign in');
        button.type = 'button';
        button.addEventListener('click', function () {
            // Signed in: the new account's own home page (this page may not be open to it).
            // Signed out: load this address again (a plain GET, never a resent form); it leads to the right sign-in page.
            window.location.replace(d.signedIn && d.home ? d.home : window.location.pathname + window.location.search);
        });

        box.appendChild(title);
        box.appendChild(text);
        box.appendChild(button);
        overlay.appendChild(box);
        document.body.appendChild(overlay);
        button.focus();
    }

    document.addEventListener('visibilitychange', check);
    window.addEventListener('focus', check);
    // Back/Forward can show a stored copy of the page without loading it again.
    window.addEventListener('pageshow', function (e) { if (e.persisted) { last = 0; check(); } });
})();
