// Ideation mood board: cards you can drag around, like, star (shortlist), edit and remove.
// Pictures are shrunk in the browser before upload, so big phone photos go up quickly.
(() => {
  const root = document.getElementById('moodboard');
  if (!root) return;
  const board = root.dataset.board, lead = root.dataset.lead === '1', closed = root.dataset.closed === '1';
  const canvas = root.querySelector('.mb-canvas'), scroller = root.querySelector('.mb-scroll');
  const dlg = document.getElementById('mbDialog');
  const onlyShort = root.querySelector('[data-only-short]');
  let items = [], dragging = null, mode = 'note', editing = null;
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const phone = () => window.matchMedia('(max-width: 700px)').matches;
  // Zoom: the canvas is scaled with CSS zoom, card positions stay in canvas pixels
  let z = 1; try { z = parseFloat(localStorage.getItem('mbZoom')) || 1; } catch (_) {}
  const zl = root.querySelector('[data-zoom-label]');
  function setZoom(nz, cx, cy) {
    nz = Math.min(2, Math.max(0.25, Math.round(nz * 100) / 100));
    if (phone()) nz = 1;
    const r = scroller.getBoundingClientRect();
    cx = cx ?? r.width / 2; cy = cy ?? r.height / 2;
    const px = (scroller.scrollLeft + cx) / z, py = (scroller.scrollTop + cy) / z;
    z = nz; canvas.style.zoom = z; if (zl) zl.textContent = Math.round(z * 100) + '%';
    scroller.scrollLeft = px * z - cx; scroller.scrollTop = py * z - cy;
    try { localStorage.setItem('mbZoom', z); } catch (_) {}
  }
  function fit() {
    let mx = 0, my = 0; items.forEach((i) => { mx = Math.max(mx, i.x + 280); my = Math.max(my, i.y + 360); });
    if (!mx) return setZoom(1);
    setZoom(Math.min(1, (scroller.clientWidth - 20) / mx, (scroller.clientHeight - 20) / my)); scroller.scrollTo(0, 0);
  }
  root.addEventListener('click', (e) => {
    const b = e.target.closest('[data-zoom]'); if (!b) return;
    const k = b.dataset.zoom;
    if (k === 'in') setZoom(z * 1.2); else if (k === 'out') setZoom(z / 1.2); else if (k === 'fit') fit(); else if (k === 'reset') setZoom(1);
    else if (k === 'full') { root.classList.toggle('full'); document.body.classList.toggle('mb-full'); }
  });
  scroller.addEventListener('wheel', (e) => {
    if (!e.ctrlKey && !e.metaKey) return;
    e.preventDefault(); const r = scroller.getBoundingClientRect();
    setZoom(z * (e.deltaY < 0 ? 1.1 : 1 / 1.1), e.clientX - r.left, e.clientY - r.top);
  }, { passive: false });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && root.classList.contains('full')) { root.classList.remove('full'); document.body.classList.remove('mb-full'); } });
  // Drag the empty canvas to pan around
  let pan = null;
  scroller.addEventListener('pointerdown', (e) => {
    if (phone() || e.button !== 0 || e.target.closest('.mb-card')) return;
    pan = { x: e.clientX, y: e.clientY, l: scroller.scrollLeft, t: scroller.scrollTop }; scroller.classList.add('panning');
  });
  window.addEventListener('pointermove', (e) => { if (pan) { scroller.scrollLeft = pan.l - (e.clientX - pan.x); scroller.scrollTop = pan.t - (e.clientY - pan.y); } });
  window.addEventListener('pointerup', () => { pan = null; scroller.classList.remove('panning'); });
  setTimeout(() => setZoom(z), 0);

  async function call(a, data = {}, file) {
    const fd = new FormData(); fd.append('csrf', DW.csrf); fd.append('board_id', board);
    Object.entries(data).forEach(([k, v]) => fd.append(k, v)); if (file) fd.append('file', file, 'picture.jpg');
    const r = await fetch(DW.base + '/api.php?a=' + a, { method: 'POST', body: fd, credentials: 'same-origin' });
    let j = {}; try { j = await r.json(); } catch (e) { j = { error: 'The server sent an unexpected reply.' }; }
    if (!r.ok || j.error) throw new Error(j.error || 'Something went wrong');
    return j;
  }
  const load = (j) => { items = j.items; render(); };
  const refresh = () => call('idea_list').then(load).catch(() => {});

  function cardHtml(i) {
    const head = i.kind === 'link' ? `<a class="mb-host" href="${esc(i.url)}" target="_blank" rel="noopener">${esc(i.host || 'Link')} ↗</a>` : '';
    const pic = i.thumb ? `<img src="${esc(i.thumb)}" alt="" loading="lazy" draggable="false" onerror="this.remove()">` : '';
    return `${pic}<div class="mb-c-body">${head}${i.title ? `<b>${esc(i.title)}</b>` : ''}${i.body ? `<p>${esc(i.body)}</p>` : ''}</div>
      <div class="mb-c-foot"><span class="mb-by">${esc(i.by)}</span>
        <button type="button" class="mb-ic like${i.liked ? ' on' : ''}" data-act="like" aria-label="Like" aria-pressed="${i.liked}">♥ <span>${i.likes || ''}</span></button>
        ${lead ? `<button type="button" class="mb-ic star${i.short ? ' on' : ''}" data-act="short" aria-label="${i.short ? 'Remove from shortlist' : 'Shortlist'}" aria-pressed="${i.short}">★</button>` : (i.short ? '<span class="mb-ic star on" title="Shortlisted">★</span>' : '')}
        ${i.canEdit ? `<button type="button" class="mb-ic" data-act="edit" aria-label="Edit">✎</button><button type="button" class="mb-ic" data-act="del" aria-label="Remove">×</button>` : ''}
      </div>`;
  }
  function render() {
    const show = items.filter((i) => !onlyShort.checked || i.short);
    canvas.querySelector('.mb-empty').hidden = show.length > 0;
    const keep = new Set(show.map((i) => String(i.id)));
    canvas.querySelectorAll('.mb-card').forEach((el) => { if (!keep.has(el.dataset.id)) el.remove(); });
    let maxX = 2600, maxY = 1700;
    show.forEach((i) => {
      let el = canvas.querySelector(`.mb-card[data-id="${i.id}"]`);
      const sig = JSON.stringify([i.title, i.body, i.thumb, i.likes, i.liked, i.short, i.color]);
      if (!el) { el = document.createElement('article'); el.className = 'mb-card'; el.dataset.id = i.id; canvas.appendChild(el); }
      if (el.dataset.sig !== sig) { el.innerHTML = cardHtml(i); el.dataset.sig = sig; }
      el.classList.toggle('short', i.short); el.classList.toggle('k-' + i.kind, true);
      el.style.background = i.color;
      if (dragging?.el !== el) { el.style.left = i.x + 'px'; el.style.top = i.y + 'px'; }
      maxX = Math.max(maxX, i.x + 900); maxY = Math.max(maxY, i.y + 900);
    });
    canvas.style.width = maxX + 'px'; canvas.style.height = maxY + 'px';
  }

  // Drag to arrange (not on phones: there the board is a simple column)
  canvas.addEventListener('pointerdown', (e) => {
    const el = e.target.closest('.mb-card');
    if (!el || phone() || e.target.closest('button, a') || e.button !== 0) return;
    const i = items.find((x) => String(x.id) === el.dataset.id); if (!i || (!i.canEdit && !lead)) return;
    dragging = { el, i, sx: e.clientX, sy: e.clientY, ox: i.x, oy: i.y, moved: false };
    el.setPointerCapture(e.pointerId); el.classList.add('lift');
  });
  canvas.addEventListener('pointermove', (e) => {
    if (!dragging) return;
    const dx = (e.clientX - dragging.sx) / z, dy = (e.clientY - dragging.sy) / z;
    if (Math.abs(dx) + Math.abs(dy) > 3) dragging.moved = true;
    dragging.el.style.left = Math.max(0, dragging.ox + dx) + 'px'; dragging.el.style.top = Math.max(0, dragging.oy + dy) + 'px';
  });
  const drop = () => {
    if (!dragging) return;
    const d = dragging; dragging = null; d.el.classList.remove('lift');
    if (!d.moved) return;
    d.i.x = parseInt(d.el.style.left, 10); d.i.y = parseInt(d.el.style.top, 10);
    call('idea_move', { id: d.i.id, x: d.i.x, y: d.i.y }).then(load).catch((er) => alert(er.message));
  };
  canvas.addEventListener('pointerup', drop); canvas.addEventListener('pointercancel', drop);

  canvas.addEventListener('click', (e) => {
    const b = e.target.closest('button[data-act]'); if (!b) return;
    const id = b.closest('.mb-card').dataset.id, i = items.find((x) => String(x.id) === id);
    if (b.dataset.act === 'like') call('idea_like', { id }).then(load).catch((er) => alert(er.message));
    if (b.dataset.act === 'short') call('idea_short', { id }).then(load).catch((er) => alert(er.message));
    if (b.dataset.act === 'del' && confirm('Remove this idea from the board?')) call('idea_delete', { id }).then(load).catch((er) => alert(er.message));
    if (b.dataset.act === 'edit') openDlg(i.kind, i);
  });

  // Where a new card lands: in view, a little staggered
  // Where a new card lands: the first free spot in view, row by row
  const taken = [];
  const spot = () => {
    const w = Math.max(560, scroller.clientWidth / z), x0 = Math.round(scroller.scrollLeft / z) + 30, y0 = Math.round(scroller.scrollTop / z) + 30;
    const cols = Math.max(1, Math.floor((w - 30) / 280));
    for (let r = 0; r < 40; r++) for (let c = 0; c < cols; c++) {
      const x = x0 + c * 280, y = y0 + r * 300;
      const busy = items.concat(taken).some((i) => Math.abs(i.x - x) < 240 && Math.abs(i.y - y) < 230);
      if (!busy) { taken.push({ x, y }); setTimeout(() => taken.shift(), 4000); return { x, y }; }
    }
    return { x: x0, y: y0 };
  };
  function openDlg(kind, item) {
    mode = kind; editing = item || null;
    dlg.querySelector('[data-dlg-title]').textContent = item ? 'Edit idea' : (kind === 'link' ? 'Add a link' : 'New note');
    dlg.querySelector('[data-f="url"]').hidden = kind !== 'link' || !!item;
    const f = dlg.querySelector('form');
    f.url.value = ''; f.title.value = item?.title || ''; f.body.value = item?.body || '';
    const c = f.querySelector(`input[name=color][value="${item?.colorKey || (kind === 'note' ? 'yellow' : 'white')}"]`); if (c) c.checked = true;
    dlg.showModal(); (kind === 'link' && !item ? f.url : f.title).focus();
  }
  dlg.addEventListener('close', () => {
    if (dlg.returnValue !== 'ok') return;
    const f = dlg.querySelector('form'), color = (f.querySelector('input[name=color]:checked') || {}).value || 'yellow';
    const req = editing ? call('idea_edit', { id: editing.id, title: f.title.value, body: f.body.value, color })
      : call('idea_add', { kind: mode, url: f.url.value, title: f.title.value, body: f.body.value, color, ...spot() });
    req.then(load).catch((er) => { alert(er.message); });
  });
  root.querySelectorAll('[data-add]').forEach((b) => b.addEventListener('click', () => openDlg(b.dataset.add)));

  // Pictures: button, drag-and-drop, paste. Shrunk to 1600 px before upload.
  function shrink(file) {
    return new Promise((res, rej) => {
      if (!file.type.startsWith('image/')) return rej(new Error('That is not a picture.'));
      if (file.type === 'image/gif') return res(file);
      const img = new Image(); img.onload = () => {
        const s = Math.min(1, 1600 / Math.max(img.width, img.height));
        const c = document.createElement('canvas'); c.width = Math.round(img.width * s); c.height = Math.round(img.height * s);
        c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
        c.toBlob((b) => (b ? res(b) : rej(new Error('Could not read that picture.'))), 'image/jpeg', 0.85);
      };
      img.onerror = () => rej(new Error('Could not read that picture.')); img.src = URL.createObjectURL(file);
    });
  }
  async function addPics(files) {
    if (closed) return;
    root.classList.add('busy');
    try {
      for (const f of files) {
        const p = spot(); const blob = await shrink(f);
        load(await call('idea_add', { kind: 'image', title: '', x: p.x, y: p.y, color: 'white' }, blob));
      }
    } catch (er) { alert(er.message); } finally { root.classList.remove('busy'); }
  }
  const picIn = root.querySelector('[data-add-pic]');
  if (picIn) picIn.addEventListener('change', () => { addPics([...picIn.files]); picIn.value = ''; });
  scroller.addEventListener('dragover', (e) => { if (e.dataTransfer?.types?.includes('Files')) { e.preventDefault(); root.classList.add('drop'); } });
  scroller.addEventListener('dragleave', () => root.classList.remove('drop'));
  scroller.addEventListener('drop', (e) => { e.preventDefault(); root.classList.remove('drop'); addPics([...e.dataTransfer.files]); });
  document.addEventListener('paste', (e) => {
    if (dlg.open || /^(INPUT|TEXTAREA)$/.test(document.activeElement?.tagName)) return;
    const fs = [...(e.clipboardData?.files || [])].filter((f) => f.type.startsWith('image/'));
    if (fs.length) { e.preventDefault(); addPics(fs); return; }
    const t = (e.clipboardData?.getData('text') || '').trim();
    if (/^https?:\/\/\S+$/.test(t) && !closed) { e.preventDefault(); call('idea_add', { kind: 'link', url: t, ...spot() }).then(load).catch((er) => alert(er.message)); }
  });
  onlyShort.addEventListener('change', render);

  refresh();
  setInterval(() => { if (!document.hidden && !dragging && !dlg.open) refresh(); }, 12000);
})();
