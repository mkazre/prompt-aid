/* Prompt Aid website: premium behaviour.
   Scroll reveal, hero slider, sticky nav, menus, header search target, grid/list toggle,
   filters panel, home pill tabs, count-up numbers and back-to-top.
   Everything degrades gracefully: without JS the content is simply visible. */
(function () {
  'use strict';
  var root = document.documentElement;
  var reduce = function () {
    return root.classList.contains('pa-a11y-motion') ||
      (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
  };
  if (reduce()) root.classList.remove('pa-motion');

  function $all(sel, ctx) { return Array.prototype.slice.call((ctx || document).querySelectorAll(sel)); }

  /* ---------- scroll reveal ---------- */
  function reveal() {
    var els = $all('[data-reveal]:not(.is-in)');
    if (!('IntersectionObserver' in window) || !root.classList.contains('pa-motion')) {
      els.forEach(function (el) { el.classList.add('is-in'); });
      return;
    }
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (e) {
        if (e.isIntersecting) { e.target.classList.add('is-in'); io.unobserve(e.target); }
      });
    }, { rootMargin: '0px 0px -8% 0px', threshold: 0.08 });
    els.forEach(function (el) { io.observe(el); });
  }

  /* ---------- count-up numbers ---------- */
  function countUp() {
    var els = $all('[data-count-to]');
    var run = function (el) {
      var to = parseFloat(el.getAttribute('data-count-to')) || 0;
      if (!root.classList.contains('pa-motion') || to <= 0) { el.textContent = Math.round(to).toLocaleString('en-ZA'); return; }
      var t0 = null, dur = 1400;
      var step = function (ts) {
        if (!t0) t0 = ts;
        var p = Math.min(1, (ts - t0) / dur), v = to * (1 - Math.pow(1 - p, 3));
        el.textContent = Math.round(v).toLocaleString('en-ZA');
        if (p < 1) requestAnimationFrame(step);
      };
      requestAnimationFrame(step);
    };
    if (!('IntersectionObserver' in window)) { els.forEach(run); return; }
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (e) { if (e.isIntersecting) { run(e.target); io.unobserve(e.target); } });
    }, { threshold: 0.4 });
    els.forEach(function (el) { io.observe(el); });
  }

  /* ---------- hero slider (centred, peeking neighbours, infinite) ---------- */
  function slider(box) {
    var track = box.querySelector('.sx-hs-track');
    var real = $all('.sx-slide', track);
    if (real.length < 2) { if (real[0]) real[0].classList.add('is-on'); return; }
    var first = real[0].cloneNode(true), last = real[real.length - 1].cloneNode(true);
    [first, last].forEach(function (c) { c.setAttribute('aria-hidden', 'true'); c.classList.add('is-clone'); $all('a,button,input', c).forEach(function (x) { x.tabIndex = -1; }); });
    track.appendChild(first);
    track.insertBefore(last, real[0]);
    var slides = $all('.sx-slide', track);
    var i = 1, timer = null, delay = parseInt(box.getAttribute('data-interval') || '6500', 10);
    var dots = $all('.sx-dots button', box);

    function go(n, animate) {
      i = n;
      track.classList.toggle('no-anim', animate === false);
      var s = slides[i], gap = parseFloat(getComputedStyle(track).columnGap || getComputedStyle(track).gap) || 0;
      var offset = s.offsetLeft - (box.clientWidth - s.offsetWidth) / 2;
      track.style.transform = 'translate3d(' + (-offset) + 'px,0,0)';
      slides.forEach(function (el, k) { el.classList.toggle('is-on', k === i); });
      var realIdx = (i - 1 + real.length) % real.length;
      dots.forEach(function (d, k) { d.classList.toggle('is-on', k === realIdx); d.setAttribute('aria-current', k === realIdx ? 'true' : 'false'); });
      if (animate === false) { void track.offsetWidth; track.classList.remove('no-anim'); }
      return gap;
    }
    track.addEventListener('transitionend', function (e) {
      if (e.target !== track) return;
      if (i === 0) go(real.length, false);
      else if (i === slides.length - 1) go(1, false);
    });
    function next() { go(i + 1); }
    function prev() { go(i - 1); }
    function play() { stop(); if (!reduce()) timer = setInterval(next, delay); }
    function stop() { if (timer) clearInterval(timer); timer = null; }

    var p = box.querySelector('.sx-hs-nav.prev'), n = box.querySelector('.sx-hs-nav.next');
    if (p) p.addEventListener('click', function () { prev(); play(); });
    if (n) n.addEventListener('click', function () { next(); play(); });
    dots.forEach(function (d, k) { d.addEventListener('click', function () { go(k + 1); play(); }); });
    box.addEventListener('mouseenter', stop);
    box.addEventListener('mouseleave', play);
    box.addEventListener('focusin', stop);
    // swipe
    var x0 = null;
    box.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; stop(); }, { passive: true });
    box.addEventListener('touchend', function (e) {
      if (x0 === null) return;
      var dx = e.changedTouches[0].clientX - x0; x0 = null;
      if (Math.abs(dx) > 40) { if (dx < 0) next(); else prev(); }
      play();
    });
    box.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowRight') { next(); play(); }
      if (e.key === 'ArrowLeft') { prev(); play(); }
    });
    document.addEventListener('visibilitychange', function () { if (document.hidden) stop(); else play(); });
    window.addEventListener('resize', function () { go(i, false); });
    go(1, false);
    play();
  }

  /* ---------- sticky nav shadow, back to top ---------- */
  function onScroll() {
    var nav = document.querySelector('[data-sx-nav]');
    var top = document.querySelector('[data-sx-totop]');
    var y = window.scrollY || window.pageYOffset;
    if (nav) nav.classList.toggle('is-stuck', nav.getBoundingClientRect().top <= 0 && y > 40);
    if (top) top.classList.toggle('on', y > 700);
  }

  /* ---------- clicks ---------- */
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-sx-burger]');
    if (b) {
      var nav = document.getElementById(b.getAttribute('aria-controls'));
      var open = nav && nav.classList.toggle('is-open');
      b.classList.toggle('is-open', !!open);
      b.setAttribute('aria-expanded', open ? 'true' : 'false');
      return;
    }
    var cat = e.target.closest('[data-sx-cat] > button');
    if (cat) {
      var c = cat.parentNode, o = c.classList.toggle('is-open');
      cat.setAttribute('aria-expanded', o ? 'true' : 'false');
      return;
    }
    if (!e.target.closest('[data-sx-cat]')) {
      $all('[data-sx-cat].is-open').forEach(function (c) { c.classList.remove('is-open'); });
    }
    if (e.target.closest('[data-sx-totop]')) {
      window.scrollTo({ top: 0, behavior: reduce() ? 'auto' : 'smooth' });
      return;
    }
    var view = e.target.closest('[data-sx-view]');
    if (view) {
      var list = document.querySelector(view.getAttribute('data-sx-for') || '.sx-cards');
      var mode = view.getAttribute('data-sx-view');
      if (list) list.classList.toggle('is-list', mode === 'list');
      $all('[data-sx-view]').forEach(function (v) { v.classList.toggle('is-on', v === view); v.setAttribute('aria-pressed', v === view ? 'true' : 'false'); });
      try { localStorage.setItem('pa.view.' + (list && list.getAttribute('data-sx-key') || 'list'), mode); } catch (err) {}
      return;
    }
    var ft = e.target.closest('[data-sx-filters-toggle]');
    if (ft) {
      var panel = document.querySelector(ft.getAttribute('data-sx-filters-toggle'));
      if (panel) {
        var on = panel.classList.toggle('is-open');
        ft.setAttribute('aria-expanded', on ? 'true' : 'false');
        if (on) { var f = panel.querySelector('input,select'); if (f) f.focus(); }
      }
      return;
    }
    var pill = e.target.closest('[data-sx-pills] button[data-sx-show]');
    if (pill) {
      var scope = pill.closest('[data-sx-pills-scope]') || document;
      $all('[data-sx-pills] button', scope).forEach(function (x) { x.classList.toggle('is-on', x === pill); x.setAttribute('aria-selected', x === pill ? 'true' : 'false'); });
      $all('[data-sx-pane]', scope).forEach(function (p) {
        var show = p.getAttribute('data-sx-pane') === pill.getAttribute('data-sx-show');
        p.hidden = !show;
        if (show) $all('[data-reveal]', p).forEach(function (r) { r.classList.remove('is-in'); void r.offsetWidth; r.classList.add('is-in'); });
      });
    }
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') $all('[data-sx-cat].is-open').forEach(function (c) { c.classList.remove('is-open'); });
  });

  /* ---------- header search: the select picks where to search ---------- */
  function searchTarget() {
    $all('[data-sx-search]').forEach(function (form) {
      var sel = form.querySelector('[data-sx-search-target]');
      if (!sel) return;
      sel.addEventListener('change', function () { form.action = sel.value; });
    });
  }

  /* ---------- remembered grid / list view ---------- */
  function restoreView() {
    $all('.sx-cards[data-sx-key]').forEach(function (list) {
      var mode = null;
      try { mode = localStorage.getItem('pa.view.' + list.getAttribute('data-sx-key')); } catch (err) {}
      if (!mode) return;
      list.classList.toggle('is-list', mode === 'list');
      $all('[data-sx-view]').forEach(function (v) { v.classList.toggle('is-on', v.getAttribute('data-sx-view') === mode); });
    });
  }

  function init() {
    if (root.classList.contains('pa-a11y-motion')) root.classList.remove('pa-motion');
    restoreView();
    searchTarget();
    $all('[data-sx-slider]').forEach(slider);
    reveal();
    countUp();
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
