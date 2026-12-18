(() => {
  const DW = window.DW || {};
  const $ = (s, el = document) => el.querySelector(s);
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  const POLLS = ['ping', 'urgent', 'ann', 'team_poll', 'chat_poll'];
  const inFlight = {};
  async function api(action, data, file) {
    if (POLLS.includes(action)) {
      if (inFlight[action]) throw new Error('busy'); // the last one hasn't come back yet: skip this round
      inFlight[action] = true;
      try { return await apiCall(action, data, file); } finally { inFlight[action] = false; }
    }
    return apiCall(action, data, file);
  }
  async function apiCall(action, data, file) {
    const fd = new FormData();
    fd.append('csrf', DW.csrf);
    Object.entries(data || {}).forEach(([k, v]) => fd.append(k, v));
    if (file) fd.append('file', file);
    const ctl = new AbortController(); const timer = setTimeout(() => ctl.abort(), file ? 600000 : 20000);
    let r;
    try { r = await fetch(DW.base + '/api.php?a=' + action, { method: 'POST', body: fd, credentials: 'same-origin', signal: ctl.signal }); }
    finally { clearTimeout(timer); }
    let j = {};
    try { j = await r.json(); } catch (e) { j = { error: 'The server sent an unexpected reply.' }; }
    if (!r.ok || j.error) throw new Error(j.error || 'Request failed');
    return j;
  }

  // Mobile menu
  const menu = $('[data-menu]');
  if (menu) menu.addEventListener('click', () => {
    const side = menu.closest('.side');
    const open = side.classList.toggle('open');
    menu.setAttribute('aria-expanded', open ? 'true' : 'false');
  });

  document.addEventListener('click', (e) => {
    const c = e.target.closest('[data-copy]');
    if (c) {
      const text = c.getAttribute('data-copy');
      const done = () => { const o = c.innerHTML; c.textContent = 'Copied'; setTimeout(() => { c.innerHTML = o; }, 1500); };
      if (navigator.clipboard) navigator.clipboard.writeText(text).then(done, () => { prompt('Copy this link:', text); });
      else prompt('Copy this link:', text);
    }
    // Copying or opening WhatsApp for a client link counts as sending it
    const ls = e.target.closest('[data-link-sent]');
    if (ls) {
      const line = document.querySelector('[data-sent-line="' + ls.dataset.linkSent + '"]');
      api('link_sent', { approval_id: ls.dataset.linkSent, task_id: ls.dataset.task || '', via: ls.dataset.via }).then((j) => {
        if (j.new && line) { line.className = 'sent-line small is-sent'; line.textContent = '✓ Sent just now' + (ls.dataset.via === 'whatsapp' ? ' · WhatsApp' : ' · link copied'); const mk = ls.parentElement.querySelector('.inline-form'); if (mk) mk.remove(); }
      }).catch(() => {});
    }
    const cf = e.target.closest('[data-copy-from]');
    if (cf) {
      const src = document.querySelector(cf.getAttribute('data-copy-from'));
      const text = src ? src.innerText : '';
      const o = cf.innerHTML, done = () => { cf.textContent = 'Copied'; setTimeout(() => { cf.innerHTML = o; }, 1500); };
      if (navigator.clipboard) navigator.clipboard.writeText(text).then(done, () => {});
    }
    const k = e.target.closest('[data-confirm]');
    if (k && !confirm(k.getAttribute('data-confirm'))) e.preventDefault();
  });

  // New request: more link rows
  const addLink = $('[data-add-link]');
  if (addLink) addLink.addEventListener('click', () => {
    const rows = $('.link-rows');
    const r = rows.firstElementChild.cloneNode(true);
    r.querySelectorAll('input').forEach((i) => { i.value = ''; });
    rows.appendChild(r);
    $('input', r).focus();
  });

  // Slow forms (AI reading a plan): show that it's working so nobody clicks twice
  document.querySelectorAll('form[data-busy]').forEach((f) => f.addEventListener('submit', (e) => {
    const b = e.submitter || f.querySelector('button.pri, button');
    if (!b || f.dataset.sent) { if (f.dataset.sent) e.preventDefault(); return; }
    const hasFile = [...f.querySelectorAll('input[type=file]')].some((i) => i.files && i.files.length) || [...f.querySelectorAll('textarea')].some((t) => t.value.trim());
    f.dataset.sent = '1';
    if (b.name) { const h = document.createElement('input'); h.type = 'hidden'; h.name = b.name; h.value = b.value; f.appendChild(h); }
    setTimeout(() => { b.disabled = true; b.classList.add('busy'); b.textContent = hasFile || f.querySelector('[value=import_plan]') ? f.dataset.busy : b.textContent; }, 0);
  }));

  // "+ Add a new client" in brand pickers
  document.querySelectorAll('select[name=brand_id]').forEach((s) => {
    const f = s.closest('form') && s.closest('form').querySelector('.new-brand'); if (!f) return;
    const sync = () => { const on = s.value === '__new'; f.hidden = !on; const i = f.querySelector('input'); i.required = on; if (on) i.focus(); };
    s.addEventListener('change', sync); sync();
  });

  // Progress track: when a job has moved on since you last looked, the line fills up to the new step.
  const stepsEl = $('.steps[data-task]');
  if (stepsEl) {
    const key = 'dwStep:' + stepsEl.dataset.task, now = +stepsEl.dataset.step;
    let was = null; try { was = sessionStorage.getItem(key); sessionStorage.setItem(key, String(now)); } catch (e) {}
    if (was !== null && +was < now) stepsEl.classList.add('moved');
  }

  // New request: Design -> For social media (Static / Carousel) or For print (print specs). Reels are always social.
  const fp = $('#formatPick');
  if (fp) {
    const val = (n) => (document.querySelector('input[name=' + n + ']:checked') || {}).value;
    const show = (el, on) => { if (el) el.style.display = on ? '' : 'none'; };
    const syncFmt = () => {
      const reel = val('job_type') !== 'design', print = !reel && val('use_for') === 'print';
      show($('#usePick'), !reel);
      show($('#reelPick'), val('job_type') === 'reel');
      show(fp, !reel && !print);
      show($('#slidesN'), !reel && !print && val('design_format') === 'carousel');
      show($('#printSpecs'), print);
      show($('#platformF'), !print && val('job_type') !== 'blog');
      // Only the platforms for this kind of job (posts or videos); the others are switched off so they aren't sent
      document.querySelectorAll('#platformF [data-pf-group]').forEach((g) => {
        const on = g.dataset.pfGroup === (val('job_type') === 'reel' ? 'reel' : 'design');
        g.hidden = !on; g.querySelectorAll('input').forEach((i) => { i.disabled = !on; });
      });
    };
    // Client work or internal work: internal work uses the agency's own brand unless you pick a client brand
    const bsel = $('#brand_id'), iopt = bsel && bsel.querySelector('[data-internal-opt]');
    const syncWork = (changed) => {
      const internal = val('work_for') === 'internal';
      show($('#internalHint'), internal);
      if (!iopt) return;
      iopt.hidden = !internal; iopt.disabled = !internal;
      if (!internal && bsel.value === iopt.value) bsel.value = '';
      if (internal && changed && !bsel.value) bsel.value = iopt.value;
    };
    document.querySelectorAll('input[name=work_for]').forEach((r) => r.addEventListener('change', () => syncWork(true)));
    syncWork(false);
    document.querySelectorAll('input[name=job_type],input[name=design_format],input[name=use_for]').forEach((r) => r.addEventListener('change', syncFmt));
    syncFmt();
  }
  // Blog writing: word count, keep unsaved text, and send the latest text with "Submit"
  const bb = $('#blogBody');
  if (bb) {
    const wc = $('#blogWords');
    let dirty = false;
    const count = () => { const n = (bb.value.trim().match(/\S+/g) || []).length; if (wc) wc.textContent = n + ' word' + (n === 1 ? '' : 's'); };
    bb.addEventListener('input', () => { dirty = true; count(); });
    count();
    bb.form.addEventListener('submit', () => { dirty = false; });
    document.querySelectorAll('[data-blog-copy]').forEach((h) => h.form.addEventListener('submit', () => { h.value = bb.value; dirty = false; }));
    window.addEventListener('beforeunload', (e) => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
  }
  // Team analytics: hover a day to see its number; the current month refreshes every minute
  const bindChart = () => document.querySelectorAll('[data-ana-chart]').forEach((c) => {
    const tip = c.querySelector('.ana-tip'), svg = c.querySelector('svg');
    c.querySelectorAll('g[data-tip]').forEach((g) => {
      const on = () => { const r = g.getBoundingClientRect(), b = c.getBoundingClientRect(); tip.textContent = g.dataset.tip; tip.style.left = (r.left - b.left + r.width / 2) + 'px'; tip.hidden = false; };
      g.addEventListener('mouseenter', on); g.addEventListener('click', on);
    });
    svg.addEventListener('mouseleave', () => { tip.hidden = true; });
  });
  bindChart();
  const ana = $('#anaBody');
  if (ana && ana.dataset.live) setInterval(() => {
    if (document.hidden) return;
    fetch(ana.dataset.live, { credentials: 'same-origin' }).then((r) => r.ok ? r.text() : null).then((html) => { if (html) { ana.innerHTML = html; bindChart(); } }).catch(() => {});
  }, 60000);
  // Online / away: tell the server we're here while this tab is visible and being used
  if (DW.csrf && document.querySelector('.side')) {
    let lastUse = Date.now();
    ['pointermove', 'pointerdown', 'keydown', 'scroll', 'touchstart'].forEach((ev) => addEventListener(ev, () => { lastUse = Date.now(); }, { passive: true }));
    const pres = $('#presence'), cnt = $('#presCount');
    const ping = () => {
      const active = !document.hidden && Date.now() - lastUse < 5 * 60000;
      api('ping', { active: active ? '1' : '0' }).then((j) => {
        if (!pres || !j.team) return;
        pres.innerHTML = j.team.map((p) => '<li class="' + (p.online ? 'on' : 'off') + '" title="' + esc(p.name + ' · ' + p.role + ' · ' + p.text) + '"><i aria-hidden="true"></i><span class="pn">' + esc(p.name) + '</span><small>' + esc(p.online ? 'Online' : p.text.replace(/^Away · (seen )?/, '')) + '</small></li>').join('');
        if (cnt) cnt.textContent = j.team.filter((p) => p.online).length + ' online';
      }).catch(() => {});
    };
    setInterval(ping, 30000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) { lastUse = Date.now(); ping(); } });
  }
  // ---- Content calendar editor
  const calForm = $('[data-cal-form]');
  if (calForm) {
    const kindVal = () => (calForm.querySelector('input[name=kind]:checked') || {}).value;
    const syncKind = () => {
      const k = kindVal();
      const show = (sel, on) => { const el = $(sel, calForm); if (el) el.hidden = !on; };
      show('.ce-slides', k === 'carousel');
      show('.ce-caption', k !== 'story' && k !== 'blog');
      show('.ce-platforms', k !== 'story' && k !== 'blog');
      const lab = $('.ce-concept label', calForm); if (lab) lab.textContent = k === 'story' ? 'Notes (optional)' : k === 'blog' ? 'Blog idea / outline' : 'Idea / concept';
      calForm.querySelectorAll('.ce-platforms [data-pf-group]').forEach((g) => { g.hidden = g.dataset.pfGroup !== (k === 'reel' ? 'reel' : 'design'); });
    };
    calForm.querySelectorAll('input[name=kind]').forEach((r) => r.addEventListener('change', syncKind));
    // On narrow screens the editor sits under the calendar: bring it into view
    if (innerWidth < 1100 && /[?&](item|add)=/.test(location.search)) calForm.closest('.cal-edit').scrollIntoView({ block: 'start' });
    syncKind();
    const addSlide = $('[data-add-slide]', calForm);
    if (addSlide) addSlide.addEventListener('click', () => {
      const rows = $('.slide-rows', calForm), n = rows.children.length + 1;
      const d = document.createElement('div'); d.className = 'slide-in';
      d.innerHTML = '<span class="sn">' + n + '</span><textarea name="slides[]" rows="3" aria-label="Slide ' + n + '"></textarea>';
      rows.appendChild(d); $('textarea', d).focus();
    });
  }
  // Paste images into the idea box: they're added to the item's reference images
  document.querySelectorAll('[data-cal-paste]').forEach((ta) => {
    ta.addEventListener('paste', async (e) => {
      const imgs = pastedImages(e); if (!imgs.length) return;
      e.preventDefault();
      const list = document.querySelector('.ce-files .up-list');
      let ok = 0;
      for (const f of imgs) if (await uploadOne(f, ta.dataset.calPaste, 'cal', list)) ok++;
      if (ok) setTimeout(() => location.reload(), 700);
    });
  });
  // Drag items between days (or back to Ideas)
  const calDrag = document.querySelectorAll('.kchip[draggable=true]');
  if (calDrag.length) {
    let dragId = null;
    calDrag.forEach((ch) => ch.addEventListener('dragstart', (e) => { dragId = ch.dataset.item; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', dragId); ch.classList.add('dragging'); }));
    document.querySelectorAll('.calgrid.app .cg-cell:not(.empty), .ideas-row').forEach((cell) => {
      cell.addEventListener('dragover', (e) => { if (dragId) { e.preventDefault(); cell.classList.add('drop-on'); } });
      cell.addEventListener('dragleave', () => cell.classList.remove('drop-on'));
      cell.addEventListener('drop', (e) => {
        e.preventDefault(); cell.classList.remove('drop-on');
        const id = dragId || e.dataTransfer.getData('text/plain'); dragId = null;
        if (!id) return;
        api('cal_move', { item_id: id, date: cell.dataset.date || '' }).then(() => location.reload()).catch((err) => alert(err.message));
      });
    });
  }
  // Calendar link: copying it or opening WhatsApp counts as sending it
  document.addEventListener('click', (e) => {
    const s = e.target.closest('[data-cal-sent]');
    if (!s) return;
    api('cal_sent', { cal_id: s.dataset.calSent, via: s.dataset.via }).then((j) => {
      const line = document.querySelector('[data-sent-line="cal"]');
      if (j.new && line) { line.className = 'sent-line small is-sent'; line.textContent = '✓ Sent just now'; }
    }).catch(() => {});
  });
  const urg = $('#urgent'), why = $('#urgentWhy');
  if (urg && why) { const s = () => { why.style.display = urg.checked ? '' : 'none'; }; urg.addEventListener('change', s); s(); }

  // Urgent jobs, questions and answers: check every 30 seconds while the app is open
  const bar = $('#urgentBar'), qbar = $('#qBar'), pop = $('#popup');
  if (bar || qbar) {
    let knownJobs = new Set(bar ? [...bar.querySelectorAll('a')].map((a) => a.href) : []);
    let seen = new Set();
    try { seen = new Set(JSON.parse(sessionStorage.getItem('dwSeen') || '[]')); } catch (e) { /* private mode */ }
    const remember = () => { try { sessionStorage.setItem('dwSeen', JSON.stringify([...seen])); } catch (e) { /* ignore */ } };
    // Desktop pop-up (Chrome/Edge/Firefox) when the app is in another tab or behind other windows
    const deskNote = (title, body, url, key) => {
      if (!('Notification' in window) || Notification.permission !== 'granted') return;
      if (window.dwPushOn) return; // web push already shows it, even with the tab closed
      if (!document.hidden && document.hasFocus()) return;
      try {
        const n = new Notification(title, { body: String(body).slice(0, 220), icon: DW.base + '/assets/logo-128.png', tag: 'dw-' + (key || title), renotify: false });
        n.onclick = () => { window.focus(); if (url) location.href = url; n.close(); };
      } catch (e) { /* some browsers only allow it from a service worker */ }
    };
    const showPop = (title, text, url, noticeId, label) => {
      if (!pop) return;
      $('#popTitle').textContent = title; const pt = $('#popText'); pt.textContent = '';
      if (Array.isArray(text)) { const ul = document.createElement('ul'); ul.className = 'bul-list'; text.forEach((s) => { const li = document.createElement('li'); if (Array.isArray(s)) { const tag = document.createElement('span'); tag.className = 'n-tag t-' + s[1]; tag.textContent = s[0]; li.appendChild(tag); li.appendChild(document.createTextNode(s[2])); } else li.textContent = s; ul.appendChild(li); }); pt.appendChild(ul); }
      else { const p = document.createElement('p'); if (label) { const tag = document.createElement('span'); tag.className = 'n-tag t-' + label[1]; tag.textContent = label[0]; p.appendChild(tag); } p.appendChild(document.createTextNode(text)); pt.appendChild(p); } $('#popGo').href = url;
      pop.dataset.notice = noticeId || '';
      deskNote(title, Array.isArray(text) ? text.map((s) => Array.isArray(s) ? s[0] + ': ' + s[2] : s).join('\n') : (label ? label[0] + ' · ' : '') + text, url, noticeId);
      pop.hidden = false; pop.classList.remove('in'); void pop.offsetWidth; pop.classList.add('in');
    };
    const noticeDone = () => { if (pop.dataset.notice) { api('notice_seen', { id: pop.dataset.notice }).catch(() => {}); pop.dataset.notice = ''; } };
    if (pop) {
      pop.querySelector('.pop-x').addEventListener('click', () => { pop.hidden = true; noticeDone(); });
      $('#popGo').addEventListener('click', noticeDone);
    }
    const check = async (first) => {
      try {
        const j = await api('urgent', {});
        if (bar) {
          const fresh = j.jobs.some((x) => !knownJobs.has(x.url));
          $('#urgentList').innerHTML = j.jobs.map((x) => '<li><a href="' + esc(x.url) + '">' + esc(x.title) + '</a></li>').join('');
          $('b', bar).textContent = j.jobs.length + ' urgent job' + (j.jobs.length === 1 ? '' : 's') + ' waiting on you:';
          bar.hidden = !j.jobs.length;
          if (fresh && !first) { bar.classList.remove('flash-in'); void bar.offsetWidth; bar.classList.add('flash-in'); }
          knownJobs = new Set(j.jobs.map((x) => x.url));
        }
        if (qbar) {
          $('#qList').innerHTML = j.questions.map((x) => '<a href="' + esc(x.url) + '"><b>' + esc(x.who) + '</b> asked about ' + esc(x.title) + '</a>').join('')
            + j.answers.map((x) => '<a href="' + esc(x.url) + '"><b>' + esc(x.who) + '</b> answered your question on ' + esc(x.title) + '</a>').join('');
          qbar.hidden = !(j.questions.length + j.answers.length);
        }
        // New one-to-one team chat messages (not while you're in Team chat)
        if (!document.querySelector('[data-team]')) {
          const dms = (j.dms || []).filter((x) => !seen.has(x.key));
          if (dms.length) { showPop(dms[0].who + ' messaged you', dms[0].text, dms[0].url); dms.forEach((x) => seen.add(x.key)); remember(); return; }
        }
        // New jobs, changes, approvals and other updates: pop up once, then mark as seen
        const nts = (j.notices || []).filter((x) => !seen.has(x.key));
        if (nts.length) {
          if (nts.length === 1) showPop(nts[0].title, nts[0].text, nts[0].url, nts[0].id, nts[0].label);
          else showPop(nts.length + ' new updates', nts.slice(-5).map((x) => [...(x.label || ['Update', 'grey']), (x.title === 'New update' ? x.text : x.title).slice(0, 90)]), DW.base + '/index.php?p=mine', 'all');
          nts.forEach((x) => seen.add(x.key)); remember();
          return;
        }
        const here = location.href.split('#')[0];
        const items = j.questions.map((x) => [x, x.who + ' has a question', '"' + x.title + '": ' + x.text])
          .concat(j.answers.map((x) => [x, x.who + ' answered your question', '"' + x.title + '": ' + x.text]));
        const fresh = items.filter(([x]) => !seen.has(x.key) && x.url.split('#')[0] !== here);
        if (fresh.length) { const [x, ti, tx] = fresh[fresh.length - 1]; showPop(ti, tx, x.url); }
        items.forEach(([x]) => seen.add(x.key)); remember();
        if (j.jobs.length + j.questions.length + j.answers.length) document.title = '(!) ' + document.title.replace(/^\(!\) /, '');
        else document.title = document.title.replace(/^\(!\) /, '');
      } catch (e) { /* try again next time */ }
    };
    check(true);
    setInterval(() => { if (!document.hidden) check(false); }, 30000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) setTimeout(() => check(false), 900); });
  }


  // ---- Deadline bars: keep them ticking without a page refresh
  const bars = document.querySelectorAll('.dbar[data-due]');
  if (bars.length) {
    const left = (s) => { const a = Math.abs(s), d = Math.floor(a / 86400), h = Math.floor(a % 86400 / 3600), m = Math.floor(a % 3600 / 60);
      const t = d ? d + 'd ' + h + 'h' : h ? h + 'h ' + m + 'm' : Math.max(1, m) + 'm'; return s < 0 ? 'Overdue by ' + t : t + ' left'; };
    const tick = () => {
      const now = Date.now() / 1000;
      bars.forEach((b) => {
        const st = +b.dataset.start, du = +b.dataset.due, pct = Math.max(0, Math.min(100, (now - st) / (du - st) * 100));
        b.querySelector('i').style.width = pct.toFixed(1) + '%';
        b.querySelector('.dbar-txt').textContent = left(Math.round(du - now));
        b.classList.remove('green', 'amber', 'red', 'over');
        b.classList.add(du - now < 0 ? 'over' : pct >= 90 ? 'red' : pct >= 66 ? 'amber' : 'green');
      });
    };
    tick(); setInterval(tick, 30000);
  }

  // ---- Announcements: pop up on every open window until acknowledged
  const annM = $('#annModal');
  if (annM) {
    let queue = []; const acked = new Set();
    const typing = () => { const a = document.activeElement; return a && a !== document.body && /^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName) && !annM.contains(a); };
    const showAnn = () => {
      if (!queue.length) { annM.hidden = true; document.body.classList.remove('ann-open'); return; }
      const a = queue[0];
      $('#annTitle').textContent = a.title; $('#annMeta').textContent = a.by + ' · ' + a.when;
      $('#annBody').innerHTML = esc(a.body).replace(/\n/g, '<br>');
      $('#annCount').textContent = queue.length > 1 ? ' · 1 of ' + queue.length : '';
      $('#annAck').dataset.id = a.id; const wasTyping = typing(); annM.hidden = false; document.body.classList.add('ann-open');
      if (!wasTyping) $('#annAck').focus();
    };
    const load = async () => { try { const j = await api('ann', {}); const had = queue.map((x) => x.id).join(); queue = j.items.filter((x) => !acked.has(String(x.id))); if (queue.map((x) => x.id).join() !== had) showAnn(); } catch (e) { /* retry */ } };
    $('#annAck').addEventListener('click', async () => {
      const id = $('#annAck').dataset.id; $('#annAck').disabled = true;
      try { await api('ann_ack', { id }); acked.add(String(id)); } catch (e) { $('#annAck').disabled = false; alert('Could not save that. Check your connection, or sign in again, then press Acknowledge again.'); return; }
      $('#annAck').disabled = false; queue = queue.filter((x) => String(x.id) !== String(id)); showAnn();
    });
    annM.addEventListener('keydown', (e) => { if (e.key === 'Escape') e.preventDefault(); });
    load();
    setInterval(() => { if (!document.hidden) load(); }, 30000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) setTimeout(load, 1800); });
  }

  // ---- Installable app + phone notifications
  if ('serviceWorker' in navigator) navigator.serviceWorker.register(DW.base + '/sw.js').catch(() => {});
  let installEvt = null;
  window.addEventListener('beforeinstallprompt', (e) => { e.preventDefault(); installEvt = e; const b = $('#installBtn'); if (b) b.hidden = false; });
  const devApp = $('#deviceApp');
  if (devApp) {
    const standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    const ios = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    if (standalone) { $('#installedMsg').hidden = false; $('#installAndroid').hidden = true; $('#installIos').hidden = true; }
    else if (ios) $('#installAndroid').hidden = true; else $('#installIos').hidden = true;
    $('#installBtn').addEventListener('click', async () => { if (!installEvt) return; installEvt.prompt(); await installEvt.userChoice; installEvt = null; $('#installBtn').hidden = true; });
    const st = $('#pushState'), on = $('#pushOn'), off = $('#pushOff'), test = $('#pushTest');
    const say = (t) => { st.textContent = t; };
    const keyBytes = (b64) => { const p = '='.repeat((4 - b64.length % 4) % 4); const r = atob((b64 + p).replace(/-/g, '+').replace(/_/g, '/')); return Uint8Array.from([...r].map((c) => c.charCodeAt(0))); };
    const devName = () => { const ua = navigator.userAgent; const os = /android/i.test(ua) ? 'Android' : ios ? 'iPhone' : /mac/i.test(ua) ? 'Mac' : /windows/i.test(ua) ? 'Windows' : 'Computer'; const br = /edg\//i.test(ua) ? 'Edge' : /chrome|crios/i.test(ua) ? 'Chrome' : /firefox/i.test(ua) ? 'Firefox' : /safari/i.test(ua) ? 'Safari' : 'Browser'; return os + ' · ' + br + (standalone ? ' (app)' : ''); };
    const refresh = async () => {
      on.hidden = off.hidden = test.hidden = true;
      if (devApp.dataset.supported !== '1') { say('Your web hosting is missing an OpenSSL feature needed for notifications. Ask your host to enable OpenSSL for PHP.'); return; }
      if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) {
        say(ios && !standalone ? 'Add the app to your Home Screen first (step 1), then open it from the icon.' : 'This browser can\'t show notifications. Try Chrome, Edge, Firefox or Safari.');
        if (ios) $('#iosNote').hidden = false; return;
      }
      if (Notification.permission === 'denied') { say('Notifications are blocked for this site. Allow them in your browser or phone settings, then reload this page.'); return; }
      const reg = await navigator.serviceWorker.ready;
      const sub = await reg.pushManager.getSubscription();
      if (sub) { say('On for this device.'); off.hidden = false; test.hidden = false; } else { say('Off for this device.'); on.hidden = false; }
      if (ios) $('#iosNote').hidden = false;
    };
    on.addEventListener('click', async () => {
      try {
        say('Asking for permission…');
        const perm = await Notification.requestPermission();
        if (perm !== 'granted') { say('Permission was not given. You can allow notifications in your browser settings.'); return refresh(); }
        const { key } = await api('push_key', {});
        const reg = await navigator.serviceWorker.ready;
        const sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(key) });
        await api('push_sub', { sub: JSON.stringify(sub), device: devName() });
        const tr = await api('push_test', {});
        say('On. ' + (tr.message || '') + ' A test notification should appear in a few seconds.');
        setTimeout(() => location.reload(), 1500);
      } catch (e) { say('Could not turn on notifications: ' + e.message); }
    });
    off.addEventListener('click', async () => {
      const reg = await navigator.serviceWorker.ready; const sub = await reg.pushManager.getSubscription();
      if (sub) { await api('push_unsub', { endpoint: sub.endpoint }).catch(() => {}); await sub.unsubscribe(); }
      location.reload();
    });
    test.addEventListener('click', async () => { try { const tr = await api('push_test', {}); say((tr.message || 'Test sent.') + ' It should appear in a few seconds. If it doesn\'t, see "Not getting notifications?" below.'); } catch (e) { say(e.message); } });
    refresh();
  }

  // After uploading artwork or a print file: remind the person to submit it
  (function () {
    let flag = null; try { flag = sessionStorage.getItem('dwJustUploaded'); sessionStorage.removeItem('dwJustUploaded'); } catch (e) { return; }
    if (!flag) return;
    const kind = flag.split(':')[1];
    const btn = document.querySelector('button[name="do"][value="' + (kind === 'print' ? 'submit_print' : 'submit') + '"]');
    if (!btn || btn.disabled) return;
    const form = btn.closest('form');
    const needsTicks = [...form.querySelectorAll('input[type=checkbox][name="check[]"], input[type=checkbox][name="confirm_slides"]')].some((c) => !c.checked);
    const dlg = document.createElement('dialog'); dlg.className = 'submit-dlg';
    const auto = kind !== 'print' && !needsTicks;
    dlg.innerHTML = '<h2>Uploaded. Submit it now?</h2><p></p>' + (auto ? '<p class="auto-note">If you don\'t, it submits automatically in <b data-cd>5:00</b>.</p>' : '') + '<div class="actions"><button type="button" class="btn pri" data-go></button><button type="button" class="btn" data-no>' + (auto ? 'Wait, I\'m adding more' : 'Not yet') + '</button></div>';
    dlg.querySelector('p').textContent = kind === 'print'
      ? (needsTicks ? 'Tick the print checklist, then submit the print file so the manager can send it to the client.' : 'Submit the print file so the manager can send it to the client.')
      : (needsTicks ? 'Check the slide count, then submit so it goes for review.' : 'It goes for review once you submit. Each new upload restarts the 5 minutes.');
    if (auto) { const end = Date.now() + 5 * 60000, cd = dlg.querySelector('[data-cd]');
      const tk = setInterval(() => { const s = Math.max(0, Math.round((end - Date.now()) / 1000)); cd.textContent = Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); if (!s) { clearInterval(tk); if (dlg.open) { dlg.close(); location.reload(); } } }, 1000); }
    dlg.querySelector('[data-go]').textContent = needsTicks ? 'Go to submit' : btn.textContent.trim();
    document.body.appendChild(dlg);
    dlg.querySelector('[data-no]').addEventListener('click', () => dlg.close());
    dlg.querySelector('[data-go]').addEventListener('click', () => {
      dlg.close();
      if (needsTicks) { form.scrollIntoView({ behavior: 'smooth', block: 'center' }); const n = form.querySelector('textarea, input[type=checkbox]'); if (n) n.focus({ preventScroll: true }); }
      else btn.click();
    });
    dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });
    setTimeout(() => dlg.showModal(), 250);
  })();

  // TikTok options on the schedule form (TikTok's posting rules: pick privacy, disclosure labels, declaration)
  const ttOn = $('#ttOn');
  if (ttOn) {
    const box = $('#ttBox'), disc = $('#ttDisc'), dbox = $('#ttDiscBox'), yours = $('#ttYours'), br = $('#ttBranded'), priv = $('#ttPriv'), decl = $('#ttDecl');
    const music = '<a href="https://www.tiktok.com/legal/page/global/music-usage-confirmation/en" target="_blank" rel="noopener">Music Usage Confirmation</a>';
    const bcp = '<a href="https://www.tiktok.com/legal/page/global/bc-policy/en" target="_blank" rel="noopener">Branded Content Policy</a>';
    const sync = () => {
      box.hidden = !ttOn.checked; if (priv) priv.required = ttOn.checked;
      dbox.hidden = !disc.checked;
      const b = disc.checked && br.checked;
      const only = priv && priv.querySelector('option[value="SELF_ONLY"]');
      if (only) { only.disabled = b; if (b && priv.value === 'SELF_ONLY') priv.value = ''; }
      decl.innerHTML = 'By posting, you agree to TikTok\'s ' + (b ? bcp + ' and ' : '') + music + '.';
    };
    [ttOn, disc, yours, br].forEach((x) => x && x.addEventListener('change', sync)); sync();
  }

  // Show the brand picker only for client logins
  const roleSel = $('[data-role-select]');
  const cb = $('[data-client-brand]');
  if (roleSel && cb) { const f = () => { cb.style.display = roleSel.value === 'client' ? '' : 'none'; }; roleSel.addEventListener('change', f); f(); }

  // Prevent double submits
  document.querySelectorAll('form').forEach((f) => f.addEventListener('submit', (e) => {
    if (f.dataset.sending) { e.preventDefault(); return; }
    if (f.method.toLowerCase() === 'post') setTimeout(() => { f.dataset.sending = '1'; }, 0);
    const b = e.submitter;
    if (b && b.dataset.busy) setTimeout(() => { b.disabled = true; b.textContent = b.dataset.busy; }, 0);
  }));

  // Uploads: straight from the browser to Google Drive, with a fallback through the server
  const putDirect = (session, file, onProg) => new Promise((resolve, reject) => {
    const x = new XMLHttpRequest();
    x.open('PUT', session);
    x.setRequestHeader('Content-Type', file.type || 'application/octet-stream');
    x.upload.onprogress = (ev) => { if (ev.lengthComputable) onProg(ev.loaded, ev.total); };
    x.onload = () => { if (x.status >= 200 && x.status < 300) { try { resolve(JSON.parse(x.responseText)); } catch (e) { reject(new Error('bad reply')); } } else reject(new Error('Drive said ' + x.status)); };
    x.onerror = () => reject(new Error('network'));
    x.send(file);
  });
  const fmtSize = (b) => b >= 1073741824 ? (b / 1073741824).toFixed(1) + ' GB' : b >= 1048576 ? (b / 1048576).toFixed(b >= 104857600 ? 0 : 1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB';
  const fmtTime = (s) => s < 60 ? Math.max(1, Math.round(s)) + ' s' : s < 3600 ? Math.round(s / 60) + ' min' : (s / 3600).toFixed(1) + ' h';
  let uploadsRunning = 0;
  window.addEventListener('beforeunload', (e) => { if (uploadsRunning) { e.preventDefault(); e.returnValue = ''; } });
  const uploadOne = async (file, task, kind, list) => {
    const cal = kind === 'cal', sh = kind === 'share', pre = cal ? 'cal_' : (sh ? 'share_' : '');
    const base = cal ? { item_id: task } : (sh ? { share_id: task } : { task_id: task, kind });
    const isImg = /^image\//.test(file.type), isVid = /^video\//.test(file.type);
    const row = document.createElement('div');
    row.className = 'up-card is-prep';
    row.innerHTML = '<div class="up-thumb">' + (isImg ? '<img alt="">' : '<span class="up-ext">' + esc((file.name.split('.').pop() || 'file').slice(0, 4).toUpperCase()) + '</span>') + '</div>'
      + '<div class="up-body"><div class="up-top"><b class="up-name"></b><span class="up-pct">0%</span></div>'
      + '<div class="up-track"><i></i></div>'
      + '<div class="up-meta"><span class="up-st">Getting ready…</span><span class="up-eta"></span></div></div>';
    $('.up-name', row).textContent = file.name;
    if (isImg) $('img', row).src = URL.createObjectURL(file);
    list.appendChild(row);
    const bar = $('.up-track i', row), pct = $('.up-pct', row), st = $('.up-st', row), eta = $('.up-eta', row);
    const t0 = Date.now(); let lastT = t0, lastB = 0, speed = 0;
    const prog = (loaded, total) => {
      row.className = 'up-card is-up';
      const p = Math.min(99, Math.floor(loaded / total * 100));
      bar.style.width = p + '%'; pct.textContent = p + '%';
      const now = Date.now();
      if (now - lastT > 700) { const sp = (loaded - lastB) / ((now - lastT) / 1000); speed = speed ? speed * 0.6 + sp * 0.4 : sp; lastT = now; lastB = loaded; }
      st.textContent = fmtSize(loaded) + ' of ' + fmtSize(total) + (speed > 0 ? ' · ' + fmtSize(speed) + '/s' : '');
      eta.textContent = speed > 0 && loaded < total ? 'about ' + fmtTime((total - loaded) / speed) + ' left' : '';
    };
    uploadsRunning++;
    try {
      try {
        const s = await api(pre + 'upload_start', Object.assign({ name: file.name, mime: file.type || 'application/octet-stream', size: file.size }, base));
        st.textContent = 'Uploading to Google Drive…';
        const meta = await putDirect(s.session, file, prog);
        row.className = 'up-card is-save'; st.textContent = 'Saving to the job…'; eta.textContent = '';
        await api(pre + 'upload_done', Object.assign({ file_id: meta.id }, base));
      } catch (err) {
        if (/not in design|sign in|Only |not connected|expired|not found/i.test(err.message)) throw err;
        row.className = 'up-card is-save'; pct.textContent = '';
        st.textContent = 'Sending through the server instead…'; eta.textContent = fmtSize(file.size);
        await api(pre + 'upload_server', base, file);
      }
      row.className = 'up-card is-done';
      bar.style.width = '100%'; pct.textContent = 'Done';
      st.textContent = fmtSize(file.size) + ' uploaded' + (Date.now() - t0 > 3000 ? ' in ' + fmtTime((Date.now() - t0) / 1000) : '');
      eta.textContent = '';
      return true;
    } catch (err) {
      row.className = 'up-card is-fail'; pct.textContent = 'Failed';
      st.textContent = err.message === 'network' ? 'The connection dropped. Check the internet and try again.' : err.message;
      eta.innerHTML = '';
      const again = document.createElement('button'); again.type = 'button'; again.className = 'link up-retry'; again.textContent = 'Try again';
      again.addEventListener('click', async () => { row.remove(); if (await uploadOne(file, task, kind, list) && list.closest('[data-uploader]')) setTimeout(() => location.reload(), 700); });
      eta.appendChild(again);
      return false;
    } finally { uploadsRunning--; }
  };
  document.querySelectorAll('[data-uploader]').forEach((up) => {
    const input = $('input[type=file]', up), list = $('.up-list', up), drop = $('.drop', up);
    if (!input || !drop) return;
    const task = up.getAttribute('data-task'), kind = up.getAttribute('data-kind') || 'art';
    const run = async (files) => {
      if (!files.length) return;
      input.disabled = true;
      let ok = 0;
      for (const f of files) if (await uploadOne(f, task, kind, list)) ok++;
      input.disabled = false;
      if (ok && (kind === 'art' || kind === 'print')) { try { sessionStorage.setItem('dwJustUploaded', task + ':' + kind); } catch (e) { /* private mode */ } }
      if (ok && kind === 'extra') {
        const m = up.querySelector('input[name="extra_mode"]:checked') || up.querySelector('input[name="extra_mode"]');
        try { const j = await api('extra_done', { task_id: task, count: ok, mode: m ? m.value : 'approval' }); try { sessionStorage.setItem('dwFlash', j.message); } catch (e) { /* ignore */ } } catch (e) { alert(e.message); }
      }
      if (ok) setTimeout(() => location.reload(), 700);
    };
    input.addEventListener('change', () => run([...input.files]));
    ['dragover', 'dragenter'].forEach((ev) => drop.addEventListener(ev, (e) => { e.preventDefault(); drop.classList.add('over'); }));
    ['dragleave', 'drop'].forEach((ev) => drop.addEventListener(ev, (e) => { e.preventDefault(); drop.classList.remove('over'); }));
    drop.addEventListener('drop', (e) => run([...e.dataTransfer.files]));
  });

  // Images on the clipboard (screenshots, copied photos). Text pastes as normal.
  const pastedImages = (e) => {
    const cd = e.clipboardData; if (!cd) return [];
    const hasText = (cd.getData('text/plain') || '').trim() !== '';
    const imgs = [...(cd.files || [])].filter((f) => /^image\//.test(f.type));
    if (!imgs.length || hasText) return [];
    const stamp = new Date().toISOString().slice(0, 19).replace(/[-:T]/g, '');
    return imgs.map((f, i) => new File([f], 'pasted-image-' + stamp + (imgs.length > 1 ? '-' + (i + 1) : '') + '.' + ((f.type.split('/')[1] || 'png').replace('jpeg', 'jpg')), { type: f.type }));
  };
  // Post page: images pasted into the brief upload straight away as reference files
  document.querySelectorAll('[data-paste-task]').forEach((ta) => {
    const list = ta.parentNode.querySelector('.paste-list');
    ta.addEventListener('paste', async (e) => {
      const imgs = pastedImages(e); if (!imgs.length) return;
      e.preventDefault();
      for (const f of imgs) await uploadOne(f, ta.dataset.pasteTask, 'ref', list);
      const n = document.createElement('p'); n.className = 'muted small'; n.textContent = 'Added to Reference files. They show there after you save or refresh.'; list.appendChild(n);
    });
  });

  // "Asking for changes" screenshots: choose files, drag them in, or paste (Ctrl+V) anywhere on the page.
  const shotBoxes = [...document.querySelectorAll('[data-shots]')];
  shotBoxes.forEach((box) => {
    const input = box.querySelector('input[type=file]'), drop = box.querySelector('.shot-drop'), thumbs = box.querySelector('.shot-thumbs');
    let list = [];
    const sync = () => {
      const dt = new DataTransfer(); list.forEach((f) => dt.items.add(f)); input.files = dt.files;
      thumbs.innerHTML = '';
      list.forEach((f, i) => {
        const d = document.createElement('div'); d.className = 'shot-th';
        const img = document.createElement('img'); img.src = URL.createObjectURL(f); img.alt = 'Screenshot ' + (i + 1);
        const x = document.createElement('button'); x.type = 'button'; x.className = 'shot-x'; x.setAttribute('aria-label', 'Remove screenshot ' + (i + 1)); x.textContent = '\u00d7';
        x.addEventListener('click', () => { list.splice(i, 1); sync(); });
        d.append(img, x); thumbs.append(d);
      });
      box.classList.toggle('has', list.length > 0);
    };
    box._add = (files) => {
      files = files.filter((f) => /^image\/(png|jpe?g|webp|gif)$/.test(f.type));
      if (!files.length) return;
      list = list.concat(files).slice(0, 10); sync();
      const det = box.closest('details'); if (det) det.open = true;
    };
    const picker = document.createElement('input'); picker.type = 'file'; picker.accept = input.accept; picker.multiple = true;
    picker.addEventListener('change', () => { box._add([...picker.files]); picker.value = ''; });
    drop.addEventListener('click', () => picker.click());
    drop.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); picker.click(); } });
    ['dragover', 'dragenter'].forEach((ev) => drop.addEventListener(ev, (e) => { e.preventDefault(); drop.classList.add('over'); }));
    ['dragleave', 'drop'].forEach((ev) => drop.addEventListener(ev, (e) => { e.preventDefault(); drop.classList.remove('over'); }));
    drop.addEventListener('drop', (e) => box._add([...e.dataTransfer.files]));
  });
  if (shotBoxes.length) document.addEventListener('paste', (e) => {
    if (e.target.closest && e.target.closest('[data-paste-task],[data-cal-paste]')) return;
    const imgs = pastedImages(e); if (!imgs.length) return;
    const visible = (b) => b.offsetParent !== null && !b.closest('details:not([open])');
    const inForm = e.target.closest && e.target.closest('form');
    const box = (inForm && inForm.querySelector('[data-shots]')) || shotBoxes.find(visible) || shotBoxes[0];
    e.preventDefault(); box._add(imgs); box.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  });
  // New request: pick reference files, create the post, then send the files to Drive
  const nf = $('[data-new-request]');
  if (nf) {
    const input = $('#refs', nf), pick = $('.ref-pick', nf), list = $('.up-list', nf), drop = $('.drop', nf);
    let chosen = [];
    const show = () => {
      if (!pick) return;
      pick.innerHTML = chosen.map((f, i) => '<li>' + (/^image\//.test(f.type) ? '<img class="pick-thumb" data-i="' + i + '" alt="">' : '') + '<span>' + esc(f.name) + ' <span class="muted">' + (f.size / 1048576).toFixed(1) + ' MB</span></span><button type="button" class="link" data-rm="' + i + '">Remove</button></li>').join('');
      pick.querySelectorAll('img[data-i]').forEach((im) => { im.src = URL.createObjectURL(chosen[+im.dataset.i]); });
    };
    nf.addEventListener('paste', (e) => {
      const imgs = pastedImages(e); if (!imgs.length) return;
      e.preventDefault();
      if (!input) { alert('Connect Google Drive in Settings to attach pasted images.'); return; }
      chosen = chosen.concat(imgs); show();
      const note = $('.paste-hint', nf); if (note) { note.textContent = imgs.length + ' pasted image' + (imgs.length > 1 ? 's' : '') + ' added to Reference files below.'; note.classList.add('ok'); }
    });
    if (input) {
      input.addEventListener('change', () => { chosen = chosen.concat([...input.files]); input.value = ''; show(); });
      ['dragover', 'dragenter'].forEach((ev) => drop.addEventListener(ev, (e) => { e.preventDefault(); drop.classList.add('over'); }));
      ['dragleave', 'drop'].forEach((ev) => drop.addEventListener(ev, (e) => { e.preventDefault(); drop.classList.remove('over'); }));
      drop.addEventListener('drop', (e) => { chosen = chosen.concat([...e.dataTransfer.files]); show(); });
      pick.addEventListener('click', (e) => { const b = e.target.closest('[data-rm]'); if (b) { chosen.splice(+b.dataset.rm, 1); show(); } });
    }
    nf.addEventListener('submit', async (e) => {
      if (!chosen.length) return; // nothing to upload: normal submit
      e.preventDefault();
      if (nf.dataset.busy) return;
      nf.dataset.busy = '1';
      nf.querySelectorAll('button').forEach((b) => { b.disabled = true; });
      const fd = new FormData(nf);
      fd.delete('refs[]');
      fd.append('go', e.submitter ? e.submitter.value : 'send');
      try {
        const r = await fetch(location.href, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-DW-Ajax': '1' } });
        const ct = r.headers.get('content-type') || '';
        if (!ct.includes('json')) { document.open(); document.write(await r.text()); document.close(); return; }
        const j = await r.json();
        let failed = 0;
        for (const f of chosen) if (!(await uploadOne(f, j.id, 'ref', list))) failed++;
        if (failed) alert('The request was created, but ' + failed + ' file' + (failed > 1 ? 's' : '') + ' could not be uploaded. Add ' + (failed > 1 ? 'them' : 'it') + ' again on the post page.');
        location.href = j.url;
      } catch (err) {
        alert('Could not create the request: ' + err.message);
        delete nf.dataset.busy;
        nf.querySelectorAll('button').forEach((b) => { b.disabled = false; });
      }
    });
  }

  // AI: paste a client's message (text or screenshots), the AI creates the job(s) and sends them for brief approval
  const aiBox = $('[data-ai]');
  if (aiBox) {
    const AIN = aiBox.dataset.name || 'AI';
    const ta = $('#ai_text', aiBox), shotsEl = $('[data-ai-shots]', aiBox), out = $('[data-ai-out]', aiBox), go = $('[data-ai-go]', aiBox), fileIn = $('[data-ai-file]', aiBox), brandSel = $('[data-ai-brand]', aiBox);
    let shots = [];
    const drawShots = () => {
      shotsEl.innerHTML = '';
      shots.forEach((f, i) => {
        const d = document.createElement('div'); d.className = 'shot-th';
        const img = document.createElement('img'); img.src = URL.createObjectURL(f); img.alt = 'Screenshot ' + (i + 1);
        const x = document.createElement('button'); x.type = 'button'; x.className = 'shot-x'; x.setAttribute('aria-label', 'Remove screenshot ' + (i + 1)); x.textContent = '×';
        x.addEventListener('click', () => { shots.splice(i, 1); drawShots(); });
        d.append(img, x); shotsEl.append(d);
      });
    };
    const addShots = (files) => { shots = shots.concat(files.filter((f) => /^image\/(png|jpe?g|webp|gif)$/.test(f.type))).slice(0, 5); drawShots(); };
    aiBox.addEventListener('paste', (e) => { const imgs = pastedImages(e); if (imgs.length) { e.preventDefault(); addShots(imgs); } });
    fileIn.addEventListener('change', () => { addShots([...fileIn.files]); fileIn.value = ''; });
    ['dragover', 'dragenter'].forEach((ev) => ta.addEventListener(ev, (e) => { if (e.dataTransfer && [...e.dataTransfer.types].includes('Files')) { e.preventDefault(); ta.classList.add('over'); } }));
    ['dragleave', 'drop'].forEach((ev) => ta.addEventListener(ev, () => ta.classList.remove('over')));
    ta.addEventListener('drop', (e) => { if (e.dataTransfer.files.length) { e.preventDefault(); addShots([...e.dataTransfer.files]); } });
    go.addEventListener('click', async () => {
      if (!ta.value.trim() && !shots.length) { ta.focus(); out.innerHTML = '<p class="ai-q">Paste the client\'s message or a screenshot first.</p>'; return; }
      go.disabled = true; const label = go.innerHTML; go.textContent = 'Reading the message…';
      out.innerHTML = '<div class="ai-wait"><span class="ai-dots"><i></i><i></i><i></i></span>' + AIN + ' is reading the message and writing the brief…</div>';
      const fd = new FormData(); fd.append('csrf', DW.csrf); fd.append('text', ta.value); fd.append('brand_id', brandSel ? brandSel.value : '');
      shots.forEach((f) => fd.append('images[]', f, f.name || 'screenshot.png'));
      const ctl = new AbortController(); const timer = setTimeout(() => ctl.abort(), 150000);
      try {
        const r = await fetch(DW.base + '/api.php?a=ai_request', { method: 'POST', body: fd, credentials: 'same-origin', signal: ctl.signal });
        let j = {}; try { j = await r.json(); } catch (e) { j = { error: 'The server sent an unexpected reply.' }; }
        if (!r.ok || j.error) throw new Error(j.error || 'Request failed');
        if (!j.jobs.length) { out.innerHTML = '<p class="ai-q"><b>' + AIN + ' needs a bit more:</b> ' + esc(j.question) + '</p>'; return; }
        out.innerHTML = '<p class="ai-done">' + j.jobs.length + ' job' + (j.jobs.length > 1 ? 's' : '') + ' created and sent for brief approval.</p>'
          + j.jobs.map((x) => '<div class="ai-job"><div class="ai-job-top"><b>' + esc(x.title) + '</b>' + (x.urgent ? '<span class="urgent-tag">Urgent</span>' : '') + '</div>'
            + '<div class="ai-job-meta">' + esc(x.brand) + ' · ' + esc(x.type) + (x.platforms ? ' · ' + esc(x.platforms) : '') + (x.due ? ' · due ' + esc(x.due) : '') + '</div>'
            + '<p>' + esc(x.brief) + '</p><a class="ai-open" href="' + esc(x.url) + '">Open the job</a><div class="up-list"></div></div>').join('')
          + '<p class="muted small">Check the brief on each job before you approve it. Wrong? Open it and edit, or delete it.</p>';
        if (shots.length) {
          const cards = out.querySelectorAll('.ai-job .up-list');
          for (let i = 0; i < j.jobs.length; i++) for (const f of shots) await uploadOne(f, j.jobs[i].id, 'ref', cards[i]);
        }
        ta.value = ''; shots = []; drawShots();
      } catch (err) {
        out.innerHTML = '<p class="ai-q err-t">' + esc(err.name === 'AbortError' ? AIN + ' took too long to answer. Try again.' : err.message) + '</p>';
      } finally { clearTimeout(timer); go.disabled = false; go.innerHTML = label; }
    });
  }

  // Chat
  const box = $('[data-chat]');
  if (box) {
    const brand = box.dataset.brand, ch = box.dataset.ch;
    let last = 0, busy = false;
    const form = $('#compose'), inp = $('#msgIn');
    const render = (m) => {
      const d = document.createElement('div');
      d.className = 'msg' + (m.mine ? ' mine' : '') + (m.client ? ' client' : '');
      let extra = '';
      if (m.task) extra = '<div class="x"><a class="btn sm" href="' + esc(m.task) + '">Open task</a></div>';
      else if (m.make) extra = '<div class="x"><a class="btn sm" href="' + esc(m.make) + '">+ Make task</a></div>';
      d.innerHTML = '<span class="av" style="background:' + esc(m.color) + '">' + esc(m.initials) + '</span><div class="bubble"><div class="m"><b>' + esc(m.author) + '</b>' + esc(m.time) + '</div><div class="t">' + esc(m.body) + '</div>' + extra + '</div>';
      return d;
    };
    const add = (msgs) => {
      if (!msgs.length) { if (!last) $('#msgsEmpty').textContent = 'No messages yet. Say hello.'; return; }
      const e = $('#msgsEmpty'); if (e) e.remove();
      const atBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 80;
      msgs.forEach((m) => { if (m.id > last) { box.appendChild(render(m)); last = m.id; } });
      if (atBottom || msgs.some((m) => m.mine)) box.scrollTop = box.scrollHeight;
    };
    const poll = async () => {
      if (busy) return; busy = true;
      try { add((await api('chat_poll', { brand, ch, after: last })).messages); } catch (e) { /* retry next tick */ }
      busy = false;
    };
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const body = inp.value.trim();
      if (!body) return;
      inp.value = '';
      try { busy = true; add((await api('chat_send', { brand, ch, body, after: last })).messages); } catch (err) { inp.value = body; alert(err.message); }
      busy = false;
    });
    inp.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey && window.matchMedia('(min-width: 900px)').matches) { e.preventDefault(); form.requestSubmit(); } });
    inp.addEventListener('input', () => { inp.style.height = 'auto'; inp.style.height = Math.min(inp.scrollHeight, 160) + 'px'; });
    poll();
    setInterval(() => { if (!document.hidden) poll(); }, 4000);
  }
})();

