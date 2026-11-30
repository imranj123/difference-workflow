<?php
declare(strict_types=1);
// Public page for a file share: download files we sent, or upload files we asked for.
// Client shares need the 6-digit access code once per browser session. Team members who are signed in skip it.
require __DIR__ . '/lib/bootstrap.php';

$tok = preg_replace('/[^a-z0-9]/', '', (string)($_GET['t'] ?? ''));
$s = $tok !== '' ? share_by_token($tok) : null;
$me = me();
$team = $me && $me['role'] !== 'client';
$state = !$s ? 'missing' : ($s['status'] === 'closed' ? 'closed' : (!share_open($s) ? 'expired' : 'open'));
$needCode = $s && $s['code'] && !$team;
$ok = $s && (!$needCode || (($_SESSION['share_ok'][$s['token']] ?? 0) > time() - 12 * 3600));
$err = '';
$json = fn(array $d, int $c = 200) => (function () use ($d, $c) { http_response_code($c); header('Content-Type: application/json'); echo json_encode($d); exit; })();

// The access code
if ($state === 'open' && $needCode && !$ok && is_post() && isset($_POST['code'])) {
    check_csrf();
    if ($s['code_locked_until'] && strtotime((string)$s['code_locked_until']) > time()) $err = 'Too many wrong codes. Try again in 15 minutes.';
    elseif (hash_equals(share_code($s), preg_replace('/\D/', '', (string)$_POST['code']))) {
        session_resume(); $_SESSION['share_ok'][$s['token']] = time();
        q('UPDATE file_shares SET code_tries = 0, code_locked_until = NULL WHERE id = ?', [$s['id']]);
        redirect(share_link($s));
    } else {
        $tries = (int)$s['code_tries'] + 1;
        q('UPDATE file_shares SET code_tries = ?, code_locked_until = ? WHERE id = ?', [$tries >= 6 ? 0 : $tries, $tries >= 6 ? date('Y-m-d H:i:s', time() + 900) : null, $s['id']]);
        $err = $tries >= 6 ? 'Too many wrong codes. Try again in 15 minutes.' : 'That code isn\'t right. Check the message from the team and try again.';
    }
}

if ($state === 'open' && $ok) {
    // Download one of the files we sent (or, for the team, one they received)
    if (isset($_GET['f'])) {
        $f = row('SELECT * FROM file_share_files WHERE id = ? AND share_id = ?', [(int)$_GET['f'], $s['id']]);
        if (!$f || ($f['direction'] === 'in' && !$team)) { http_response_code(404); exit('Not found'); }
        if (!$team && $f['direction'] === 'out') {
            $first = !(int)$s['downloads'];
            q('UPDATE file_shares SET downloads = downloads + 1 WHERE id = ?', [$s['id']]);
            if ($first && !$s['internal_user_id']) alert_user(user_get((int)$s['created_by']), share_who($s) . ' downloaded "' . short((string)$s['title']) . '". ' . url('files', ['id' => $s['id']]));
        }
        session_write_close();
        drive_stream((string)$f['drive_file_id'], (string)$f['mime'], (string)$f['name']);
        exit;
    }
    // Uploading files we asked for: straight to Google Drive, with a fallback through this server
    if ($s['kind'] === 'request' && is_post() && isset($_GET['a'])) {
        check_csrf();
        session_write_close();
        $who = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 120) ?: ($team ? $me['name'] : 'Client');
        try {
            switch ($_GET['a']) {
                case 'start':
                    $mime = preg_match('#^[\w.+-]+/[\w.+-]+$#', (string)($_POST['mime'] ?? '')) ? (string)$_POST['mime'] : 'application/octet-stream';
                    $json(['session' => drive_start_upload_to(share_folder($s), mb_substr((string)($_POST['fname'] ?? 'file'), 0, 200), $mime, max(0, (int)($_POST['size'] ?? 0)))]);
                case 'done':
                    $meta = drive_file_meta((string)($_POST['file_id'] ?? ''));
                    if (!$meta || !in_array(share_folder($s), $meta['parents'] ?? [], true)) $json(['error' => 'The file did not arrive. Please try again.'], 400);
                    share_add_file($s, $meta, 'in', $who); share_task_file($s, $meta);
                    $json(['ok' => true]);
                case 'server':
                    $file = $_FILES['file'] ?? null;
                    if (!$file || $file['error'] !== UPLOAD_ERR_OK) $json(['error' => 'The file did not reach us (it may be too big). Try sending a link instead.'], 400);
                    $meta = drive_upload_to(share_folder($s), $file['tmp_name'], mb_substr((string)$file['name'], 0, 200), mime_content_type($file['tmp_name']) ?: 'application/octet-stream');
                    share_add_file($s, $meta, 'in', $who); share_task_file($s, $meta);
                    $json(['ok' => true]);
                case 'finish':
                    $links = [];
                    foreach ((array)($_POST['link'] ?? []) as $l) { $l = trim((string)$l); if ($l === '') continue; if (!preg_match('#^https?://#i', $l)) $l = 'https://' . $l; if (filter_var($l, FILTER_VALIDATE_URL)) $links[] = mb_substr($l, 0, 1000); }
                    $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 2000);
                    $n = (int)($_POST['count'] ?? 0);
                    if (!$n && !$links && $note === '') $json(['error' => 'Add a file, a link or a note first.'], 400);
                    q('INSERT INTO file_share_replies (share_id, name, note, links) VALUES (?, ?, ?, ?)', [$s['id'], $who, $note ?: null, $links ? json_encode($links, JSON_UNESCAPED_SLASHES) : null]);
                    share_received($s, $who, $n, count($links), $note);
                    share_task_done(share_get((int)$s['id']));
                    $json(['ok' => true]);
            }
        } catch (Throwable $e) {
            error_log('[share upload] ' . $e->getMessage());
            $json(['error' => $e instanceof RuntimeException ? $e->getMessage() : 'Something went wrong. Please try again.'], 500);
        }
        $json(['error' => 'Unknown action'], 404);
    }
    if (!$team) q('UPDATE file_shares SET opened_at = COALESCE(opened_at, NOW()), open_count = open_count + 1 WHERE id = ?', [$s['id']]);
}

