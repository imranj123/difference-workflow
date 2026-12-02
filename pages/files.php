<?php
// Send files to clients or the team, or ask them for files. Each one gets its own secure link.
$u = require_role('admin', 'manager');
$brands = rows('SELECT id, name FROM brands WHERE active = 1 ORDER BY is_internal, name');
$teamPeople = rows("SELECT id, name, role FROM users WHERE active = 1 AND role <> 'client' AND id <> ? ORDER BY name", [$u['id']]);
$id = (int)get('id');
$s = $id ? share_get($id) : null;
$new = in_array(get('new'), ['send', 'request'], true) ? get('new') : '';
$err = '';

if (is_post()) {
    check_csrf();
    try {
        $do = post('do');
        if ($do === 'create') { $nid = share_create($u, $_POST); flash(post('kind') === 'request' ? 'Request created. Send the link below.' : 'Created. Add the files, then send the link.'); redirect(url('files', ['id' => $nid])); }
        if (!$s) throw new RuntimeException('That share is no longer there.');
        switch ($do) {
            case 'close': q("UPDATE file_shares SET status = 'closed' WHERE id = ?", [$s['id']]); flash('Link closed. Nobody can open it now.'); break;
            case 'reopen': q("UPDATE file_shares SET status = 'open', expires_at = GREATEST(COALESCE(expires_at, NOW()), NOW() + INTERVAL 7 DAY) WHERE id = ?", [$s['id']]); flash('Link open again.'); break;
            case 'extend': q('UPDATE file_shares SET expires_at = GREATEST(COALESCE(expires_at, NOW()), NOW()) + INTERVAL 30 DAY WHERE id = ?', [$s['id']]); flash('It now works for 30 more days.'); break;
            case 'code_off': q('UPDATE file_shares SET code = NULL, code_tries = 0, code_locked_until = NULL WHERE id = ?', [$s['id']]); flash('Access code removed. Anyone with the link can open it now.'); break;
            case 'code_on': q('UPDATE file_shares SET code = ?, code_tries = 0, code_locked_until = NULL WHERE id = ? AND internal_user_id IS NULL', [seal((string)random_int(100000, 999999)), $s['id']]); flash('Access code added. Send the code with the link.'); break;
            case 'new_code': q('UPDATE file_shares SET code = ?, code_tries = 0, code_locked_until = NULL WHERE id = ?', [seal((string)random_int(100000, 999999)), $s['id']]); flash('New access code made. The old code no longer works.'); break;
            case 'remove_file':
                $f = row('SELECT * FROM file_share_files WHERE id = ? AND share_id = ?', [(int)post('file_id'), $s['id']]);
                if ($f) { try { drive_trash((string)$f['drive_file_id']); } catch (Throwable $e) { /* already gone */ } q('DELETE FROM file_share_files WHERE id = ?', [$f['id']]); flash('Removed ' . $f['name'] . '.'); }
                break;
            case 'delete':
                q('DELETE FROM file_share_files WHERE share_id = ?', [$s['id']]); q('DELETE FROM file_share_replies WHERE share_id = ?', [$s['id']]); q('DELETE FROM file_shares WHERE id = ?', [$s['id']]);
                flash('Deleted. The files stay in Google Drive › Shared files.'); redirect(url('files'));
        }
        redirect(url('files', ['id' => $s['id']]));
    } catch (RuntimeException $e) { $err = $e->getMessage(); if (post('do') === 'create') $new = post('kind') === 'request' ? 'request' : 'send'; }
}
if ($s && (int)$s['created_by'] === (int)$u['id'] && $s['received_at'] && (!$s['seen_at'] || $s['seen_at'] < $s['received_at'])) q('UPDATE file_shares SET seen_at = NOW() WHERE id = ?', [$s['id']]);

