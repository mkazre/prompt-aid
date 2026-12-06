/* Prompt Aid staff panel: sidebar module switcher (Care, Money, Growth, People, Admin).
   Shows only the chosen module's menu groups. The module of the page you are on is chosen
   automatically; otherwise the last one you picked. Groups without a module (My workspace,
   the dashboard) always show. Without JS the full menu shows. */
(function () {
  'use strict';
  var KEY = 'pa.menu.module';

  function init() {
    var box = document.querySelector('[data-pa-mods]');
    if (!box) return;
    var nav = box.closest('.fi-sidebar-nav') || document.querySelector('.fi-sidebar-nav');
    var map = {};
    try { map = JSON.parse(box.querySelector('[data-pa-mods-map]').textContent || '{}'); } catch (e) { return; }
    var groups = Array.prototype.slice.call(document.querySelectorAll('.fi-sidebar-group[data-group-label]'));
    var tabs = Array.prototype.slice.call(box.querySelectorAll('[data-pa-mod]'));

    // Modules this person can actually see.
    var present = {};
    groups.forEach(function (g) { var m = map[g.getAttribute('data-group-label')]; if (m) present[m] = true; });
    var available = tabs.filter(function (t) { return present[t.getAttribute('data-pa-mod')]; });
    tabs.forEach(function (t) { t.hidden = !present[t.getAttribute('data-pa-mod')]; });
    if (available.length < 2) { box.hidden = true; groups.forEach(function (g) { g.classList.remove('pa-mod-hidden'); }); return; }
    box.hidden = false;

    function apply(mod) {
      groups.forEach(function (g) {
        var m = map[g.getAttribute('data-group-label')];
        g.classList.toggle('pa-mod-hidden', !!m && m !== mod);
      });
      tabs.forEach(function (t) {
        var on = t.getAttribute('data-pa-mod') === mod;
        t.classList.toggle('is-on', on);
        t.setAttribute('aria-pressed', on ? 'true' : 'false');
      });
      if (nav) nav.classList.add('pa-mods-ready');
    }

    var current = null;
    var active = document.querySelector('.fi-sidebar-item.fi-active');
    var activeGroup = active && active.closest('.fi-sidebar-group[data-group-label]');
    if (activeGroup) current = map[activeGroup.getAttribute('data-group-label')] || null;
    if (!current) { try { current = localStorage.getItem(KEY); } catch (e) {} }
    if (!current || !present[current]) current = available[0].getAttribute('data-pa-mod');
    apply(current);

    if (!box.dataset.bound) {
      box.dataset.bound = '1';
      box.addEventListener('click', function (e) {
        var t = e.target.closest('[data-pa-mod]');
        if (!t) return;
        var mod = t.getAttribute('data-pa-mod');
        try { localStorage.setItem(KEY, mod); } catch (err) {}
        apply(mod);
      });
    }
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
  document.addEventListener('livewire:navigated', init);
})();