$out = $s ? share_files((int)$s['id'], 'out') : [];
$links = $s ? share_links($s) : [];
$size = fn(int $b) => $b >= 1073741824 ? round($b / 1073741824, 1) . ' GB' : ($b >= 1048576 ? round($b / 1048576, 1) . ' MB' : max(1, (int)round($b / 1024)) . ' KB');
header('X-Robots-Tag: noindex');
header('Referrer-Policy: no-referrer');
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= $s && $ok ? h($s['title']) . ' · ' : '' ?>Files · <?= h(cfg('agency')) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= h(asset('app.css')) ?>">
</head>
<body class="client-page">
<header class="cl-head"><img class="mark" src="<?= h(rtrim((string)cfg('app_url'), '/') . '/assets/logo-128.png') ?>" alt=""><div><b><?= h(cfg('agency')) ?></b><small><?= $s && $s['kind'] === 'request' ? 'Send us files' : 'Files for you' ?> · secure link</small></div></header>
<main class="cl-main">
<?php if ($state === 'missing'): ?>
  <div class="card center"><h1>This link isn't valid</h1><p class="muted">Check the link, or ask the team to send it again.</p></div>
<?php elseif ($state !== 'open'): ?>
  <div class="card center"><h1><?= $state === 'expired' ? 'This link has expired' : 'This link is closed' ?></h1><p class="muted">Ask the team for a new link if you still need it.</p></div>
<?php elseif (!$ok): ?>
  <form method="post" class="card sh-gate">
    <?= csrf_field() ?>
    <span class="sh-lock" aria-hidden="true"><?= icon('lock', 26) ?></span>
    <h1>Enter your access code</h1>
    <p class="muted">The team sent you a 6-digit code with this link.</p>
    <?php if ($err): ?><div class="flash err" role="alert"><?= h($err) ?></div><?php endif; ?>
    <label class="sr" for="code">Access code</label>
    <input id="code" name="code" class="sh-code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" pattern="[0-9 ]*" placeholder="123456" required autofocus>
    <button class="btn pri big">Open</button>
  </form>
