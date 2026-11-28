// Signature pad: draw with finger/mouse or type a name. Writes a PNG data URL into the hidden input on submit.
(function () {
  document.querySelectorAll('[data-sigpad]').forEach(function (box) {
    var cv = box.querySelector('canvas'), out = box.querySelector('input[type=hidden]'), clear = box.querySelector('[data-clear]');
    var typed = box.querySelector('[data-type]'), modes = box.querySelectorAll('[data-mode]'), hint = box.querySelector('.sig-hint');
    var ctx = cv.getContext('2d'), ratio = Math.max(window.devicePixelRatio || 1, 2), drawing = false, last = null, inked = false, mode = 'draw';
    function size() {
      var w = cv.clientWidth, h = cv.clientHeight;
      cv.width = w * ratio; cv.height = h * ratio; ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
      ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#0b1f4d'; ctx.lineWidth = 2.4; inked = false; out.value = '';
      if (hint) hint.hidden = false;
      if (mode === 'type') renderTyped();
    }
    function pos(e) { var r = cv.getBoundingClientRect(); return { x: e.clientX - r.left, y: e.clientY - r.top }; }
    cv.addEventListener('pointerdown', function (e) { if (mode !== 'draw') return; drawing = true; last = pos(e); cv.setPointerCapture(e.pointerId); ctx.beginPath(); ctx.arc(last.x, last.y, 1.1, 0, 7); ctx.fillStyle = ctx.strokeStyle; ctx.fill(); mark(); e.preventDefault(); });
    cv.addEventListener('pointermove', function (e) {
      if (!drawing) return; var p = pos(e);
      ctx.beginPath(); ctx.moveTo(last.x, last.y); ctx.quadraticCurveTo(last.x, last.y, (last.x + p.x) / 2, (last.y + p.y) / 2); ctx.lineTo(p.x, p.y); ctx.stroke(); last = p; mark(); e.preventDefault();
    });
    ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (ev) { cv.addEventListener(ev, function () { if (drawing) { drawing = false; save(); } }); });
    function mark() { inked = true; if (hint) hint.hidden = true; }
    function save() { out.value = inked ? cv.toDataURL('image/png') : ''; box.dispatchEvent(new Event('sigchange', { bubbles: true })); }
    function wipe() { ctx.clearRect(0, 0, cv.width, cv.height); inked = false; out.value = ''; if (hint) hint.hidden = false; box.dispatchEvent(new Event('sigchange', { bubbles: true })); }
    function renderTyped() {
      ctx.clearRect(0, 0, cv.width, cv.height); var t = (typed.value || '').trim(); if (!t) { inked = false; out.value = ''; if (hint) hint.hidden = false; return; }
      var w = cv.clientWidth, h = cv.clientHeight, fs = Math.min(54, h * 0.5);
      ctx.fillStyle = '#0b1f4d'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
      do { ctx.font = 'italic ' + fs + 'px "Segoe Script","Brush Script MT","Snell Roundhand","Apple Chancery",cursive'; fs -= 2; } while (ctx.measureText(t).width > w - 30 && fs > 14);
      ctx.fillText(t, w / 2, h / 2); mark(); save();
    }
    if (clear) clear.addEventListener('click', function () { wipe(); if (typed) typed.value = ''; });
    if (typed) typed.addEventListener('input', renderTyped);
    modes.forEach(function (b) {
      b.addEventListener('click', function () {
        mode = b.dataset.mode; modes.forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
        box.classList.toggle('typing', mode === 'type'); wipe(); if (typed) { typed.value = ''; if (mode === 'type') typed.focus(); }
      });
    });
    window.addEventListener('resize', function () { if (!inked) size(); });
    // A pad inside a closed "Sign differently" section has no size until it opens
    var det = box.closest('details'); if (det) det.addEventListener('toggle', function () { if (det.open && !inked) size(); });
    size();
  });
})();
