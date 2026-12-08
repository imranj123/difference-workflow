<?php
declare(strict_types=1);
// Public content calendar for the client: see the month, approve each item or ask for changes.
require __DIR__ . '/lib/bootstrap.php';

$tok = preg_replace('/[^a-z0-9]/', '', (string)($_GET['t'] ?? ''));
$cid = $tok !== '' ? (int)val('SELECT id FROM calendars WHERE token = ?', [$tok]) : 0;
$c = $cid ? cal_get($cid) : null;
$msg = '';
if ($c && is_post()) {
    check_csrf();
    $it = cal_item((int)post('item_id'));
    if ($it && (int)$it['calendar_id'] === (int)$c['id']) {
        $r = cal_respond($c, $it, post('decision') === 'approve' ? 'approve' : 'changes', post('name'), post('comment'));
        $note = ['approved' => 'ok', 'changes' => 'ch'][$r] ?? 'err:' . $r;
        header('Location: ' . cal_link($tok) . (str_contains(cal_link($tok), '?') ? '&' : '?') . 'r=' . rawurlencode($note) . '#it' . $it['id']);
        exit;
    }
}
if ($c && !$c['sent_at']) q("UPDATE calendars SET sent_at = NOW(), sent_via = 'opened' WHERE id = ? AND sent_at IS NULL", [$c['id']]);
$items = $c ? cal_items((int)$c['id']) : [];
$dated = array_values(array_filter($items, fn($i) => $i['item_date'] !== null));
$need = array_values(array_filter($dated, 'cal_needs_approval'));
$stories = array_values(array_filter($dated, fn($i) => $i['kind'] === 'story'));
$ideas = array_values(array_filter($items, fn($i) => $i['item_date'] === null && $i['kind'] !== 'story'));
$prog = cal_progress($items);
$r = (string)($_GET['r'] ?? '');
header('X-Robots-Tag: noindex');
header('Referrer-Policy: no-referrer');
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= $c ? h($c['brand_name'] . ' · ' . cal_label($c)) . ' · ' : '' ?>Content calendar · <?= h(cfg('agency')) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= h(asset('app.css')) ?>">
</head>
<body class="client-page cal-client">
<header class="cl-head"><img class="mark" src="<?= h(rtrim((string)cfg('app_url'), '/') . '/assets/logo-128.png') ?>" alt=""><div><b><?= h(cfg('agency')) ?></b><small>Content calendar · no sign-in needed</small></div></header>
<main class="cl-main wide">
<?php if (!$c): ?>
  <div class="card center"><h1>This link isn't valid</h1><p class="muted">Ask the team to send you a new one.</p></div>