// Settings › Brands: find a brand, live colour, picked logo preview
(function () {
  var f = document.querySelector('[data-brand-filter]');
  if (f) f.addEventListener('input', function () {
    var q = f.value.trim().toLowerCase(), any = false;
    document.querySelectorAll('[data-brand-list] .bl-row').forEach(function (li) { var hit = !q || li.dataset.name.indexOf(q) > -1; li.hidden = !hit; if (hit) any = true; });
    var n = document.querySelector('[data-brand-none]'); if (n) n.hidden = any;
  });
  var c = document.querySelector('[data-brand-color]');
  if (c) c.addEventListener('input', function () {
    var form = c.closest('form'); if (form) form.style.setProperty('--bc', c.value);
    var o = document.querySelector('[data-color-out]'); if (o) o.textContent = c.value.toUpperCase();
    var ini = form && form.querySelector('.be-logo .btile.ini:not(.empty)'); if (ini) ini.style.setProperty('--bc', c.value);
  });
  var li = document.querySelector('[data-logo-input]');
  if (li) li.addEventListener('change', function () {
    var file = li.files && li.files[0], n = document.querySelector('[data-logo-name]'); if (!file) return;
    if (n) { n.textContent = 'New logo: ' + file.name + '. Save to keep it.'; n.classList.add('picked'); }
    var box = li.closest('.be-logo'), old = box.querySelector('.btile');
    var img = document.createElement('img'); img.className = 'btile'; img.width = 64; img.height = 64; img.alt = '';
    img.src = URL.createObjectURL(file); if (old) old.replaceWith(img);
  });
})();

