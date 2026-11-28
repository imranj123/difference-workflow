<?php
$u = require_role('admin', 'manager', 'designer');
$brands = rows('SELECT * FROM brands WHERE active = 1 ORDER BY name');
$bid = (int)get('brand') ?: (int)($brands[0]['id'] ?? 0);
$brand = $bid ? brand_get($bid) : null;
if (is_post() && $brand) {
    check_csrf();
    $do = post('do');
    try {
        if (!in_array($u['role'], ['admin', 'manager'], true)) throw new RuntimeException('Only managers and the account lead can do this.');
        if ($do === 'collect') {
            [$n, $p] = collect_missing_finals($bid);
            flash($n ? "Moved $n file" . ($n > 1 ? 's' : '') . ' into the month folders.' : 'Everything approved is already in its month folder.');
            if ($p) flash('Some files could not be moved: ' . implode(', ', array_slice($p, 0, 5)), 'err');
        } elseif ($do === 'share') {
            $per = row('SELECT * FROM finals_periods WHERE id = ? AND brand_id = ?', [(int)post('period'), $bid]);
            if (!$per || !$per['drive_folder_id']) throw new RuntimeException('That folder does not exist in Drive yet.');
            if (!drive_share_anyone($per['drive_folder_id'])) throw new RuntimeException('Google Drive would not make this folder shareable (your Google settings may block link sharing).');
            q('UPDATE finals_periods SET shared = 1 WHERE id = ?', [$per['id']]);
            flash('Anyone with the link can now view the ' . $per['label'] . ' folder. Copy the link to send it to the client.');
        }
    } catch (RuntimeException $e) { flash($e->getMessage(), 'err'); }
    redirect(url('finals', ['brand' => $bid]));
}
$periods = $brand ? rows('SELECT p.*, (SELECT COUNT(*) FROM task_files f WHERE f.final_period_id = p.id) files, (SELECT COUNT(DISTINCT f.task_id) FROM task_files f WHERE f.final_period_id = p.id) jobs FROM finals_periods p WHERE p.brand_id = ? ORDER BY p.period_start DESC', [$bid]) : [];
$cur = $brand ? period_for(date('Y-m-d'), (int)$brand['cycle_day']) : null;
$waiting = $brand ? (int)val("SELECT COUNT(DISTINCT t.id) FROM tasks t JOIN task_files f ON f.task_id = t.id AND f.kind = 'art' AND f.version = t.version AND f.final_period_id IS NULL WHERE t.brand_id = ? AND t.stage IN ('printfile','ready','posted')", [$bid]) : 0;
page_start('Monthly finals', 'finals');
?>
<header class="top"><div class="grow"><h1>Monthly finals</h1><p class="muted">Approved work is filed automatically in Google Drive, in one folder per client month.</p></div></header>
<?php if (!$brands): ?><div class="card"><p class="muted">Add a brand first.</p></div><?php else: ?>
<div class="finals">
  <nav class="chans card" aria-label="Brands">
    <?php foreach ($brands as $b): ?><a class="chan <?= (int)$b['id'] === $bid ? 'on' : '' ?>" href="<?= h(url('finals', ['brand' => $b['id']])) ?>"><?= brand_mark((int)$b['id'], $b['color'], 18) ?><?= h($b['name']) ?></a><?php endforeach; ?>
  </nav>
  <section>
    <div class="card fin-head">
      <div class="grow"><h2><?= h($brand['name']) ?></h2>
        <p class="muted small">Month starts on the <?= (int)$brand['cycle_day'] === 1 ? '1st' : date('jS', mktime(0, 0, 0, 1, (int)$brand['cycle_day'])) ?><?= $u['role'] === 'admin' ? ' · <a href="' . h(url('settings', ['tab' => 'brands', 'edit' => $bid])) . '">change</a>' : '' ?>. This month: <b><?= h($cur['label']) ?></b>.</p>
        <?php if (!drive_connected()): ?><p class="flash err">Google Drive isn't connected, so finals can't be filed yet.</p><?php endif; ?>
      </div>
      <?php if ($brand['finals_folder_id']): ?><a class="btn" href="<?= h(drive_folder_link($brand['finals_folder_id'])) ?>" target="_blank" rel="noopener"><?= icon('folder', 16) ?>Open Finals in Drive</a><?php endif; ?>
      <?php if (in_array($u['role'], ['admin', 'manager'], true) && drive_connected()): ?>
        <form method="post"><?= csrf_field() ?><button class="btn" name="do" value="collect"<?= $waiting ? '' : ' title="Nothing waiting"' ?>>File missing finals<?= $waiting ? " ($waiting)" : '' ?></button></form>
      <?php endif; ?>
    </div>
    <?php if (!$periods): ?><div class="card"><p class="muted">No finals yet. Folders appear here as soon as a client approves something.</p></div><?php endif; ?>
    <?php foreach ($periods as $p): $jobs = rows("SELECT DISTINCT t.id, t.title, t.job_type, t.is_print, t.approved_at FROM task_files f JOIN tasks t ON t.id = f.task_id WHERE f.final_period_id = ? ORDER BY t.approved_at", [$p['id']]); $link = drive_folder_link($p['drive_folder_id']); ?>
      <article class="card fin-month<?= $p['period_start'] === $cur['start'] ? ' now' : '' ?>">
        <div class="fin-top">
          <span class="fin-ic"><?= icon('folder', 22) ?></span>
          <div class="grow"><h3><?= h($p['label']) ?><?= $p['period_start'] === $cur['start'] ? ' <span class="tag">This month</span>' : '' ?></h3>
            <div class="muted small"><?= (int)$p['jobs'] ?> job<?= (int)$p['jobs'] === 1 ? '' : 's' ?> · <?= (int)$p['files'] ?> file<?= (int)$p['files'] === 1 ? '' : 's' ?><?= $p['shared'] ? ' · shareable link on' : '' ?></div></div>
          <?php if ($link): ?><a class="btn sm" href="<?= h($link) ?>" target="_blank" rel="noopener">Open in Drive</a><?php endif; ?>
          <?php if ($link && $p['shared']): ?><button type="button" class="btn sm" data-copy="<?= h($link) ?>"><?= icon('link', 14) ?>Copy link for client</button>
          <?php elseif ($link && in_array($u['role'], ['admin', 'manager'], true)): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="period" value="<?= (int)$p['id'] ?>"><button class="btn sm" name="do" value="share" data-confirm="Make this folder viewable by anyone with the link, so you can send it to the client?"><?= icon('link', 14) ?>Make shareable</button></form><?php endif; ?>
        </div>
        <?php if ($jobs): ?><ul class="fin-jobs"><?php foreach ($jobs as $j): ?><li><a href="<?= h(url('task', ['id' => $j['id']])) ?>"><?= h($j['title']) ?></a><span class="muted small"><?= is_reel($j) ? 'Reel' : ((int)$j['is_print'] ? 'Print' : 'Design') ?><?= $j['approved_at'] ? ' · approved ' . h(date('j M', strtotime($j['approved_at']))) : '' ?></span></li><?php endforeach; ?></ul><?php endif; ?>
      </article>
    <?php endforeach; ?>
  </section>
</div>
<?php endif; page_end();
