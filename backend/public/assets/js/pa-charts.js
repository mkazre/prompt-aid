/* Hover tooltips for the SVG charts (x-pa.bars / x-pa.area / x-pa.donut). Event delegation,
   so it keeps working after Livewire re-renders and SPA navigation. */
(function () {
    'use strict';
    function chartOf(el) { return el.closest('.pa-chart'); }
    document.addEventListener('mouseover', function (e) {
        var hit = e.target.closest && e.target.closest('[data-tip]');
        if (!hit) return;
        var chart = chartOf(hit); if (!chart) return;
        var tip = chart.querySelector(':scope > .pa-tip'); if (!tip) return;
        var svg = hit.ownerSVGElement || hit.closest('svg');
        var box = chart.getBoundingClientRect(), sb = svg.getBoundingClientRect(), hb = hit.getBoundingClientRect();
        var vb = svg.viewBox.baseVal, sx = sb.width / (vb.width || sb.width), sy = sb.height / (vb.height || sb.height);
        var x = hit.dataset.tipX ? sb.left - box.left + parseFloat(hit.dataset.tipX) * sx : hb.left - box.left + hb.width / 2;
        var y = hit.dataset.tipY ? sb.top - box.top + parseFloat(hit.dataset.tipY) * sy : hb.top - box.top;
        tip.innerHTML = hit.dataset.tip;
        tip.style.left = Math.max(60, Math.min(box.width - 60, x)) + 'px';
        tip.style.top = y + 'px';
        tip.classList.add('on');
        var dot = chart.querySelector('.pa-hover-dot');
        if (hit.dataset.dot && hit.dataset.tipX) {
            if (!dot) { dot = document.createElementNS('http://www.w3.org/2000/svg', 'circle'); dot.setAttribute('class', 'pa-hover-dot pa-dot'); dot.setAttribute('r', '5'); svg.appendChild(dot); }
            dot.setAttribute('cx', hit.dataset.tipX); dot.setAttribute('cy', hit.dataset.tipY); dot.setAttribute('fill', hit.dataset.dot); dot.style.display = '';
        }
    });
    document.addEventListener('mouseout', function (e) {
        var hit = e.target.closest && e.target.closest('[data-tip]');
        if (!hit || (e.relatedTarget && hit.contains(e.relatedTarget))) return;
        var chart = chartOf(hit); if (!chart) return;
        var tip = chart.querySelector(':scope > .pa-tip'); if (tip) tip.classList.remove('on');
        var dot = chart.querySelector('.pa-hover-dot'); if (dot) dot.style.display = 'none';
    });
})();