$size = fn(int $b) => $b >= 1073741824 ? round($b / 1073741824, 1) . ' GB' : ($b >= 1048576 ? round($b / 1048576, 1) . ' MB' : max(1, (int)round($b / 1024)) . ' KB');
$statusOf = function (array $x): array {
    if ($x['status'] === 'closed') return ['off', 'Closed'];
    if (!share_open($x)) return ['off', 'Expired'];
    if ($x['kind'] === 'request') return $x['received_at'] ? ['ok', 'Received ' . ago($x['received_at'])] : ['warn', $x['opened_at'] ? 'Opened, waiting' : 'Waiting for files'];
    return $x['downloads'] ? ['ok', 'Downloaded'] : ($x['opened_at'] ? ['ok', 'Opened'] : ['warn', 'Not opened yet']);
};
$pill = fn(array $st) => '<span class="stp stp-' . $st[0] . '">' . h($st[1]) . '</span>';
page_start('Send & request files', 'files');
?>
<header class="top page-head">
  <div class="grow"><h1><?= $s ? h($s['title']) : ($new ? ($new === 'request' ? 'Ask for files' : 'Send files') : 'Send & request files') ?></h1>
    <p class="muted"><?= $s ? ($s['kind'] === 'request' ? 'Asking ' : 'Sending to ') . h(share_who($s)) . ($s['brand_name'] ? ' · ' . h($s['brand_name']) : '') : 'Each one gets its own secure link. Clients also need a 6-digit access code.' ?></p></div>
  <?php if (!$s && !$new): ?><a class="btn" href="<?= h(url('files', ['new' => 'request'])) ?>"><?= icon('download', 16) ?>Ask for files</a><a class="btn pri" href="<?= h(url('files', ['new' => 'send'])) ?>"><?= icon('send', 16) ?>Send files</a>
  <?php else: ?><a class="btn" href="<?= h(url('files')) ?>"><?= icon('back', 16) ?>All files</a><?php endif; ?>
</header>