// Sidebar: remember which sections are folded
(function () {
  document.querySelectorAll('.side-fold[data-fold]').forEach(function (d) {
    var k = 'dwFold_' + d.dataset.fold;
    try { var v = localStorage.getItem(k); if (v === '1') d.open = true; else if (v === '0') d.open = false; } catch (e) {}
    d.addEventListener('toggle', function () { try { localStorage.setItem(k, d.open ? '1' : '0'); } catch (e) {} });
  });
})();

// Review panel: "one person approves, the others comment" shows who approves
(function () {
  var pick = document.querySelector('[data-main-pick]');
  if (!pick) return;
  document.querySelectorAll('input[name="rule"]').forEach(function (r) {
    r.addEventListener('change', function () { pick.hidden = !document.querySelector('[data-rule-main]').checked; });
  });
})();

// Files: client or team member
(function () {
  var radios = document.querySelectorAll('[data-sh-who]');
  if (!radios.length) return;
  var c = document.querySelector('[data-sh-client]'), t = document.querySelector('[data-sh-team]');
  var sync = function () { var team = document.querySelector('[data-sh-who][value="team"]').checked; c.hidden = team; t.hidden = !team; };
  radios.forEach(function (r) { r.addEventListener('change', sync); }); sync();
})();

// A message saved before a reload (e.g. after adding more files)
(function () {
  try { var m = sessionStorage.getItem('dwFlash'); if (!m) return; sessionStorage.removeItem('dwFlash');
    var main = document.querySelector('.main'); if (!main) return;
    var d = document.createElement('div'); d.className = 'flash'; d.setAttribute('role', 'status'); d.textContent = m;
    var head = main.querySelector('.crumbs') || main.firstElementChild; main.insertBefore(d, head);
  } catch (e) { /* ignore */ }
})();

