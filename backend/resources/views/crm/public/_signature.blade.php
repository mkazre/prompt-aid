{{-- Draw-your-signature box. Writes a PNG data URL into the hidden "signature" input of the surrounding form. --}}
<div class="pa-formrow">
  <label class="pa-label">Sign here <span style="font-weight:400;color:var(--pa-muted)">(with your finger, mouse or stylus)</span></label>
  <div style="position:relative;border:1.5px dashed #B8B3A8;border-radius:10px;background:#fff">
    <canvas data-sig-pad style="display:block;width:100%;height:170px;touch-action:none;cursor:crosshair" aria-label="Signature box"></canvas>
    <button type="button" data-sig-clear style="position:absolute;top:8px;right:8px;font-size:12px;background:#f4f2ee;border:0;border-radius:6px;padding:4px 10px;cursor:pointer">Clear</button>
  </div>
  <input type="hidden" name="signature" data-sig-value>
</div>
@once
@push('scripts')
<script>
document.querySelectorAll('[data-sig-pad]').forEach(function (canvas) {
  var form = canvas.closest('form'), out = form.querySelector('[data-sig-value]'), ctx = canvas.getContext('2d'), drawing = false, inked = false, last = null;
  function size() {
    var r = canvas.getBoundingClientRect(), ratio = Math.max(window.devicePixelRatio || 1, 1);
    canvas.width = r.width * ratio; canvas.height = r.height * ratio;
    ctx.setTransform(ratio, 0, 0, ratio, 0, 0); ctx.lineWidth = 2.2; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#101012';
    inked = false; out.value = '';
  }
  function pos(e) { var r = canvas.getBoundingClientRect(); return { x: e.clientX - r.left, y: e.clientY - r.top }; }
  canvas.addEventListener('pointerdown', function (e) { drawing = true; last = pos(e); canvas.setPointerCapture(e.pointerId); e.preventDefault(); });
  canvas.addEventListener('pointermove', function (e) {
    if (!drawing) return;
    var p = pos(e); ctx.beginPath(); ctx.moveTo(last.x, last.y); ctx.lineTo(p.x, p.y); ctx.stroke(); last = p; inked = true;
  });
  function end() { if (drawing && inked) { out.value = canvas.toDataURL('image/png'); } drawing = false; }
  canvas.addEventListener('pointerup', end); canvas.addEventListener('pointercancel', end);
  form.querySelector('[data-sig-clear]').addEventListener('click', function () { ctx.clearRect(0, 0, canvas.width, canvas.height); inked = false; out.value = ''; });
  form.addEventListener('submit', function (e) {
    if (form.querySelector('[name=decision]') && form.querySelector('[name=decision]').value !== 'accept') return;
    if (!out.value) { e.preventDefault(); alert('Please sign in the box first.'); }
  });
  size(); window.addEventListener('resize', function () { if (!inked) size(); });
});
</script>
@endpush
@endonce