<?php else: ?>
  <div class="cl-meta"><?= brand_mark((int)$c['brand_id'], $c['brand_color'], 28) ?><?= h($c['brand_name']) ?> · Social media</div>
  <h1 class="cl-title"><?= h(cal_label($c)) ?></h1>
  <?php if ($r === 'ok'): ?><div class="flash ok" role="status">Approved, thank you. The team has been told.</div>
  <?php elseif ($r === 'ch'): ?><div class="flash ok" role="status">Thanks, your notes went to the team. They'll update it and it'll show here as "Updated".</div>
  <?php elseif (str_starts_with($r, 'err:')): ?><div class="flash err" role="alert"><?= h(substr($r, 4)) ?></div><?php endif; ?>
  <div class="card cal-top-card">
    <div class="cal-prog big"><span class="cal-bar"><i style="width:<?= $prog['need'] ? (int)round($prog['approved'] * 100 / $prog['need']) : 0 ?>%"></i></span><span><b><?= $prog['approved'] ?> of <?= $prog['need'] ?></b> approved</span></div>
    <p class="muted small">Tap an item to see the idea, then approve it or ask for changes. <?= $stories ? 'Stories are shown for your information.' : '' ?></p>
    <div class="field cal-name"><label for="clName">Your name</label><input id="clName" placeholder="So the team knows who approved" autocomplete="name"></div>
  </div>
  <div class="cal-legend"><?php foreach (['post' => 'Post', 'reel' => 'Reel', 'story' => 'Story', 'blog' => 'Blog'] as $k => $l): ?><span><i style="background:<?= CAL_KINDS[$k][2] ?>"></i><?= $l ?></span><?php endforeach; ?><span class="muted small">✓ approved</span></div>
  <?php foreach (cal_months($c, $items) as $m): ?>
    <h2 class="cal-month"><?= h(date('F Y', strtotime($m . '-01'))) ?></h2>
    <div class="cal-scroll"><?= cal_grid($m, $items, 'client', null, cal_grid_range($c, $items)) ?></div>
  <?php endforeach; ?>

  <h2 class="sec cl-sec">Posts, reels and blogs</h2>
  <?php if (!$need): ?><div class="card"><p class="muted">Nothing to approve yet.</p></div><?php endif; ?>
  <?php foreach ($need as $it): $files = cal_files((int)$it['id']); ?>
    <article class="card cl-item is-<?= h($it['client_status']) ?>" id="it<?= (int)$it['id'] ?>">
      <div class="cli-head"><span class="kchip k-<?= h($it['kind']) ?>" style="--k:<?= h($it['color']) ?>"><?= h($it['label']) ?></span>
        <div class="grow"><h3><?= h($it['title'] ?: CAL_KINDS[$it['kind']][1]) ?></h3><span class="muted small"><?= h(date('l j F', strtotime($it['item_date']))) ?> · <?= h(CAL_KINDS[$it['kind']][1]) ?><?= $it['platforms'] ? ' · ' . h($it['platforms']) : '' ?></span></div>
        <?php if ($it['client_status'] === 'approved'): ?><span class="pill-ok">✓ Approved</span><?php elseif ($it['client_status'] === 'changes'): ?><span class="pill-bad">Changes sent</span><?php elseif ($it['updated_after']): ?><span class="pill-new">Updated</span><?php endif; ?>
      </div>
      <?php if (trim((string)$it['concept']) !== ''): ?><p class="cli-concept"><?= nl2br(h((string)$it['concept'])) ?></p><?php endif; ?>
      <?php if ($files): ?><div class="cli-imgs"><?php foreach ($files as $f): ?><figure><?php if ($f['label']): ?><figcaption><?= h($f['label']) ?></figcaption><?php endif; ?><?php if (str_starts_with((string)$f['mime'], 'image/')): ?><img src="<?= h(cal_file_url($f, $tok)) ?>" alt="<?= h($f['label'] ?: $it['heading']) ?>" loading="lazy"><?php elseif (str_starts_with((string)$f['mime'], 'video/')): ?><video src="<?= h(cal_file_url($f, $tok)) ?>" controls playsinline preload="metadata"></video><?php else: ?><a class="file-chip light" href="<?= h(cal_file_url($f, $tok)) ?>" target="_blank" rel="noopener"><?= h($f['name']) ?></a><?php endif; ?></figure><?php endforeach; ?></div><?php endif; ?>
      <?php if ($it['kind'] === 'carousel' && $it['slides_list']): ?>
        <div class="cli-slides"><?php foreach ($it['slides_list'] as $k => $s): $lines = preg_split('/\R/', trim((string)$s), 2); ?><div><span class="sn">Slide <?= $k + 1 ?></span><b><?= h($lines[0]) ?></b><?php if (isset($lines[1])): ?><p><?= nl2br(h($lines[1])) ?></p><?php endif; ?></div><?php endforeach; ?></div>
      <?php endif; ?>
      <?php if ($it['caption']): ?><p class="cli-cap"><b>Caption:</b> <?= nl2br(h((string)$it['caption'])) ?></p><?php endif; ?>
      <?php if ($it['links_list']): ?><ul class="cli-links"><?php foreach ($it['links_list'] as $l): ?><li><a href="<?= h($l['url']) ?>" target="_blank" rel="noopener noreferrer"><?= h($l['label'] ?: link_source($l['url'])) ?></a></li><?php endforeach; ?></ul><?php endif; ?>
      <?php if ($it['client_status'] === 'changes'): ?><p class="quote small"><b><?= h($it['client_name'] ?: 'You') ?>:</b> <?= h((string)$it['client_comment']) ?></p><p class="muted small">The team is updating this one.</p>
      <?php elseif ($it['client_status'] === 'approved'): ?><p class="muted small">Approved by <?= h($it['client_name'] ?: 'you') ?>.</p>
      <?php else: ?>
        <form method="post" class="cli-act"><?= csrf_field() ?><input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>"><input type="hidden" name="name" data-cl-name>
          <button class="btn ok big" name="decision" value="approve"><?= icon('ok', 18) ?>Approve</button>
          <details><summary class="btn big"><?= icon('edit', 18) ?>Ask for changes</summary>
            <div class="field"><label for="cm<?= (int)$it['id'] ?>">What would you like changed?</label><textarea id="cm<?= (int)$it['id'] ?>" name="comment" rows="3"></textarea></div>
            <button class="btn pri" name="decision" value="changes">Send to the team</button></details>
        </form>
      <?php endif; ?>
    </article>
  <?php endforeach; ?>

  <?php if ($stories): ?>
    <h2 class="sec cl-sec">Stories <span class="muted small">for your information</span></h2>
    <div class="card"><ul class="cl-stories"><?php foreach ($stories as $s): ?><li><span class="kchip k-story" style="--k:<?= h($s['color']) ?>"><?= h($s['label']) ?></span><span><?= h(date('D j M', strtotime($s['item_date']))) ?></span><span class="muted"><?= h($s['title'] ?: (string)$s['concept']) ?></span></li><?php endforeach; ?></ul></div>
  <?php endif; ?>
  <?php if ($ideas): ?>
    <h2 class="sec cl-sec">Extra ideas <span class="muted small">not scheduled yet</span></h2>
    <?php foreach ($ideas as $it): $files = cal_files((int)$it['id']); ?>
      <div class="card cl-item idea"><h3><?= h(CAL_KINDS[$it['kind']][1] . ($it['title'] ? ': ' . $it['title'] : '')) ?></h3><?php if ($it['concept']): ?><p class="cli-concept"><?= nl2br(h((string)$it['concept'])) ?></p><?php endif; ?>
        <?php if ($files): ?><div class="cli-imgs"><?php foreach ($files as $f): if (!str_starts_with((string)$f['mime'], 'image/')) continue; ?><figure><img src="<?= h(cal_file_url($f, $tok)) ?>" alt="" loading="lazy"></figure><?php endforeach; ?></div><?php endif; ?></div>
    <?php endforeach; ?>
  <?php endif; ?>
<?php endif; ?>
</main>
<script>
(() => {
  // Remember the client's name on this phone and send it with each answer
  const n = document.getElementById('clName'); if (!n) return;
  try { n.value = localStorage.getItem('dwClName') || ''; } catch (e) { /* private mode */ }
  const sync = () => { document.querySelectorAll('[data-cl-name]').forEach((h) => { h.value = n.value.trim(); }); try { localStorage.setItem('dwClName', n.value.trim()); } catch (e) { /* ignore */ } };
  n.addEventListener('input', sync); sync();
  document.querySelectorAll('.cli-act').forEach((f) => f.addEventListener('submit', (e) => {
    sync();
    if (!n.value.trim()) { e.preventDefault(); n.focus(); n.scrollIntoView({ block: 'center' }); n.classList.add('need'); }
  }));
})();
</script>
</body>
</html>