// Shrink big photos before upload so several fit under the server's size limit
document.addEventListener('change', async e => {
  const inp = e.target; if (!inp.matches || !inp.matches('input[type=file][data-shrink]') || !window.DataTransfer) return;
  const dt = new DataTransfer();
  for (const f of [...inp.files].slice(0, 12)) {
    if (!/^image\/(jpeg|png|webp)$/.test(f.type) || f.size < 600000) { dt.items.add(f); continue; }
    try {
      const bmp = await createImageBitmap(f), s = Math.min(1, 1600 / Math.max(bmp.width, bmp.height));
      const c = document.createElement('canvas'); c.width = Math.round(bmp.width * s); c.height = Math.round(bmp.height * s);
      c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
      const blob = await new Promise(r => c.toBlob(r, 'image/jpeg', 0.85));
      dt.items.add(new File([blob], f.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }));
    } catch (_) { dt.items.add(f); }
  }
  inp.files = dt.files;
});

// Text boxes that grow with their text (ideation write-up)
(() => {
  const fit = (t) => { t.style.height = 'auto'; t.style.height = (t.scrollHeight + 2) + 'px'; };
  const all = () => document.querySelectorAll('.writeup textarea, textarea[data-grow]');
  document.addEventListener('input', (e) => { if (e.target.matches && e.target.matches('.writeup textarea, textarea[data-grow]')) fit(e.target); });
  document.addEventListener('toggle', (e) => { if (e.target.matches && e.target.matches('details')) e.target.querySelectorAll('textarea').forEach(fit); }, true);
  window.addEventListener('load', () => all().forEach(fit));
})();
// Keep the small pop-up cards (urgent, hold, reminder) fully on screen and clear of the sidebar
document.addEventListener('toggle', (e) => {
  const d = e.target; if (!d.matches || !d.matches('.urgent-pop') || !d.open) return;
  const c = d.querySelector('.pop-card'); if (!c) return;
  c.style.left = ''; c.style.right = '';
  const side = document.querySelector('.side, aside.sidebar, nav.side');
  const minX = (side && getComputedStyle(side).position !== 'static' && side.getBoundingClientRect().right > 0 && innerWidth > 700) ? side.getBoundingClientRect().right + 8 : 8;
  let r = c.getBoundingClientRect();
  if (r.left < minX) { c.style.right = 'auto'; c.style.left = '0'; r = c.getBoundingClientRect(); }
  if (r.right > innerWidth - 8) { c.style.left = 'auto'; c.style.right = '0'; }
}, true);

