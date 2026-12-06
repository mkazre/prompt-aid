/* Live counters for the staff panel: sidebar menu badges and top-bar icons.
   Polls /staff/attention every 20s (paused while the tab is hidden) and marks the
   current list as "seen" so its "new" count resets. Works across Livewire navigation. */
(function () {
    'use strict';
    var POLL = 20000, timer = null, busy = false, lastPath = null;

    function endpoint() {
        var nav = document.querySelector('.pa-topicons');
        if (nav && nav.dataset.endpoint) return nav.dataset.endpoint;
        var m = location.pathname.match(/^\/[^/]+/);
        return location.origin + (m ? m[0] : '') + '/attention';
    }
    function fmt(n) { return n > 99 ? '99+' : String(n); }
    function norm(p) { return (p || '').replace(/\/+$/, ''); }

    function paintNav(nav) {
        document.querySelectorAll('a.fi-sidebar-item-btn').forEach(function (a) {
            var path;
            try { path = norm(new URL(a.href, location.href).pathname); } catch (e) { return; }
            if (!(path in nav)) return;
            var n = nav[path] | 0;
            var own = a.querySelector('.fi-sidebar-item-badge-ctn');
            if (own) own.style.display = 'none';
            var pill = a.querySelector('.pa-nav-count');
            if (!pill) {
                pill = document.createElement('span');
                pill.className = 'pa-nav-count';
                a.appendChild(pill);
            }
            pill.textContent = fmt(n);
            pill.hidden = n <= 0;
            if (pill.dataset.n && (pill.dataset.n | 0) < n) {
                pill.classList.remove('pa-bump'); void pill.offsetWidth; pill.classList.add('pa-bump');
            }
            pill.dataset.n = n;
        });
    }

    function paintTop(top) {
        document.querySelectorAll('.pa-topicon[data-key]').forEach(function (a) {
            var n = top[a.dataset.key] | 0, c = a.querySelector('.pa-topicon-count');
            if (!c) return;
            if ((c.dataset.n | 0) < n && c.dataset.n !== undefined) {
                a.classList.remove('pa-bump'); void a.offsetWidth; a.classList.add('pa-bump');
            }
            c.dataset.n = n;
            c.textContent = fmt(n);
            c.hidden = n <= 0;
            a.setAttribute('aria-label', (a.title || '') + ': ' + n);
        });
    }

    function poll() {
        if (busy || document.hidden) return;
        busy = true;
        var url = endpoint(), here = norm(location.pathname);
        if (here !== lastPath) { url += '?seen=' + encodeURIComponent(here); lastPath = here; }
        fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) { if (d) { paintNav(d.nav || {}); paintTop(d.top || {}); window.__paAttention = d; } })
            .catch(function () {})
            .then(function () { busy = false; });
    }

    function start() {
        clearInterval(timer);
        poll();
        timer = setInterval(poll, POLL);
    }

    document.addEventListener('visibilitychange', function () { if (!document.hidden) poll(); });
    document.addEventListener('livewire:navigated', function () {
        if (window.__paAttention) { paintNav(window.__paAttention.nav || {}); paintTop(window.__paAttention.top || {}); }
        poll();
    });
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