<?php if ($new): ?>
  <form method="post" class="card narrow form sh-new"><?= csrf_field() ?><input type="hidden" name="do" value="create"><input type="hidden" name="kind" value="<?= h($new) ?>">
    <?php if ($err): ?><div class="flash err" role="alert"><?= h($err) ?></div><?php endif; ?>
    <fieldset class="field"><legend><?= $new === 'request' ? 'Who should send them' : 'Who is it for' ?></legend>
      <div class="use-pick" role="radiogroup">
        <label><input type="radio" name="who" value="client" <?= post('who') !== 'team' ? 'checked' : '' ?> data-sh-who><span>A client</span></label>
        <label><input type="radio" name="who" value="team" <?= post('who') === 'team' ? 'checked' : '' ?> data-sh-who><span>Someone in the team</span></label>
      </div></fieldset>
    <div data-sh-client>
      <div class="grid2"><div class="field"><label for="sh_brand">Brand</label><select id="sh_brand" name="brand_id"><option value="">No brand</option><?php foreach ($brands as $b): ?><option value="<?= (int)$b['id'] ?>"<?= (int)(post('brand_id') ?: get('brand')) === (int)$b['id'] ? ' selected' : '' ?>><?= h($b['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="sh_rn">Their name (optional)</label><input id="sh_rn" name="recipient_name" value="<?= h(post('recipient_name')) ?>" placeholder="Dilini"></div></div>
      <div class="field"><label for="sh_rp">Their WhatsApp number (optional)</label><input id="sh_rp" name="recipient_phone" inputmode="tel" value="<?= h(post('recipient_phone')) ?>" placeholder="077 123 4567"></div>
      <label class="check"><input type="checkbox" name="use_code" value="1" <?= !is_post() || post('use_code') ? 'checked' : '' ?>> Protect with a 6-digit access code (recommended)</label>
    </div>
    <div class="field" data-sh-team hidden><label for="sh_user">Team member</label><select id="sh_user" name="user_id"><option value="">Choose</option><?php foreach ($teamPeople as $p): ?><option value="<?= (int)$p['id'] ?>"<?= (int)post('user_id') === (int)$p['id'] ? ' selected' : '' ?>><?= h($p['name']) ?> (<?= h(ROLES[$p['role']] ?? $p['role']) ?>)</option><?php endforeach; ?></select>
      <p class="muted small">They get an alert with the link. No code needed: they're signed in to the app.</p></div>
    <div class="field"><label for="sh_title"><?= $new === 'request' ? 'What files do you need?' : 'What are you sending?' ?></label><input id="sh_title" name="title" required maxlength="200" value="<?= h(post('title')) ?>" placeholder="<?= $new === 'request' ? 'Logo files and product photos' : 'Final logo files' ?>"></div>
    <div class="field"><label for="sh_msg">Message (optional)</label><textarea id="sh_msg" name="message" rows="3" placeholder="<?= $new === 'request' ? 'High-resolution please. PNG with a transparent background if you have it.' : 'Here are the final files. Let us know if you need other formats.' ?>"><?= h(post('message')) ?></textarea></div>
    <?php if ($new === 'send'): ?>
      <div class="field" data-links><span class="lbl">Links to include (optional)</span><p class="muted small">Big files already in Google Drive, WeTransfer or Dropbox. You can upload files on the next step.</p>
        <div class="link-rows"><div class="link-in"><input name="link_url[]" type="text" inputmode="url" placeholder="https://"><input name="link_label[]" placeholder="What it is"></div></div>
        <button type="button" class="link" data-add-link>+ Add another link</button></div>
    <?php endif; ?>
    <div class="field"><label for="sh_days">Link works for</label><select id="sh_days" name="days"><?php foreach (SHARE_DAYS as $d => $l): ?><option value="<?= $d ?>"<?= $d === 30 ? ' selected' : '' ?>><?= h($l) ?></option><?php endforeach; ?></select></div>
    <div class="actions"><button class="btn pri"><?= $new === 'request' ? 'Create the request link' : 'Next: add files' ?></button></div>
  </form>

<?php elseif ($s): $code = share_code($s); $link = share_link($s); $outF = share_files((int)$s['id'], 'out'); $inF = share_files((int)$s['id'], 'in'); $replies = rows('SELECT * FROM file_share_replies WHERE share_id = ? ORDER BY id DESC', [$s['id']]); $st = $statusOf($s);
  $waText = ($s['recipient_name'] ? 'Hi ' . $s['recipient_name'] . ', ' : 'Hi, ') . ($s['kind'] === 'request' ? 'please send us ' . $s['title'] . ' here: ' : 'here are the files (' . $s['title'] . '): ') . $link . ($code ? "\nAccess code: $code" : '');
  $waTo = $s['recipient_phone'] ? (wa_phone((string)$s['recipient_phone']) ?? '') : ''; ?>
  <div class="set-grid sg-wide">
    <div class="stack-col">
      <?php if ($s['kind'] === 'send'): ?>
      <section class="card pc">
        <div class="pc-head"><div class="grow"><h2>Files to send <span class="count"><?= count($outF) + count(share_links($s)) ?></span></h2><p class="muted small">They download these from the link. Files are stored in Google Drive › Shared files.</p></div></div>
        <?php if ($outF || share_links($s)): ?><ul class="acc-rows">
          <?php foreach ($outF as $f): ?><li><span class="sh-ext"><?= h(strtoupper(mb_substr(pathinfo((string)$f['name'], PATHINFO_EXTENSION) ?: 'FILE', 0, 4))) ?></span><span class="grow"><b><?= h($f['name']) ?></b><span class="muted small"><?= $f['size'] ? h($size((int)$f['size'])) . ' · ' : '' ?>added by <?= h((string)$f['added_by']) ?> <?= h(ago($f['created_at'])) ?></span></span>
            <a class="btn sm" href="<?= h($link . (str_contains($link, '?') ? '&' : '?') . 'f=' . $f['id'] . '&dl=1') ?>"><?= icon('download', 15) ?></a>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="remove_file"><input type="hidden" name="file_id" value="<?= (int)$f['id'] ?>"><button class="btn sm danger" data-confirm="Remove <?= h($f['name']) ?>?" aria-label="Remove <?= h($f['name']) ?>"><?= icon('trash', 15) ?></button></form></li><?php endforeach; ?>
          <?php foreach (share_links($s) as $l): ?><li><span class="sh-ext lnk"><?= icon('link', 16) ?></span><span class="grow"><b><?= h($l['label'] ?: (string)parse_url($l['url'], PHP_URL_HOST)) ?></b><span class="muted small"><?= h(mb_strimwidth($l['url'], 0, 70, '…')) ?></span></span></li><?php endforeach; ?>
        </ul><?php endif; ?>
        <?php if (share_open($s)): ?><div class="pc-sec">
          <?php if (drive_connected()): ?><div class="uploader" data-uploader data-task="<?= (int)$s['id'] ?>" data-kind="share">
            <label class="drop" for="shf"><?= icon('upload', 22) ?><span><b>Add files</b> or drop them here</span><small>Any type and size. They go straight to Google Drive.</small></label>
            <input id="shf" type="file" multiple class="sr"><div class="up-list" aria-live="polite"></div></div>
          <?php else: ?><p class="flash err small">Connect Google Drive in Settings to upload files. Links still work.</p><?php endif; ?>
        </div><?php endif; ?>
      </section>
      <?php else: ?>
      <section class="card pc">
        <div class="pc-head"><div class="grow"><h2>Received <span class="count"><?= count($inF) ?></span></h2><p class="muted small"><?= $s['received_at'] ? 'Last from ' . h((string)$s['received_by']) . ' ' . h(ago($s['received_at'])) . '.' : 'Nothing yet. You get an alert when they send something.' ?></p></div></div>
        <?php if ($inF): ?><ul class="acc-rows"><?php foreach ($inF as $f): ?><li><span class="sh-ext"><?= h(strtoupper(mb_substr(pathinfo((string)$f['name'], PATHINFO_EXTENSION) ?: 'FILE', 0, 4))) ?></span><span class="grow"><b><?= h($f['name']) ?></b><span class="muted small"><?= $f['size'] ? h($size((int)$f['size'])) . ' · ' : '' ?>from <?= h((string)$f['added_by']) ?> <?= h(ago($f['created_at'])) ?></span></span>
          <a class="btn sm" href="<?= h($link . (str_contains($link, '?') ? '&' : '?') . 'f=' . $f['id']) ?>" target="_blank" rel="noopener">View</a><a class="btn sm" href="<?= h($link . (str_contains($link, '?') ? '&' : '?') . 'f=' . $f['id'] . '&dl=1') ?>"><?= icon('download', 15) ?></a></li><?php endforeach; ?></ul><?php endif; ?>
        <?php foreach ($replies as $r): $rl = json_decode((string)$r['links'], true) ?: []; if (!$r['note'] && !$rl) continue; ?>
          <div class="pc-sec sh-reply"><b><?= h($r['name']) ?></b> <span class="muted small"><?= h(ago($r['created_at'])) ?></span>
            <?php if ($r['note']): ?><p class="quote small"><?= nl2br(h((string)$r['note'])) ?></p><?php endif; ?>
            <?php foreach ($rl as $l): ?><p class="small"><a href="<?= h($l) ?>" target="_blank" rel="noopener noreferrer"><?= icon('link', 14) ?> <?= h(mb_strimwidth($l, 0, 80, '…')) ?></a></p><?php endforeach; ?></div>
        <?php endforeach; ?>
        <?php if ($s['folder_id']): ?><p class="pc-note"><a class="small" href="<?= h(drive_folder_link($s['folder_id'])) ?>" target="_blank" rel="noopener"><?= icon('folder', 14) ?> Open the folder in Google Drive</a></p><?php endif; ?>
      </section>
      <?php endif; ?>
    </div>

    <div class="stack-col">
      <section class="card pc sh-send">
        <div class="pc-head"><div class="grow"><h2>Link to send</h2><p class="muted small">Works until <?= h(date('j M Y', strtotime((string)$s['expires_at']))) ?></p></div><?= $pill($st) ?></div>
        <div class="pc-sec">
          <div class="link-row"><input readonly value="<?= h($link) ?>" aria-label="Link"><button type="button" class="btn sm" data-copy="<?= h($link) ?>"><?= icon('link', 14) ?>Copy</button></div>
          <?php if ($code): ?><div class="sh-codebox"><span>Access code</span><b><?= h(substr($code, 0, 3) . ' ' . substr($code, 3)) ?></b><button type="button" class="btn sm" data-copy="<?= h($code) ?>">Copy</button></div>
            <p class="muted small">For extra safety, send the code in a separate message or tell them on a call.</p>
            <form method="post" class="sh-codeoff"><?= csrf_field() ?><input type="hidden" name="do" value="code_off"><button class="linkish small" data-confirm="Remove the access code? Anyone who has the link will be able to open it.">Don't use an access code</button></form>
          <?php elseif (!$s['internal_user_id']): ?><p class="muted small sh-nocode"><?= icon('link', 14) ?> No access code: anyone with the link can open it.</p>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="code_on"><button class="linkish small">Add an access code</button></form><?php endif; ?>
          <?php if ($s['internal_user_id']): ?><p class="muted small"><?= h((string)$s['internal_name']) ?> got an alert with this link.</p>
          <?php else: ?><a class="btn wa" target="_blank" rel="noopener" href="<?= h('https://wa.me/' . $waTo . '?text=' . rawurlencode($waText)) ?>">Send on WhatsApp<?= $code ? ' (with the code)' : '' ?></a><?php endif; ?>
        </div>
        <div class="pc-sec small sh-stats"><?= $s['opened_at'] ? 'Opened ' . (int)$s['open_count'] . ' time' . ((int)$s['open_count'] === 1 ? '' : 's') . ', first ' . h(ago($s['opened_at'])) : 'Not opened yet' ?><?= $s['kind'] === 'send' ? ' · ' . (int)$s['downloads'] . ' download' . ((int)$s['downloads'] === 1 ? '' : 's') : '' ?></div>
        <div class="pc-foot">
          <?php if ($s['status'] === 'open'): ?>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="close"><button class="btn sm">Close link</button></form>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="extend"><button class="btn sm">+30 days</button></form>
            <?php if ($code): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="new_code"><button class="btn sm" data-confirm="Make a new access code? The old one stops working.">New code</button></form><?php endif; ?>
          <?php else: ?><form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="reopen"><button class="btn sm pri">Open the link again</button></form><?php endif; ?>
          <span class="grow"></span>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><button class="btn sm danger" data-confirm="Delete this from the app? The files stay in Google Drive.">Delete</button></form>
        </div>
      </section>
      <?php if ($s['message']): ?><section class="card"><h2>Your message</h2><p class="small"><?= nl2br(h((string)$s['message'])) ?></p></section><?php endif; ?>
    </div>
  </div>

<?php else: $list = rows('SELECT s.*, b.name brand_name, b.color brand_color, r.name internal_name, u.name creator,
    (SELECT COUNT(*) FROM file_share_files f WHERE f.share_id = s.id AND f.direction = \'out\') n_out, (SELECT COUNT(*) FROM file_share_files f WHERE f.share_id = s.id AND f.direction = \'in\') n_in
    FROM file_shares s LEFT JOIN brands b ON b.id = s.brand_id LEFT JOIN users r ON r.id = s.internal_user_id LEFT JOIN users u ON u.id = s.created_by ORDER BY s.id DESC LIMIT 200'); ?>
  <?php if (!$list): ?>
    <div class="card narrow sh-empty"><h2>Nothing yet</h2><p class="muted">Send final files to a client, or ask them for logos, photos and documents. Each one gets a secure link, and you get an alert when they open it or send something.</p>
      <div class="actions"><a class="btn" href="<?= h(url('files', ['new' => 'request'])) ?>">Ask for files</a><a class="btn pri" href="<?= h(url('files', ['new' => 'send'])) ?>">Send files</a></div></div>
  <?php else: ?>
    <section class="card pc"><ul class="bl">
      <?php foreach ($list as $x): $st = $statusOf($x); ?>
        <li class="bl-row" style="--bc:<?= $x['kind'] === 'request' ? 'var(--hot)' : 'var(--pri)' ?>">
          <span class="sh-kind <?= $x['kind'] ?>" aria-hidden="true"><?= icon($x['kind'] === 'request' ? 'download' : 'send', 18) ?></span>
          <div class="grow bl-main"><a class="bl-name" href="<?= h(url('files', ['id' => $x['id']])) ?>"><?= h($x['title']) ?></a>
            <div class="bl-facts"><span><?= $x['kind'] === 'request' ? 'Asked' : 'Sent to' ?> <?= h(share_who($x)) ?></span><?php if ($x['brand_name']): ?><span><?= h($x['brand_name']) ?></span><?php endif; ?>
              <span><?= $x['kind'] === 'request' ? (int)$x['n_in'] . ' received' : (int)$x['n_out'] . ' file' . ((int)$x['n_out'] === 1 ? '' : 's') ?></span><span>by <?= h((string)$x['creator']) ?> <?= h(ago($x['created_at'])) ?></span></div></div>
          <?= $pill($st) ?>
        </li>
      <?php endforeach; ?></ul></section>
  <?php endif; ?>
<?php endif; ?>
<?php page_end();