// Preview images picked in the "add to calendar" form
document.addEventListener('change', (e) => {
  const f = e.target; if (!f.matches || !f.matches('.ref-pick input[type=file]')) return;
  setTimeout(() => { const box = f.closest('.field').querySelector('.ref-prev'); box.innerHTML = '';
    [...f.files].forEach((x) => { const im = document.createElement('img'); im.src = URL.createObjectURL(x); im.alt = x.name; box.appendChild(im); }); }, 400);
});

// Countdown on the "submits automatically" note
document.querySelectorAll('[data-auto-left]').forEach((b) => { let s = +b.dataset.autoLeft;
  const tk = setInterval(() => { s--; if (s <= 0) { clearInterval(tk); b.textContent = 'now'; setTimeout(() => location.reload(), 4000); return; } b.textContent = 'in ' + Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); }, 1000); });

// Desktop/phone notifications through web push: they arrive even when the app's tab is closed
window.dwPush = async (ask) => {
  if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) return 'unsupported';
  if (ask && Notification.permission === 'default') { if (await Notification.requestPermission() !== 'granted') return 'denied'; }
  if (Notification.permission !== 'granted') return Notification.permission;
  const reg = await navigator.serviceWorker.ready;
  let sub = await reg.pushManager.getSubscription();
  if (!sub) {
    const key = (await fetch(DW.base + '/api.php?a=push_key', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'csrf=' + encodeURIComponent(DW.csrf) }).then((r) => r.json())).key;
    if (!key) return 'nokey';
    const p = '='.repeat((4 - key.length % 4) % 4), raw = atob((key + p).replace(/-/g, '+').replace(/_/g, '/'));
    sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: Uint8Array.from([...raw].map((c) => c.charCodeAt(0))) });
  }
  // Always tell the server this browser belongs to whoever is signed in now (it may have been someone else's before)
  let sent = ''; try { sent = sessionStorage.getItem('dwPushFor') || ''; } catch (e) { /* ignore */ }
  if (sent !== String(DW.uid || '') + sub.endpoint.slice(-24)) {
    const ua = navigator.userAgent, os = /android/i.test(ua) ? 'Android' : /iphone|ipad/i.test(ua) ? 'iPhone' : /mac/i.test(ua) ? 'Mac' : /windows/i.test(ua) ? 'Windows' : 'Computer', br = /edg\//i.test(ua) ? 'Edge' : /chrome/i.test(ua) ? 'Chrome' : /firefox/i.test(ua) ? 'Firefox' : 'Browser';
    await fetch(DW.base + '/api.php?a=push_sub', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams({ csrf: DW.csrf, sub: JSON.stringify(sub), device: os + ' · ' + br }) });
    try { sessionStorage.setItem('dwPushFor', String(DW.uid || '') + sub.endpoint.slice(-24)); } catch (e) { /* ignore */ }
  }
  window.dwPushOn = true;
  return 'on';
};
// Already allowed before? Make sure this browser is subscribed, quietly.
if (DW.csrf && document.querySelector('.side') && 'Notification' in window && Notification.permission === 'granted') window.dwPush(false).catch(() => {});
// Ask once to turn on desktop notifications (browsers only allow asking after a click)
(() => {
  const b = document.getElementById('notifAsk');
  if (!b || !('Notification' in window)) return;
  let later = false; try { later = localStorage.getItem('dwNotifLater') > Date.now(); } catch (e) { /* ignore */ }
  if (Notification.permission === 'default' && !later) b.hidden = false;
  if (Notification.permission === 'denied') { const h = document.getElementById('notifBlocked'); if (h) h.hidden = false; }
  b.querySelector('[data-on]').addEventListener('click', async () => {
    b.hidden = true;
    let r = 'error'; try { r = await window.dwPush(true); } catch (e) { /* fall back below */ }
    if (r === 'on') { fetch(DW.base + '/api.php?a=push_test', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'csrf=' + encodeURIComponent(DW.csrf) }).catch(() => {}); }
    else if (Notification.permission === 'granted') new Notification('Desktop notifications are on', { body: 'You\'ll see new jobs, approvals and changes while the app is open.', icon: DW.base + '/assets/logo-128.png' });
  });
  b.querySelector('[data-later]').addEventListener('click', () => { b.hidden = true; try { localStorage.setItem('dwNotifLater', Date.now() + 3 * 86400000); } catch (e) { /* ignore */ } });
})();