<?php else: ?>
  <div class="cl-meta"><?php if ($s['brand_id']): ?><?= brand_mark((int)$s['brand_id'], $s['brand_color'], 28) ?><?= h($s['brand_name']) ?> · <?php endif; ?>From <?= h((string)$s['creator']) ?></div>
  <h1 class="cl-title"><?= h($s['title']) ?></h1>
  <?php if ($s['message']): ?><p class="cl-cap"><?= nl2br(h($s['message'])) ?></p><?php endif; ?>

  <?php if ($s['kind'] === 'send'): ?>
    <section class="cl-form sh-files">
      <h2><?= count($out) + count($links) ?> item<?= count($out) + count($links) === 1 ? '' : 's' ?> for you</h2>
      <?php foreach ($out as $f): $u = share_link($s) . (str_contains(share_link($s), '?') ? '&' : '?') . 'f=' . $f['id']; ?>
        <div class="sh-row"><span class="sh-ext"><?= h(strtoupper(mb_substr(pathinfo((string)$f['name'], PATHINFO_EXTENSION) ?: 'FILE', 0, 4))) ?></span>
          <div class="grow"><b><?= h($f['name']) ?></b><span class="muted small"><?= $f['size'] ? h($size((int)$f['size'])) : '' ?></span></div>
          <a class="btn sm pri" href="<?= h($u . '&dl=1') ?>"><?= icon('download', 16) ?>Download</a></div>
      <?php endforeach; ?>
      <?php foreach ($links as $l): ?>
        <div class="sh-row"><span class="sh-ext lnk"><?= icon('link', 18) ?></span><div class="grow"><b><?= h($l['label'] ?: parse_url($l['url'], PHP_URL_HOST)) ?></b><span class="muted small"><?= h(mb_strimwidth($l['url'], 0, 60, '…')) ?></span></div>
          <a class="btn sm" href="<?= h($l['url']) ?>" target="_blank" rel="noopener noreferrer">Open</a></div>
      <?php endforeach; ?>
      <?php if (!$out && !$links): ?><p class="muted">The team hasn't added anything yet. Check back soon.</p><?php endif; ?>
      <p class="muted small center">This link works until <?= h(date('j M Y', strtotime((string)$s['expires_at']))) ?>.</p>
    </section>
  <?php else: $mine = share_files((int)$s['id'], 'in'); ?>
    <section class="cl-form" id="shUp" data-base="<?= h(share_link($s)) ?>" data-csrf="<?= h(csrf_token()) ?>">
      <h2>Send your files</h2>
      <?php if ($mine): ?><p class="sh-got"><?= icon('ok', 16) ?><?= count($mine) ?> file<?= count($mine) === 1 ? '' : 's' ?> received so far. You can send more.</p><?php endif; ?>
      <div class="field"><label for="shName">Your name</label><input id="shName" value="<?= h($team ? $me['name'] : (string)$s['recipient_name']) ?>" autocomplete="name"></div>
      <label class="drop sh-drop" for="shFile"><?= icon('upload', 22) ?><span><b>Choose files</b> or drop them here</span><small>Any type: photos, logos, documents, videos.</small></label>
      <input id="shFile" type="file" multiple class="sr">
      <div class="up-list" id="shList" aria-live="polite"></div>
      <div class="field"><label for="shLinks">Or paste links (Google Drive, WeTransfer, Dropbox), one per line</label><textarea id="shLinks" rows="2" placeholder="https://"></textarea></div>
      <div class="field"><label for="shNote">Note for the team (optional)</label><textarea id="shNote" rows="2"></textarea></div>
      <button type="button" class="btn pri big" id="shSend"><?= icon('send', 18) ?>Send to the team</button>
      <div id="shOut" aria-live="polite"></div>
      <p class="muted small center">Files go straight to the team's private storage. This link works until <?= h(date('j M Y', strtotime((string)$s['expires_at']))) ?>.</p>
    </section>
    <script>
    (() => {
      const box = document.getElementById('shUp'); const base = box.dataset.base, csrf = box.dataset.csrf;
      const q = (a) => base + (base.includes('?') ? '&' : '?') + 'a=' + a;
      const input = document.getElementById('shFile'), list = document.getElementById('shList'), send = document.getElementById('shSend'), out = document.getElementById('shOut');
      let files = [];
      const fmt = (b) => b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB';
      const draw = () => { list.innerHTML = ''; files.forEach((f, i) => { const d = document.createElement('div'); d.className = 'up-card is-prep'; d.innerHTML = '<div class="up-thumb"><span class="up-ext"></span></div><div class="up-body"><div class="up-top"><b class="up-name"></b><span class="up-pct"></span></div><div class="up-track"><i></i></div><div class="up-meta"><span class="up-st">Ready to send · ' + fmt(f.size) + '</span><button type="button" class="link up-retry">Remove</button></div></div>'; d.querySelector('.up-ext').textContent = (f.name.split('.').pop() || 'FILE').slice(0, 4).toUpperCase(); d.querySelector('.up-name').textContent = f.name; d.querySelector('.up-retry').onclick = () => { files.splice(i, 1); draw(); }; f._row = d; list.appendChild(d); }); };
      const add = (fl) => { files = files.concat([...fl]); draw(); };
      input.addEventListener('change', () => { add(input.files); input.value = ''; });
      const drop = box.querySelector('.sh-drop');
      ['dragover', 'dragenter'].forEach((e) => drop.addEventListener(e, (ev) => { ev.preventDefault(); drop.classList.add('over'); }));
      ['dragleave', 'drop'].forEach((e) => drop.addEventListener(e, (ev) => { ev.preventDefault(); drop.classList.remove('over'); }));
      drop.addEventListener('drop', (ev) => add(ev.dataTransfer.files));
      const post = async (a, data, file) => { const fd = new FormData(); fd.append('csrf', csrf); fd.append('name', document.getElementById('shName').value); Object.entries(data).forEach(([k, v]) => Array.isArray(v) ? v.forEach((x) => fd.append(k + '[]', x)) : fd.append(k, v)); if (file) fd.append('file', file); const r = await fetch(q(a), { method: 'POST', body: fd, credentials: 'same-origin' }); let j = {}; try { j = await r.json(); } catch (e) { j = { error: 'Unexpected reply from the server.' }; } if (!r.ok || j.error) throw new Error(j.error || 'Failed'); return j; };
      const put = (url, f, row) => new Promise((res, rej) => { const x = new XMLHttpRequest(); x.open('PUT', url); x.setRequestHeader('Content-Type', f.type || 'application/octet-stream'); x.upload.onprogress = (e) => { if (e.lengthComputable) { const p = Math.min(99, Math.floor(e.loaded / e.total * 100)); row.className = 'up-card is-up'; row.querySelector('.up-track i').style.width = p + '%'; row.querySelector('.up-pct').textContent = p + '%'; row.querySelector('.up-st').textContent = fmt(e.loaded) + ' of ' + fmt(e.total); } }; x.onload = () => x.status < 300 ? res(JSON.parse(x.responseText)) : rej(new Error('Drive said ' + x.status)); x.onerror = () => rej(new Error('network')); x.send(f); });
      let busy = false;
      window.addEventListener('beforeunload', (e) => { if (busy) { e.preventDefault(); e.returnValue = ''; } });
      send.addEventListener('click', async () => {
        const links = document.getElementById('shLinks').value.split(/\s+/).filter(Boolean), note = document.getElementById('shNote').value.trim();
        if (!files.length && !links.length && !note) { out.innerHTML = '<p class="flash err">Add a file, a link or a note first.</p>'; return; }
        busy = true; send.disabled = true; send.textContent = 'Sending…'; out.innerHTML = '';
        let okN = 0;
        for (const f of files) {
          const row = f._row; row.querySelector('.up-retry').remove();
          try {
            try { const s = await post('start', { fname: f.name, mime: f.type || 'application/octet-stream', size: f.size }); row.querySelector('.up-st').textContent = 'Uploading…'; const meta = await put(s.session, f, row); await post('done', { file_id: meta.id }); }
            catch (e) { row.className = 'up-card is-save'; row.querySelector('.up-st').textContent = 'Sending through our server…'; await post('server', {}, f); }
            row.className = 'up-card is-done'; row.querySelector('.up-track i').style.width = '100%'; row.querySelector('.up-pct').textContent = 'Done'; row.querySelector('.up-st').textContent = fmt(f.size) + ' sent'; okN++;
          } catch (e) { row.className = 'up-card is-fail'; row.querySelector('.up-pct').textContent = 'Failed'; row.querySelector('.up-st').textContent = e.message === 'network' ? 'The connection dropped.' : e.message; }
        }
        try {
          if (okN || links.length || note) await post('finish', { count: okN, note: note, link: links });
          out.innerHTML = '<div class="flash ok">' + (okN === files.length ? 'Thank you, the team has them.' : 'Some files didn\'t send. The rest reached the team. Try the failed ones again.') + '</div>';
          files = files.filter((f) => !f._row.classList.contains('is-done')); document.getElementById('shLinks').value = ''; document.getElementById('shNote').value = '';
        } catch (e) { out.innerHTML = '<div class="flash err">' + e.message + '</div>'; }
        busy = false; send.disabled = false; send.innerHTML = 'Send to the team';
      });
    })();
    </script>
  <?php endif; ?>
<?php endif; ?>
</main>
</body>
</html>
