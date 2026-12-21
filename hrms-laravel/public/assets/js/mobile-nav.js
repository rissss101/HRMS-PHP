/*
 * mobile-nav.js: the slide-in navigation drawer used on phones (below 768px).
 *
 * Loaded by both navbar components (web/components/navbar.jsp and web/admin/components/navbar.jsp),
 * so every page that shows a navbar gets a working menu button. Pages must NOT define their own
 * toggleSidebar() / closeSidebar(); they would replace these.
 *
 * Needs: an element with id="sidebar" (the drawer). A backdrop (#sidebarOverlay) is created if the
 * page does not already have one.
 */
(function (w, d) {
    'use strict';

    var MOBILE_MAX = 767;

    function sidebar() { return d.getElementById('sidebar'); }

    function overlay() {
        var o = d.getElementById('sidebarOverlay');
        if (!o) {
            o = d.createElement('div');
            o.id = 'sidebarOverlay';
            o.className = 'fixed inset-0 bg-black/40 z-[35] hidden';
            o.setAttribute('aria-hidden', 'true');
            o.addEventListener('click', closeSidebar);
            d.body.appendChild(o);
        }
        return o;
    }

    function setExpanded(open) {
        var btn = d.getElementById('sidebarToggle');
        if (btn) btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    function openSidebar() {
        var s = sidebar();
        if (!s) return;
        s.classList.add('open');
        overlay().classList.remove('hidden');
        d.body.style.overflow = 'hidden';
        setExpanded(true);
    }

    function closeSidebar() {
        var s = sidebar();
        if (s) s.classList.remove('open');
        var o = d.getElementById('sidebarOverlay');
        if (o) o.classList.add('hidden');
        d.body.style.overflow = '';
        setExpanded(false);
    }

    function toggleSidebar() {
        var s = sidebar();
        if (s && s.classList.contains('open')) closeSidebar(); else openSidebar();
    }

    w.openSidebar = openSidebar;
    w.closeSidebar = closeSidebar;
    w.toggleSidebar = toggleSidebar;

    function init() {
        var s = sidebar();
        if (!s) return;

        // A close button inside the drawer (the menu button is hidden behind it while it is open)
        if (!s.querySelector('[data-sidebar-close]')) {
            var x = d.createElement('button');
            x.type = 'button';
            x.setAttribute('data-sidebar-close', '');
            x.setAttribute('aria-label', 'Close navigation');
            x.className = 'md:hidden absolute top-3 right-3 z-10 w-9 h-9 flex items-center justify-center rounded-lg ' +
                          'bg-white/90 border border-gray-200 text-gray-600 hover:text-gray-900 hover:bg-gray-100';
            x.innerHTML = '<span class="material-symbols-outlined" style="font-size:20px">close</span>';
            x.addEventListener('click', closeSidebar);
            s.appendChild(x);
        }

        // Tapping a link inside the drawer closes it
        s.addEventListener('click', function (e) {
            var a = e.target.closest ? e.target.closest('a[href]') : null;
            if (a && w.innerWidth <= MOBILE_MAX) closeSidebar();
        });

        d.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') closeSidebar();
        });

        // Going back to a wide screen: reset the drawer
        w.addEventListener('resize', function () {
            if (w.innerWidth > MOBILE_MAX) closeSidebar();
        });
    }

    if (d.readyState === 'loading') d.addEventListener('DOMContentLoaded', init); else init();
})(window, document);
