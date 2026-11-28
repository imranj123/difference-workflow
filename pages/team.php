<?php
$u = require_role('admin', 'manager', 'designer');
$rooms = team_rooms($u);
$room = (string)get('room', 'all');
if (!team_room_ok($room, $u)) $room = 'all';
$cur = array_values(array_filter($rooms, fn($r) => $r['room'] === $room))[0] ?? $rooms[0];
$preview = function (?array $l): string {
    if (!$l) return 'No messages yet';
    return ($l['sticker'] ? 'Sticker: ' . (sticker_label($l['sticker']) ?? 'removed') : (!empty($l['image']) ? ($l['image_mime'] === 'image/gif' ? 'GIF' : 'Photo') . ($l['body'] ? ': ' . mb_strimwidth((string)$l['body'], 0, 40, '…') : '') : mb_strimwidth((string)$l['body'], 0, 50, '…')));
};
page_start('Team chat', 'team');
?>
<div class="tchat<?= get('room') !== '' ? ' in-room' : '' ?>" data-team data-room="<?= h($room) ?>">
  <aside class="tc-rooms" aria-label="Chats">
    <h1>Team chat</h1>
    <p class="muted small">Just the team. Clients can't see this.</p>
    <nav>
      <?php foreach ($rooms as $r): ?>
        <a class="tc-room<?= $r['room'] === $room ? ' on' : '' ?>" href="<?= h(url('team', ['room' => $r['room']])) ?>" data-room-link="<?= h($r['room']) ?>"<?= $r['room'] === $room ? ' aria-current="page"' : '' ?>>
          <?php if ($r['user']): ?><?= avatar($r['name'], 36) ?><?php else: ?><span class="av all" style="width:36px;height:36px">#</span><?php endif; ?>
          <span class="grow"><b><?= h($r['name']) ?></b><small><?= h($preview($r['last'])) ?></small></span>
          <span class="count" data-unread="<?= h($r['room']) ?>"<?= $r['unread'] ? '' : ' hidden' ?>><?= (int)$r['unread'] ?></span>
        </a>
      <?php endforeach; ?>
    </nav>
  </aside>
  <section class="tc-pane" aria-label="<?= h($cur['name']) ?>">
    <header class="tc-head"><a class="tc-back" href="<?= h(url('team')) ?>" aria-label="All chats"><?= icon('back') ?></a>
      <?php if ($cur['user']): ?><?= avatar($cur['name'], 34) ?><?php else: ?><span class="av all" style="width:34px;height:34px">#</span><?php endif; ?>
      <div><b><?= h($cur['name']) ?></b><small class="muted"><?= h($cur['user'] ? $cur['sub'] : 'Everyone on the team') ?></small></div></header>
    <div class="tc-drop" id="tcDrop" hidden>Drop photos or GIFs to share</div>
    <div class="tc-msgs" id="tcMsgs" aria-live="polite"><p class="muted center tc-empty" id="tcEmpty" hidden>No messages yet. Say hi 👋</p></div>
    <div class="tc-stickers" id="tcStickers" hidden>
      <div class="tcs-tabs" role="tablist"><button type="button" class="on" data-tab="stk" role="tab" aria-selected="true">Stickers</button><button type="button" data-tab="own" role="tab" aria-selected="false">Our stickers</button><button type="button" data-tab="emo" role="tab" aria-selected="false">Big emoji</button></div>
      <div class="tcs-grid" data-pane="stk"><?php foreach (STICKERS as $slug => $label): ?><button type="button" data-sticker="<?= h($slug) ?>" title="<?= h($label) ?>"><img src="<?= h(sticker_url($slug)) ?>" alt="<?= h($label) ?>" loading="lazy"></button><?php endforeach; ?></div>
      <div class="tcs-own" data-pane="own" hidden>
        <div class="tcs-grid" id="ownGrid"></div>
        <p class="muted small tcs-note">Add your own: PNG, JPG, GIF (animated is fine) or WebP, up to 3 MB. Everyone on the team can use them.</p>
        <p class="small tcs-err" id="ownErr" role="alert" hidden></p>
      </div>
      <div class="tcs-grid emo" data-pane="emo" hidden><?php foreach (BIG_EMOJI as $e): ?><button type="button" data-emoji="<?= h($e) ?>"><?= $e ?></button><?php endforeach; ?></div>
    </div>
    <div class="tc-replying" id="tcReplying" hidden><div class="grow"><b id="tcRepWho"></b><span id="tcRepText"></span></div><button type="button" class="icon-btn" id="tcRepX" aria-label="Cancel reply">&times;</button></div>
    <form class="tc-form" id="tcForm">
      <button type="button" class="icon-btn tc-stk-btn" id="tcStkBtn" aria-label="Stickers" aria-expanded="false" title="Stickers"><?= icon('smile', 22) ?></button>
      <label class="icon-btn tc-att" title="Share photos or GIFs" aria-label="Share photos or GIFs"><?= icon('clip', 21) ?><input type="file" id="tcFile" accept="image/png,image/jpeg,image/gif,image/webp" multiple class="sr"></label>
      <textarea id="tcInput" rows="1" placeholder="Message <?= h($cur['user'] ? explode(' ', $cur['name'])[0] : 'the team') ?>" aria-label="Message"></textarea>
      <button class="btn pri tc-send" aria-label="Send"><?= icon('send', 18) ?></button>
    </form>
  </section>
</div>
<script>window.OWN_STICKERS = <?= json_encode(array_map(fn($s) => sticker_json($s, $u), custom_stickers()), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script>
(() => {
  const box = document.querySelector('[data-team]'), room = box.dataset.room, list = document.getElementById('tcMsgs'), empty = document.getElementById('tcEmpty');
  const input = document.getElementById('tcInput'), form = document.getElementById('tcForm'), stk = document.getElementById('tcStickers'), stkBtn = document.getElementById('tcStkBtn');
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const linkify = (s) => esc(s).replace(/(https?:\/\/[^\s<]+)/g, '<a href="$1" target="_blank" rel="noopener noreferrer">$1</a>').replace(/\n/g, '<br>');
  const onlyEmoji = (s) => /^(\p{Extended_Pictographic}|\p{Emoji_Component}|‍|️|\s){1,8}$/u.test(s) && !/[0-9#*]/.test(s);
  let last = 0, lastDay = '', lastWho = '', busy = false, replyTo = null;
  const repBox = document.getElementById('tcReplying');
  const setReply = (r) => {
    replyTo = r;
    repBox.hidden = !r;
    if (r) { document.getElementById('tcRepWho').textContent = 'Replying to ' + r.who; document.getElementById('tcRepText').textContent = r.text; input.focus(); }
  };
  document.getElementById('tcRepX').addEventListener('click', () => setReply(null));
  const call = async (a, data) => {
    const fd = new FormData(); fd.append('csrf', DW.csrf); fd.append('room', room);
    Object.entries(data).forEach(([k, v]) => fd.append(k, v));
    const r = await fetch(DW.base + '/api.php?a=' + a, { method: 'POST', body: fd, credentials: 'same-origin' });
    const j = await r.json(); if (!r.ok || j.error) throw new Error(j.error || 'Failed'); return j;
  };
  const add = (msgs) => {
    const near = list.scrollHeight - list.scrollTop - list.clientHeight < 120;
    msgs.forEach((m) => {
      if (m.id <= last) return; last = m.id;
      if (m.day !== lastDay) { lastDay = m.day; lastWho = ''; list.insertAdjacentHTML('beforeend', '<div class="tc-day"><span>' + esc(m.dayLabel) + '</span></div>'); }
      const same = lastWho === m.who; lastWho = m.who;
      const big = !m.sticker && onlyEmoji(m.body);
      const pic = m.image ? '<a class="tc-img' + (m.image.gif ? ' gif' : '') + '" href="' + esc(m.image.url) + '" data-view><img src="' + esc(m.image.url) + '" alt="' + (m.image.gif ? 'GIF' : 'Photo') + ' from ' + esc(m.who) + '" loading="lazy"' + (m.image.w ? ' width="' + m.image.w + '" height="' + m.image.h + '"' : '') + '>' + (m.image.gif ? '<span class="gif-tag">GIF</span>' : '') + '</a>' : '';
      if (m.deleted) {
        list.insertAdjacentHTML('beforeend', '<div class="tc-msg' + (m.mine ? ' mine' : '') + ' gone" id="tm' + m.id + '"><span class="tc-av-space"></span><div class="tc-col"><div class="tc-bubble tc-deleted">' + (m.mine ? 'You deleted this message' : 'This message was deleted') + '</div><span class="tc-time">' + esc(m.time) + '</span></div></div>');
        return;
      }
      const inner = m.image ? pic + (m.body ? '<div class="tc-bubble">' + linkify(m.body) + '</div>' : '') : m.sticker ? (m.sticker.gone ? '<div class="tc-bubble muted"><i>Sticker removed</i></div>' : '<img class="tc-sticker" src="' + esc(m.sticker.url) + '" alt="' + esc(m.sticker.label) + '">') : '<div class="tc-bubble' + (big ? ' big' : '') + '">' + (big ? esc(m.body) : linkify(m.body)) + '</div>';
      const quote = m.reply ? '<button type="button" class="tc-quote" data-goto="' + m.reply.id + '"><b>' + esc(m.reply.who) + '</b><span>' + esc(m.reply.text) + '</span></button>' : '';
      const preview = m.sticker ? 'Sticker: ' + (m.sticker.label || '') : m.image ? (m.image.gif ? 'GIF' : 'Photo') + (m.body ? ': ' + m.body : '') : m.body;
      list.insertAdjacentHTML('beforeend', '<div class="tc-msg' + (m.mine ? ' mine' : '') + (same && !m.reply ? ' cont' : '') + '" id="tm' + m.id + '" data-id="' + m.id + '" data-who="' + esc(m.mine ? 'yourself' : m.who) + '" data-text="' + esc(String(preview || '').slice(0, 120)) + '">' +
        (m.mine || same ? '<span class="tc-av-space"></span>' : '<span class="av" style="width:30px;height:30px;background:' + esc(m.color) + '">' + esc(m.initials) + '</span>') +
        '<div class="tc-col">' + (!m.mine && (!same || m.reply) && room === 'all' ? '<b class="tc-who">' + esc(m.who) + '</b>' : '') + quote + inner + '<span class="tc-time">' + esc(m.time) + '</span></div>' +
        (m.canDelete ? '<button type="button" class="tc-reply-btn tc-del-btn" data-del-msg aria-label="Delete this message" title="Delete"><svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/></svg></button>' : '') +
        '<button type="button" class="tc-reply-btn" data-reply aria-label="Reply to this message" title="Reply"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 14 4 9l5-5"/><path d="M4 9h10a6 6 0 0 1 6 6v5"/></svg></button></div>');
    });
    empty.hidden = last > 0;
    if (near || msgs.some((m) => m.mine)) list.scrollTop = list.scrollHeight;
  };
  // Show messages deleted elsewhere (or by you) as deleted
  const markDeleted = (ids) => (ids || []).forEach((id) => {
    const el = document.getElementById('tm' + id);
    if (!el || el.classList.contains('gone')) return;
    el.classList.add('gone'); el.classList.remove('cont');
    const col = el.querySelector('.tc-col'), mine = el.classList.contains('mine');
    el.querySelectorAll('.tc-reply-btn').forEach((b) => b.remove());
    const time = col.querySelector('.tc-time'), who = col.querySelector('.tc-who');
    col.innerHTML = (who ? who.outerHTML : '') + '<div class="tc-bubble tc-deleted">' + (mine ? 'You deleted this message' : 'This message was deleted') + '</div>' + (time ? time.outerHTML : '');
    document.querySelectorAll('[data-goto="' + id + '"] span').forEach((s) => { s.textContent = 'Message deleted'; });
  });
  const badges = (unread) => document.querySelectorAll('[data-unread]').forEach((b) => {
    const n = unread[b.dataset.unread] || 0; b.textContent = n; b.hidden = !n;
  });
  const poll = async (first) => {
    if (busy) return; busy = true;
    try { const j = await call('team_poll', { after: last }); add(j.messages); markDeleted(j.deleted); badges(j.unread); if (first) list.scrollTop = list.scrollHeight; } catch (e) { /* try again */ }
    busy = false;
  };
  const send = async (data) => {
    const rt = replyTo ? { reply_to: replyTo.id } : {};
    setReply(null);
    try { const j = await call('team_send', Object.assign({ after: last }, rt, data)); add(j.messages); } catch (e) { alert(e.message); }
  };
  // Reply: the arrow on a message (or double-click it); tap a quote to jump to the original
  list.addEventListener('click', async (e) => {
    const del = e.target.closest('[data-del-msg]');
    if (del) {
      const msg = del.closest('.tc-msg');
      if (!confirm('Delete this message for everyone?')) return;
      try { const j = await call('team_delete', { after: last, id: msg.dataset.id }); add(j.messages); markDeleted(j.deleted); } catch (err) { alert(err.message); }
      return;
    }
    const b = e.target.closest('[data-reply]');
    if (b) { const msg = b.closest('.tc-msg'); setReply({ id: msg.dataset.id, who: msg.dataset.who, text: msg.dataset.text }); return; }
    const g = e.target.closest('[data-goto]');
    if (g) { const o = document.getElementById('tm' + g.dataset.goto); if (o) { o.scrollIntoView({ block: 'center', behavior: 'smooth' }); o.classList.remove('flash-msg'); void o.offsetWidth; o.classList.add('flash-msg'); } }
  });
  list.addEventListener('dblclick', (e) => {
    const msg = e.target.closest('.tc-msg'); if (!msg || e.target.closest('a,button')) return;
    setReply({ id: msg.dataset.id, who: msg.dataset.who, text: msg.dataset.text });
  });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && replyTo) setReply(null); });
  // Photos and GIFs: the paperclip, paste (Ctrl+V) or drag and drop. Text in the box goes with the first one as a caption.
  const sending = (n) => { let el = document.getElementById('tcSending'); if (!n) { if (el) el.remove(); return; } if (!el) { list.insertAdjacentHTML('beforeend', '<p class="muted small tc-sending" id="tcSending"></p>'); el = document.getElementById('tcSending'); } el.textContent = 'Sending ' + n + ' image' + (n > 1 ? 's' : '') + '…'; list.scrollTop = list.scrollHeight; };
  const shareImages = async (files) => {
    files = files.filter((f) => /^image\/(png|jpeg|gif|webp)$/.test(f.type));
    if (!files.length) { alert('Share PNG, JPG, GIF or WebP images.'); return; }
    let left = files.length, caption = input.value.trim();
    if (caption) { input.value = ''; input.style.height = ''; }
    for (const f of files) {
      sending(left);
      if (f.size > 10 * 1048576) { alert(f.name + ' is over 10 MB.'); left--; continue; }
      const fd = new FormData(); fd.append('csrf', DW.csrf); fd.append('room', room); fd.append('after', last); fd.append('image', f, f.name || 'pasted.png');
      if (caption) { fd.append('body', caption); caption = ''; }
      if (replyTo) { fd.append('reply_to', replyTo.id); setReply(null); }
      try { const r = await fetch(DW.base + '/api.php?a=team_send', { method: 'POST', body: fd, credentials: 'same-origin' }); const j = await r.json(); if (j.error) throw new Error(j.error); add(j.messages); }
      catch (err) { alert((f.name || 'Image') + ': ' + err.message); }
      left--;
    }
    sending(0);
  };
  const fileIn = document.getElementById('tcFile');
  fileIn.addEventListener('change', () => { shareImages([...fileIn.files]); fileIn.value = ''; });
  input.addEventListener('paste', (e) => {
    const imgs = [...(e.clipboardData?.files || [])].filter((f) => /^image\//.test(f.type));
    if (imgs.length) { e.preventDefault(); shareImages(imgs); }
  });
  const pane = box.querySelector('.tc-pane'), drop = document.getElementById('tcDrop');
  let depth = 0;
  pane.addEventListener('dragenter', (e) => { if ([...e.dataTransfer.types].includes('Files')) { depth++; drop.hidden = false; } });
  pane.addEventListener('dragleave', () => { if (--depth <= 0) { depth = 0; drop.hidden = true; } });
  pane.addEventListener('dragover', (e) => { if ([...e.dataTransfer.types].includes('Files')) e.preventDefault(); });
  pane.addEventListener('drop', (e) => { e.preventDefault(); depth = 0; drop.hidden = true; shareImages([...e.dataTransfer.files]); });
  // Tap a photo to see it full size
  list.addEventListener('click', (e) => {
    const a = e.target.closest('[data-view]'); if (!a) return;
    e.preventDefault();
    const v = document.createElement('div'); v.className = 'tc-viewer'; v.setAttribute('role', 'dialog'); v.setAttribute('aria-label', 'Photo');
    v.innerHTML = '<img src="' + esc(a.href) + '" alt=""><div class="tcv-bar"><a class="btn sm" href="' + esc(a.href) + '&dl=1">Download</a><button type="button" class="btn sm">Close</button></div>';
    const close = () => { v.remove(); document.removeEventListener('keydown', key); };
    const key = (k) => { if (k.key === 'Escape') close(); };
    v.addEventListener('click', (k) => { if (k.target === v || k.target.tagName === 'BUTTON') close(); });
    document.addEventListener('keydown', key);
    document.body.appendChild(v); v.querySelector('button').focus();
  });
  form.addEventListener('submit', (e) => {
    e.preventDefault();
    const v = input.value.trim(); if (!v) return;
    input.value = ''; input.style.height = ''; send({ body: v }); input.focus();
  });
  input.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); form.requestSubmit(); } });
  input.addEventListener('input', () => { input.style.height = 'auto'; input.style.height = Math.min(140, input.scrollHeight) + 'px'; });
  stkBtn.addEventListener('click', () => { stk.hidden = !stk.hidden; stkBtn.setAttribute('aria-expanded', String(!stk.hidden)); });
  stk.addEventListener('click', (e) => {
    const t = e.target.closest('[data-tab]');
    if (t) { stk.querySelectorAll('[data-tab]').forEach((b) => { b.classList.toggle('on', b === t); b.setAttribute('aria-selected', String(b === t)); }); stk.querySelectorAll('[data-pane]').forEach((p) => { p.hidden = p.dataset.pane !== t.dataset.tab; }); return; }
    const s = e.target.closest('[data-sticker]'); if (s) { send({ sticker: s.dataset.sticker }); stk.hidden = true; stkBtn.setAttribute('aria-expanded', 'false'); return; }
    const em = e.target.closest('[data-emoji]'); if (em) { send({ body: em.dataset.emoji }); stk.hidden = true; stkBtn.setAttribute('aria-expanded', 'false'); }
  });
  // Our stickers: add from a file, remove your own
  const ownGrid = document.getElementById('ownGrid'), ownErr = document.getElementById('ownErr');
  const renderOwn = (list) => {
    ownGrid.innerHTML = '<label class="tcs-add" title="Add stickers"><input type="file" accept="image/png,image/jpeg,image/gif,image/webp" multiple class="sr" id="ownFile"><span>+</span><small>Add</small></label>' +
      list.map((s) => '<div class="tcs-cell"><button type="button" data-sticker="' + esc(s.slug) + '" title="' + esc(s.name + (s.by ? ' · added by ' + s.by : '')) + '"><img src="' + esc(s.url) + '" alt="' + esc(s.name) + '" loading="lazy"></button>' +
        (s.canDelete ? '<button type="button" class="tcs-del" data-del="' + esc(s.slug.slice(2)) + '" aria-label="Remove sticker ' + esc(s.name) + '">&times;</button>' : '') + '</div>').join('');
    document.getElementById('ownFile').addEventListener('change', async (e) => {
      ownErr.hidden = true;
      for (const f of [...e.target.files]) {
        const fd = new FormData(); fd.append('csrf', DW.csrf); fd.append('file', f); fd.append('name', f.name.replace(/\.[^.]+$/, ''));
        try { const r = await fetch(DW.base + '/api.php?a=sticker_add', { method: 'POST', body: fd, credentials: 'same-origin' }); const j = await r.json(); if (j.error) throw new Error(f.name + ': ' + j.error); renderOwn(j.stickers); }
        catch (err) { ownErr.textContent = err.message; ownErr.hidden = false; }
      }
    });
  };
  renderOwn(window.OWN_STICKERS || []);
  ownGrid.addEventListener('click', async (e) => {
    const d = e.target.closest('[data-del]'); if (!d) return;
    e.stopPropagation();
    if (!confirm('Remove this sticker for everyone? Messages that used it will say "Sticker removed".')) return;
    const fd = new FormData(); fd.append('csrf', DW.csrf); fd.append('id', d.dataset.del);
    try { const r = await fetch(DW.base + '/api.php?a=sticker_delete', { method: 'POST', body: fd, credentials: 'same-origin' }); const j = await r.json(); if (j.error) throw new Error(j.error); renderOwn(j.stickers); }
    catch (err) { ownErr.textContent = err.message; ownErr.hidden = false; }
  });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !stk.hidden) { stk.hidden = true; stkBtn.setAttribute('aria-expanded', 'false'); stkBtn.focus(); } });
  poll(true);
  setInterval(() => { if (!document.hidden) poll(false); }, 4000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(false); });
  if (matchMedia('(min-width: 801px)').matches) input.focus();
})();
</script>
<?php page_end();
